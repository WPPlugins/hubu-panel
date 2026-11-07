<?php
/**
 * Notification service — the module's Application boundary.
 *
 * This is the one place a `Notification_Data` becomes a `Hubu\Response`
 * (project rule R3.23): the predecessor returned a bare `bool` from its send
 * path, and every consumer hand-rolled its own success/failure conversion.
 * `send()`'s Response-mapping table is the module's contract with everything
 * that raises a notification.
 *
 * Also carries the C1 regression fix: `process_queued()` rehydrates with
 * `Notification_Data::from_array()` (structural validation only — no
 * "scheduled_time must be in the future" re-check), because by the time
 * Action Scheduler fires that callback, the scheduled time has, by
 * definition, already arrived. See `Notification_Data`'s class docblock for
 * the full story of how re-running that check here used to silently discard
 * every scheduled notification ever queued.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Application;

use DateTimeInterface;
use Hubu\Core\Exceptions\Queue_Exception;
use Hubu\Core\Exceptions\Storage_Exception;
use Hubu\Notification\Domain\Channel_Registry_Interface;
use Hubu\Notification\Domain\Delivery_Log_Repository_Interface;
use Hubu\Notification\Domain\Queue_Interface;
use Hubu\Notification\Domain\Recipient_Language_Interface;
use Hubu\Notification\Domain\Dto\Delivery_Record;
use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Value_Objects\Recipient;
use Hubu\Response;
use Hubu\Traits\Hooker;
use InvalidArgumentException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Notification_Service class.
 */
final class Notification_Service {

	use Hooker;

	/**
	 * Recipients carried by one queued batch, before the
	 * `hubu/notification/batch_size` filter.
	 *
	 * Small enough that a batch finishes comfortably inside one Action
	 * Scheduler run, large enough that a broadcast to 10k recipients is ~50
	 * jobs rather than 10k. THIS IS THE MODULE'S NUMBER: a caller hands over
	 * its whole recipient set and never chunks anything itself.
	 */
	public const DEFAULT_BATCH_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param Channel_Dispatcher                $dispatcher Fans a notification out across channels.
	 * @param Queue_Interface                   $queue      Action Scheduler-backed queue.
	 * @param Delivery_Log_Repository_Interface $log        Delivery log.
	 * @param Channel_Registry_Interface        $channels   Registered channels.
	 * @param Recipient_Language_Interface|null $languages  Resolves each recipient's language (W-04); none when null.
	 */
	public function __construct(
		private Channel_Dispatcher $dispatcher,
		private Queue_Interface $queue,
		private Delivery_Log_Repository_Interface $log,
		private Channel_Registry_Interface $channels,
		private ?Recipient_Language_Interface $languages = null
	) {
	}

	/**
	 * Send (or schedule) a notification, mapping every outcome onto a
	 * `Hubu\Response`:
	 *
	 * | Condition                                              | Response | code                  |
	 * |---------------------------------------------------------|----------|-----------------------|
	 * | every requested channel id is unknown to the registry   | error    | channel_not_found     |
	 * | is_scheduled() and enqueue succeeds                     | success  | notification_scheduled|
	 * | is_scheduled() and Queue_Exception                      | error    | queue_unavailable     |
	 * | dispatched, report->all_sent()                          | success  | notification_sent     |
	 * | dispatched, report->any_sent() but not all               | success  | notification_partial  |
	 * | dispatched, report->none_sent()                         | error    | notification_failed   |
	 *
	 * @param Notification_Data $notification Notification to send.
	 * @return Response
	 */
	public function send( Notification_Data $notification ): Response {
		$requested = $notification->channels();
		$unknown   = $this->unknown_channels( $notification );

		if ( count( $unknown ) === count( $requested ) ) {
			return Response::error(
				'channel_not_found',
				esc_html__( 'Notification channels not found', 'hubu-panel' ),
				esc_html__( 'None of the requested notification channels are registered.', 'hubu-panel' ),
				array( 'channels' => $unknown )
			);
		}

		// Each recipient's language, resolved now: a scheduled send runs from
		// cron, which has no request language (spec §5.3).
		$notification = $this->stamp_languages( $notification );

		if ( $notification->is_scheduled() ) {
			return $this->send_scheduled( $notification );
		}

		return $this->send_immediate( $notification );
	}

	/**
	 * Send a notification to a large recipient set as a queued fan-out.
	 *
	 * THE BATCHED CAPABILITY. A caller hands over its entire recipient set
	 * and nothing else: the chunking, the queue group, the action hook and
	 * the handler all live in this module. Before this existed, the Pro
	 * announcement module carried its own `BATCH_HOOK`, its own group, its own
	 * `BATCH_SIZE`, its own `array_chunk` loop and its own
	 * `as_schedule_single_action()` call, and the next module to need a
	 * hundred-recipient send would have copied all of it a third time.
	 *
	 * Outcomes:
	 *
	 * | Condition                                             | Response | code                          |
	 * |-------------------------------------------------------|----------|-------------------------------|
	 * | every requested channel id is unknown to the registry | error    | channel_not_found             |
	 * | the queue is unavailable, or no batch could be queued | error    | queue_unavailable             |
	 * | some batches queued, some refused                     | success  | notification_batched_partial  |
	 * | every batch queued                                    | success  | notification_batched          |
	 *
	 * Note what is NOT here: an inline-send fallback. See
	 * `refuse_unavailable()` for why.
	 *
	 * A `scheduled_time` composes rather than conflicts: the batches are run
	 * from that instant onwards instead of from now.
	 *
	 * @param Notification_Data $notification Notification carrying the whole recipient set.
	 * @param int|null          $batch_size   Caller's preferred batch size; null uses the module default. Either way the `hubu/notification/batch_size` filter has the last word.
	 * @return Response
	 */
	public function send_batched( Notification_Data $notification, ?int $batch_size = null ): Response {
		$requested = $notification->channels();
		$unknown   = $this->unknown_channels( $notification );

		if ( count( $unknown ) === count( $requested ) ) {
			return Response::error(
				'channel_not_found',
				esc_html__( 'Notification channels not found', 'hubu-panel' ),
				esc_html__( 'None of the requested notification channels are registered.', 'hubu-panel' ),
				array( 'channels' => $unknown )
			);
		}

		$size   = $this->batch_size( $notification, $batch_size );
		$chunks = array_chunk( $notification->recipients(), $size );

		// The batches run from the scheduled instant when one was asked for,
		// otherwise from now; one second apart so a large fan-out does not
		// land on the queue as a single simultaneous wave.
		$scheduled_time = $notification->scheduled_time();
		$base           = null === $scheduled_time ? time() : $scheduled_time->getTimestamp();

		if ( ! $this->queue->is_available() ) {
			return $this->refuse_unavailable( $notification, $size, count( $chunks ), count( $chunks ) );
		}

		$action_ids = array();
		$failed     = 0;
		$queued     = 0;

		foreach ( $chunks as $index => $chunk ) {
			$batch = $notification->for_batch( $chunk );

			// ROWS FIRST, THEN THE ENQUEUE. Fix round 1: the reverse order
			// is a live race, not a theoretical one. `$base` is `time()` for
			// an unscheduled fan-out, so batch 0 is due the instant it is
			// scheduled — and a queue runner already in flight can claim and
			// RUN it while this loop is still working through chunks 1..N.
			// That job would find no placeholder rows for its pairs, take
			// `Channel_Dispatcher`'s insert_row() path, and write fresh
			// terminal rows; this loop would then write a `queued` row for
			// the very same pairs, orphaned forever with nothing left to
			// reconcile it. That is the round-3 defect again, reached
			// through timing rather than through scoping.
			//
			// The scheduled path (`send_scheduled()`) has the same ordering
			// and is safe only because its action is future-dated by
			// definition. Batching is what opens the window, so batching is
			// what has to close it.
			$row_ids = $this->record_queued_rows( $batch, null );

			try {
				$action_id = $this->queue->enqueue_batch( $batch, $base + $index );
			} catch ( Queue_Exception $e ) {
				// One refused batch does not abandon the rest: the remaining
				// chunks are still worth queueing, and the count of refused
				// ones travels back in the Response so the caller can say how
				// many recipients were never reached.
				++$failed;

				// Fix round 1: and the rows written a moment ago must not be
				// left sitting in `queued` with no action that will ever run
				// them. Nothing would reconcile them, so they would inflate
				// the queued count forever and read to an auditor as a send
				// still pending. They are flipped to `failed` with an
				// attributable error code, which is also what makes the
				// refused recipients IDENTIFIABLE — `failed_batches` in the
				// Response is only a count, and "nobody can say who was
				// missed" is precisely the objection this module raises
				// against an inline fallback.
				$this->fail_queued_rows( $row_ids, $e->getMessage() );

				$this->do_action(
					'notification/log_error',
					$e->getMessage(),
					array(
						'uid'   => $notification->uid(),
						'batch' => (int) $index,
					)
				); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.

				continue;
			}

			$action_ids[] = $action_id;
			$queued      += count( $chunk );

			// Attach THIS batch's action id to the rows written above, so a
			// cancel() of that batch finds exactly its own. Status-free by
			// construction (see `attach_action_id()` on the repository
			// interface): the batch may already have run and reconciled these
			// rows, and re-asserting a status here would clobber it.
			$this->attach_action_id( $row_ids, $action_id );

			$this->do_action( 'notification/queued', $action_id, $batch ); // Real tag: hubu/notification/queued.
		}

		$data = array(
			'uid'            => $notification->uid(),
			'action_ids'     => $action_ids,
			'batch_size'     => $size,
			'batches'        => count( $chunks ),
			'failed_batches' => $failed,
			'recipients'     => $notification->recipient_count(),
			'queued'         => $queued,
		);

		if ( array() === $action_ids ) {
			return $this->refuse_unavailable( $notification, $size, count( $chunks ), $failed );
		}

		if ( $failed > 0 ) {
			// A SUCCESS, for the same reason `notification_partial` is one:
			// most of the fan-out is on its way, and a caller that needs the
			// whole-set guarantee reads `failed_batches`.
			return Response::success(
				'notification_batched_partial',
				esc_html__( 'Notification Partially Queued', 'hubu-panel' ),
				esc_html__( 'Some, but not all, delivery batches were queued.', 'hubu-panel' ),
				$data
			);
		}

		return Response::success(
			'notification_batched',
			esc_html__( 'Notification Queued', 'hubu-panel' ),
			esc_html__( 'The notification has been queued for batched delivery.', 'hubu-panel' ),
			$data
		);
	}

	/**
	 * Action Scheduler handler for `Action_Scheduler_Queue::HOOK_BATCH`.
	 *
	 * Deliberately a one-line delegation to `process_queued()` rather than a
	 * parallel implementation. A batch payload IS a queued notification
	 * payload — same `Notification_Data::to_array()` shape, same `queued`
	 * placeholder rows written at enqueue time, same reconciliation — so
	 * giving the batched path its own bookkeeping would be a second scheme to
	 * keep in step with the first, and the delivery-log guarantee (exactly one
	 * row per recipient/channel, reconciled in place) is precisely the thing
	 * that has already been broken once here by a path that wrote its own
	 * rows. Sharing the body makes the two agree by construction.
	 *
	 * The separate HOOK_BATCH tag is worth having even so: on the Scheduled
	 * Actions screen a fifty-job fan-out is then distinguishable from fifty
	 * individually scheduled notifications, and a site can cancel or
	 * re-prioritise one without touching the other.
	 *
	 * @param array<string,mixed> $payload Payload previously produced by `Notification_Data::to_array()`.
	 * @return void
	 * @throws Throwable Any failure other than a malformed payload, so Action Scheduler marks the action failed.
	 */
	public function process_batch( array $payload ): void {
		$this->process_queued( $payload );
	}

	/**
	 * Action Scheduler handler for `Action_Scheduler_Queue::HOOK_PROCESS`.
	 *
	 * @param array<string,mixed> $payload Payload previously produced by `Notification_Data::to_array()`.
	 * @return void
	 * @throws Throwable Any failure other than a malformed payload, so Action Scheduler marks the action failed.
	 */
	public function process_queued( array $payload ): void {
		try {
			// C1 fix: from_array() performs structural validation only and
			// deliberately never re-checks that scheduled_time is in the
			// future — see Notification_Data's class docblock. Action
			// Scheduler fires this callback at or after the scheduled time
			// by definition, so that check has nothing left to guard here;
			// re-running it (as the predecessor did) throws on every single
			// scheduled notification.
			$notification = Notification_Data::from_array( $payload );

			// Batches are stamped here, 200 recipients at a time, rather than
			// all at once when a fan-out of thousands is enqueued; a payload
			// stamped at enqueue keeps its languages.
			$notification = $this->stamp_languages( $notification );

			// Fix round 3: send_scheduled() already wrote one `queued`
			// placeholder row per (recipient, channel) for this notification
			// at enqueue time. Without this lookup, dispatch() would insert
			// a brand-new row per delivery and leave those placeholders
			// orphaned in `queued` forever — the exact defect a live E2E
			// pass caught: a notification that had genuinely been delivered
			// still read as stuck in the queue.
			$existing_rows = $this->existing_queued_rows( $notification );

			$this->dispatcher->dispatch( $notification, $existing_rows );
		} catch ( InvalidArgumentException $e ) {
			// A genuinely malformed payload is logged and swallowed:
			// retrying the same bad args would never fix itself, so there is
			// nothing Action Scheduler re-running this action gains.
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'payload' => $payload ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
		} catch ( Throwable $e ) {
			// Any other failure is logged AND re-thrown, so Action Scheduler
			// marks the action failed and it shows up on the admin's
			// Scheduled Actions screen — the opposite of the predecessor's
			// swallow-and-report-complete behaviour, which discarded failed
			// scheduled notifications with no trace anywhere.
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'payload' => $payload ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.

			throw $e;
		}
	}

	/**
	 * Action Scheduler handler for `Action_Scheduler_Queue::HOOK_RETRY`.
	 *
	 * @param int                 $log_id            Delivery_Record row id the retry is for.
	 * @param array<string,mixed> $payload           Payload previously produced by `Notification_Data::to_array()`.
	 * @param string              $channel_id        Channel to retry on.
	 * @param string              $recipient_storage Recipient, in `type:value` storage form.
	 * @param int                 $attempt           Attempt number this retry represents.
	 * @return void
	 * @throws Throwable Any failure other than a malformed payload, so Action Scheduler marks the action failed.
	 */
	public function process_retry( int $log_id, array $payload, string $channel_id, string $recipient_storage, int $attempt ): void {
		try {
			$notification = Notification_Data::from_array( $payload ); // Same C1 rule as process_queued() — no future-time re-check.
			$recipient    = Recipient::from_storage( $recipient_storage );
			$narrowed     = $notification->for_retry( $recipient, $channel_id );

			$this->dispatcher->dispatch_single( $narrowed, $channel_id, $log_id, $attempt );
		} catch ( InvalidArgumentException $e ) {
			// Same throw policy as process_queued(): a malformed payload is
			// pointless to retry.
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'log_id' => $log_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
		} catch ( Throwable $e ) {
			// Any other failure is logged and re-thrown so Action Scheduler
			// marks the action failed.
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'log_id' => $log_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.

			throw $e;
		}
	}

	/**
	 * Cancel a previously scheduled notification and flip its still-`queued`
	 * log rows to `cancelled`.
	 *
	 * @param int $action_id Action Scheduler action id.
	 * @return Response
	 */
	public function cancel( int $action_id ): Response {
		$cancelled = $this->queue->cancel( $action_id );

		if ( ! $cancelled ) {
			return Response::error(
				'notification_cancel_failed',
				esc_html__( 'Could Not Cancel Notification', 'hubu-panel' ),
				esc_html__( 'The scheduled notification could not be cancelled.', 'hubu-panel' ),
				array( 'action_id' => $action_id )
			);
		}

		$rows_cancelled = 0;

		foreach ( $this->log->find_by_action_id( $action_id ) as $record ) {
			if ( Delivery_Record::STATUS_QUEUED !== $record->status() ) {
				continue;
			}

			try {
				$this->log->mark( (int) $record->id(), Delivery_Record::STATUS_CANCELLED );

				++$rows_cancelled;
			} catch ( Storage_Exception $e ) {
				// A logging failure must never turn a successful cancel into
				// a failure response — it is logged and the loop continues.
				$this->do_action( 'notification/log_error', $e->getMessage(), array( 'action_id' => $action_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
			}
		}

		// Fired only once the rows are actually reconciled, so a listener
		// reading the log from this callback sees the cancelled state rather
		// than racing it.
		$this->do_action( 'notification/cancelled', $action_id, $rows_cancelled ); // Real tag: hubu/notification/cancelled.

		return Response::success(
			'notification_cancelled',
			esc_html__( 'Notification Cancelled', 'hubu-panel' ),
			esc_html__( 'The scheduled notification has been cancelled.', 'hubu-panel' ),
			array(
				'action_id'      => $action_id,
				'rows_cancelled' => $rows_cancelled,
			)
		);
	}

	/**
	 * Module health snapshot for the admin/overview screens.
	 *
	 * @return array{queue_available: bool, channels: array<string,bool>, deliveries: array<string,int>}
	 */
	public function status(): array {
		$channels = array();

		foreach ( $this->channels->all() as $id => $channel ) {
			$channels[ $id ] = $channel->is_configured();
		}

		return array(
			'queue_available' => $this->queue->is_available(),
			'channels'        => $channels,
			'deliveries'      => $this->log->count_by_status(),
		);
	}

	/**
	 * Fill in each recipient's language, when this site has a language layer.
	 *
	 * @param Notification_Data $notification Notification.
	 * @return Notification_Data
	 */
	private function stamp_languages( Notification_Data $notification ): Notification_Data {
		if ( null === $this->languages ) {
			return $notification;
		}

		try {
			return $this->languages->stamp( $notification );
		} catch ( Throwable $e ) {
			// A language lookup must never stop a notification: it goes out
			// in the sending request's language instead.
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'stage' => 'recipient_language' ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.

			return $notification;
		}
	}

	/**
	 * Every requested channel id the registry does not recognise.
	 *
	 * @param Notification_Data $notification Notification whose channels are being checked.
	 * @return string[]
	 */
	private function unknown_channels( Notification_Data $notification ): array {
		$unknown = array();

		foreach ( $notification->channels() as $channel_id ) {
			if ( ! $this->channels->has( $channel_id ) ) {
				$unknown[] = $channel_id;
			}
		}

		return $unknown;
	}

	/**
	 * The is_scheduled() branch of send(): enqueue and write one `queued`
	 * log row per (recipient, channel) so a later cancel() can find them.
	 *
	 * @param Notification_Data $notification Notification to schedule.
	 * @return Response
	 */
	private function send_scheduled( Notification_Data $notification ): Response {
		try {
			$action_id = $this->queue->enqueue( $notification );
		} catch ( Queue_Exception $e ) {
			return Response::error(
				'queue_unavailable',
				esc_html__( 'Could Not Schedule Notification', 'hubu-panel' ),
				esc_html__( 'The notification queue is unavailable.', 'hubu-panel' ),
				array( 'uid' => $notification->uid() )
			);
		}

		$this->record_queued_rows( $notification, $action_id );

		$this->do_action( 'notification/queued', $action_id, $notification ); // Real tag: hubu/notification/queued.

		/** @var DateTimeInterface $scheduled_time is_scheduled() true guarantees this is non-null. */
		$scheduled_time = $notification->scheduled_time();

		return Response::success(
			'notification_scheduled',
			esc_html__( 'Notification Scheduled', 'hubu-panel' ),
			esc_html__( 'The notification has been scheduled.', 'hubu-panel' ),
			array(
				'action_id' => $action_id,
				'run_at'    => $scheduled_time->format( DateTimeInterface::ATOM ),
				'uid'       => $notification->uid(),
			)
		);
	}

	/**
	 * The is_immediate() branch of send(): dispatch now and map the report
	 * onto the success/success/error trio the table above documents.
	 *
	 * @param Notification_Data $notification Notification to dispatch.
	 * @return Response
	 */
	private function send_immediate( Notification_Data $notification ): Response {
		$report = $this->dispatcher->dispatch( $notification );

		$data = array(
			'report' => $report->to_array(),
			'uid'    => $notification->uid(),
		);

		if ( $report->all_sent() ) {
			return Response::success(
				'notification_sent',
				esc_html__( 'Notification Sent', 'hubu-panel' ),
				esc_html__( 'The notification was sent to every recipient.', 'hubu-panel' ),
				$data
			);
		}

		if ( $report->any_sent() ) {
			// Deliberately a SUCCESS, not an error: an OTP that reached
			// email but not SMS is not a failed use-case. A caller that
			// needs an all-channel guarantee reads data['report'] itself.
			return Response::success(
				'notification_partial',
				esc_html__( 'Notification Partially Sent', 'hubu-panel' ),
				esc_html__( 'The notification reached some, but not all, recipients.', 'hubu-panel' ),
				$data
			);
		}

		return Response::error(
			'notification_failed',
			esc_html__( 'Notification Failed', 'hubu-panel' ),
			esc_html__( 'The notification could not be delivered to any recipient.', 'hubu-panel' ),
			$data
		);
	}

	/**
	 * Write one `queued` log row per (recipient, channel), carrying the
	 * action id so `cancel()` can find them again.
	 *
	 * `$action_id` is nullable for the batched path only, which has to write
	 * these rows BEFORE it has an action id to write (see `send_batched()`
	 * for the race that forces that order) and attaches it afterwards
	 * through `attach_action_id()`. The scheduled path still passes the real
	 * id up front, because its action is future-dated and cannot run in the
	 * gap.
	 *
	 * @param Notification_Data $notification Notification that was just enqueued.
	 * @param int|null          $action_id    Action Scheduler action id, or null to attach later.
	 * @return int[] The ids of the rows actually written, in write order. A row whose write failed is absent — the failure is reported on `hubu/notification/log_error` and never aborts the caller.
	 */
	private function record_queued_rows( Notification_Data $notification, ?int $action_id ): array {
		$row_ids = array();

		foreach ( $notification->channels() as $channel_id ) {
			foreach ( $notification->recipients() as $recipient ) {
				$record = Delivery_Record::create(
					$notification->uid(),
					$notification->event(),
					$channel_id,
					$recipient,
					$notification->user_id(),
					$notification->template_id(),
					Delivery_Record::STATUS_QUEUED,
					0,
					$notification->max_retries() + 1,
					null,
					null,
					null,
					$action_id
				);
				try {
					$row_ids[] = $this->log->record( $record );
				} catch ( Storage_Exception $e ) {
					// A logging failure must never abort scheduling — the
					// notification is already safely enqueued.
					$this->do_action(
						'notification/log_error',
						$e->getMessage(),
						array(
							'uid'     => $notification->uid(),
							'channel' => $channel_id,
						)
					); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
				}
			}
		}

		return $row_ids;
	}

	/**
	 * Attach one batch's action id to the rows written for it.
	 *
	 * @param int[] $row_ids   Rows to attach to.
	 * @param int   $action_id Action Scheduler action id.
	 * @return void
	 */
	private function attach_action_id( array $row_ids, int $action_id ): void {
		foreach ( $row_ids as $row_id ) {
			try {
				$this->log->attach_action_id( $row_id, $action_id );
			} catch ( Storage_Exception $e ) {
				// The batch IS queued and will deliver; only the row's link
				// back to its action is missing, which costs a later
				// cancel() the ability to find it. Never a reason to report
				// the send as failed.
				$this->do_action(
					'notification/log_error',
					$e->getMessage(),
					array(
						'log_id'    => $row_id,
						'action_id' => $action_id,
					)
				); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
			}
		}
	}

	/**
	 * Flip the placeholder rows of a batch the queue refused from `queued`
	 * to `failed`, so the recipients that were never reached are named in
	 * the delivery log rather than left as a bare `failed_batches` count.
	 *
	 * `queue_unavailable` is used as the row's error code deliberately: it is
	 * the same code the Response carries for the same condition, so a search
	 * of the log and a read of the Response agree.
	 *
	 * @param int[]  $row_ids Rows written for the refused batch.
	 * @param string $reason  Developer-facing reason from the queue.
	 * @return void
	 */
	private function fail_queued_rows( array $row_ids, string $reason ): void {
		foreach ( $row_ids as $row_id ) {
			try {
				$this->log->mark(
					$row_id,
					Delivery_Record::STATUS_FAILED,
					array(
						'error_code'    => 'queue_unavailable',
						'error_message' => $reason,
					)
				);
			} catch ( Storage_Exception $e ) {
				$this->do_action( 'notification/log_error', $e->getMessage(), array( 'log_id' => $row_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
			}
		}
	}

	/**
	 * The `queued` rows `record_queued_rows()` wrote FOR THIS PAYLOAD, keyed
	 * for `Channel_Dispatcher::dispatch()`'s reconciliation parameter. Only
	 * rows still in `queued` status are included: a notification never reaches
	 * `process_queued()` more than once in the normal Action Scheduler flow,
	 * but scoping to `queued` keeps this idempotent rather than re-reconciling
	 * an already-terminal row if it somehow did.
	 *
	 * Key format ("{channel_id}|{recipient storage}") must agree with
	 * `Channel_Dispatcher::existing_row_key()` — both sides build it from
	 * the same channel id and `Recipient::to_storage()` pair, which
	 * round-trips losslessly through `Notification_Data::to_array()`/
	 * `from_array()`, so the keys always line up even after the queue
	 * worker's own rehydration.
	 *
	 * THE SCOPE FILTER IS LOAD-BEARING FOR BATCHED SENDS, and is why this
	 * takes the whole notification rather than just its uid. Every batch of
	 * one fan-out shares the uid (`Notification_Data::for_batch()` keeps it,
	 * so the log answers for the whole broadcast), so `find_by_uid()` returns
	 * the OTHER batches' still-`queued` rows as well. Handing those to
	 * `dispatch()` would be actively destructive rather than merely wasteful:
	 * after its channel loop, `Channel_Dispatcher::reconcile_unattempted_rows()`
	 * flips every leftover entry to `skipped`/`not_attempted` — so batch 1
	 * would mark batches 2..N as skipped before they ever ran, and each of
	 * those batches would then insert a second row for a delivery that already
	 * had one. Restricting the map to this payload's own (channel, recipient)
	 * pairs keeps the leftover set meaning what the dispatcher believes it
	 * means: pairs THIS dispatch chose not to attempt.
	 *
	 * For a non-batched notification the filter is a no-op — the payload's
	 * recipients are the whole set — so `process_queued()`'s behaviour is
	 * unchanged by it.
	 *
	 * @param Notification_Data $notification The payload about to be dispatched.
	 * @return array<string,int>
	 */
	private function existing_queued_rows( Notification_Data $notification ): array {
		$wanted = array();

		foreach ( $notification->channels() as $channel_id ) {
			foreach ( $notification->recipients() as $recipient ) {
				$wanted[ $channel_id . '|' . $recipient->to_storage() ] = true;
			}
		}

		$rows = array();

		foreach ( $this->log->find_by_uid( $notification->uid() ) as $record ) {
			if ( Delivery_Record::STATUS_QUEUED !== $record->status() ) {
				continue;
			}

			$key = $record->channel() . '|' . $record->recipient()->to_storage();

			if ( ! isset( $wanted[ $key ] ) ) {
				// Another batch of the same fan-out. Not this dispatch's row.
				continue;
			}

			$rows[ $key ] = (int) $record->id();
		}

		return $rows;
	}

	/**
	 * How many recipients one batch carries.
	 *
	 * Precedence, lowest to highest: the module's `DEFAULT_BATCH_SIZE`, then
	 * the caller's `->batched( $size )` argument if it gave one, then the
	 * `hubu/notification/batch_size` filter. The filter deliberately runs
	 * LAST — batch size is a property of what the host can chew through in one
	 * cron run, which the site operator knows and the calling module does not,
	 * so a site must be able to override a caller that asked for too much. The
	 * notification being sized is passed along so a filter can decide per
	 * event or per channel.
	 *
	 * Clamped to at least 1: a zero or negative size would make
	 * `array_chunk()` fatal, and there is no reading of "batch size 0" that
	 * should silently mean "send nothing".
	 *
	 * @param Notification_Data $notification Notification being fanned out.
	 * @param int|null          $override     Caller's preferred size, or null.
	 * @return int
	 */
	private function batch_size( Notification_Data $notification, ?int $override ): int {
		$size = null === $override ? self::DEFAULT_BATCH_SIZE : $override;

		/**
		 * Filter how many recipients one queued delivery batch carries.
		 *
		 * Real tag: `hubu/notification/batch_size`.
		 *
		 * @since 1.0.0
		 *
		 * @param int               $size         Resolved size (module default, or the caller's override).
		 * @param Notification_Data $notification Notification being fanned out.
		 */
		$size = (int) $this->do_filter( 'notification/batch_size', $size, $notification );

		return max( 1, $size );
	}

	/**
	 * The "there is no queue" Response.
	 *
	 * DELIBERATELY NOT AN INLINE SEND. The Pro announcement module used to
	 * fall back to delivering every batch inline when
	 * `as_schedule_single_action()` was missing; that fallback is not carried
	 * over, for three reasons:
	 *
	 * 1. It does the exact thing batching exists to prevent. A ten-thousand
	 *    recipient fan-out run inside the request that triggered it hits the
	 *    PHP time limit partway through, and the recipients past that point
	 *    have no log rows at all — so nobody can even say who was missed.
	 *    A refusal that names the counts is diagnosable; a truncated blast is
	 *    not.
	 * 2. It is inconsistent with the scheduled path, which already answers
	 *    `queue_unavailable` in exactly this situation rather than sending
	 *    early.
	 * 3. Action Scheduler is a hard composer dependency of this plugin
	 *    (`woocommerce/action-scheduler`), so "unavailable" means a broken or
	 *    half-booted install, not a supported configuration to degrade into.
	 *
	 * Nothing is dropped silently, and nothing is UNIDENTIFIABLE either. No
	 * delivery-log row is written here — deliberately, because writing N rows
	 * synchronously on a broken install is the same pathology as sending N
	 * messages synchronously — but no identity is lost by that, and this is
	 * the difference from a mid-flight refusal: nothing was attempted, so
	 * "who was missed" is the ENTIRE recipient set, which the caller passed
	 * in and still holds. A per-chunk refusal is the opposite case — only
	 * this module knows which slice was refused — which is why that path
	 * does write `failed` rows.
	 *
	 * So the Response carries what the caller cannot reconstruct on its own:
	 * the uid to correlate with, how many recipients and batches went
	 * unqueued, and the channel list, so an operator reading a log line knows
	 * "nobody on email or sms" rather than just "0 of N".
	 *
	 * @param Notification_Data $notification Notification that could not be queued.
	 * @param int               $size         Resolved batch size.
	 * @param int               $batches      Total batches the fan-out needed.
	 * @param int               $failed       Batches that could not be queued.
	 * @return Response
	 */
	private function refuse_unavailable( Notification_Data $notification, int $size, int $batches, int $failed ): Response {
		return Response::error(
			'queue_unavailable',
			esc_html__( 'Could Not Queue Notification', 'hubu-panel' ),
			esc_html__( 'The notification queue is unavailable, so the batched delivery was not started.', 'hubu-panel' ),
			array(
				'uid'            => $notification->uid(),
				'action_ids'     => array(),
				'batch_size'     => $size,
				'batches'        => $batches,
				'failed_batches' => $failed,
				'channels'       => $notification->channels(),
				'recipients'     => $notification->recipient_count(),
				'queued'         => 0,
			)
		);
	}
}

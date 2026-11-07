<?php
/**
 * Channel dispatcher — fans one notification out across its target channels.
 *
 * The orchestration core of the whole module: honours the delivery policy
 * (DELIVERY_ALL vs DELIVERY_FIRST_SUCCESS), turns every channel outcome into
 * exactly one delivery-log row, and schedules retries for whatever failed and
 * qualifies. Constructor-injected and registered once in the container — the
 * predecessor built a fresh instance on every send, which meant a fresh
 * Channel_Registry discovery pass (and its filter round-trip) on every single
 * notification.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Application;

use Hubu\Core\Exceptions\Channel_Exception;
use Hubu\Core\Exceptions\Queue_Exception;
use Hubu\Core\Exceptions\Storage_Exception;
use Hubu\Notification\Domain\Channel_Interface;
use Hubu\Notification\Domain\Channel_Registry_Interface;
use Hubu\Notification\Domain\Delivery_Log_Repository_Interface;
use Hubu\Notification\Domain\Queue_Interface;
use Hubu\Notification\Domain\Recipient_Language_Interface;
use Hubu\Notification\Domain\Dto\Delivery_Receipt;
use Hubu\Notification\Domain\Dto\Delivery_Record;
use Hubu\Notification\Domain\Dto\Dispatch_Report;
use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Value_Objects\Delivery;
use Hubu\Notification\Domain\Value_Objects\Recipient;
use Hubu\Traits\Hooker;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Channel_Dispatcher class.
 */
final class Channel_Dispatcher {

	use Hooker;

	/**
	 * Default retry backoff, in seconds: index 0 is the delay before attempt
	 * 2, index 1 the delay before attempt 3. Filterable via
	 * `notification/retry_schedule` (real tag: `hubu/notification/retry_schedule`).
	 */
	private const RETRY_DELAYS = array( 120, 600 );

	/**
	 * Constructor.
	 *
	 * @param Channel_Registry_Interface        $channels Registered channels.
	 * @param Delivery_Log_Repository_Interface $log      Delivery log.
	 * @param Queue_Interface                   $queue    Retry/schedule queue.
	 */
	public function __construct(
		private Channel_Registry_Interface $channels,
		private Delivery_Log_Repository_Interface $log,
		private Queue_Interface $queue,
		private ?Recipient_Language_Interface $languages = null
	) {
	}

	/**
	 * Dispatch a notification across every channel its delivery policy calls
	 * for, logging one row per delivery and scheduling retries where they
	 * qualify.
	 *
	 * `$existing_rows` is the fix-round-3 reconciliation hook: when this
	 * dispatch is for a notification that was previously scheduled,
	 * `Notification_Service::process_queued()` passes in the `queued`
	 * placeholder rows `send()` already wrote for it (keyed
	 * `"{channel_id}|{recipient->to_storage()}"` => row id), so each
	 * delivery here updates its own pre-existing row instead of inserting a
	 * duplicate — the live E2E defect was a `queued` row orphaned forever
	 * while a second row recorded the real, successful send. Omitted (or
	 * empty) for an immediate dispatch with nothing to reconcile, in which
	 * case every delivery inserts a fresh row exactly as before.
	 *
	 * @param Notification_Data $notification  Notification to dispatch.
	 * @param array<string,int> $existing_rows Pre-existing `queued` row ids to reconcile, keyed by "{channel_id}|{recipient storage}".
	 * @return Dispatch_Report
	 */
	public function dispatch( Notification_Data $notification, array $existing_rows = array() ): Dispatch_Report {
		$receipts = array();

		foreach ( $notification->channels() as $channel_id ) {
			$receipt                 = $this->attempt_channel( $notification, $channel_id );
			$receipts[ $channel_id ] = $receipt;

			$this->record_and_maybe_retry( $notification, $channel_id, $receipt, 1, null, $existing_rows );

			// A skipped channel (unknown id, not configured) never reports
			// has_any_success(), so it falls through to the next channel on
			// its own — no separate "was this a real attempt" branch is
			// needed to keep first_success from stopping on a skip. This is
			// the "one message, one charge" guarantee: an unconfigured SMS
			// channel must fall through to email rather than silently
			// ending delivery.
			if ( $notification->stops_at_first_success() && $receipt->has_any_success() ) {
				break;
			}
		}

		// Any pre-existing queued row a first_success policy stopped short
		// of ever reaching (dispatch() broke out before that channel's
		// turn) is reconciled here too — record_and_maybe_retry() already
		// removed every row it actually updated from $existing_rows above,
		// so whatever remains was never attempted at all. "queued" must
		// never mean "this notification already resolved on another
		// channel" any more than it may mean "already sent" (the original
		// defect this fix round closes).
		$this->reconcile_unattempted_rows( $existing_rows );

		$report = Dispatch_Report::from_receipts( $receipts );

		$this->do_action( 'notification/dispatched', $notification, $report ); // Real tag: hubu/notification/dispatched.

		return $report;
	}

	/**
	 * The retry entry point: send an already-narrowed (single recipient,
	 * single channel — see `Notification_Data::for_retry()`) notification
	 * through exactly one channel, updating the existing log row rather than
	 * inserting a new one.
	 *
	 * @param Notification_Data $notification Narrowed notification (one recipient, one channel).
	 * @param string            $channel_id   Channel to retry on.
	 * @param int               $log_id       Existing Delivery_Record row id to update.
	 * @param int               $attempt      Attempt number this retry represents.
	 * @return Delivery_Receipt
	 */
	public function dispatch_single( Notification_Data $notification, string $channel_id, int $log_id, int $attempt ): Delivery_Receipt {
		$receipt = $this->attempt_channel( $notification, $channel_id );

		$this->record_and_maybe_retry( $notification, $channel_id, $receipt, $attempt, $log_id );

		return $receipt;
	}

	/**
	 * Resolve and call one channel, translating every possible outcome
	 * (missing, not configured, throws, returns garbage) into a
	 * Delivery_Receipt so the caller never has to special-case any of them.
	 *
	 * @param Notification_Data $notification Notification being dispatched.
	 * @param string            $channel_id   Channel id to attempt.
	 * @return Delivery_Receipt
	 */
	private function attempt_channel( Notification_Data $notification, string $channel_id ): Delivery_Receipt {
		$channel = $this->channels->get( $channel_id );

		if ( null === $channel ) {
			$this->do_action(
				'notification/registry_error', // Real tag: hubu/notification/registry_error.
				sprintf( 'Notification channel "%s" is not registered.', $channel_id ),
				array( 'channel' => $channel_id )
			);

			return $this->skipped_receipt( $channel_id, $notification->recipients(), 'channel_not_found' );
		}

		if ( ! $channel->is_configured() ) {
			return $this->skipped_receipt( $channel_id, $notification->recipients(), 'channel_not_configured' );
		}

		$groups = $this->language_groups( $notification );

		// One language (or none resolved): exactly the single send it always was.
		if ( count( $groups ) <= 1 ) {
			$code = (string) array_key_first( $groups );
			// The language's own template variables, if the caller gave any.
			$single = $notification->for_language( $code );

			return '' === $code || null === $this->languages
				? $this->send_through( $channel, $channel_id, $single )
				: $this->languages->run_in( $code, fn (): Delivery_Receipt => $this->send_through( $channel, $channel_id, $single ) );
		}

		// Several languages: each group renders and sends in its own language
		// (W-04), and a failure in one group is confined to that group.
		$deliveries = array();

		foreach ( $groups as $code => $recipients ) {
			$part    = $notification->for_batch( $recipients )->for_language( (string) $code );
			$receipt = '' === $code
				? $this->send_through( $channel, $channel_id, $part )
				: $this->languages->run_in( (string) $code, fn (): Delivery_Receipt => $this->send_through( $channel, $channel_id, $part ) );

			array_push( $deliveries, ...$receipt->deliveries() );
		}

		return Delivery_Receipt::of( $channel_id, $deliveries );
	}

	/**
	 * The notification's recipients grouped by language code, in recipient
	 * order. Recipients with no language share the `''` group.
	 *
	 * @param Notification_Data $notification Notification.
	 * @return array<string, Recipient[]>
	 */
	private function language_groups( Notification_Data $notification ): array {
		$groups = array();

		foreach ( $notification->recipients() as $recipient ) {
			$code = null === $this->languages ? '' : (string) $notification->language_for( $recipient );

			$groups[ $code ][] = $recipient;
		}

		return $groups;
	}

	/**
	 * Hand a notification to a channel, turning anything it throws or
	 * returns wrongly into a receipt.
	 *
	 * @param Channel_Interface $channel      Channel.
	 * @param string            $channel_id   Channel id.
	 * @param Notification_Data $notification Notification (or one language group of it).
	 * @return Delivery_Receipt
	 */
	private function send_through( Channel_Interface $channel, string $channel_id, Notification_Data $notification ): Delivery_Receipt {
		try {
			$receipt = $channel->send( $notification );
		} catch ( Channel_Exception $e ) {
			return Delivery_Receipt::channel_failed(
				$channel_id,
				$notification->recipients(),
				$e->get_error_code(),
				$e->getMessage(),
				$e->is_retryable()
			);
		} catch ( Throwable $e ) {
			// \Throwable, not \Exception: a TypeError (or any other Error)
			// raised inside a third-party channel's send() must not take
			// the whole request down with it.
			return Delivery_Receipt::channel_failed(
				$channel_id,
				$notification->recipients(),
				'channel_exception',
				$e->getMessage(),
				false
			);
		}

		// Defensive: Channel_Interface::send() is return-typed to
		// Delivery_Receipt, so a conforming implementation can never
		// actually reach this branch — PHP raises its own TypeError before
		// control ever returns here. Kept anyway per the module's contract:
		// a malformed receipt must never propagate as a fatal.
		if ( ! $receipt instanceof Delivery_Receipt ) {
			return Delivery_Receipt::channel_failed(
				$channel_id,
				$notification->recipients(),
				'invalid_receipt',
				sprintf( 'Channel "%s" did not return a Delivery_Receipt.', $channel_id ),
				false
			);
		}

		return $receipt;
	}

	/**
	 * Build a receipt for a channel that was never actually attempted — one
	 * `Delivery::skipped()` entry per recipient, sharing one reason.
	 *
	 * @param string      $channel_id Channel id.
	 * @param Recipient[] $recipients Recipients the channel would have targeted.
	 * @param string      $reason     Machine-readable skip reason.
	 * @return Delivery_Receipt
	 */
	private function skipped_receipt( string $channel_id, array $recipients, string $reason ): Delivery_Receipt {
		$deliveries = array();

		foreach ( $recipients as $recipient ) {
			$deliveries[] = Delivery::skipped( $recipient, $reason );
		}

		return Delivery_Receipt::of( $channel_id, $deliveries );
	}

	/**
	 * Persist one log row per delivery in a receipt, and schedule a retry for
	 * whichever ones qualify. Three cases:
	 * - dispatch_single() (a retry): `$log_id` is given — always update()
	 *   that one existing row, `$existing_rows` is irrelevant.
	 * - dispatch() reconciling a previously-scheduled notification:
	 *   `$log_id` is null but `$existing_rows` has an entry for this
	 *   (channel, recipient) — update() that pre-existing row (and remove it
	 *   from `$existing_rows`, by reference, so the caller can tell what was
	 *   never reached) instead of inserting a duplicate.
	 * - a fresh immediate dispatch, or a channel/recipient with nothing
	 *   pre-existing: insert() a brand-new row, exactly as before this fix
	 *   round.
	 *
	 * @param Notification_Data $notification  Notification being dispatched.
	 * @param string            $channel_id    Channel this receipt is from.
	 * @param Delivery_Receipt  $receipt       Outcome to record.
	 * @param int               $attempt       Attempt number this outcome represents.
	 * @param int|null          $log_id        Existing row id to update (the dispatch_single() retry path), or null.
	 * @param array<string,int> $existing_rows Pre-existing queued row ids to reconcile (the dispatch() scheduled-notification path), keyed by "{channel_id}|{recipient storage}"; consumed entries are unset.
	 * @return void
	 */
	private function record_and_maybe_retry( Notification_Data $notification, string $channel_id, Delivery_Receipt $receipt, int $attempt, ?int $log_id = null, array &$existing_rows = array() ): void {
		$max_attempts = $notification->max_retries() + 1;

		foreach ( $receipt->deliveries() as $delivery ) {
			if ( null !== $log_id ) {
				$row_id = $this->update_row( $log_id, $delivery, $attempt );
			} else {
				$key         = $this->existing_row_key( $channel_id, $delivery->recipient() );
				$existing_id = $existing_rows[ $key ] ?? null;

				if ( null !== $existing_id ) {
					unset( $existing_rows[ $key ] );

					$row_id = $this->update_row( $existing_id, $delivery, $attempt );
				} else {
					$row_id = $this->insert_row( $notification, $channel_id, $delivery, $attempt, $max_attempts );
				}
			}

			if ( null === $row_id ) {
				// A logging failure must never abort delivery — it was
				// already reported through notification/log_error inside
				// insert_row()/update_row(). Without a row id there is
				// nothing to key a retry schedule on, so this delivery's
				// retry (if any) is skipped, not the whole dispatch.
				continue;
			}

			if ( $delivery->is_failed() && $delivery->is_retryable() && $notification->max_retries() > 0 && $attempt < $max_attempts ) {
				$this->maybe_schedule_retry( $notification, $channel_id, $delivery->recipient(), $row_id, $attempt + 1 );
			}
		}
	}

	/**
	 * The `$existing_rows` lookup key for one (channel, recipient) pair.
	 * Must agree with `Notification_Service`'s own key construction when it
	 * builds the map this consumes — see that class's
	 * `existing_queued_rows()`.
	 *
	 * @param string    $channel_id Channel id.
	 * @param Recipient $recipient  Recipient.
	 * @return string
	 */
	private function existing_row_key( string $channel_id, Recipient $recipient ): string {
		return $channel_id . '|' . $recipient->to_storage();
	}

	/**
	 * Flip every pre-existing queued row this dispatch never reached (left
	 * over in `$existing_rows` after the main channel loop) away from
	 * `queued`. Only reachable when a first_success policy stopped short of
	 * a channel that a prior `send()` call had already logged a placeholder
	 * row for — a plain DELIVERY_ALL dispatch always visits every channel,
	 * so this is a no-op for it.
	 *
	 * @param array<string,int> $unattempted_rows Row ids left over after the dispatch loop.
	 * @return void
	 */
	private function reconcile_unattempted_rows( array $unattempted_rows ): void {
		foreach ( $unattempted_rows as $row_id ) {
			try {
				$this->log->mark(
					$row_id,
					Delivery_Record::STATUS_SKIPPED,
					array( 'error_code' => 'not_attempted' )
				);
			} catch ( Storage_Exception $e ) {
				$this->do_action( 'notification/log_error', $e->getMessage(), array( 'log_id' => $row_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
			}
		}
	}

	/**
	 * Insert a fresh log row for one delivery (the dispatch() path).
	 *
	 * @param Notification_Data $notification Notification being dispatched.
	 * @param string            $channel_id   Channel id.
	 * @param Delivery          $delivery     Outcome to record.
	 * @param int               $attempts     Attempts made so far.
	 * @param int               $max_attempts Attempts allowed in total.
	 * @return int|null The new row id, or null when the write failed.
	 */
	private function insert_row( Notification_Data $notification, string $channel_id, Delivery $delivery, int $attempts, int $max_attempts ): ?int {
		$record = Delivery_Record::create(
			$notification->uid(),
			$notification->event(),
			$channel_id,
			$delivery->recipient(),
			$notification->user_id(),
			$notification->template_id(),
			$delivery->status(), // Delivery::STATUS_* and Delivery_Record::STATUS_* share the same string literals for sent/failed/skipped.
			$attempts,
			$max_attempts,
			$delivery->error_code(),
			$delivery->error_message(),
			$delivery->provider_message_id()
		);

		try {
			$row_id = $this->log->record( $record );
		} catch ( Storage_Exception $e ) {
			$this->do_action(
				'notification/log_error',
				$e->getMessage(),
				array(
					'uid'     => $notification->uid(),
					'channel' => $channel_id,
				)
			); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.

			return null;
		}

		$this->do_action( 'notification/delivery_recorded', $record ); // Real tag: hubu/notification/delivery_recorded.

		return $row_id;
	}

	/**
	 * Update an existing log row for one delivery (the dispatch_single()
	 * retry path).
	 *
	 * @param int      $log_id   Row id to update.
	 * @param Delivery $delivery Outcome to record.
	 * @param int      $attempts Attempts made so far, including this one.
	 * @return int|null The row id on success, or null when the write failed.
	 */
	private function update_row( int $log_id, Delivery $delivery, int $attempts ): ?int {
		try {
			$this->log->mark(
				$log_id,
				$delivery->status(),
				array(
					'attempts'            => $attempts,
					'error_code'          => $delivery->error_code(),
					'error_message'       => $delivery->error_message(),
					'provider_message_id' => $delivery->provider_message_id(),
				)
			);
		} catch ( Storage_Exception $e ) {
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'log_id' => $log_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.

			return null;
		}

		return $log_id;
	}

	/**
	 * Schedule a retry for one failed, retryable delivery, then mark its log
	 * row `retrying`. A Queue_Exception (queue unavailable, or refused to
	 * schedule) leaves the row in whatever status it already has and is
	 * logged, never fatal — retry scheduling is simply skipped.
	 *
	 * @param Notification_Data $notification Notification the retry belongs to.
	 * @param string            $channel_id   Channel to retry on.
	 * @param Recipient         $recipient    Recipient to retry.
	 * @param int               $log_id       Row id the retry is for.
	 * @param int               $next_attempt Attempt number the scheduled retry will represent.
	 * @return void
	 */
	private function maybe_schedule_retry( Notification_Data $notification, string $channel_id, Recipient $recipient, int $log_id, int $next_attempt ): void {
		$delay = $this->delay_for_attempt( $next_attempt, $notification );

		if ( null === $delay ) {
			// Past the end of the backoff schedule — no further retry.
			return;
		}

		$timestamp = time() + $delay;

		try {
			$action_id = $this->queue->schedule_retry( $log_id, $notification, $channel_id, $recipient, $next_attempt, $timestamp );
		} catch ( Queue_Exception $e ) {
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'log_id' => $log_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.

			return;
		}

		try {
			$this->log->mark( $log_id, Delivery_Record::STATUS_RETRYING, array( 'action_id' => $action_id ) );
		} catch ( Storage_Exception $e ) {
			$this->do_action( 'notification/log_error', $e->getMessage(), array( 'log_id' => $log_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
		}

		$this->do_action( 'notification/retry_scheduled', $log_id, $next_attempt, $timestamp ); // Real tag: hubu/notification/retry_scheduled.
	}

	/**
	 * The backoff delay for a given attempt number, or null when the
	 * schedule has nothing left for it.
	 *
	 * Attempt N uses index N-2 (attempt 2 => index 0, attempt 3 => index 1, …).
	 *
	 * @param int               $attempt      Attempt number the delay is for.
	 * @param Notification_Data $notification Notification the schedule is filtered for.
	 * @return int|null
	 */
	private function delay_for_attempt( int $attempt, Notification_Data $notification ): ?int {
		$delays = $this->retry_delays( $notification );
		$index  = $attempt - 2;

		return $delays[ $index ] ?? null;
	}

	/**
	 * The retry backoff schedule, filtered and guarded.
	 *
	 * @param Notification_Data $notification Notification the schedule is being resolved for.
	 * @return int[]
	 */
	private function retry_delays( Notification_Data $notification ): array {
		// Real tag: hubu/notification/retry_schedule.
		$delays = $this->do_filter( 'notification/retry_schedule', self::RETRY_DELAYS, $notification );

		return $this->is_valid_delay_schedule( $delays ) ? $delays : self::RETRY_DELAYS;
	}

	/**
	 * Whether a filtered retry schedule is a non-empty list of positive ints.
	 *
	 * @param mixed $delays Candidate schedule.
	 * @return bool
	 */
	private function is_valid_delay_schedule( $delays ): bool {
		if ( ! is_array( $delays ) || array() === $delays ) {
			return false;
		}

		foreach ( $delays as $delay ) {
			if ( ! is_int( $delay ) || $delay <= 0 ) {
				return false;
			}
		}

		return true;
	}
}

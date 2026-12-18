<?php
/**
 * Action Scheduler-backed notification queue.
 *
 * Infrastructure layer: the only place this module talks to Action
 * Scheduler. Written to fix three defects in its predecessor — see the
 * inline comments on enqueue(), cancel(), and Delivery_Log_Repository's
 * count_by_status() (H2) for each.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Core\Exceptions\Queue_Exception;
use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Queue_Interface;
use Hubu\Notification\Domain\Value_Objects\Recipient;
use Hubu\Traits\Hooker;
use InvalidArgumentException;
use Throwable;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate internal values (a column
 * name, a class name, a version string) for whoever reads the log or the
 * stack trace. They are never echoed to a browser, so there is nothing to
 * escape against — and esc_html() is not available to reach for here: this
 * layer is deliberately WordPress-free, which is what lets tests/bootstrap.php
 * exercise it with no WordPress runtime loaded at all.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Action_Scheduler_Queue class.
 *
 * A queue client, not a hook host: this class never SUBSCRIBES to
 * HOOK_PROCESS/HOOK_RETRY/HOOK_PURGE — the composition root wires those
 * handlers. It does emit `hubu/notification/log_error` on the one failure it
 * cannot report through a return value or an exception (see `cancel()`), which
 * is why the Hooker trait is here.
 */
final class Action_Scheduler_Queue implements Queue_Interface {

	use Hooker;

	public const GROUP        = 'hubu-notification';
	public const HOOK_PROCESS = 'hubu/notification/process_queued';
	public const HOOK_BATCH   = 'hubu/notification/process_batch';
	public const HOOK_RETRY   = 'hubu/notification/retry_delivery';
	public const HOOK_PURGE   = 'hubu/notification/purge_log';

	/**
	 * Resolves whether the real `\ActionScheduler` class is loaded — the one
	 * piece of `is_available()`/`cancel()` that cannot be exercised through
	 * an ordinary function stub, since Action Scheduler ships as global
	 * functions/classes rather than anything injectable. Defaults to the
	 * real `class_exists( '\ActionScheduler' )` check; a test constructs the
	 * queue with a closure instead of relying on global mutable state, so
	 * each test's answer lives in its own constructor call and cannot leak
	 * into another test.
	 *
	 * @var callable(): bool
	 */
	private $action_scheduler_class_loaded;

	/**
	 * Where a retry's payload waits instead of the action's arguments.
	 *
	 * @var Retry_Payload_Vault
	 */
	private Retry_Payload_Vault $vault;

	/**
	 * Constructor.
	 *
	 * @param callable(): bool|null    $action_scheduler_class_loaded Returns whether `\ActionScheduler` is loaded; defaults to the real `class_exists()` check.
	 * @param Retry_Payload_Vault|null $vault                         Where retry payloads wait; a new one by default.
	 */
	public function __construct( ?callable $action_scheduler_class_loaded = null, ?Retry_Payload_Vault $vault = null ) {
		$this->action_scheduler_class_loaded = $action_scheduler_class_loaded
			?? static fn(): bool => class_exists( '\ActionScheduler' );
		$this->vault                         = $vault ?? new Retry_Payload_Vault();
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return function_exists( 'as_schedule_single_action' )
			&& function_exists( 'as_next_scheduled_action' )
			&& ( $this->action_scheduler_class_loaded )();
	}

	/**
	 * {@inheritDoc}
	 */
	public function enqueue( Notification_Data $notification ): int {
		if ( ! $this->is_available() ) {
			throw Queue_Exception::unavailable();
		}

		$scheduled_time = $notification->scheduled_time();

		if ( null === $scheduled_time ) {
			// Payload-shape defect (3): a notification with no scheduled_time
			// dispatches immediately and has nothing to schedule against — an
			// immediate notification must never reach the queue at all.
			throw new InvalidArgumentException(
				'A notification with no scheduled_time cannot be enqueued; dispatch it immediately instead.'
			);
		}

		$action_id = as_schedule_single_action(
			$scheduled_time->getTimestamp(),
			self::HOOK_PROCESS,
			array( $notification->to_array() ),
			self::GROUP
		);

		// Defect 1 (C5 regression lock): as_schedule_single_action() returns
		// the integer 0 on failure, never false. The predecessor checked
		// `false === $action_id`, so a failed schedule reported success and
		// the notification simply vanished — nothing downstream ever learned
		// it had failed to queue. 0 is not a valid action id, so any
		// non-positive result is a failure.
		if ( $action_id <= 0 ) {
			throw Queue_Exception::not_scheduled( self::HOOK_PROCESS );
		}

		return $action_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function enqueue_batch( Notification_Data $notification, int $timestamp ): int {
		if ( ! $this->is_available() ) {
			throw Queue_Exception::unavailable();
		}

		// No scheduled_time guard here, unlike enqueue(): a batch payload is
		// an IMMEDIATE notification (see Notification_Data::for_batch()) whose
		// dispatch has been moved out of the caller's request, so its run time
		// arrives as $timestamp rather than inside the payload. Rejecting a
		// null scheduled_time here would reject every batch there is.
		$action_id = as_schedule_single_action(
			$timestamp,
			self::HOOK_BATCH,
			array( $notification->to_array() ),
			self::GROUP
		);

		// Same defect-1 rule as enqueue(): as_schedule_single_action() returns
		// the integer 0 on failure, never false, so any non-positive result is
		// a failure and must not be reported as a queued batch.
		if ( $action_id <= 0 ) {
			throw Queue_Exception::not_scheduled( self::HOOK_BATCH );
		}

		return $action_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function schedule_retry( int $log_id, Notification_Data $notification, string $channel_id, Recipient $recipient, int $attempt, int $timestamp ): int {
		if ( ! $this->is_available() ) {
			throw Queue_Exception::unavailable();
		}

		// The payload (a reset link, a code) is not stored in the action's
		// arguments, only a reference to it (security audit FP-03); the
		// retry handler opens it with the same vault.
		$action_id = as_schedule_single_action(
			$timestamp,
			self::HOOK_RETRY,
			array( $log_id, $this->vault->seal( $notification->to_array(), $timestamp ), $channel_id, $recipient->to_storage(), $attempt ),
			self::GROUP
		);

		// Same defect 1 fix as enqueue() above: 0 is a failure, not `false`.
		if ( $action_id <= 0 ) {
			throw Queue_Exception::not_scheduled( self::HOOK_RETRY );
		}

		return $action_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function cancel( int $action_id ): bool {
		// Defect 2 (C4 regression lock): the predecessor called
		// `as_unschedule_action( $hook, [ $action_id ], $group )` — but
		// Action Scheduler matches a cancellation on the action's *original*
		// arguments, not on an id passed as if it were one of them, so
		// nothing was ever actually cancelled. Worse,
		// `as_unschedule_action()` returns `0`/`null` on a miss, and the
		// predecessor checked `false !== $result`, which is true for both —
		// so a total no-op reported success. Cancelling by id has to go
		// straight to the store instead.
		if ( ! ( $this->action_scheduler_class_loaded )() ) {
			return false;
		}

		try {
			\ActionScheduler::store()->cancel_action( $action_id );

			return true;
		} catch ( Throwable $e ) {
			// InvalidArgumentException when the id is unknown to the store —
			// but a store-level database error arrives through exactly the same
			// catch and used to be indistinguishable from it. `false` stays the
			// honest return either way (nothing was cancelled); the log is what
			// tells the two apart afterwards, and it is fired the same way
			// every other storage failure in this module is reported.
			$this->do_action( // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
				'notification/log_error',
				$e->getMessage(),
				array( 'action_id' => $action_id )
			);

			return false;
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function ensure_recurring_purge(): void {
		if ( ! $this->is_available() ) {
			return;
		}

		// Idempotent: only schedule when nothing is already pending, so this
		// is safe to call on every request.
		if ( as_next_scheduled_action( self::HOOK_PURGE, array(), self::GROUP ) ) {
			return;
		}

		as_schedule_recurring_action( time(), DAY_IN_SECONDS, self::HOOK_PURGE, array(), self::GROUP );
	}
}

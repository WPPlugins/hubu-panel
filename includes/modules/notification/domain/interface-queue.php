<?php
/**
 * Notification queue contract.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain;

use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Value_Objects\Recipient;

defined( 'ABSPATH' ) || exit;

/**
 * Queue_Interface.
 *
 * Fronts Action Scheduler (Infrastructure). A scheduled `Notification_Data`
 * is enqueued via `to_array()`; the worker callback rehydrates it via
 * `Notification_Data::from_array()`, never `create()` — see that class's
 * docblock for why (C1).
 */
interface Queue_Interface {

	/**
	 * Queue a notification for asynchronous dispatch.
	 *
	 * @param Notification_Data $notification Notification to queue.
	 * @return int Action Scheduler action id (> 0).
	 * @throws \Hubu\Core\Exceptions\Queue_Exception When Action Scheduler is unavailable or refuses to schedule.
	 */
	public function enqueue( Notification_Data $notification ): int;

	/**
	 * Queue ONE BATCH of a fan-out for asynchronous dispatch.
	 *
	 * The batched sibling of `enqueue()`, and deliberately a separate method
	 * rather than an argument on it, because the two carry different
	 * invariants: `enqueue()` refuses a notification with no `scheduled_time`
	 * (an immediate notification has nothing to schedule against), whereas a
	 * batch is by definition an immediate notification whose *dispatch* has
	 * been deferred purely to get it out of the caller's request. The batch
	 * payload therefore has a null `scheduled_time` — see
	 * `Notification_Data::for_batch()` — and the run time is passed here
	 * instead.
	 *
	 * The chunking itself is NOT this interface's business: callers hand over
	 * one already-narrowed batch at a time. `Notification_Service::send_batched()`
	 * owns the split.
	 *
	 * @param Notification_Data $notification One batch's narrowed notification (a subset of the original recipients).
	 * @param int               $timestamp    Unix timestamp to run this batch at.
	 * @return int Action Scheduler action id (> 0).
	 * @throws \Hubu\Core\Exceptions\Queue_Exception When Action Scheduler is unavailable or refuses to schedule.
	 */
	public function enqueue_batch( Notification_Data $notification, int $timestamp ): int;

	/**
	 * Queue a single-recipient, single-channel retry attempt.
	 *
	 * @param int               $log_id       Delivery_Record row id the retry is for.
	 * @param Notification_Data $notification The full notification (retry narrows it internally via `for_retry()`).
	 * @param string            $channel_id   Channel to retry on.
	 * @param Recipient         $recipient    Recipient to retry.
	 * @param int               $attempt      Attempt number this retry represents.
	 * @param int               $timestamp    Unix timestamp to run the retry at.
	 * @return int Action Scheduler action id (> 0).
	 * @throws \Hubu\Core\Exceptions\Queue_Exception When Action Scheduler is unavailable or refuses to schedule.
	 */
	public function schedule_retry( int $log_id, Notification_Data $notification, string $channel_id, Recipient $recipient, int $attempt, int $timestamp ): int;

	/**
	 * Cancel a previously scheduled action.
	 *
	 * @param int $action_id Action Scheduler action id.
	 * @return bool True when an action was cancelled.
	 */
	public function cancel( int $action_id ): bool;

	/**
	 * Whether Action Scheduler is loaded and this queue can actually accept
	 * work.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Keep the recurring delivery-log purge job scheduled.
	 *
	 * Part of the published contract, not an implementation detail: the
	 * composition root resolves this service BY THIS INTERFACE ID and calls
	 * `ensure_recurring_purge()` on the result at `init` 20 — and the concrete
	 * implementation already documented the method with `{@inheritDoc}`, which
	 * had nothing to inherit from. Leaving it off the interface meant the purge
	 * job only survived because the container happened to return the concrete
	 * class; swap the binding and it fatals.
	 *
	 * Must be idempotent (it runs on every request) and must no-op rather than
	 * throw when the underlying scheduler is unavailable.
	 *
	 * @return void
	 */
	public function ensure_recurring_purge(): void;
}

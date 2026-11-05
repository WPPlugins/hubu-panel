<?php
/**
 * Delivery log repository contract.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain;

use Hubu\Notification\Domain\Dto\Delivery_Record;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery_Log_Repository_Interface.
 *
 * Persists `Delivery_Record` rows: one per recipient-per-channel attempt, for
 * auditing, retry bookkeeping, and the admin delivery log. Implementations
 * return DTOs or null and throw a typed exception on infrastructure failure —
 * never a `Hubu\Response`, never a bare array (R3.25).
 */
interface Delivery_Log_Repository_Interface {

	/**
	 * Persist a new delivery record.
	 *
	 * @param Delivery_Record $record Record to store; its `id()` is ignored.
	 * @return int The assigned row id.
	 * @throws \Hubu\Core\Exceptions\Storage_Exception On persistence failure.
	 */
	public function record( Delivery_Record $record ): int;

	/**
	 * Update an existing row's status and any accompanying fields.
	 *
	 * @param int                  $id     Row id.
	 * @param string               $status New status, one of Delivery_Record::STATUS_*.
	 * @param array<string, mixed> $fields Extra column => value pairs to update alongside the status.
	 * @return void
	 * @throws \Hubu\Core\Exceptions\Storage_Exception On persistence failure.
	 */
	public function mark( int $id, string $status, array $fields = array() ): void;

	/**
	 * Attach an Action Scheduler action id to an existing row WITHOUT
	 * touching its status.
	 *
	 * Exists because `mark()` cannot do this safely. `mark()` always writes a
	 * status, so a caller that only wants to record "this row belongs to
	 * action N" would have to supply one — and the only status it could
	 * supply is the one it last read, which is a check-then-act race. That
	 * race is real rather than theoretical for a batched send: the batch's
	 * own Action Scheduler job can run, and reconcile these rows to a
	 * terminal status, between the caller reading the status and writing it
	 * back. Writing `queued` over a completed delivery is exactly the
	 * corruption the reconciliation work exists to prevent.
	 *
	 * Status-free by construction, and therefore safe to call at any point
	 * in a row's life: attaching the id to a row that has already been
	 * delivered is harmless and still true.
	 *
	 * @param int $id        Row id.
	 * @param int $action_id Action Scheduler action id.
	 * @return void
	 * @throws \Hubu\Core\Exceptions\Storage_Exception On persistence failure.
	 */
	public function attach_action_id( int $id, int $action_id ): void;

	/**
	 * Look up one delivery record by id.
	 *
	 * @param int $id Row id.
	 * @return Delivery_Record|null Null when no row exists with that id.
	 */
	public function find( int $id ): ?Delivery_Record;

	/**
	 * Count rows grouped by status, optionally scoped to one channel.
	 *
	 * @param string|null $channel_id Channel id to scope to, or null for every channel.
	 * @return array<string, int> Status => count.
	 */
	public function count_by_status( ?string $channel_id = null ): array;

	/**
	 * Look up every row scheduled under a given Action Scheduler action id.
	 *
	 * Added for Task 3d's `Notification_Service::cancel()`: cancelling a
	 * scheduled notification by its action id needs a way back to the
	 * `queued` rows written for it, so they can be flipped to `cancelled`.
	 *
	 * @param int $action_id Action Scheduler action id.
	 * @return Delivery_Record[]
	 */
	public function find_by_action_id( int $action_id ): array;

	/**
	 * Look up every row sharing a given notification's correlation id.
	 *
	 * Added for Task 3d fix round 3: `Notification_Service::process_queued()`
	 * uses this to find the `queued` placeholder rows a scheduled
	 * notification's own `send()` call already wrote, so dispatching it can
	 * update those rows in place instead of orphaning them and inserting a
	 * second, duplicate set — the "delivered notification still shows
	 * queued forever" defect the live E2E pass caught.
	 *
	 * @param string $notification_uid Correlation id shared with the originating Notification_Data.
	 * @return Delivery_Record[]
	 */
	public function find_by_uid( string $notification_uid ): array;

	/**
	 * Delete rows older than a retention window.
	 *
	 * @param int $days Rows older than this many days are removed.
	 * @return int Number of rows deleted.
	 */
	public function purge_older_than( int $days ): int;
}

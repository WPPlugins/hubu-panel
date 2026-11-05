<?php
/**
 * One database transaction, as a collaborator.
 *
 * Why this exists: a use case that writes several rows that must agree — a
 * ticket, its first message and the counters on the ticket row — is only
 * correct if either all of them land or none do. `$wpdb` has no transaction
 * API, so each module would otherwise hand-roll START TRANSACTION / COMMIT and
 * get re-entrancy and rollback-on-exception subtly wrong, one module at a time.
 *
 * It also answers "when do hooks fire?". Anything handed to after_commit() runs
 * only once the outermost transaction has committed, so a listener can never
 * observe — or act on — a change that is later rolled back, and a listener
 * that throws cannot half-apply one (ADR-0007 B3, R3.34).
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Database
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Transaction_Interface interface.
 */
interface Transaction_Interface {

	/**
	 * Run `$work` inside one transaction and return what it returns.
	 *
	 * Re-entrant: a call made while a transaction is already open joins it, and
	 * only the outermost call commits. A Throwable thrown by `$work` at any
	 * depth rolls the whole transaction back and is rethrown unchanged — there
	 * are no savepoints, so a failed inner unit can never be half-kept.
	 *
	 * @param callable $work The unit of work. Receives no arguments.
	 * @return mixed Whatever `$work` returns.
	 * @throws \Hubu\Core\Exceptions\Storage_Exception When the database refuses to begin or to commit.
	 * @throws \Throwable Anything `$work` throws, after the rollback.
	 */
	public function run( callable $work );

	/**
	 * Whether a transaction opened through this object is currently open.
	 *
	 * @return bool
	 */
	public function in_transaction(): bool;

	/**
	 * Run `$callback` once the outermost transaction has committed.
	 *
	 * Discarded if the transaction rolls back. Runs immediately when no
	 * transaction is open, so a caller never needs to know whether it is inside
	 * one. A callback that throws is logged and does not stop the others: by
	 * the time it runs, the data is already committed and cannot be un-said.
	 *
	 * @param callable $callback Receives no arguments.
	 * @return void
	 */
	public function after_commit( callable $callback ): void;
}

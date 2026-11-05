<?php
/**
 * Transactions on the WordPress database connection.
 *
 * Three decisions worth knowing before changing this class:
 *
 * 1. **No savepoints.** A nested run() joins the outer transaction instead of
 *    opening a savepoint. If an inner unit throws and the outer unit catches it
 *    and carries on, the transaction is marked rollback-only and the outermost
 *    commit becomes a rollback plus a Storage_Exception. The alternative —
 *    committing the outer writes around a failed inner unit — is exactly the
 *    half-applied state transactions exist to prevent.
 *
 * 2. **Callbacks run after COMMIT, never inside it.** They are collected while
 *    the transaction is open and dropped on rollback. Each one is isolated: a
 *    throwing listener is logged at ERROR and the rest still run, because the
 *    data they describe is already durable.
 *
 * 3. **InnoDB only.** On a MyISAM table START TRANSACTION and ROLLBACK are
 *    silently ignored. Hubu's table managers declare `ENGINE=InnoDB` for that
 *    reason (R3.17).
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Database
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Database;

use Hubu\Core\Exceptions\Storage_Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Wpdb_Transaction class.
 */
final class Wpdb_Transaction implements Transaction_Interface {

	/**
	 * The WordPress database connection.
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * How many run() calls are currently on the stack.
	 *
	 * @var int
	 */
	private int $depth = 0;

	/**
	 * Set when a nested unit threw: the outermost commit must roll back instead.
	 *
	 * @var bool
	 */
	private bool $rollback_only = false;

	/**
	 * Callbacks waiting for the outermost commit.
	 *
	 * @var callable[]
	 */
	private array $pending = array();

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb WordPress database connection.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * Run `$work` inside one transaction and return what it returns.
	 *
	 * @param callable $work The unit of work.
	 * @return mixed
	 * @throws Storage_Exception When the database refuses to begin or to commit.
	 * @throws \Throwable Anything `$work` throws, after the rollback.
	 */
	public function run( callable $work ) {
		if ( 0 === $this->depth ) {
			$this->begin();
		}

		++$this->depth;

		try {
			$result = $work();
		} catch ( \Throwable $failure ) {
			--$this->depth;

			if ( 0 === $this->depth ) {
				$this->rollback();
			} else {
				$this->rollback_only = true;
			}

			throw $failure;
		}

		--$this->depth;

		if ( 0 === $this->depth ) {
			$this->commit();
		}

		return $result;
	}

	/**
	 * Whether a transaction opened through this object is currently open.
	 *
	 * @return bool
	 */
	public function in_transaction(): bool {
		return $this->depth > 0;
	}

	/**
	 * Run `$callback` once the outermost transaction has committed.
	 *
	 * @param callable $callback Receives no arguments.
	 * @return void
	 */
	public function after_commit( callable $callback ): void {
		if ( 0 === $this->depth ) {
			$this->invoke( $callback );
			return;
		}

		$this->pending[] = $callback;
	}

	/**
	 * Open the transaction.
	 *
	 * @return void
	 * @throws Storage_Exception When the database refuses.
	 */
	private function begin(): void {
		if ( false === $this->wpdb->query( 'START TRANSACTION' ) ) {
			throw new Storage_Exception( 'The database refused to start a transaction: ' . esc_html( (string) $this->wpdb->last_error ) );
		}

		$this->rollback_only = false;
		$this->pending       = array();
	}

	/**
	 * Commit, then run the callbacks that were waiting for it.
	 *
	 * @return void
	 * @throws Storage_Exception When a nested unit failed or the database refuses to commit.
	 */
	private function commit(): void {
		if ( $this->rollback_only ) {
			$this->rollback();
			throw new Storage_Exception( 'A nested unit of work failed, so the transaction was rolled back instead of committed.' );
		}

		if ( false === $this->wpdb->query( 'COMMIT' ) ) {
			$error = (string) $this->wpdb->last_error;
			$this->rollback();
			throw new Storage_Exception( 'The database refused to commit the transaction: ' . esc_html( $error ) );
		}

		$callbacks     = $this->pending;
		$this->pending = array();

		foreach ( $callbacks as $callback ) {
			$this->invoke( $callback );
		}
	}

	/**
	 * Roll back and forget everything that was waiting for a commit.
	 *
	 * A failed ROLLBACK is not reported separately: MySQL rolls back an
	 * unfinished transaction itself when the connection closes, and the caller
	 * is already propagating the failure that caused the rollback.
	 *
	 * @return void
	 */
	private function rollback(): void {
		$this->pending       = array();
		$this->rollback_only = false;
		$this->wpdb->query( 'ROLLBACK' );
	}

	/**
	 * Run one after-commit callback in isolation.
	 *
	 * @param callable $callback The callback.
	 * @return void
	 */
	private function invoke( callable $callback ): void {
		try {
			$callback();
		} catch ( \Throwable $failure ) {
			do_action(
				'hubu/log',
				sprintf( 'An after-commit callback failed and was skipped: %s', $failure->getMessage() ),
				'ERROR',
				'database'
			);
		}
	}
}

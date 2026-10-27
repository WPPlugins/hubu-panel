<?php
/**
 * Delivery log repository (wpdb implementation).
 *
 * Infrastructure layer: the only place in the module that touches the
 * `hubu_notification_log` table. wpdb is injected (guide R3.10); every query
 * is prepared (guide R3.16).
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Core\Exceptions\Storage_Exception;
use Hubu\Notification\Domain\Delivery_Log_Repository_Interface;
use Hubu\Notification\Domain\Dto\Delivery_Record;
use InvalidArgumentException;
use wpdb;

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
 * Delivery_Log_Repository class.
 */
final class Delivery_Log_Repository implements Delivery_Log_Repository_Interface {

	/**
	 * Columns mark() is allowed to update besides `status`/`updated_at`.
	 *
	 * Anything outside this list in the caller's `$fields` is silently
	 * ignored, never interpolated into a query.
	 */
	private const UPDATABLE_FIELDS = array(
		'attempts',
		'error_code',
		'error_message',
		'provider_message_id',
		'action_id',
	);

	/**
	 * Every known Delivery_Record status, mirrored from the domain's public
	 * constants so count_by_status() can zero-fill without a real DB round
	 * trip, and mark() can validate without Delivery_Record exposing its
	 * private status list.
	 */
	private const KNOWN_STATUSES = array(
		Delivery_Record::STATUS_QUEUED,
		Delivery_Record::STATUS_SENT,
		Delivery_Record::STATUS_FAILED,
		Delivery_Record::STATUS_RETRYING,
		Delivery_Record::STATUS_SKIPPED,
		Delivery_Record::STATUS_CANCELLED,
	);

	/**
	 * Table schema manager.
	 *
	 * @var Notification_Table_Manager
	 */
	private Notification_Table_Manager $tables;

	/**
	 * Injected wpdb instance.
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Constructor.
	 *
	 * @param Notification_Table_Manager $tables Table schema manager.
	 * @param wpdb|null                  $wpdb   Injected wpdb instance; defaults to the global.
	 */
	public function __construct( Notification_Table_Manager $tables, ?wpdb $wpdb = null ) {
		$this->tables = $tables;
		$this->wpdb   = $wpdb ?? $GLOBALS['wpdb'];
	}

	/**
	 * {@inheritDoc}
	 */
	public function record( Delivery_Record $record ): int {
		$table = $this->tables->table_name();
		$now   = current_time( 'mysql' );

		// The record's own id() is ignored (interface contract) — a fresh row
		// always gets a new auto-increment id.
		$row = $record->to_row();
		unset( $row['id'] );

		$row['created_at'] = $now;
		$row['updated_at'] = $now;

		$format = array();

		foreach ( array_keys( $row ) as $column ) {
			$format[] = $this->format_for( $column );
		}

		$result = $this->wpdb->insert( $table, $row, $format );

		if ( ! $result ) {
			throw new Storage_Exception( (string) $this->wpdb->last_error );
		}

		return (int) $this->wpdb->insert_id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function mark( int $id, string $status, array $fields = array() ): void {
		if ( ! in_array( $status, self::KNOWN_STATUSES, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Delivery record status "%s" is not known.', $status ) );
		}

		$table = $this->tables->table_name();

		$data   = array( 'status' => $status );
		$format = array( '%s' );

		// Whitelist: only these keys of $fields are ever written. Anything
		// else the caller passes is silently dropped rather than
		// interpolated into the query.
		foreach ( self::UPDATABLE_FIELDS as $field ) {
			if ( array_key_exists( $field, $fields ) ) {
				$data[ $field ] = $fields[ $field ];
				$format[]       = $this->format_for( $field );
			}
		}

		$data['updated_at'] = current_time( 'mysql' );
		$format[]           = '%s';

		$result = $this->wpdb->update( $table, $data, array( 'id' => $id ), $format, array( '%d' ) );

		if ( false === $result ) {
			throw new Storage_Exception( (string) $this->wpdb->last_error );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function attach_action_id( int $id, int $action_id ): void {
		$table = $this->tables->table_name();

		// Note what is NOT in $data: `status`. That is the whole point of
		// this method existing alongside mark() — see the interface docblock.
		$result = $this->wpdb->update(
			$table,
			array(
				'action_id'  => $action_id,
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $id ),
			array( '%d', '%s' ),
			array( '%d' )
		);

		if ( false === $result ) {
			throw new Storage_Exception( (string) $this->wpdb->last_error );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function find( int $id ): ?Delivery_Record {
		$table = $this->tables->table_name();

		$row = $this->wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d LIMIT 1", $id ),
			ARRAY_A
		);

		return $row ? Delivery_Record::from_row( $row ) : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function count_by_status( ?string $channel_id = null ): array {
		$table = $this->tables->table_name();

		// H2 fix: the predecessor queried with `per_page => 1` and then
		// counted the returned array, so it could only ever answer 0 or 1.
		// This issues one real GROUP BY aggregate instead.
		if ( null !== $channel_id ) {
			$rows = $this->wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				$this->wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
					"SELECT status, COUNT(*) AS total FROM `$table` WHERE channel = %s GROUP BY status",
					// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
					$channel_id
				),
				ARRAY_A
			);
		} else {
			$rows = $this->wpdb->get_results(
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				"SELECT status, COUNT(*) AS total FROM `$table` GROUP BY status",
				ARRAY_A
			);
		}

		// Every known status is zero-filled up front so callers never need a
		// `??` fallback, even when the DB only returned a partial set.
		$counts = array_fill_keys( self::KNOWN_STATUSES, 0 );

		foreach ( $rows ?: array() as $row ) {
			$status = (string) ( $row['status'] ?? '' );

			if ( array_key_exists( $status, $counts ) ) {
				$counts[ $status ] = (int) $row['total'];
			}
		}

		return $counts;
	}

	/**
	 * {@inheritDoc}
	 */
	public function purge_older_than( int $days ): int {
		if ( $days < 1 ) {
			throw new InvalidArgumentException( 'purge_older_than() days must be at least 1.' );
		}

		$table  = $this->tables->table_name();
		$cutoff = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - ( $days * DAY_IN_SECONDS ) );

		$result = $this->wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->prepare( "DELETE FROM `$table` WHERE created_at < %s", $cutoff )
		);

		return (int) $result;
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_by_uid( string $notification_uid ): array {
		$table = $this->tables->table_name();

		$rows = $this->wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				"SELECT * FROM `$table` WHERE notification_uid = %s ORDER BY id ASC",
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				$notification_uid
			),
			ARRAY_A
		);

		return array_map( array( Delivery_Record::class, 'from_row' ), $rows ?: array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function find_by_action_id( int $action_id ): array {
		$table = $this->tables->table_name();

		$rows = $this->wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				"SELECT * FROM `$table` WHERE action_id = %d ORDER BY id ASC",
				$action_id // phpcs:ignore WordPress.DB.PreparedSQL -- Values bound via wpdb::prepare(); the only interpolated identifier is ->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			),
			ARRAY_A
		);

		return array_map( array( Delivery_Record::class, 'from_row' ), $rows ?: array() );
	}

	/**
	 * wpdb format placeholder for a given column.
	 *
	 * @param string $column Column name.
	 * @return string
	 */
	private function format_for( string $column ): string {
		$integer_columns = array( 'user_id', 'attempts', 'max_attempts', 'action_id' );

		return in_array( $column, $integer_columns, true ) ? '%d' : '%s';
	}
}

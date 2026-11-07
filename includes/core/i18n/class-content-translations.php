<?php
/**
 * Translations of records in custom tables (spec 2026-11-06 §4.6, T3).
 *
 *     $content = hubu()->i18n_translations->content();
 *     $content->for_objects( 'announcement', array( 4, 7 ), 'en' ); // one query
 *     $content->save( 'announcement', 4, 'en', array( 'title' => '…' ) );
 *     $content->delete_object( 'announcement', 4 );                // with the record
 *
 * Reads never create the table and never query a table that does not exist:
 * a site without content translations pays nothing.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 * @api
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Content_Translations class.
 */
final class Content_Translations {

	/**
	 * Rows read in this request, `type|lang|id => field => value`.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $cache = array();

	/**
	 * Constructor.
	 *
	 * @param Translation_Table_Manager $schema Schema.
	 */
	public function __construct( private Translation_Table_Manager $schema ) {
	}

	/**
	 * Translations of several objects in one language, one query.
	 *
	 * @param string $type Object type (`announcement`).
	 * @param int[]  $ids  Object IDs.
	 * @param string $lang Language code.
	 * @return array<int, array<string, string>> `id => field => value`.
	 */
	public function for_objects( string $type, array $ids, string $lang ): array {
		global $wpdb;

		$lang = Translation_Store::sanitize_code( $lang );
		$ids  = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		$out  = array();

		if ( '' === $lang || array() === $ids || ! $this->schema->is_installed() ) {
			return $out;
		}

		$missing = array();

		foreach ( $ids as $id ) {
			$key = $type . '|' . $lang . '|' . $id;
			if ( isset( $this->cache[ $key ] ) ) {
				$out[ $id ] = $this->cache[ $key ];
			} else {
				$missing[] = $id;
			}
		}

		if ( array() !== $missing ) {
			$table        = $wpdb->prefix . Translation_Table_Manager::TABLE;
			$placeholders = implode( ',', array_fill( 0, count( $missing ), '%d' ) );
			$rows         = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Request-cached above.
				$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The IN list's placeholders are built from the same array.
					"SELECT object_id, field, value FROM {$table} WHERE object_type = %s AND lang = %s AND object_id IN ({$placeholders})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from a constant; placeholders built from a count.
					array_merge( array( $type, $lang ), $missing )
				),
				ARRAY_A
			);

			foreach ( $missing as $id ) {
				$this->cache[ $type . '|' . $lang . '|' . $id ] = array();
			}

			foreach ( (array) $rows as $row ) {
				$key                                  = $type . '|' . $lang . '|' . (int) $row['object_id'];
				$this->cache[ $key ][ $row['field'] ] = (string) $row['value'];
			}

			foreach ( $missing as $id ) {
				$out[ $id ] = $this->cache[ $type . '|' . $lang . '|' . $id ];
			}
		}

		return $out;
	}

	/**
	 * Translations of one object in one language.
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @param string $lang Language code.
	 * @return array<string, string>
	 */
	public function get( string $type, int $id, string $lang ): array {
		return $this->for_objects( $type, array( $id ), $lang )[ $id ] ?? array();
	}

	/**
	 * Write an object's fields in one language. An empty value deletes that
	 * field's translation. Creates the table on first use.
	 *
	 * @param string                $type   Object type.
	 * @param int                   $id     Object ID.
	 * @param string                $lang   Language code.
	 * @param array<string, string> $fields `field => value`.
	 * @return int Rows written or deleted.
	 */
	public function save( string $type, int $id, string $lang, array $fields ): int {
		global $wpdb;

		$lang = Translation_Store::sanitize_code( $lang );

		if ( '' === $lang || $id <= 0 || '' === $type ) {
			return 0;
		}

		if ( ! $this->schema->is_installed() ) {
			$this->schema->maybe_upgrade();
		}

		$table   = $wpdb->prefix . Translation_Table_Manager::TABLE;
		$changed = 0;

		foreach ( $fields as $field => $value ) {
			$field = substr( sanitize_key( (string) $field ), 0, 40 );
			$value = (string) $value;

			if ( '' === $field ) {
				continue;
			}

			if ( '' === trim( $value ) ) {
				$changed += (int) $wpdb->delete(
					$table,
					array(
						'object_type' => $type,
						'object_id'   => $id,
						'lang'        => $lang,
						'field'       => $field,
					),
					array( '%s', '%d', '%s', '%s' )
				); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Write path.
				continue;
			}

			$changed += (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Write path.
				$wpdb->prepare(
					"INSERT INTO {$table} (object_type, object_id, lang, field, value, updated_at) VALUES (%s, %d, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from a constant.
					$type,
					$id,
					$lang,
					$field,
					$value,
					gmdate( 'Y-m-d H:i:s' )
				)
			);
		}

		unset( $this->cache[ $type . '|' . $lang . '|' . $id ] );

		return $changed;
	}

	/**
	 * Delete every translation of an object (call when the record is deleted).
	 *
	 * @param string $type Object type.
	 * @param int    $id   Object ID.
	 * @return void
	 */
	public function delete_object( string $type, int $id ): void {
		global $wpdb;

		if ( ! $this->schema->is_installed() ) {
			return;
		}

		$wpdb->delete(
			$wpdb->prefix . Translation_Table_Manager::TABLE,
			array(
				'object_type' => $type,
				'object_id'   => $id,
			),
			array( '%s', '%d' )
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Write path.

		$this->cache = array();
	}

	/**
	 * The schema manager (uninstall, multisite drop).
	 *
	 * @return Translation_Table_Manager
	 */
	public function schema(): Translation_Table_Manager {
		return $this->schema;
	}
}

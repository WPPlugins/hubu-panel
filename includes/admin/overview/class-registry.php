<?php
/**
 * Collects and orders the Overview health checks.
 *
 * sort(), counts() and worst() are pure so they can be unit-tested; all()
 * is the single WordPress-touching entry point.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin\Overview
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin\Overview;

defined( 'ABSPATH' ) || exit;

/**
 * Registry class.
 */
final class Registry {

	/**
	 * Filter every provider appends its Check objects to.
	 */
	public const FILTER = 'hubu/overview/checks';

	/**
	 * Every registered check, ordered worst-first.
	 *
	 * @return array<int, Check>
	 */
	public static function all(): array {
		/**
		 * Filters the Overview health checks.
		 *
		 * @param array $checks Array of Hubu\Admin\Overview\Check objects.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER is 'hubu/overview/checks' — prefixed at its declaration; phpcs cannot resolve a class constant.
		return self::sort( (array) apply_filters( self::FILTER, array() ) );
	}

	/**
	 * Order checks worst-first. Non-Check entries are dropped so a broken
	 * provider cannot take down the settings screen.
	 *
	 * @param array $checks Raw provider output.
	 * @return array<int, Check>
	 */
	public static function sort( array $checks ): array {
		$valid = array_values(
			array_filter(
				$checks,
				static function ( $check ) {
					return $check instanceof Check;
				}
			)
		);

		usort(
			$valid,
			static function ( Check $a, Check $b ) {
				$weight = Check::WEIGHTS[ $a->status ] <=> Check::WEIGHTS[ $b->status ];
				if ( 0 !== $weight ) {
					return $weight;
				}
				return ( $a->priority <=> $b->priority ) ?: strcmp( $a->id, $b->id );
			}
		);

		return $valid;
	}

	/**
	 * Point every item that opens a settings section at that section.
	 *
	 * Items come from Check::to_item(); `action_section` is replaced by the
	 * `action_url` the callback builds, so the status_list field receives its
	 * own shape. Other items pass through untouched.
	 *
	 * @param array    $items       status_list items.
	 * @param callable $section_url Section id => URL (Admin_Settings::section_url()).
	 * @return array
	 */
	public static function resolve_sections( array $items, callable $section_url ): array {
		foreach ( $items as $index => $item ) {
			if ( ! is_array( $item ) || empty( $item['action_section'] ) ) {
				continue;
			}

			$items[ $index ]['action_url'] = (string) $section_url( (string) $item['action_section'] );
			unset( $items[ $index ]['action_section'] );
		}

		return $items;
	}

	/**
	 * How many checks sit in each status.
	 *
	 * @param array $checks Checks to tally.
	 * @return array{critical:int,warning:int,ok:int}
	 */
	public static function counts( array $checks ): array {
		$counts = array(
			'critical' => 0,
			'warning'  => 0,
			'ok'       => 0,
		);

		foreach ( $checks as $check ) {
			if ( $check instanceof Check && isset( $counts[ $check->status ] ) ) {
				++$counts[ $check->status ];
			}
		}

		return $counts;
	}

	/**
	 * Highest severity present.
	 *
	 * @param array $checks Checks to inspect.
	 * @return string ok|warning|critical
	 */
	public static function worst( array $checks ): string {
		$counts = self::counts( $checks );

		if ( $counts['critical'] > 0 ) {
			return 'critical';
		}

		return ( $counts['warning'] > 0 ) ? 'warning' : 'ok';
	}
}

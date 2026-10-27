<?php
/**
 * Pro feature teasers — assembly.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Joins Pro's exported settings screen with the free plugin's own teaser copy.
 *
 * The fields come from pro-teasers-snapshot.php, generated from Pro itself, so
 * every locked tab and field is the one Pro ships. What stays hand-written is
 * in pro-teasers.php and is about selling, not describing: a showcase card per
 * tab, a tooltip per field, the tabs that need WooCommerce, and the Pro
 * settings left out because teasing them would misstate what Free does.
 *
 * Pure array work with no hooks, so the loader and the drift check in bin/
 * assemble exactly the same thing.
 */
final class Pro_Teaser_Assembly {

	/**
	 * Plugin directories a per-plugin row is never built for: the two plugins
	 * doing the cleaning.
	 */
	private const OWN_DIRS = array( 'hubu-panel', 'hubu', 'hubu-panel-pro' );

	/**
	 * The teaser config the loader reads: sections and injected fields built
	 * from the snapshot, everything else from the hand-written config.
	 *
	 * @param array $config   pro-teasers.php.
	 * @param array $snapshot pro-teasers-snapshot.php.
	 * @return array
	 */
	public static function assemble( array $config, array $snapshot ): array {
		$ignore   = array_keys( (array) ( $config['ignore'] ?? array() ) );
		$skipped  = array_keys( (array) ( $config['ignore_sections'] ?? array() ) );
		$tooltips = (array) ( $config['tooltips'] ?? array() );
		$showcase = (array) ( $config['showcases'] ?? array() );
		$requires = (array) ( $config['requires'] ?? array() );

		$sections = array();

		foreach ( (array) ( $snapshot['sections'] ?? array() ) as $id => $section ) {
			if ( ! is_array( $section ) || in_array( $id, $skipped, true ) ) {
				continue;
			}

			$entry = array( 'id' => (string) $id );

			foreach ( array( 'parent', 'title', 'icon', 'description' ) as $key ) {
				if ( isset( $section[ $key ] ) ) {
					$entry[ $key ] = $section[ $key ];
				}
			}

			$parent = $entry['parent'] ?? '';

			if ( isset( $requires[ $id ] ) ) {
				$entry['requires'] = (array) $requires[ $id ];
			} elseif ( '' !== $parent && isset( $requires[ $parent ] ) ) {
				$entry['requires'] = (array) $requires[ $parent ];
			}

			if ( isset( $showcase[ $id ] ) ) {
				$entry['showcase'] = $showcase[ $id ];
			}

			$entry['fields'] = self::fields( (array) ( $section['fields'] ?? array() ), $ignore, $tooltips );

			$sections[ (string) $id ] = $entry;
		}

		self::move_parent_showcases( $sections );

		$inject = array();

		foreach ( (array) ( $snapshot['inject'] ?? array() ) as $id => $fields ) {
			$built = self::fields( (array) $fields, $ignore, $tooltips );

			if ( array() !== $built ) {
				$inject[ (string) $id ] = $built;
			}
		}

		// Hand-written teasers still work, after the exported ones.
		foreach ( (array) ( $config['inject'] ?? array() ) as $id => $fields ) {
			$inject[ (string) $id ] = array_merge( $inject[ (string) $id ] ?? array(), (array) $fields );
		}

		$config['sections'] = array_merge( array_values( $sections ), array_values( (array) ( $config['sections'] ?? array() ) ) );
		$config['inject']   = $inject;

		return $config;
	}

	/**
	 * Drop the excluded fields, add the tooltips and expand per-plugin rows.
	 *
	 * @param array $fields   Snapshot fields.
	 * @param array $ignore   Pro field ids left out.
	 * @param array $tooltips Tooltip copy by Pro field id.
	 * @return array
	 */
	private static function fields( array $fields, array $ignore, array $tooltips ): array {
		$out = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$source = isset( $field['source'] ) ? (array) $field['source'] : array();
			$first  = (string) ( $source[0] ?? '' );

			if ( '' !== $first && in_array( $first, $ignore, true ) ) {
				continue;
			}

			if ( '' !== $first && isset( $tooltips[ $first ] ) ) {
				$field['tooltip'] = $tooltips[ $first ];
			}

			if ( isset( $field['repeat'] ) && 'active_plugins' === $field['repeat'] ) {
				$out = array_merge( $out, self::per_plugin( $field ) );
				continue;
			}

			$out[] = $field;
		}

		return $out;
	}

	/**
	 * One row per plugin active on this site, as Pro would list them here.
	 *
	 * Outside WordPress (the drift check) there is no site, so the template
	 * stays a single row, which is what the check compares.
	 *
	 * @param array $template The snapshot's template row.
	 * @return array
	 */
	private static function per_plugin( array $template ): array {
		unset( $template['repeat'] );

		// Teasers are built at after_setup_theme, before wp-admin loads this
		// file itself. Pro's own list loads it the same way.
		if ( ! function_exists( 'get_plugins' ) && defined( 'ABSPATH' ) && is_file( ABSPATH . 'wp-admin/includes/plugin.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! function_exists( 'get_option' ) || ! function_exists( 'get_plugins' ) ) {
			return array( $template );
		}

		$names = array();

		foreach ( (array) get_plugins() as $file => $data ) {
			if ( ! empty( $data['Name'] ) ) {
				$names[ dirname( (string) $file ) ] = (string) $data['Name'];
			}
		}

		$rows = array();

		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			$dir = dirname( (string) $file );

			if ( '.' === $dir || isset( $rows[ $dir ] ) || in_array( $dir, self::OWN_DIRS, true ) ) {
				continue;
			}

			$row           = $template;
			$row['source'] = sprintf( (string) $template['source'], str_replace( '-', '_', sanitize_key( $dir ) ) );
			$row['title']  = $names[ $dir ] ?? $dir;

			if ( isset( $template['desc'] ) ) {
				$row['desc'] = sprintf( (string) $template['desc'], $dir );
			}

			$rows[ $dir ] = $row;
		}

		return array_values( $rows );
	}

	/**
	 * A parent tab has no fields of its own to hold a showcase card, so its
	 * card opens the first tab under it instead.
	 *
	 * @param array $sections Sections by id, changed in place.
	 */
	private static function move_parent_showcases( array &$sections ): void {
		foreach ( $sections as $id => $section ) {
			if ( empty( $section['showcase'] ) || array() !== $section['fields'] ) {
				continue;
			}

			foreach ( $sections as $child_id => $child ) {
				if ( ( $child['parent'] ?? '' ) === $id && empty( $child['showcase'] ) ) {
					$sections[ $child_id ]['showcase'] = $section['showcase'];
					unset( $sections[ $id ]['showcase'] );
					break;
				}
			}
		}
	}
}

<?php
/**
 * Register all the necessary CSS and JS.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Frontend
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Assets class.
 *
 * @deprecated 1.0.0 Superseded by Hubu\AssetCleanup\Cleanup_Service. Kept
 *             only for third-party code that calls it directly; new code
 *             must use the `hubu/asset_cleanup/rules` filter instead.
 */
class Assets_Cleaner {


	public static function clean_scripts( array $scripts, array $exceptions = [] ) {
		global $wp_scripts;
		$keys = array_keys( $wp_scripts->registered );
		foreach ( $keys as $script ) {
			if ( isset( $wp_scripts->registered ) && isset( $wp_scripts->registered[ $script ] ) && isset( $wp_scripts->registered[ $script ]->handle ) ) {
				$handle = $wp_scripts->registered[ $script ]->handle;
				$src    = $wp_scripts->registered[ $script ]->src;
				if ( in_array( $handle, $exceptions ) || is_null( $src ) ) {
					continue;
				}
				if ( self::search_by_strops( $scripts, $src ) || in_array( $handle, $scripts ) ) {
					wp_dequeue_script( $script );
				}
			}
		}
	}

	public static function clean_styles( array $styles, array $exceptions = [] ) {
		global $wp_styles;
		$keys = array_keys( $wp_styles->registered );
		foreach ( $keys as $style ) {
			if ( isset( $wp_styles->registered ) && isset( $wp_styles->registered[ $style ] ) && isset( $wp_styles->registered[ $style ]->handle ) ) {
				$handle = $wp_styles->registered[ $style ]->handle;
				$src    = $wp_styles->registered[ $style ]->src;
				if ( in_array( $handle, $exceptions ) || is_null( $src ) ) {
					continue;
				}
				if ( self::search_by_strops( $styles, $src ) || in_array( $handle, $styles ) ) {
					wp_dequeue_style( $style );
				}
			}
		}
	}

	private static function search_by_strops( array $needle, string $str ): bool {
		$found = false;

		$str = str_replace( site_url(), '', $str );
		if ( ! empty( $str ) ) {
			if ( count( $needle ) ) {
				foreach ( $needle as $item ) {
					if ( strpos( $str, $item ) !== false ) {
						$found = true;
						break;
					}
				}
			}
		}

		return $found;
	}
}

<?php
/**
 * Status tiles shown at the top of the Overview section.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin\Overview
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin\Overview;

defined( 'ABSPATH' ) || exit;

/**
 * Tiles class.
 */
final class Tiles {

	/**
	 * Filter Pro and modules append their tiles to.
	 */
	public const FILTER = 'hubu/overview/tiles';

	/**
	 * Every tile, core first.
	 *
	 * @return array
	 */
	public static function all(): array {
		$tiles = array();

		$panel_url = class_exists( '\Hubu\Panel\Application\Panel_Helper' ) ? \Hubu\Panel\Application\Panel_Helper::get_panel_url() : '';
		if ( $panel_url ) {
			$tiles[] = array(
				'label' => esc_html__( 'User panel', 'hubu-panel' ),
				'value' => self::short_path( $panel_url ),
				'icon'  => 'fas fa-id-card',
				'tone'  => 'primary',
				'href'  => $panel_url,
			);
		}

		$auth_page_id = (int) get_option( 'hubu_auth_page_id' );
		$auth_url     = $auth_page_id ? (string) get_permalink( $auth_page_id ) : '';
		if ( $auth_url ) {
			$tiles[] = array(
				'label' => esc_html__( 'Authentication', 'hubu-panel' ),
				'value' => self::short_path( $auth_url ),
				'icon'  => 'fas fa-sign-in-alt',
				'tone'  => 'info',
				'href'  => $auth_url,
			);
		}

		$active  = (array) get_option( 'hubu_modules', array() );
		$tiles[] = array(
			'label' => esc_html__( 'Active modules', 'hubu-panel' ),
			'value' => (string) count( $active ),
			'icon'  => 'fas fa-cubes',
			'tone'  => 'success',
		);

		$tiles[] = array(
			'label' => esc_html__( 'Hubu version', 'hubu-panel' ),
			'value' => (string) hubu()->version,
			'icon'  => 'fas fa-code-branch',
			'tone'  => 'secondary',
		);

		/**
		 * Filters the Overview status tiles.
		 *
		 * @param array $tiles Tile arrays for the UPF stat_tiles field.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER is 'hubu/overview/tiles' — prefixed at its declaration; phpcs cannot resolve a class constant.
		return (array) apply_filters( self::FILTER, $tiles );
	}

	/**
	 * Site-relative path of a URL, for a tile value that must stay short.
	 *
	 * @param string $url Absolute URL.
	 * @return string
	 */
	private static function short_path( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return ( '' !== $path ) ? $path : $url;
	}
}

<?php
/**
 * The built-in Overview health checks.
 *
 * Each check is split in two: a pure evaluator that decides a status from
 * primitives (unit-tested), and a gather method that reads WordPress state
 * and assembles the translated Check (verified manually).
 *
 * A check whose data source is unavailable — module off, WooCommerce absent,
 * no panel page yet — is omitted rather than reported as failing.
 *
 * Checks are built on `after_setup_theme` 125, before the module registry
 * exists on `init` 2, so module state is read from the option alone:
 * `is_module_active( $id, false )`. The default registry check answers false
 * this early.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin\Overview
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin\Overview;

use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Core_Checks class.
 */
final class Core_Checks {

	/**
	 * Attach the built-in checks.
	 */
	public static function register(): void {
		add_filter(
			Registry::FILTER,
			static function ( $checks ) {
				return array_merge(
					(array) $checks,
					array_filter(
						array(
							self::panel_page_check(),
							self::auth_page_check(),
							self::permalinks_check(),
							self::endpoint_rewrite_check(),
							self::wc_conflict_check(),
							self::asset_cleanup_check(),
						)
					)
				);
			}
		);
	}

	// -- Pure evaluators -----------------------------------------------------

	/**
	 * A configured page must exist and be published.
	 *
	 * @param int         $page_id     Stored page id, 0 when unset.
	 * @param string|null $post_status Status of that post, null when missing.
	 * @return string ok|critical
	 */
	public static function page_status( int $page_id, ?string $post_status ): string {
		return ( $page_id > 0 && 'publish' === $post_status ) ? 'ok' : 'critical';
	}

	/**
	 * Plain permalinks make every endpoint unreachable.
	 *
	 * @param string $structure Value of the permalink_structure option.
	 * @return string ok|critical
	 */
	public static function permalinks_status( string $structure ): string {
		return ( '' === trim( $structure ) ) ? 'critical' : 'ok';
	}

	/**
	 * Endpoint slugs that have no rewrite rule.
	 *
	 * WordPress registers a page endpoint as `(.?.+?)/{slug}(/(.*))?/?$` — the
	 * rule is generic across pages and never contains the base page path, so
	 * the slug is matched in that endpoint-shaped position. Requiring the
	 * leading slash keeps `account` from matching `edit-account`.
	 *
	 * @param array $slugs     Registered endpoint slugs.
	 * @param array $rule_keys Keys of the rewrite_rules option.
	 * @return array<int, string>
	 */
	public static function missing_endpoint_slugs( array $slugs, array $rule_keys ): array {
		$missing = array();

		foreach ( $slugs as $slug ) {
			$slug = trim( (string) $slug, '/' );
			if ( '' === $slug ) {
				continue;
			}

			$needle = '/' . $slug . '(';
			$found  = false;

			foreach ( $rule_keys as $key ) {
				if ( false !== strpos( (string) $key, $needle ) ) {
					$found = true;
					break;
				}
			}

			if ( ! $found ) {
				$missing[] = $slug;
			}
		}

		return $missing;
	}

	/**
	 * Slugs claimed by both hubu and WooCommerce.
	 *
	 * @param array $hubu_slugs Hubu endpoint slugs.
	 * @param array $wc_slugs   WooCommerce account endpoint slugs.
	 * @return array<int, string>
	 */
	public static function conflicting_slugs( array $hubu_slugs, array $wc_slugs ): array {
		$wc = array_map( 'strtolower', array_map( 'strval', $wc_slugs ) );

		$out = array();
		foreach ( $hubu_slugs as $slug ) {
			if ( in_array( strtolower( (string) $slug ), $wc, true ) ) {
				$out[] = (string) $slug;
			}
		}

		return $out;
	}

	/**
	 * Cleanup only protects the panel when the module is on and enabled.
	 *
	 * @param bool $module_active Asset Cleanup module state.
	 * @param bool $enabled       Master switch state.
	 * @return string ok|warning
	 */
	public static function asset_cleanup_status( bool $module_active, bool $enabled ): string {
		return ( $module_active && $enabled ) ? 'ok' : 'warning';
	}

	// -- Gather layer --------------------------------------------------------

	/**
	 * Endpoint slugs straight from the stored option.
	 *
	 * Endpoint::raw_endpoints() is static and side-effect free; constructing an
	 * Endpoint here would register a second set of hooks (admin page, query
	 * vars, panel content) on top of the module's own.
	 *
	 * @param bool $own_only Skip endpoints owned by another plugin.
	 * @return array<int, string>
	 */
	private static function endpoint_slugs( bool $own_only = false ): array {
		$slugs = array();

		foreach ( \Hubu\Panel\Domain\Dto\Endpoint::to_rows( ( new \Hubu\Panel\Application\Endpoint_Service() )->all() ) as $endpoint ) {
			if ( ! is_array( $endpoint ) || empty( $endpoint['slug'] ) ) {
				continue;
			}
			if ( $own_only && ! empty( $endpoint['_plugin'] ) ) {
				continue;
			}
			$slugs[] = (string) $endpoint['slug'];
		}

		return $slugs;
	}

	/**
	 * Panel page configured and published.
	 */
	private static function panel_page_check(): Check {
		$page_id = (int) get_option( 'hubu_panel_page_id' );
		$status  = self::page_status( $page_id, $page_id ? get_post_status( $page_id ) : null );

		if ( 'ok' === $status ) {
			return Check::ok( 'panel_page', esc_html__( 'Panel page', 'hubu-panel' ), esc_html__( 'The user panel page is set and published.', 'hubu-panel' ) );
		}

		return Check::critical(
			'panel_page',
			esc_html__( 'Panel page', 'hubu-panel' ),
			esc_html__( 'No published page is assigned to the user panel, so the panel cannot render.', 'hubu-panel' ),
			esc_html__( 'Choose page', 'hubu-panel' ),
			'',
			1
		)->with_section( 'setup_pages' );
	}

	/**
	 * Auth page configured and published.
	 */
	private static function auth_page_check(): Check {
		$page_id = (int) get_option( 'hubu_auth_page_id' );
		$status  = self::page_status( $page_id, $page_id ? get_post_status( $page_id ) : null );

		if ( 'ok' === $status ) {
			return Check::ok( 'auth_page', esc_html__( 'Authentication page', 'hubu-panel' ), esc_html__( 'The login page is set and published.', 'hubu-panel' ) );
		}

		return Check::critical(
			'auth_page',
			esc_html__( 'Authentication page', 'hubu-panel' ),
			esc_html__( 'No published page is assigned to login and registration.', 'hubu-panel' ),
			esc_html__( 'Choose page', 'hubu-panel' ),
			'',
			2
		)->with_section( 'setup_pages' );
	}

	/**
	 * Pretty permalinks — endpoints cannot resolve without them.
	 */
	private static function permalinks_check(): Check {
		if ( 'ok' === self::permalinks_status( (string) get_option( 'permalink_structure' ) ) ) {
			return Check::ok( 'permalinks', esc_html__( 'Permalinks', 'hubu-panel' ), esc_html__( 'Pretty permalinks are enabled.', 'hubu-panel' ) );
		}

		return Check::critical(
			'permalinks',
			esc_html__( 'Permalinks', 'hubu-panel' ),
			esc_html__( 'Permalinks are set to Plain, so every panel endpoint returns 404.', 'hubu-panel' ),
			esc_html__( 'Open permalinks', 'hubu-panel' ),
			admin_url( 'options-permalink.php' ),
			0
		);
	}

	/**
	 * Registered endpoints actually present in the rewrite rules.
	 */
	private static function endpoint_rewrite_check(): ?Check {
		if ( ! class_exists( '\Hubu\Panel\Application\Endpoint_Service' ) || ! Helper::is_module_active( 'panel', false ) ) {
			return null;
		}

		$page_id = (int) get_option( 'hubu_panel_page_id' );
		if ( ! $page_id ) {
			return null; // Already reported by panel_page_check.
		}

		$slugs = self::endpoint_slugs();

		if ( empty( $slugs ) ) {
			return null;
		}

		$missing = self::missing_endpoint_slugs( $slugs, array_keys( (array) get_option( 'rewrite_rules', array() ) ) );

		if ( empty( $missing ) ) {
			return Check::ok( 'endpoint_rewrite', esc_html__( 'Panel endpoints', 'hubu-panel' ), esc_html__( 'All endpoints have matching rewrite rules.', 'hubu-panel' ) );
		}

		return Check::critical(
			'endpoint_rewrite',
			esc_html__( 'Panel endpoints', 'hubu-panel' ),
			sprintf(
				/* translators: %s: comma-separated endpoint slugs. */
				esc_html__( 'These endpoints have no rewrite rule and will 404: %s. Re-save the panel page to rebuild them.', 'hubu-panel' ),
				implode( ', ', $missing )
			),
			esc_html__( 'Open panel settings', 'hubu-panel' ),
			'',
			3
		)->with_section( 'setup_pages' );
	}

	/**
	 * Endpoint slugs colliding with WooCommerce endpoints.
	 *
	 * WooCommerce keeps each endpoint slug in its own option, so the list comes
	 * from WC_Query, built when WooCommerce loads. Both the endpoint ids (keys)
	 * and their possibly customized slugs (values) count: either one on the
	 * panel page makes is_wc_endpoint_url() true, and WooCommerce answers 404.
	 */
	private static function wc_conflict_check(): ?Check {
		if ( ! function_exists( 'WC' ) || ! isset( WC()->query ) || ! class_exists( '\Hubu\Panel\Application\Endpoint_Service' ) || ! Helper::is_module_active( 'panel', false ) ) {
			return null;
		}

		$hubu_slugs = self::endpoint_slugs( true );

		$wc_vars     = (array) WC()->query->get_query_vars();
		$conflicting = self::conflicting_slugs( $hubu_slugs, array_merge( array_keys( $wc_vars ), array_values( $wc_vars ) ) );

		if ( empty( $conflicting ) ) {
			return null; // Nothing worth a row when WooCommerce and hubu agree.
		}

		return Check::warning(
			'wc_endpoint_conflict',
			esc_html__( 'WooCommerce endpoints', 'hubu-panel' ),
			sprintf(
				/* translators: %s: comma-separated endpoint slugs. */
				esc_html__( 'These slugs are claimed by both hubu and WooCommerce: %s.', 'hubu-panel' ),
				implode( ', ', $conflicting )
			),
			esc_html__( 'Open WooCommerce settings', 'hubu-panel' ),
			'',
			4
		)->with_section( 'woocommerce' );
	}

	/**
	 * Asset cleanup keeping third-party CSS/JS off the panel.
	 */
	private static function asset_cleanup_check(): Check {
		$active  = Helper::is_module_active( 'asset-cleanup', false );
		$enabled = (bool) Helper::get_settings( 'general.asset_cleanup_enabled', true );

		if ( 'ok' === self::asset_cleanup_status( $active, $enabled ) ) {
			return Check::ok( 'asset_cleanup', esc_html__( 'Asset Cleanup', 'hubu-panel' ), esc_html__( 'Third-party styles and scripts are stripped from panel and auth pages.', 'hubu-panel' ) );
		}

		return Check::warning(
			'asset_cleanup',
			esc_html__( 'Asset Cleanup', 'hubu-panel' ),
			esc_html__( 'Theme and plugin assets still load on the panel, which can break its layout.', 'hubu-panel' ),
			esc_html__( 'Open cleanup settings', 'hubu-panel' ),
			'',
			5
		)->with_section( 'asset_cleanup' );
	}
}

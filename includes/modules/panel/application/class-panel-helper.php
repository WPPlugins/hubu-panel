<?php
/**
 * Panel URL, page and visibility helpers.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Helper as Settings_Helper;
use Hubu\Helpers\Endpoint_URL;

defined( 'ABSPATH' ) || exit;

/**
 * Panel_Helper class.
 *
 * A container of stateless static helpers (mirrors Auth_Common). Declared as a
 * class rather than a trait: nothing mixes these methods into another class, and
 * PHP 8.4 deprecates calling static methods directly on a trait.
 */
class Panel_Helper {

	/**
	 * Whether a user holds any of the given roles.
	 *
	 * An empty role list means "no restriction" and always passes.
	 *
	 * @param int          $user_id User ID.
	 * @param string|array $roles   Role or list of roles.
	 *
	 * @return bool
	 */
	public static function user_can( $user_id, $roles ): bool {
		// Option values may arrive as '' or a single role string, not an array.
		$roles = array_filter( is_array( $roles ) ? $roles : (array) $roles );
		if ( empty( $roles ) ) {
			return true;
		}

		$user = get_user_by( 'id', $user_id );
		foreach ( $roles as $current_role ) {
			if ( user_can( $user_id, $current_role ) || ( $user && in_array( $current_role, (array) $user->roles, true ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the current request is on the panel page.
	 *
	 * @return bool
	 */
	public static function is_panel_page(): bool {
		$page_id = (int) get_option( 'hubu_panel_page_id' );

		// The page or any translation of it (W-01): on a WPML/Polylang site
		// `/en/panel/` is a different post ID from the stored one.
		return ( $page_id && \Hubu\Core\I18n\Pages::is_current( $page_id ) ) || apply_filters( 'hubu_is_panel_page', false );
	}

	/**
	 * Get the Panel page URL.
	 *
	 * Resolution order:
	 * 1) hubu_panel_page_id option
	 * 2) hubu_options['panel_page'] (legacy)
	 * 3) WooCommerce My Account page (if set)
	 *
	 * The result is filterable via 'hubu/panel/panel_url'.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function get_panel_url(): string {
		$page_id = (int) get_option( 'hubu_panel_page_id' );
		$url     = '';

		// 1) Primary: stored panel page ID. Every lookup is in the visitor's
		// language (W-02): the stored ID names the default-language page, and
		// its permalink sent `/en/` visitors back to the default language.
		if ( $page_id ) {
			$permalink = \Hubu\Core\I18n\Pages::hubu_url( $page_id );
			if ( $permalink ) {
				$url = $permalink;
			}
		}

		// 2) Legacy: hubu_options['panel_page'].
		if ( ! $url ) {
			$legacy_id = (int) Settings_Helper::get_settings( 'general.panel_page' );
			if ( $legacy_id ) {
				$permalink = \Hubu\Core\I18n\Pages::hubu_url( $legacy_id );
				if ( $permalink ) {
					$url     = $permalink;
					$page_id = $legacy_id;
				}
			}
		}

		// 3) WooCommerce My Account as a last known integration.
		if ( ! $url ) {
			$wc_id = (int) get_option( 'woocommerce_myaccount_page_id' );
			if ( $wc_id ) {
				$permalink = \Hubu\Core\I18n\Pages::hubu_url( $wc_id );
				if ( $permalink ) {
					$url     = $permalink;
					$page_id = $wc_id;
				}
			}
		}

		return apply_filters( 'hubu/panel/panel_url', $url, $page_id );
	}

	/**
	 * URL of a panel endpoint.
	 *
	 * Accepts either an endpoint key or the slug it is registered under, so
	 * callers that only know the built-in key ('account') keep working after an
	 * admin renames its slug.
	 *
	 * @since 1.0.0
	 *
	 * @param string $endpoint Endpoint key or slug, e.g. 'account'.
	 * @param string $value    Optional sub-value, e.g. 'security'.
	 *
	 * @return string
	 */
	public static function get_endpoint_url( string $endpoint, string $value = '' ): string {
		return Endpoint_URL::get( self::endpoint_slug( $endpoint ), $value, self::get_panel_url() );
	}

	/**
	 * Resolve the slug an endpoint key is currently registered under.
	 *
	 * The query-var map is `[ key => slug ]`, so a key resolves to its slug and
	 * a slug — which is not a key unless the two are identical — passes through
	 * untouched. Same lookup WooCommerce does inside `wc_get_endpoint_url()`.
	 *
	 * @since 1.0.0
	 *
	 * @param string $endpoint Endpoint key or slug.
	 *
	 * @return string
	 */
	public static function endpoint_slug( string $endpoint ): string {
		$slugs = self::query_vars();

		return isset( $slugs[ $endpoint ] ) && '' !== $slugs[ $endpoint ] ? (string) $slugs[ $endpoint ] : $endpoint;
	}

	/**
	 * The registered endpoint query vars, as `key => slug`.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function query_vars(): array {
		return (array) apply_filters( 'hubu/panel/get_query_vars', Query::default_query_vars() );
	}

	/**
	 * The endpoint key the current request addresses.
	 *
	 * Falls back to the panel's landing endpoint when the URL names none.
	 *
	 * @since 1.0.0
	 *
	 * @return string
	 */
	public static function current_endpoint_slug(): string {
		global $wp;

		$query_vars = isset( $wp->query_vars ) ? (array) $wp->query_vars : [];

		foreach ( array_keys( self::query_vars() ) as $key ) {
			if ( isset( $query_vars[ $key ] ) ) {
				return $key;
			}
		}

		return 'dashboard';
	}
}

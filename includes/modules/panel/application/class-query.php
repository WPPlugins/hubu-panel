<?php
/**
 * Front-end query handling for the panel: rewrite endpoints and query vars.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Query class.
 */
class Query {

	use Hooker;

	/**
	 * Query vars to add to wp, as `key => slug`.
	 *
	 * @var array<string, string>
	 */
	public $query_vars = array();

	/**
	 * The Constructor.
	 */
	public function __construct() {
		// Only Query's own intrinsic vars live here. Dynamic panel endpoints are
		// injected separately through the `hubu/panel/get_query_vars` filter
		// (see Endpoint_Service::add_query_vars), which is the single source of
		// truth for endpoint-based query vars.
		$this->query_vars = self::default_query_vars();
	}

	/**
	 * Hook into WordPress.
	 *
	 * Separated from the constructor so the object can be built (and read) in
	 * the composition root without registering hooks twice.
	 *
	 * @return void
	 */
	public function hooks(): void {
		$this->action( 'init', 'add_endpoints' );

		if ( ! is_admin() ) {
			$this->filter( 'query_vars', 'add_query_vars', 0 );
			$this->action( 'parse_request', 'parse_request', 0 );
		}

		// The endpoint mask (EP_ROOT | EP_PAGES) depends on the front-page
		// settings, so a change there must regenerate the rewrite rules.
		$this->action( 'update_option_show_on_front', 'schedule_front_page_flush' );
		$this->action( 'update_option_page_on_front', 'schedule_front_page_flush' );
	}

	/**
	 * Query's own intrinsic vars, as `[ key => slug ]`.
	 *
	 * Static so URL builders can seed the `hubu/panel/get_query_vars` filter
	 * with exactly what the request parser sees, without constructing a Query.
	 *
	 * @since 3.2.0
	 *
	 * @return array<string, string>
	 */
	public static function default_query_vars() {
		return [
			'edit-profile' => 'edit-profile',
		];
	}

	/**
	 * Endpoint mask describing the places the endpoint should be added.
	 *
	 * @return int
	 * @since 2.6.2
	 */
	public function get_endpoints_mask() {
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$page_on_front = get_option( 'page_on_front' );
			// Read the canonical page id first — the same source every other
			// panel-page check uses — with the raw setting as fallback.
			$account_page_id = get_option( 'hubu_panel_page_id' ) ?: Helper::get_settings( 'general.panel_page' );
			if ( (int) $page_on_front === (int) $account_page_id ) {
				return EP_ROOT | EP_PAGES;
			}
		}
		return EP_PAGES;
	}

	/**
	 * Schedule a rewrite flush when the front-page configuration changes.
	 *
	 * @return void
	 */
	public function schedule_front_page_flush() {
		Helper::schedule_flush_rewrite();
	}

	/**
	 * Register a rewrite endpoint for every panel query var.
	 *
	 * @return void
	 */
	public function add_endpoints() {
		global $wp_rewrite;

		// WooCommerce registers its own account endpoints (orders, downloads,
		// edit-address, …) before this runs; skip slugs that already exist so
		// they are not registered twice.
		$registered = array_column( (array) ( $wp_rewrite->endpoints ?? [] ), 1 );

		$mask = $this->get_endpoints_mask();
		foreach ( $this->get_query_vars() as $var ) {
			if ( empty( $var ) || in_array( $var, $registered, true ) ) {
				continue;
			}
			add_rewrite_endpoint( $var, $mask );
			$registered[] = $var;
		}
	}

	/**
	 * Add query vars.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function add_query_vars( $vars ) {
		foreach ( array_keys( $this->get_query_vars() ) as $key ) {
			$vars[] = $key;
		}
		return $vars;
	}

	/**
	 * Get query vars, as `key => slug`.
	 *
	 * @return array<string, string>
	 */
	public function get_query_vars() {
		return $this->do_filter( 'panel/get_query_vars', $this->query_vars );
	}

	/**
	 * Get the currently active query var key.
	 *
	 * @return string
	 */
	public function get_current_endpoint() {
		return Panel_Helper::current_endpoint_slug();
	}

	/**
	 * Decide which endpoint a set of query vars addresses.
	 *
	 * Query vars are searched in a deliberate order rather than in whatever
	 * order WP happened to assemble them:
	 *
	 * 1. Endpoints the panel registered. This is the authoritative list and the
	 *    one `parse_request()` populates from `$_GET`, so it is what resolves
	 *    plain-permalink URLs like `?page_id=12&orders=`.
	 * 2. Any other query var a WooCommerce extension registered an account
	 *    endpoint action for, so third-party endpoints — `view-order`,
	 *    `order-pay`, subscriptions, bookings — keep working even though they
	 *    are never mirrored into the panel's own endpoint option.
	 *
	 * Scanning `$wp->query_vars` in its natural order (what Template did before
	 * 3.2.0) cannot do this: on plain permalinks `page_id` is present and sorts
	 * ahead of the endpoint var, matches neither branch, and falls through to
	 * the custom-content template.
	 *
	 * `has_action()` is the filter for step 2 rather than a blocklist of core
	 * vars: no core query var carries a `woocommerce_account_*_endpoint` action,
	 * and an exact check cannot fall behind the list of vars WordPress ships.
	 *
	 * @since 3.2.0
	 *
	 * @param array $query_vars    Current `$wp->query_vars`.
	 * @param array $endpoint_keys Keys the panel registered.
	 *
	 * @return array{0:string,1:mixed}|null Endpoint key and value, or null when
	 *                                      the request addresses no endpoint.
	 */
	public static function match_endpoint( array $query_vars, array $endpoint_keys ) {
		foreach ( $endpoint_keys as $key ) {
			if ( array_key_exists( $key, $query_vars ) ) {
				return [ $key, $query_vars[ $key ] ];
			}
		}

		foreach ( $query_vars as $key => $value ) {
			if ( has_action( 'woocommerce_account_' . $key . '_endpoint' ) ) {
				return [ $key, $value ];
			}
		}

		return null;
	}

	/**
	 * Parse the request and look for query vars - endpoints may not be supported.
	 *
	 * @return void
	 */
	public function parse_request() {
		global $wp;

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
		// Map query vars to their keys, or get them if endpoints are not supported.
		foreach ( $this->get_query_vars() as $key => $var ) {
			if ( isset( $_GET[ $var ] ) ) {
				$wp->query_vars[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $var ] ) );
			} elseif ( isset( $wp->query_vars[ $var ] ) ) {
				$wp->query_vars[ $key ] = $wp->query_vars[ $var ];
			}
		}
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
	}
}

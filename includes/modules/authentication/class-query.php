<?php
/**
 * Contains the query functions for Panel which alter the front-end queries and loops.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication;

use Hubu\Traits\Hooker;
use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Query Class.
 */
class Query {


	use Hooker;

	/**
	 * Query vars to add to wp.
	 *
	 * @var array
	 */
	public $query_vars = array();


	/**
	 * Constructor for the query class. Hooks in methods.
	 */
	public function __construct() {
		$this->action( 'init', 'add_endpoints' );
		if ( ! is_admin() ) {
			$this->filter( 'query_vars', 'add_query_vars', 0 );
			$this->action( 'parse_request', 'parse_request', 0 );
		}
		$this->init_query_vars();
	}

	/**
	 * Init query vars by loading options.
	 */
	public function init_query_vars() {
		$this->query_vars = self::default_query_vars();
	}

	/**
	 * The authentication endpoints, as `[ key => slug ]`.
	 *
	 * Static so URL builders can read the same map the request parser uses
	 * without constructing a Query — the constructor registers hooks, so
	 * instantiating one just to read the list would duplicate them.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string, string>
	 */
	public static function default_query_vars(): array {
		return [
			'login'           => 'login',
			'register'        => 'register',
			'forgot-password' => 'forgot-password',
			'reset-password'  => 'reset-password',
			'two-steps'       => 'two-steps',
			'verify-email'    => 'verify-email',
			'message'         => 'message',
		];
	}


	/**
	 * Endpoint mask describing the places the endpoint should be added.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function get_endpoints_mask() {
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$page_on_front = get_option( 'page_on_front' );
			// Read the canonical page id first — the same source every other
			// auth-page check uses — with the raw setting as fallback.
			$auth_page_id = get_option( 'hubu_auth_page_id' ) ?: Helper::get_settings( 'general.auth_page' );
			if ( $page_on_front == $auth_page_id ) {
				return EP_ROOT | EP_PAGES;
			}
		}
		return EP_PAGES;
	}

	/**
	 * Add endpoints for query vars.
	 */
	public function add_endpoints() {
		$mask = $this->get_endpoints_mask();
		foreach ( $this->get_query_vars() as $key => $var ) {
			if ( ! empty( $var ) ) {
				add_rewrite_endpoint( $var, $mask );
			}
		}
	}

	/**
	 * Add query vars.
	 *
	 * @param array $vars Query vars.
	 * @return array
	 */
	public function add_query_vars( $vars ) {
		foreach ( $this->get_query_vars() as $key => $var ) {
			$vars[] = $key;
		}
		return $vars;
	}

	/**
	 * Get query vars.
	 *
	 * @return array
	 */
	public function get_query_vars() {
		return $this->do_filter( 'auth/get_query_vars', $this->query_vars );
	}

	/**
	 * Get query current active query var.
	 *
	 * @return string
	 */
	public function get_current_endpoint() {
		global $wp;
		foreach ( $this->get_query_vars() as $key => $value ) {
			if ( isset( $wp->query_vars[ $key ] ) ) {
				return $key;
			}
		}
		return 'login';
	}

	/**
	 * Parse the request and look for query vars - endpoints may not be supported.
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

	/**
	 * Are we currently on the front page?
	 *
	 * @param WP_Query $q Query instance.
	 * @return bool
	 */
	private function is_showing_page_on_front( $q ) {
		return ( $q->is_home() && ! $q->is_posts_page ) && 'page' === get_option( 'show_on_front' );
	}

	/**
	 * Is the front page a page we define?
	 *
	 * @param int $page_id Page ID.
	 * @return bool
	 */
	private function page_on_front_is( $page_id ) {
		return absint( get_option( 'page_on_front' ) ) === absint( $page_id );
	}
}

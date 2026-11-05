<?php
/**
 * Panel template routing.
 *
 * Decides which template answers the request and which endpoint body renders
 * inside it. All rendering itself is delegated: to {@see Frontend} for the
 * built-in endpoints, and to the theme-overridable templates under `views/`.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Core\Sign_In_Url;
use Hubu\Template_Loader;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Template_Router class.
 */
class Template_Router {

	use Hooker;

	/**
	 * The panel page template an administrator selects in the page editor.
	 */
	public const PAGE_TEMPLATE = 'panel-template.php';

	/**
	 * Endpoint read side.
	 *
	 * @var Endpoint_Service
	 */
	private Endpoint_Service $endpoints;

	/**
	 * Panel query vars.
	 *
	 * @var Query
	 */
	private Query $query;

	/**
	 * Endpoint renderer.
	 *
	 * @var Frontend
	 */
	private Frontend $frontend;

	/**
	 * Theme-overridable loader for `views/`.
	 *
	 * @var Template_Loader
	 */
	private Template_Loader $loader;

	/**
	 * @param Endpoint_Service     $endpoints Endpoint read side.
	 * @param Query                $query     Panel query vars.
	 * @param Frontend             $frontend  Endpoint renderer.
	 * @param Template_Loader|null $loader    Panel template loader.
	 */
	public function __construct(
		Endpoint_Service $endpoints,
		Query $query,
		Frontend $frontend,
		?Template_Loader $loader = null
	) {
		$this->endpoints = $endpoints;
		$this->query     = $query;
		$this->frontend  = $frontend;
		$this->loader    = $loader ?? new Template_Loader( 'panel', 'panel/views' );
	}

	/**
	 * Hook into WordPress.
	 *
	 * @return void
	 */
	public function hooks(): void {
		// Load panel page as a wp custom template.
		$this->filter( 'theme_page_templates', 'add_template', 10, 4 );
		$this->filter( 'template_include', 'load_template' );

		// Answer 404 for an endpoint the side menu hides from this user.
		$this->action( 'template_redirect', 'deny_inaccessible_endpoint' );

		// Load panel content.
		$this->action( 'hubu/panel/content', 'endpoint_content' );

		// Position the endpoint's admin-authored body around that content.
		$this->action( 'hubu/panel/content', 'place_endpoint_body', 1 );

		// Default endpoints.
		$this->action( 'hubu/panel/endpoint/dashboard', 'dashboard' );
		$this->action( 'hubu/panel/endpoint/account', 'account' );
	}

	/**
	 * Offer the panel template in the page editor.
	 *
	 * @param array  $post_templates Templates offered so far.
	 * @param mixed  $wp_theme       Theme object.
	 * @param mixed  $post           Post being edited.
	 * @param string $post_type      Post type.
	 *
	 * @return array
	 */
	public function add_template( $post_templates, $wp_theme, $post, $post_type ) {
		$post_templates[ self::PAGE_TEMPLATE ] = esc_html__( 'UP Panel page', 'hubu-panel' );

		return $post_templates;
	}

	/**
	 * Render the panel in place of the theme's page template.
	 *
	 * @param string $template Template WordPress resolved.
	 *
	 * @return string
	 */
	public function load_template( $template ) {
		// A 404 keeps the theme's 404 template; see deny_inaccessible_endpoint().
		if ( ! $this->is_panel_page() || is_404() ) {
			return $template;
		}

		// The panel is a logged-in area; guests get PHP warnings and can
		// see guest-comment data, so send them to sign in instead — and back
		// to the exact page they asked for, endpoint and query string included.
		if ( ! is_user_logged_in() ) {
			nocache_headers();
			wp_safe_redirect( $this->do_filter( 'panel/login_url', Sign_In_Url::returning_here() ) );
			exit;
		}

		$theme_file = locate_template( [ self::PAGE_TEMPLATE ] );
		if ( $theme_file ) {
			return $theme_file;
		}

		$current = $this->endpoints->find( Panel_Helper::current_endpoint_slug() );

		$data = [
			'url'              => Panel_Helper::get_panel_url(),
			'endpoints'        => $this->endpoints->tree(),
			// Views read this as an array, and have since 0.9.0 — it is part of
			// the theme-override contract (guide R2.5), so the DTO is unwrapped
			// here rather than leaking a new type into every override.
			'current_endpoint' => null === $current ? [] : $current->to_array(),
			'user'             => wp_get_current_user(),
			'template'         => $this->loader,
		];

		/**
		 * Filter the data handed to the panel page template.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $data Template data.
		 */
		$data = (array) $this->do_filter( 'panel/template_data', $data );

		return $this->loader->set_template_data( $data, 'panel' )->get_template_part( 'panel' );
	}

	/**
	 * Turn a request for an endpoint the user may not open into a 404.
	 *
	 * The side menu hides switched-off and role-restricted endpoints, but their
	 * rewrite endpoints stay registered (WooCommerce registers its own, too), so
	 * without this the URL kept rendering. A 404 is what the URL would answer
	 * had the endpoint never existed, and it reveals nothing about it.
	 *
	 * Only an endpoint the URL names is checked: the bare panel URL is the
	 * landing page, and endpoints the panel does not manage (WooCommerce's
	 * `view-order`, …) are left to their owners. Guests are skipped because
	 * {@see load_template()} sends them to sign in.
	 *
	 * @since 1.0.4
	 *
	 * @return void
	 */
	public function deny_inaccessible_endpoint(): void {
		global $wp, $wp_query;

		if ( ! is_user_logged_in() || ! $this->is_panel_page() ) {
			return;
		}

		$matched = $this->match_endpoint( (array) ( $wp->query_vars ?? [] ) );
		if ( null === $matched ) {
			return;
		}

		$endpoint = $this->endpoints->find( (string) $matched[0] );
		if ( null === $endpoint || $this->endpoints->is_accessible( $endpoint, get_current_user_id() ) ) {
			return;
		}

		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Whether the request is for a page using the panel template.
	 *
	 * @return bool
	 */
	private function is_panel_page(): bool {
		return get_page_template_slug() === self::PAGE_TEMPLATE;
	}

	/**
	 * Render the body of whichever endpoint the request addresses.
	 *
	 * @return void
	 */
	public function endpoint_content() {
		global $wp;

		list( $key, $value ) = $this->resolve_endpoint( (array) $wp->query_vars );

		if ( has_action( 'hubu/panel/endpoint/' . $key ) ) {
			$this->do_action( 'panel/endpoint/' . $key, $value );
			return;
		}

		if ( has_action( 'woocommerce_account_' . $key . '_endpoint' ) ) {
			$data = [
				'endpoint' => $key,
				'notices'  => function_exists( 'wc_get_notices' ) ? wc_get_notices() : [],
				'value'    => $value,
			];

			$this->loader->set_template_data( $data, 'woo' )->get_template_part( 'endpoints/woocommerce' );
			return;
		}

		$data = [ 'content' => $this->frontend->render_endpoint_content() ];
		$this->loader->set_template_data( $data, 'endpoint' )->get_template_part( 'endpoints/custom' );
	}

	/**
	 * Hook the endpoint's admin-authored body into the position it asks for.
	 *
	 * Runs at priority 1 on `hubu/panel/content`, before the endpoint itself
	 * renders at priority 10, so `override` can unhook that default.
	 *
	 * @return void
	 */
	public function place_endpoint_body(): void {
		$endpoint = $this->endpoints->find( Panel_Helper::current_endpoint_slug() );
		if ( null === $endpoint ) {
			return;
		}

		switch ( $endpoint->content_position() ) {
			case 'before':
				add_action( 'hubu/panel/content', [ $this->frontend, 'print_endpoint_content' ], 5 );
				break;

			case 'after':
				add_action( 'hubu/panel/content', [ $this->frontend, 'print_endpoint_content' ], 15 );
				break;

			case 'override':
				remove_action( 'hubu/panel/content', [ $this, 'endpoint_content' ] );
				add_action( 'hubu/panel/content', [ $this->frontend, 'print_endpoint_content' ] );
				break;
		}
	}

	/**
	 * The endpoint the current request addresses, with its value.
	 *
	 * Routing lives in {@see Query::match_endpoint()}; this only supplies the
	 * registered keys and the landing endpoint used when a request names none.
	 *
	 * @since 1.0.0
	 *
	 * @param array $query_vars Current `$wp->query_vars`.
	 *
	 * @return array{0:string,1:mixed} Endpoint key and its value.
	 */
	private function resolve_endpoint( array $query_vars ) {
		// No endpoint on the URL: the panel's landing endpoint. Same default
		// Panel_Helper::current_endpoint_slug() returns, kept in one place.
		return $this->match_endpoint( $query_vars ) ?? [ Panel_Helper::current_endpoint_slug(), '' ];
	}

	/**
	 * The endpoint the URL names, or null when it names none.
	 *
	 * @param array $query_vars Current `$wp->query_vars`.
	 *
	 * @return array{0:string,1:mixed}|null Endpoint key and its value.
	 */
	private function match_endpoint( array $query_vars ): ?array {
		return Query::match_endpoint( $query_vars, array_keys( $this->query->get_query_vars() ) );
	}

	/**
	 * Render the dashboard endpoint.
	 *
	 * @return void
	 */
	public function dashboard() {
		$this->frontend->dashboard_endpoint();
	}

	/**
	 * Render the account endpoint.
	 *
	 * @param string $value Sub-value from the URL, e.g. `security`.
	 *
	 * @return void
	 */
	public function account( $value ) {
		$this->frontend->account_endpoint( $value );
	}
}

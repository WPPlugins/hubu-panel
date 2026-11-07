<?php
/**
 * The language of Hubu's own REST and AJAX requests (W-05, spec R10).
 *
 * A panel page in English calls `hubu/v1/...` with fetch. Without help, the
 * REST request has no language of its own: WPML only prefixes the REST root
 * on some setups, and Polylang and TranslatePress not at all (Phase 0 test
 * 0.9). Hubu's frontend code has no single HTTP client (at least eleven
 * scripts set their own nonce header), so instead of changing each one, one
 * tiny inline script tags Hubu's requests with `X-Hubu-Lang`.
 *
 * The server never trusts the header blindly: it must name one of the site's
 * active languages, and it only affects Hubu's own routes and actions. With
 * no valid header the provider's own detection stands; nothing is guessed.
 *
 * Inert unless a multilingual plugin is active: no script, no switch.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Request_Language class.
 */
final class Request_Language {

	/** The request header the inline script sends. */
	public const HEADER = 'X-Hubu-Lang';

	/** Script handle of the inline tagger. */
	public const HANDLE = 'hubu-request-language';

	/**
	 * Per REST callback: whether a language was pushed, innermost last.
	 *
	 * @var bool[]
	 */
	private array $pushed = array();

	/**
	 * Constructor.
	 *
	 * @param Language_Context $context Language context.
	 */
	public function __construct( private Language_Context $context ) {
	}

	/**
	 * Wire WordPress hooks. Cheap: every callback returns at once on a
	 * site without a multilingual plugin.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'rest_request_before_callbacks', array( $this, 'before_rest_callbacks' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( $this, 'after_rest_callbacks' ), 10, 3 );
		add_action( 'admin_init', array( $this, 'switch_for_ajax' ), 0 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ), 1 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ), 1 );
	}

	/**
	 * Enter the requested language before a Hubu REST handler runs.
	 *
	 * @param mixed            $response Response so far (usually null).
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed `$response`, unchanged.
	 */
	public function before_rest_callbacks( $response, $handler, $request ) {
		$pushed = false;

		if ( $request instanceof \WP_REST_Request && self::is_hubu_route( (string) $request->get_route() ) ) {
			$pushed = $this->enter( (string) $request->get_header( 'x_hubu_lang' ) );
		}

		$this->pushed[] = $pushed;

		return $response;
	}

	/**
	 * Leave it again after the handler, also when it failed.
	 *
	 * @param mixed            $response Response.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed `$response`, unchanged.
	 */
	public function after_rest_callbacks( $response, $handler, $request ) {
		if ( array_pop( $this->pushed ) ) {
			$this->context->pop();
		}

		return $response;
	}

	/**
	 * Enter the requested language for a Hubu admin-ajax action. The
	 * request ends with the action, so there is nothing to restore.
	 *
	 * @return void
	 */
	public function switch_for_ajax(): void {
		if ( ! wp_doing_ajax() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing decision; the action itself verifies its nonce.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';

		if ( 0 !== strpos( $action, 'hubu_' ) ) {
			return;
		}

		$header = isset( $_SERVER['HTTP_X_HUBU_LANG'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_HUBU_LANG'] ) ) : '';

		$this->enter( $header );
	}

	/**
	 * Print the tagger before any script can send a request.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		if ( ! $this->context->is_active() ) {
			return;
		}

		// On the front end, only on Hubu's own pages: nothing else on the
		// site gets its fetch/XHR wrapped. wp-admin is all Hubu-adjacent
		// enough (desk, settings) and carries the admin's language.
		if ( ! is_admin() ) {
			$hubu_page = $this->context->pages()->is_current( (int) get_option( 'hubu_panel_page_id' ) )
				|| $this->context->pages()->is_current( (int) get_option( 'hubu_auth_page_id' ) );

			/**
			 * Whether to tag this front-end page's Hubu requests with its language.
			 *
			 * @since 1.1.0
			 *
			 * @param bool $hubu_page True on the panel and auth pages.
			 */
			if ( ! I18n_Hooks::filter( I18n_Hooks::TAG_REQUESTS, $hubu_page ) ) {
				return;
			}
		}

		wp_register_script( self::HANDLE, false, array(), '1.1.0', false );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script( self::HANDLE, self::script( $this->context->current()->code() ) );
	}

	/**
	 * The inline script. Wraps `fetch` and `XMLHttpRequest` (which jQuery and
	 * wp.apiFetch both use) and tags same-origin requests to Hubu's REST
	 * routes or to admin-ajax.php.
	 *
	 * @param string $code Hubu language code.
	 * @return string
	 */
	public static function script( string $code ): string {
		$lang = wp_json_encode( $code );

		return '(function(){var L=' . $lang . ',H=' . wp_json_encode( self::HEADER ) . ';'
			. 'function m(u){try{var a=new URL(String(u),location.href);if(a.origin!==location.origin)return false;'
			. 'return /\/hubu\/v1\//.test(a.pathname)||/^\/hubu\/v1\//.test(a.searchParams.get("rest_route")||"")||/\/admin-ajax\.php$/.test(a.pathname);}catch(e){return false;}}'
			. 'if(window.fetch){var f=window.fetch;window.fetch=function(i,o){var u=typeof i==="string"?i:(i&&i.url)||"";'
			. 'if(m(u)){o=o||{};var h=new Headers(o.headers||(typeof i!=="string"&&i.headers)||{});if(!h.has(H))h.set(H,L);o.headers=h;}'
			. 'return f.call(this,i,o);};}'
			. 'var X=window.XMLHttpRequest&&XMLHttpRequest.prototype;if(X){var op=X.open,sd=X.send;'
			. 'X.open=function(t,u){this.__hubuLang=m(u);return op.apply(this,arguments);};'
			. 'X.send=function(){if(this.__hubuLang){try{this.setRequestHeader(H,L);}catch(e){}}return sd.apply(this,arguments);};}'
			. '})();';
	}

	/**
	 * Whether a REST route belongs to Hubu.
	 *
	 * @param string $route Route, e.g. `/hubu/v1/panel/update-profile`.
	 * @return bool
	 */
	public static function is_hubu_route( string $route ): bool {
		return 0 === strpos( $route, '/hubu/' );
	}

	/**
	 * Enter a language named by a request, if it is one of the site's.
	 *
	 * @param string $code Requested code.
	 * @return bool Whether a switch happened.
	 */
	private function enter( string $code ): bool {
		$code = trim( $code );

		$language = '' !== $code && $this->context->is_active() ? $this->context->language( $code ) : null;

		// A draft language is for admins only.
		if ( null === $language || ( ! $this->context->is_public( $language ) && ! current_user_can( 'manage_options' ) ) ) {
			return false;
		}

		return $this->context->push( $code );
	}
}

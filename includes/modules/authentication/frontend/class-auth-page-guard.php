<?php
/**
 * Auth_Page_Guard — response headers for the auth page, and the reset key
 * kept out of its address.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Frontend
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Authentication\Frontend;

use Hubu\Authentication\Auth_Common;
use Hubu\Authentication\Query;

defined( 'ABSPATH' ) || exit;

/*
 * AUDIT FA-07 / HUBU-16 and FA-09.
 *
 * The auth page is a whole theme page -- `wp_head()` and `wp_footer()` load
 * every analytics tag, chat widget and pixel the site has -- and it was served
 * with none of the headers wp-login.php sends:
 *
 * - it could be framed by another site (clickjacking the sign-in form);
 * - a page cache could store it, with the REST nonce and any values a previous
 *   step handed to it;
 * - and the reset link put the password-reset KEY in its address, where every
 *   third-party script on the page can read `location.href` and where the
 *   `Referer` of every request the page makes can carry it.
 *
 * So, on every auth page: `X-Frame-Options: SAMEORIGIN` (with the CSP
 * equivalent), no caching, and a referrer policy; `no-referrer` on the reset
 * page. And the reset key does what wp-login.php does with it: the link's
 * `key`/`user` are moved into a short-lived, HttpOnly cookie scoped to the
 * page, and the visitor is redirected to the same page without them -- once
 * the cookie has been seen to come back (`stash_reset_key()`); a browser that
 * does not return it keeps the key in the address, as before. The form reads
 * the key back from the cookie (`reset_credentials()`).
 *
 * A THEME THAT RENDERS THE RESET PAGE ITSELF is left alone: its copy of the
 * template may read the key from the address, as the old one did, and
 * redirecting would leave it with no key at all. The headers still apply.
 */

/**
 * Hardens the auth page's responses.
 */
class Auth_Page_Guard {

	/**
	 * The endpoint the reset link opens.
	 */
	public const RESET_ENDPOINT = 'reset-password';

	/**
	 * Cookie name prefix; the site's cookie hash follows, as core's
	 * `wp-resetpass-` cookie does.
	 */
	public const RESET_COOKIE_PREFIX = 'hubu-resetpass-';

	/**
	 * Query argument marking the reload that checks the cookie came back.
	 */
	public const CHECK_ARG = 'hubu-rp';

	/**
	 * Register the hook.
	 *
	 * @return void
	 */
	public function register(): void {
		// Before the signed-in redirect (default priority), so its response is
		// covered too.
		add_action( 'template_redirect', array( $this, 'guard' ), 5 );
	}

	/**
	 * `template_redirect`: send the headers, and move a reset key out of the
	 * address.
	 *
	 * @return void
	 */
	public function guard(): void {
		if ( ! Auth_Common::is_auth_page() ) {
			return;
		}

		$is_reset = self::RESET_ENDPOINT === $this->current_endpoint();

		$this->send_headers( $is_reset );

		if ( $is_reset ) {
			$this->stash_reset_key();
		}
	}

	/**
	 * The key and login the reset form submits.
	 *
	 * From the address (a theme that renders the page itself, or a link that
	 * was not redirected), else from the cookie the link was moved into, else
	 * from the form's own previous submission.
	 *
	 * @return array{key: string, user: string}
	 */
	public static function reset_credentials(): array {
		// phpcs:disable WordPress.Security.NonceVerification -- Read-only: carried into the form, which the REST endpoint verifies against the key.
		$key  = isset( $_GET['key'] ) && is_string( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : '';
		$user = isset( $_GET['user'] ) && is_string( $_GET['user'] ) ? sanitize_text_field( wp_unslash( $_GET['user'] ) ) : '';

		if ( '' === $key || '' === $user ) {
			list( $user, $key ) = self::from_cookie();
		}

		if ( '' === $key || '' === $user ) {
			$key  = isset( $_POST['token'] ) && is_string( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
			$user = isset( $_POST['user'] ) && is_string( $_POST['user'] ) ? sanitize_text_field( wp_unslash( $_POST['user'] ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification

		return array(
			'key'  => $key,
			'user' => $user,
		);
	}

	/**
	 * The reset cookie's name.
	 *
	 * @return string
	 */
	public static function cookie_name(): string {
		return self::RESET_COOKIE_PREFIX . ( defined( 'COOKIEHASH' ) ? COOKIEHASH : md5( home_url( '/' ) ) );
	}

	/**
	 * Send the auth page's headers.
	 *
	 * @param bool $is_reset Whether this is the reset page.
	 * @return void
	 */
	protected function send_headers( bool $is_reset ): void {
		if ( $this->headers_already_sent() ) {
			return;
		}

		$headers = array(
			'X-Frame-Options'         => 'SAMEORIGIN',
			'Content-Security-Policy' => "frame-ancestors 'self'",
			'Referrer-Policy'         => $is_reset ? 'no-referrer' : 'strict-origin-when-cross-origin',
		);

		/**
		 * Filters the security headers the auth page is served with.
		 *
		 * Return an empty value for a header to leave it out -- for example a
		 * site that deliberately shows its sign-in form inside a frame on
		 * another of its own domains.
		 *
		 * @since 1.2.0
		 *
		 * @param array<string, string> $headers  Header name => value.
		 * @param bool                  $is_reset Whether this is the password-reset page.
		 */
		$headers = apply_filters( 'hubu/auth/page_headers', $headers, $is_reset );

		nocache_headers();

		// Page-cache plugins read this; a cached auth page would serve one
		// visitor's nonce and handed-off values to the next.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The page-cache convention, read by every caching plugin.
		}

		foreach ( is_array( $headers ) ? $headers : array() as $name => $value ) {
			if ( is_string( $name ) && is_string( $value ) && '' !== $value && 1 === preg_match( '/^[A-Za-z0-9-]+$/', $name ) ) {
				$this->emit_header( $name . ': ' . str_replace( array( "\r", "\n" ), '', $value ) );
			}
		}
	}

	/**
	 * Move a reset link's key into a cookie and reload the page without it.
	 *
	 * @return void
	 */
	protected function stash_reset_key(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The key IS the credential; it is verified by the REST endpoint, not here.
		if ( ! isset( $_GET['key'], $_GET['user'] ) || ! is_string( $_GET['key'] ) || ! is_string( $_GET['user'] ) ) {
			return;
		}

		$key  = sanitize_text_field( wp_unslash( $_GET['key'] ) );
		$user = sanitize_text_field( wp_unslash( $_GET['user'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( '' === $key || '' === $user || $this->theme_renders_reset_page() ) {
			return;
		}

		/*
		 * The key only leaves the address once the cookie is known to come
		 * back. A browser that blocks cookies -- or anything in between that
		 * drops them -- would otherwise land on a clean page with no key at
		 * all and be told the link is invalid. So:
		 *
		 *     the cookie came back with this key  -> clean address
		 *     first visit                          -> set the cookie, reload
		 *                                             once with CHECK_ARG
		 *     CHECK_ARG and still no cookie        -> render with the key from
		 *                                             the address (the old
		 *                                             behaviour); never again
		 *                                             redirected, so no loop
		 */
		list( $cookie_user, $cookie_key ) = self::from_cookie();

		if ( $cookie_user === $user && hash_equals( $key, $cookie_key ) ) {
			$this->redirect_and_exit( remove_query_arg( array( 'key', 'user', 'action', self::CHECK_ARG ), $this->request_uri() ) );

			return;
		}

		if ( isset( $_GET[ self::CHECK_ARG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A loop guard, not an action.
			return;
		}

		$this->set_cookie( self::cookie_name(), rawurlencode( $user ) . ':' . rawurlencode( $key ), $this->cookie_path() );

		$this->redirect_and_exit( add_query_arg( self::CHECK_ARG, '1', $this->request_uri() ) );
	}

	/**
	 * Whether the active theme renders the reset page from its own template.
	 *
	 * @return bool
	 */
	protected function theme_renders_reset_page(): bool {
		return '' !== locate_template( array( 'auth-template.php', 'hubu/auth/reset-password.php' ) );
	}

	/**
	 * The path the cookie is sent back to: this page only.
	 *
	 * @return string
	 */
	protected function cookie_path(): string {
		$path = (string) wp_parse_url( $this->request_uri(), PHP_URL_PATH );

		return '' !== $path ? $path : '/';
	}

	/**
	 * The address this request was made to, as a path and query.
	 *
	 * @return string
	 */
	protected function request_uri(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return '' !== $uri ? $uri : '/';
	}

	/**
	 * Set the reset cookie.
	 *
	 * @param string $name  Cookie name.
	 * @param string $value Cookie value.
	 * @param string $path  Cookie path.
	 * @return void
	 */
	protected function set_cookie( string $name, string $value, string $path ): void {
		setcookie(
			$name,
			$value,
			array(
				'expires'  => 0,
				'path'     => $path,
				'domain'   => defined( 'COOKIE_DOMAIN' ) && is_string( COOKIE_DOMAIN ) ? COOKIE_DOMAIN : '',
				'secure'   => is_ssl(),
				'httponly' => true,
				// Lax, not Strict: the link is followed from a mail client or a
				// webmail page, and a Strict cookie set in that navigation would
				// not come back on the redirect it answers.
				'samesite' => 'Lax',
			)
		);
	}

	/**
	 * Redirect and stop.
	 *
	 * @param string $location Where to.
	 * @return void
	 */
	protected function redirect_and_exit( string $location ): void {
		wp_safe_redirect( $location );
		exit;
	}

	/**
	 * Send one header.
	 *
	 * @param string $header The header line.
	 * @return void
	 */
	protected function emit_header( string $header ): void {
		header( $header );
	}

	/**
	 * Whether output has started, so headers can no longer be sent.
	 *
	 * @return bool
	 */
	protected function headers_already_sent(): bool {
		return headers_sent();
	}

	/**
	 * Which auth endpoint this request is for.
	 *
	 * @return string
	 */
	protected function current_endpoint(): string {
		global $wp;

		$query_vars = isset( $wp->query_vars ) && is_array( $wp->query_vars ) ? $wp->query_vars : array();

		foreach ( array_keys( (array) apply_filters( 'hubu/auth/get_query_vars', Query::default_query_vars() ) ) as $key ) {
			if ( isset( $query_vars[ $key ] ) ) {
				return (string) $key;
			}
		}

		return 'login';
	}

	/**
	 * The key and login stored in the reset cookie.
	 *
	 * @return array{0: string, 1: string} Login and key, or two empty strings.
	 */
	private static function from_cookie(): array {
		$name = self::cookie_name();

		if ( ! isset( $_COOKIE[ $name ] ) || ! is_string( $_COOKIE[ $name ] ) ) {
			return array( '', '' );
		}

		// Not sanitised whole: `sanitize_text_field()` strips percent-encoded
		// octets, which is what both parts are. Each is decoded, then sanitised.
		$parts = explode( ':', wp_unslash( $_COOKIE[ $name ] ), 2 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitised part by part below.

		if ( 2 !== count( $parts ) ) {
			return array( '', '' );
		}

		return array(
			sanitize_text_field( rawurldecode( $parts[0] ) ),
			sanitize_text_field( rawurldecode( $parts[1] ) ),
		);
	}
}

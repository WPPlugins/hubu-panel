<?php
/**
 * Signed_In_Redirect — a signed-in visitor does not see the sign-in form.
 *
 * @since      1.0.2
 * @package    Hubu
 * @subpackage Hubu\Authentication\Frontend
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Frontend;

use Hubu\Authentication\Application\Login_Handler;
use Hubu\Authentication\Auth_Common;
use Hubu\Authentication\Query;
use Hubu\Core\Redirect_Target;
use Hubu\Panel\Application\Panel_Helper;
use Hubu\Traits\Hooker;
use WP_User;

defined( 'ABSPATH' ) || exit;

/*
 * Somebody already signed in who opens the auth page — from a bookmark, the
 * back button, or a "sign in to continue" link opened in a second tab — is
 * sent on to where a fresh sign-in would have sent them: the `redirect_to`
 * they carried, else the login-redirect setting, else the panel. That answer
 * comes from `Login_Handler::get_redirect_url()`, the same one a completed
 * sign-in uses, so the two can never disagree.
 *
 * WHAT STAYS REACHABLE
 *
 * - The reset-password page: a reset link from an email is a deliberate act,
 *   and WordPress's own wp-login.php lets a signed-in user complete one too.
 * - Previews (the Customizer, a post preview), where an administrator is
 *   looking at the page rather than using it.
 *
 * NO LOOPS
 *
 * A destination that is the auth page itself — a `redirect_to` pointing at the
 * sign-up form, a login-redirect setting pointing at the login page, an auth
 * page that is also the front page — would send the visitor straight back
 * here. Such a destination is skipped in favour of the next one, and when
 * none is left the page simply renders.
 */

/**
 * Sends a signed-in visitor of the auth page on to their destination.
 */
final class Signed_In_Redirect {

	use Hooker;

	/**
	 * Auth endpoints a signed-in visitor may still open.
	 */
	private const STAYS_REACHABLE = array( 'reset-password' );

	/**
	 * Where a completed sign-in lands.
	 *
	 * @var Login_Handler
	 */
	private Login_Handler $login;

	/**
	 * Takes the handler whose answer a completed sign-in uses.
	 *
	 * @param Login_Handler $login Where a completed sign-in lands.
	 */
	public function __construct( Login_Handler $login ) {
		$this->login = $login;
	}

	/**
	 * Redirect when the request is a signed-in visit to the auth page.
	 *
	 * @return void
	 */
	public function maybe_redirect(): void {
		$destination = $this->destination();

		if ( '' === $destination ) {
			return;
		}

		nocache_headers();
		wp_safe_redirect( $destination );
		exit;
	}

	/**
	 * Where this request should go instead of the auth page.
	 *
	 * @return string A URL, or '' to let the page render.
	 */
	public function destination(): string {
		if ( ! is_user_logged_in() || ! Auth_Common::is_auth_page() || is_customize_preview() || is_preview() ) {
			return '';
		}

		$endpoint = $this->current_endpoint();

		if ( in_array( $endpoint, self::STAYS_REACHABLE, true ) ) {
			return '';
		}

		$user = wp_get_current_user();

		if ( ! $user instanceof WP_User ) {
			return '';
		}

		$destination = $this->first_elsewhere(
			array(
				$this->login->get_redirect_url( $user ),
				Panel_Helper::get_panel_url(),
				home_url( '/' ),
			)
		);

		/**
		 * Filter where a signed-in visitor of the auth page is sent.
		 *
		 * Return '' to let the page render instead.
		 *
		 * @since 1.0.2
		 *
		 * @param string  $destination Where they would be sent, or '' for nowhere.
		 * @param WP_User $user        The signed-in user.
		 * @param string  $endpoint    The auth endpoint asked for, e.g. `login`.
		 */
		$destination = $this->do_filter( 'auth/signed_in_redirect_url', $destination, $user, $endpoint );

		return is_string( $destination ) ? $destination : '';
	}

	/**
	 * The first candidate that leads away from the auth page.
	 *
	 * @param string[] $candidates URLs in order of preference.
	 * @return string
	 */
	private function first_elsewhere( array $candidates ): string {
		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== $candidate && ! $this->is_auth_page_url( $candidate ) ) {
				return $candidate;
			}
		}

		return '';
	}

	/**
	 * Whether a URL leads back to the auth page, or to this very request.
	 *
	 * @param string $url A candidate destination.
	 * @return bool
	 */
	private function is_auth_page_url( string $url ): bool {
		if ( self::comparable( $url ) === self::comparable( Redirect_Target::current() ) ) {
			return true;
		}

		$auth_id = Auth_Common::get_auth_page_id();

		if ( $auth_id && url_to_postid( $url ) === $auth_id ) {
			return true;
		}

		// url_to_postid() does not see an endpoint below the page in every
		// permalink setup, so a path under the auth page counts as well.
		$auth_path = self::path( Auth_Common::get_auth_url() );

		return '' !== $auth_path && 0 === strpos( self::path( $url ) . '/', $auth_path . '/' );
	}

	/**
	 * The auth endpoint this request addressed.
	 *
	 * `Query::parse_request()` stores each endpoint under its KEY, whatever
	 * slug a site renamed it to, so the keys are what is looked up here.
	 *
	 * @return string
	 */
	private function current_endpoint(): string {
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
	 * A URL without its fragment or trailing slash, for comparison.
	 *
	 * @param string $url A URL.
	 * @return string
	 */
	private static function comparable( string $url ): string {
		return untrailingslashit( (string) strtok( $url, '#' ) );
	}

	/**
	 * A URL's path without a trailing slash.
	 *
	 * @param string $url A URL.
	 * @return string
	 */
	private static function path( string $url ): string {
		return untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) );
	}
}

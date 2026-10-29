<?php
/**
 * Sign_In_Url — where a guest signs in, and how they come back.
 *
 * @since      1.0.2
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core;

use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/*
 * Anything that turns a guest away — the panel, a deep link to a ticket, a
 * shortcode on a members-only page — has to answer the same two questions:
 * which page signs them in, and how do they get back to what they asked for.
 * Answered once here, so every guard sends guests to the same page and every
 * return trip is judged by the same rules.
 *
 * WHICH PAGE
 *
 * WordPress's own `wp_login_url()` by default, so a site without Hubu's
 * authentication module still works, and a plugin that moves wp-login.php is
 * still honoured. The authentication module, while it is active, offers its
 * own page through `hubu/auth/sign_in_page_url`. Core asks; it does not reach
 * into a module that may be switched off.
 *
 * HOW THEY COME BACK
 *
 * As `redirect_to`, the key the auth flow already carries through every step
 * and judges with `Redirect_Target` when the sign-in completes. The target is
 * validated here too, so a guard can never mint a sign-in link that points
 * somewhere the flow would refuse.
 */

/**
 * The one way to build a sign-in link.
 */
final class Sign_In_Url {

	use Hooker;

	/**
	 * Hooker is an instance trait; this holds the one instance the static
	 * accessors dispatch through.
	 *
	 * @var self|null
	 */
	private static ?self $hooks = null;

	/**
	 * Not constructible: this is a reading, not a collaborator.
	 */
	private function __construct() {
	}

	/**
	 * The sign-in page, returning the visitor to this request's page.
	 *
	 * @since 1.0.2
	 *
	 * @return string
	 */
	public static function returning_here(): string {
		return self::returning_to( Redirect_Target::current() );
	}

	/**
	 * The sign-in page, returning the visitor to a target once signed in.
	 *
	 * @since 1.0.2
	 *
	 * @param string $target Where to go afterwards. Refused targets are dropped.
	 * @return string
	 */
	public static function returning_to( string $target ): string {
		$target = '' === $target ? '' : (string) wp_validate_redirect( $target, '' );

		// Any target already on the page URL is replaced, never doubled: two
		// `redirect_to` parameters leave the destination to whichever one PHP
		// happens to read.
		return Redirect_Target::appended( remove_query_arg( Redirect_Target::KEY, self::page() ), $target );
	}

	/**
	 * The page guests sign in on, without any target.
	 *
	 * @since 1.0.2
	 *
	 * @return string
	 */
	public static function page(): string {
		$default = wp_login_url();

		/**
		 * Filter the page guests are sent to when they must sign in.
		 *
		 * The authentication module returns its own page here. Return a URL
		 * without `redirect_to`; the return target is added afterwards.
		 *
		 * @since 1.0.2
		 *
		 * @param string $url The sign-in page. Default `wp_login_url()`.
		 */
		$page = self::hooks()->do_filter( 'auth/sign_in_page_url', $default );

		return is_string( $page ) && '' !== $page ? $page : $default;
	}

	/**
	 * The lazily built Hooker carrier.
	 *
	 * @return self
	 */
	private static function hooks(): self {
		if ( null === self::$hooks ) {
			self::$hooks = new self();
		}

		return self::$hooks;
	}
}

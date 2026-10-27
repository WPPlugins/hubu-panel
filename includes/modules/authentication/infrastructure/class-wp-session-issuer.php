<?php
/**
 * Wp_Session_Issuer — the one place a WordPress session begins.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Infrastructure;

use Hubu\Authentication\Domain\Auth_Method;
use Hubu\Authentication\Domain\Dto\Account_Summary;
use Hubu\Authentication\Domain\Session_Issuer_Interface;
use Hubu\Response;
use Hubu\Traits\Hooker;
use WP_User;

defined( 'ABSPATH' ) || exit;

/*
 * It replaces four separate mechanisms that had drifted apart:
 *
 *   1. `wp_signon()` in Free's login handler — cookie + `wp_login`, but it
 *      also re-checks the password, which the verifier has already done.
 *   2. `wp_set_auth_cookie()` in Pro's OTP handler — cookie only, no
 *      `wp_login`. This is finding A-14.
 *   3. `Register_Handler::auto_login_user()` — cookie + current user, no
 *      `wp_login`. The audit does not name this one; it is the same defect as
 *      A-14 in a second place, which is the argument for a single issuer
 *      rather than a fix to the OTP path.
 *   4. `User_Repository::login_user()` — the only one that did all of it, and
 *      it was reached from exactly one caller.
 *
 * Four call sites meant four sets of consequences, and no one of them could
 * see the others. Every integration keyed on `wp_login` — analytics, security
 * logs, last-login trackers, membership plugins, the WooCommerce session
 * handoff — silently skipped both OTP logins and registration auto-logins.
 * Nothing was broken enough to be noticed; things simply did not happen.
 *
 * BEHAVIOUR THIS CHANGES, DELIBERATELY, AND WHICH BELONGS IN RELEASE NOTES
 *
 * - `wp_login` now fires for OTP logins and for registration auto-login. That
 *   is the A-14 fix and is listed in ADR-0004's consequences.
 * - The password path now sets the current user for the remainder of the
 *   request. `wp_signon()` does not do that, so a REST request that had just
 *   signed somebody in still reported nobody logged in. The two other paths
 *   already did it; this makes all of them agree.
 * - The password path no longer runs through `wp_signon()`, so the password is
 *   verified once instead of twice. `wp_authenticate()` still runs in
 *   `Password_Verifier`, so the `authenticate` filter chain and
 *   `wp_login_failed` are untouched — those are where security plugins live.
 */

/**
 * Issues sessions the WordPress way, once.
 */
final class Wp_Session_Issuer implements Session_Issuer_Interface {

	use Hooker;

	/**
	 * Log the account in.
	 *
	 * @param Account_Summary $account  The verified account.
	 * @param Auth_Method     $method   How identity was proven.
	 * @param bool            $remember Whether to issue a long-lived cookie.
	 * @return Response
	 */
	public function issue( Account_Summary $account, Auth_Method $method, bool $remember = false ): Response {
		$user_id = $account->id();
		$user    = get_userdata( $user_id );

		// The `wp_login` action's second argument is a WP_User, and listeners
		// read it. Firing the action with anything else would be worse than
		// not firing it, so a session is refused rather than issued half-way.
		if ( ! $user instanceof WP_User ) {
			return Response::error(
				'session_user_missing',
				__( 'Could not start your session', 'hubu-panel' ),
				__( 'The account could not be loaded. Please try again.', 'hubu-panel' )
			);
		}

		$this->do_action( 'auth/before_session_issued', $user_id, $user, $method );

		wp_set_current_user( $user_id );

		/*
		 * The third argument is deliberately omitted.
		 *
		 * WordPress reads `''` as "decide from is_ssl()" and passes anything
		 * else straight through. Passing `false` explicitly therefore did not
		 * mean "default" -- it meant "this cookie is not secure", so on an
		 * HTTPS site the session cookie went out without the Secure
		 * attribute and would be sent over plain HTTP. That was finding A-4,
		 * and having exactly one call site is what stops it recurring.
		 */
		wp_set_auth_cookie( $user_id, $remember );

		/**
		 * Fires when a user signs in, under WordPress core's own name.
		 *
		 * Every plugin that reacts to a login listens here, so a custom login
		 * flow has to fire it — see A-14 for what happens when one does not.
		 *
		 * @param string  $user_login The user's login name.
		 * @param WP_User $user       The user object.
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own action, deliberately fired under core's name.
		do_action( 'wp_login', $user->user_login, $user );

		/**
		 * Fires for every session this module issues, whatever proved identity.
		 *
		 * This is the hook a session-log module subscribes to (ADR-0004
		 * decision 12). Unlike `wp_login` it carries the method, so a listener
		 * can tell a password sign-in from a one-time code without inspecting
		 * the request.
		 *
		 * @since 1.2.0
		 *
		 * @param int         $user_id  The user who signed in.
		 * @param Auth_Method $method   How identity was proven.
		 * @param bool        $remember Whether a long-lived cookie was issued.
		 */
		$this->do_action( 'auth/session_issued', $user_id, $method, $remember );

		return Response::success(
			'session_issued',
			__( 'Signed in', 'hubu-panel' ),
			'',
			array(
				'user_id' => $user_id,
				'method'  => $method->id(),
			)
		);
	}
}

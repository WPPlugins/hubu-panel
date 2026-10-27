<?php
/**
 * Session_Issuer_Interface — one place a session begins.
 *
 * A session used to be created in three places by three mechanisms:
 *
 *   1. `wp_signon()` in Free's login handler, which fires `wp_login`.
 *   2. `wp_set_auth_cookie()` in Pro's OTP handler, which fires nothing.
 *   3. `User_Repository::login_user()`, which does it correctly and which
 *      nothing called.
 *
 * Three mechanisms meant three sets of consequences, and the divergence was
 * invisible from any one of them. Finding A-14 is what it cost: every
 * integration keyed on `wp_login` — analytics, security logs, last-login
 * trackers, membership plugins, the WooCommerce session handoff — silently
 * skipped every OTP login, because the OTP path set a cookie and told nobody.
 * Nothing was broken enough to notice; things just did not happen.
 *
 * One implementation ends that class of bug rather than fixing this instance
 * of it. A new authentication method cannot forget to fire `wp_login`, because
 * firing it is not the method's job.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Domain
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Domain;

use Hubu\Authentication\Domain\Dto\Account_Summary;
use Hubu\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a verified identity into a logged-in session.
 */
interface Session_Issuer_Interface {

	/**
	 * Log the account in.
	 *
	 * The implementation owns everything that must happen for EVERY method:
	 * the auth cookie, the current-user swap, `wp_login`, and the module's own
	 * `hubu/auth/session_issued`. A verifier proves who someone is and stops
	 * there.
	 *
	 * @param Account_Summary $account  The verified account.
	 * @param Auth_Method     $method   How identity was proven. Passed on to
	 *                                  listeners so a session log can record
	 *                                  it, and so a policy can treat a
	 *                                  one-time code differently from a
	 *                                  password.
	 * @param bool            $remember Whether to issue a long-lived cookie.
	 * @return Response Success once the session exists, error if it could not
	 *                  be established.
	 */
	public function issue( Account_Summary $account, Auth_Method $method, bool $remember = false ): Response;
}

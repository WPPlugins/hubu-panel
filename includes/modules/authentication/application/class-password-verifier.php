<?php
/**
 * Password_Verifier — Free's credential verifier.
 *
 * Everything that used to live in `Login_Handler::authenticate_user()`, moved
 * behind `Credential_Verifier_Interface` so the handler no longer knows that
 * passwords are a thing. The two published hooks
 * (`hubu/auth/login_credentials`, `hubu/auth/login_failed`) move with it and
 * fire at the same points with the same arguments.
 *
 * WHY `wp_authenticate()` AND NOT `wp_signon()`
 *
 * `wp_signon()` is `wp_authenticate()` plus a session: it checks the password
 * AND sets the cookie AND fires `wp_login`. Verifying identity and starting a
 * session are two responsibilities, and fusing them is precisely why the OTP
 * path had to start its own session by hand and forgot to fire `wp_login`
 * (A-14). This class checks the password and returns who it belongs to;
 * `Wp_Session_Issuer` decides what a verified identity is worth.
 *
 * `wp_authenticate()` still runs the whole `authenticate` filter chain and
 * still fires `wp_login_failed`, so security plugins, login limiters and
 * two-factor add-ons are unaffected. What is no longer applied is core's
 * `secure_signon_cookie` filter, because the cookie's Secure flag is now left
 * to `is_ssl()` at the single issue site — which is the A-4 fix.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Authentication\Domain\Auth_Method;
use Hubu\Authentication\Domain\Credential_Verifier_Interface;
use Hubu\Authentication\Domain\Dto\Account_Summary;
use Hubu\Authentication\Domain\Dto\Login_Request;
use Hubu\Response;
use Hubu\Traits\Hooker;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Verifies a password against the WordPress user table.
 */
class Password_Verifier implements Credential_Verifier_Interface {

	use Hooker;

	/**
	 * Account lookup, shared with every other collaborator so its cache is
	 * shared too.
	 *
	 * @var User_Lookup_Service
	 */
	protected User_Lookup_Service $user_lookup_service;

	/**
	 * Constructor.
	 *
	 * @param User_Lookup_Service $user_lookup_service Account lookup.
	 */
	public function __construct( User_Lookup_Service $user_lookup_service ) {
		$this->user_lookup_service = $user_lookup_service;
	}

	/**
	 * Which method this verifier implements.
	 *
	 * @return Auth_Method
	 */
	public function method(): Auth_Method {
		return Auth_Method::password( __( 'Password', 'hubu-panel' ) );
	}

	/**
	 * Whether a password could work for this account.
	 *
	 * Always. Every WordPress account has a password column, and an account
	 * with an unusable hash fails at `verify()` with "incorrect password",
	 * which is the correct answer and the one that does not disclose more than
	 * a wrong password already does.
	 *
	 * @param Account_Summary $account The resolved account.
	 * @return bool
	 */
	public function can_verify_for( Account_Summary $account ): bool {
		return true;
	}

	/**
	 * A password is not delivered anywhere.
	 *
	 * @param Account_Summary $account The resolved account.
	 * @return string
	 */
	public function destination_for( Account_Summary $account ): string {
		return '';
	}

	/**
	 * Nothing to prepare: the user already holds their password.
	 *
	 * A method with no preparation step is offered rather than begun, so
	 * `Method_Selector` does not currently route here — see
	 * `Method_Selector::requires_choice()`. The outcome is implemented anyway
	 * because it is the honest answer to the question, and because a selector
	 * with a different policy (a subclass, or a site with password as the only
	 * enabled method and no chooser UI) would need it.
	 *
	 * @param Account_Summary $account The account to prepare for.
	 * @param Login_Request   $request The originating request.
	 * @return Response
	 */
	public function begin( Account_Summary $account, Login_Request $request ): Response {
		return Response::info(
			'password_required',
			__( 'Enter your password', 'hubu-panel' ),
			__( 'Please enter your password to continue.', 'hubu-panel' )
		);
	}

	/**
	 * Check the submitted password and say whose it is.
	 *
	 * @param Login_Request $request The request carrying the credential.
	 * @return Response On success, `data['user_id']` is the verified account.
	 */
	public function verify( Login_Request $request ): Response {
		$user = $this->find_user( $this->identifier_for( $request ) );

		if ( ! $user instanceof WP_User ) {
			/*
			 * Audit FA-04: spend what a password check would have spent, so
			 * the response TIME does not say "no such account" when the
			 * response body no longer does. `wp_hash_password()` costs what
			 * `wp_check_password()` costs on this WordPress, whichever hash
			 * it uses.
			 */
			wp_hash_password( (string) $request->get_password() );

			return Response::error(
				'user_not_found',
				__( 'User not found', 'hubu-panel' ),
				__( 'User not found. Please check your credentials.', 'hubu-panel' )
			);
		}

		$credentials = array(
			'user_login'    => $user->user_login,
			'user_password' => $request->get_password(),
			'remember'      => $request->should_remember(),
		);

		/**
		 * Filter login credentials before authentication.
		 *
		 * @since 1.0.0
		 *
		 * @param array         $credentials Login credentials.
		 * @param WP_User       $user        User object.
		 * @param Login_Request $request     Login request DTO.
		 */
		// Prefixed: the unprefixed "auth/login_credentials" sat in the shared
		// hook namespace, where another plugin could have registered the same
		// name and started rewriting this site's login credentials.
		$credentials = $this->do_filter( 'auth/login_credentials', $credentials, $user, $request );

		// The account-status gate on `wp_authenticate_user` stands aside:
		// the handler that called this asks the same question itself, with
		// the answer it owes the client (audit FA-02).
		$authenticated = Account_Status_Gate::while_hubu_verifies(
			static fn () => wp_authenticate(
				(string) ( $credentials['user_login'] ?? '' ),
				(string) ( $credentials['user_password'] ?? '' )
			)
		);

		if ( is_wp_error( $authenticated ) || ! $authenticated instanceof WP_User ) {
			/**
			 * Action fired when login authentication fails.
			 *
			 * @since 1.0.0
			 *
			 * @param \WP_Error     $error   Authentication error.
			 * @param WP_User       $user    User object.
			 * @param Login_Request $request Login request DTO.
			 */
			$this->do_action( 'auth/login_failed', $authenticated, $user, $request );

			return Response::error(
				'authentication_failed',
				__( 'Authentication failed', 'hubu-panel' ),
				is_wp_error( $authenticated ) ? $authenticated->get_error_message() : ''
			);
		}

		return Response::success(
			'password_verified',
			__( 'Password accepted', 'hubu-panel' ),
			'',
			array( 'user_id' => (int) $authenticated->ID )
		);
	}

	/**
	 * Resolve the identifier the password was submitted with.
	 *
	 * Username first, then email but only when the string actually parses as
	 * one. Phone numbers are deliberately NOT tried here: that is the live
	 * rule, and widening it changes who can sign in, which is finding B-5 and
	 * belongs to the phase that introduces `Identifier_Resolver`. Reproduced
	 * rather than improved on purpose.
	 *
	 * @param string $identifier Username or email address.
	 * @return WP_User|false
	 */
	/**
	 * Which submitted value identifies the account.
	 *
	 * A SEAM, and it exists because of finding B-5. Free's login form offers a
	 * username field, so the username is the identifier and this returns
	 * exactly what the code returned before the seam existed -- no behaviour
	 * change here.
	 *
	 * Pro's form may be configured with a phone field, an email field or
	 * several, and on such a site the identifier is not a username. Overriding
	 * this is how Pro says so, rather than Free growing an opinion about form
	 * configurations it does not ship. See ADR-0004 decision 9: identification
	 * is configuration-driven and independent of which credential follows.
	 *
	 * @param Login_Request $request The validated request.
	 * @return string
	 */
	protected function identifier_for( Login_Request $request ): string {
		return (string) $request->get_username();
	}

	/**
	 * Resolve an identifier to an account.
	 *
	 * Username, then email if the string parses as one, and never a phone
	 * number -- which is finding **B-5**, and is deliberately left as it is
	 * for Free: Free's own login form has no phone field, so widening the
	 * lookup here would change who can sign in on installs that never asked
	 * for it. `protected` so Pro, whose form DOES offer a phone, can widen it
	 * for itself.
	 *
	 * @param string $identifier Whatever `identifier_for()` produced.
	 * @return WP_User|false
	 */
	protected function find_user( string $identifier ) {
		// An address is looked up as an address first (audit FA-05); see
		// `User_Lookup_Service::find_by_login_identifier()`.
		$user = $this->user_lookup_service->find_by_login_identifier( $identifier );

		return $user instanceof WP_User ? $user : false;
	}
}

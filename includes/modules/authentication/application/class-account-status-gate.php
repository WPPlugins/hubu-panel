<?php
/**
 * Account_Status_Gate — the account status, enforced on WordPress's own ways in.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Application
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Authentication\Application;

use Hubu\Authentication\Domain\Account_Status;
use Hubu\Core\User_Meta_Keys;
use Hubu\Helper;
use Hubu\Response;
use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/*
 * AUDIT FA-02 / HUBU-14
 *
 * A locked account (and, with Pro, one still `pending_verification`) was
 * refused only by Hubu's own REST sign-in. `wp-login.php`, XML-RPC and
 * application passwords never asked, and a lock left every session the account
 * already had alive -- so "a locked account cannot sign in, whatever credential
 * it presents" was true of one door out of four.
 *
 * This class asks the same question at the other doors:
 *
 *     wp_authenticate_user                        wp-login.php, XML-RPC, and any
 *                                                 plugin that calls wp_signon()
 *     wp_authenticate_application_password_errors REST / XML-RPC with an
 *                                                 application password
 *     added_user_meta / updated_user_meta         a lock ends existing sessions
 *
 * SAME DECISION, NOT A SECOND ONE. The verdict is the stored status read
 * through `Account_Status`, then the public `hubu/auth/can_user_login` filter --
 * the same two steps `Login_Handler::can_user_login()` takes -- so a site that
 * lets one of its own statuses sign in through that filter is not suddenly
 * refused at wp-login.php.
 *
 * HUBU'S OWN SIGN-IN IS LEFT TO ITSELF. `Password_Verifier` checks a password
 * with `wp_authenticate()`, which runs `wp_authenticate_user` too. The handler
 * that called it then asks the same question with the response it owes the
 * client (and, for Pro's pending accounts, continues them into verification
 * instead of refusing them), so the gate stands aside while Hubu's own
 * verifier is running. See `while_hubu_verifies()`.
 *
 * NO ADMINISTRATOR IS LOCKED OUT BY ACCIDENT. A status nobody chose (a
 * malformed value, which `Account_Status` reads as locked), Pro's
 * `pending_verification`, or a third-party listener refusing everyone does not
 * keep an account that can `manage_options` out of wp-login.php. Only an
 * explicit `locked` -- which the profile screen never lets anyone set on their
 * own account -- applies to administrators too.
 */

/**
 * Applies the account status to WordPress's own authentication.
 */
final class Account_Status_Gate {

	/**
	 * The error code WordPress shows the refusal under.
	 */
	public const ERROR_CODE = 'hubu_account_locked';

	/**
	 * How many of Hubu's own verifications are running.
	 *
	 * A depth rather than a flag, so a nested verification cannot clear it for
	 * the outer one.
	 *
	 * @var int
	 */
	private static int $own_verifications = 0;

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		// Late, so every other `wp_authenticate_user` check (a wrong password,
		// a spam flag) has answered first: a locked account with the wrong
		// password is told its password is wrong, as it would be anyway.
		add_filter( 'wp_authenticate_user', array( $this, 'on_authenticate_user' ), 99, 2 );
		add_action( 'wp_authenticate_application_password_errors', array( $this, 'on_application_password' ), 10, 4 );
		add_action( 'added_user_meta', array( $this, 'on_status_written' ), 10, 4 );
		add_action( 'updated_user_meta', array( $this, 'on_status_written' ), 10, 4 );
	}

	/**
	 * Run Hubu's own credential check with the gate standing aside.
	 *
	 * @template T
	 * @param callable(): T $check The check.
	 * @return T Whatever the check returned.
	 */
	public static function while_hubu_verifies( callable $check ) {
		++self::$own_verifications;

		try {
			return $check();
		} finally {
			--self::$own_verifications;
		}
	}

	/**
	 * `wp_authenticate_user`: refuse an account that may not sign in.
	 *
	 * @param mixed $user     A `WP_User`, or a `WP_Error` from an earlier check.
	 * @param mixed $password The submitted password (unused).
	 * @return mixed The user, or a `WP_Error` refusing it.
	 */
	public function on_authenticate_user( $user, $password = '' ) {
		if ( ! $user instanceof WP_User || self::$own_verifications > 0 ) {
			return $user;
		}

		return $this->refusal_for( $user ) ?? $user;
	}

	/**
	 * `wp_authenticate_application_password_errors`: the same refusal for an
	 * application password.
	 *
	 * @param mixed $error    Core's error bag; adding to it refuses the request.
	 * @param mixed $user     The account the password belongs to.
	 * @param mixed $item     The application password's details (unused).
	 * @param mixed $password The submitted password (unused).
	 * @return void
	 */
	public function on_application_password( $error, $user = null, $item = array(), $password = '' ): void {
		if ( ! $error instanceof WP_Error || ! $user instanceof WP_User ) {
			return;
		}

		$refusal = $this->refusal_for( $user );

		if ( null !== $refusal ) {
			$error->add( $refusal->get_error_code(), $refusal->get_error_message() );
		}
	}

	/**
	 * `added_user_meta` / `updated_user_meta`: a lock ends the account's sessions.
	 *
	 * Without this a lock waited for the cookies to expire -- up to fourteen
	 * days with "remember me". `pending_verification` is left alone: Pro holds
	 * a brand-new account with it, which has no session to end.
	 *
	 * @param mixed $meta_id    Meta row id (unused).
	 * @param mixed $user_id    The account.
	 * @param mixed $meta_key   The key written.
	 * @param mixed $meta_value The value written.
	 * @return void
	 */
	public function on_status_written( $meta_id, $user_id, $meta_key = '', $meta_value = '' ): void {
		if ( User_Meta_Keys::account_status() !== $meta_key || (int) $user_id <= 0 ) {
			return;
		}

		$status = Account_Status::from_meta( $meta_value );

		if ( $status->is_active() || Account_Status::PENDING_VERIFICATION === $status->value() ) {
			return;
		}

		self::end_sessions( (int) $user_id );
	}

	/**
	 * End every session an account has, wherever it was opened.
	 *
	 * @param int $user_id The account.
	 * @return void
	 */
	public static function end_sessions( int $user_id ): void {
		if ( $user_id <= 0 || ! class_exists( 'WP_Session_Tokens' ) ) {
			return;
		}

		$sessions = \WP_Session_Tokens::get_instance( $user_id );

		if ( is_callable( array( $sessions, 'destroy_all' ) ) ) {
			$sessions->destroy_all();
		}

		/**
		 * Fires after every WordPress session of an account was ended: the
		 * account was locked, or its password was reset.
		 *
		 * An add-on that keeps sign-ins of its own (API tokens, remember-me
		 * devices) ends them here too.
		 *
		 * @since 1.2.0
		 *
		 * @param int $user_id The account.
		 */
		do_action( 'hubu/auth/sessions_ended', $user_id );
	}

	/**
	 * Whether this account may sign in, as a refusal or nothing.
	 *
	 * @param WP_User $user The account.
	 * @return WP_Error|null A refusal, or null when it may sign in.
	 */
	public function refusal_for( WP_User $user ): ?WP_Error {
		/**
		 * Filters whether Hubu's account status applies to WordPress's own
		 * sign-in (wp-login.php, XML-RPC, application passwords).
		 *
		 * @since 1.2.0
		 *
		 * @param bool    $enforce Whether to enforce it. Default true.
		 * @param WP_User $user    The account signing in.
		 */
		if ( ! apply_filters( 'hubu/auth/enforce_status_on_core_login', true, $user ) ) {
			return null;
		}

		$status  = Account_Status::from_meta( get_user_meta( (int) $user->ID, User_Meta_Keys::account_status(), true ) );
		$verdict = $status->is_locked() ? $this->locked_response() : true;

		/** This filter is documented in includes/modules/authentication/application/class-login-handler.php */
		$verdict = apply_filters( 'hubu/auth/can_user_login', $verdict, User_Lookup_Service::summarize( $user ), $status );

		$refusal = $this->as_refusal( $verdict );

		if ( null === $refusal ) {
			return null;
		}

		if ( Account_Status::LOCKED !== $status->value() && $this->is_site_administrator( $user ) ) {
			return null;
		}

		return $refusal;
	}

	/**
	 * Read a guard verdict the way `Login_Handler::login_refusal()` reads it.
	 *
	 * Only an explicit refusal refuses: `false`, an error `Response`, or a
	 * response array. Anything else -- including a listener's forgotten
	 * `null` -- means allowed.
	 *
	 * @param mixed $verdict The guard's answer.
	 * @return WP_Error|null
	 */
	private function as_refusal( $verdict ): ?WP_Error {
		if ( $verdict instanceof Response ) {
			if ( $verdict->is_success() ) {
				return null;
			}

			// The site's own lock message when it set one, else the title:
			// the default body ("Please contact the site administrator.")
			// says nothing on its own on wp-login.php.
			$custom = (string) Helper::get_settings( 'general.auth_locked_account_message', '' );
			$text   = ( 'account_locked' === $verdict->get_code() && '' === $custom ) || '' === $verdict->get_message()
				? $verdict->get_title()
				: $verdict->get_message();

			return $this->error( $text );
		}

		if ( false === $verdict || is_array( $verdict ) ) {
			return $this->error( '' );
		}

		return null;
	}

	/**
	 * The refusal WordPress shows.
	 *
	 * Escaped: wp-login.php prints error messages as HTML, and the text may
	 * be the site's own `auth_locked_account_message`.
	 *
	 * @param string $text The reason, or '' for the generic one.
	 * @return WP_Error
	 */
	private function error( string $text ): WP_Error {
		$text = '' !== trim( $text ) ? $text : __( 'This account cannot sign in', 'hubu-panel' );

		return new WP_Error( self::ERROR_CODE, esc_html( $text ) );
	}

	/**
	 * The response Hubu's own sign-in gives a locked account, so a
	 * `hubu/auth/can_user_login` listener sees the same value on every path.
	 *
	 * @return Response
	 */
	private function locked_response(): Response {
		$body = (string) Helper::get_settings( 'general.auth_locked_account_message', '' );

		return Response::error(
			'account_locked',
			__( 'This account cannot sign in', 'hubu-panel' ),
			'' !== $body ? $body : __( 'Please contact the site administrator.', 'hubu-panel' )
		);
	}

	/**
	 * Whether the account administers this site (or the network).
	 *
	 * @param WP_User $user The account.
	 * @return bool
	 */
	private function is_site_administrator( WP_User $user ): bool {
		if ( function_exists( 'is_super_admin' ) && is_super_admin( (int) $user->ID ) ) {
			return true;
		}

		return user_can( $user, 'manage_options' );
	}
}

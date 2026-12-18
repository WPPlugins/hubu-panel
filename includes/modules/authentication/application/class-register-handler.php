<?php
/**
 * Register Handler
 *
 * Handles user registration requests using the new service architecture.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Handlers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Authentication\Domain\Dto\Register_Request;
use Hubu\Authentication\Auth_Common;
use Hubu\Authentication\Auth_Form;
use Hubu\Helper;
use Hubu\Response;
use WP_User;
use Hubu\Authentication\Application\Response_Service;
use Hubu\Authentication\Application\User_Lookup_Service;
use Hubu\Authentication\Application\Validation_Service;
use Hubu\Authentication\Domain\Auth_Method;
use Hubu\Authentication\Domain\Session_Issuer_Interface;
use Hubu\Authentication\Domain\User_Repository_Interface;
use Hubu\Core\Identity\Email_Address;
use Hubu\Core\Identity\Phone_Number;

defined( 'ABSPATH' ) || exit;

/**
 * Register_Handler class.
 *
 * Handles user registration with clean separation of concerns.
 */
class Register_Handler extends Abstract_Auth_Handler {

	/**
	 * Auth form instance.
	 *
	 * @var Auth_Form
	 */
	protected Auth_Form $auth_form;

	/**
	 * The one place a session begins.
	 *
	 * @var Session_Issuer_Interface
	 */
	protected Session_Issuer_Interface $session_issuer;

	/**
	 * Names accounts that arrive without a username. Built on first use.
	 *
	 * @var Username_Generator|null
	 */
	private ?Username_Generator $username_generator = null;

	/**
	 * Constructor.
	 *
	 * @param Response_Service          $response_service     Response service instance.
	 * @param User_Lookup_Service       $user_lookup_service  User lookup service instance.
	 * @param User_Repository_Interface $user_repository      User repository instance.
	 * @param Validation_Service        $validation_service   Validation service instance.
	 * @param Auth_Form                 $auth_form            Auth form instance.
	 * @param Session_Issuer_Interface  $session_issuer       Session issuance.
	 */
	public function __construct(
		Response_Service $response_service,
		User_Lookup_Service $user_lookup_service,
		User_Repository_Interface $user_repository,
		Validation_Service $validation_service,
		Auth_Form $auth_form,
		Session_Issuer_Interface $session_issuer
	) {
		parent::__construct( $response_service, $user_lookup_service, $user_repository, $validation_service );
		$this->auth_form      = $auth_form;
		$this->session_issuer = $session_issuer;
	}

	/**
	 * Handle registration request.
	 *
	 * @param array $request_data Raw request data from form submission.
	 * @return Response Response array with success/error status and message.
	 */
	public function handle( array $request_data ): Response {
		/*
		 * Closed sites refuse before anything else happens.
		 *
		 * `auth_registration_enabled` was registered, given a default and a
		 * dependency, and then read by nobody: turning it off changed
		 * nothing, and the rename in d708431 deliberately left it that way
		 * because wiring it is a behaviour change and that commit was about
		 * names. This is the wiring.
		 *
		 * FIRST, not after validation, because everything below this line is
		 * either a side effect or a disclosure. `check_user_exists()` answers
		 * `username_exists` / `email_exists` / `phone_exists`, which is an
		 * account-enumeration oracle -- useful on a site that wants signups,
		 * and pure leak on one that has closed them. A site with registration
		 * off should not be answering questions about who already has an
		 * account.
		 */
		if ( ! Auth_Common::registration_is_open() ) {
			return $this->response_service->registration_disabled_error();
		}

		// The consent box is required by the form; the server asks as well.
		if ( Auth_Common::registration_consent_missing( $request_data ) ) {
			return $this->response_service->consent_required_warning();
		}

		// Create and validate register request DTO
		$register_request  = new Register_Request( $request_data, $this->validation_service, $this->auth_form );
		$validation_result = $register_request->validate();

		// `true !== …` rather than `is_error()`: a weak password is a WARNING,
		// and asking only about errors is how N-4 let one through to be
		// stopped by a return type instead of a message.
		if ( true !== $validation_result ) {
			return $this->response_service->validation_error( $validation_result );
		}

		$required_fields_check = $register_request->validate_required_fields();
		if ( is_array( $required_fields_check ) ) {
			return $this->response_service->missing_required_fields_warning( $required_fields_check );
		}

		// Check if user already exists
		$user_exists_check = $this->check_user_exists( $register_request );
		if ( $user_exists_check !== true ) {
			return $user_exists_check;
		}

		// Create new user
		$login_generated = $this->login_is_missing( $register_request );
		$user_data       = $this->prepare_user_data( $register_request );

		$user_id = $this->create_account( $user_data, $register_request, $login_generated );

		if ( $user_id instanceof Response && $user_id->is_error() ) {
			// Another account took the number between the uniqueness check and
			// the write (`Phone_Uniqueness` refused it). The repository has
			// already removed the account it could not give the number to, so
			// the answer is the uniqueness check's own.
			if ( User_Repository_Interface::PHONE_TAKEN === $user_id->get_code() ) {
				return $this->response_service->phone_exists_error();
			}

			return $this->response_service->error(
				'user_creation_failed',
				__( 'User creation failed', 'hubu-panel' ),
				$user_id->get_message(),
				$user_id->get_data()
			);
		}

		// A form without a password field gives the account a password its
		// owner never sees. WordPress' own marker says so, and the panel reads
		// it: it does not ask this member for a "current password" before an
		// email or phone change, and clears it once they choose one.
		if ( $register_request->password_was_generated() ) {
			update_user_meta( (int) $user_id, 'default_password_nag', true );
		}

		// Trigger registration hooks
		$this->trigger_registration_hooks( $user_id, $register_request );

		// Auto-login the user if enabled
		if ( $this->should_auto_login() ) {
			$login_result = $this->auto_login_user( $user_id );
			if ( $login_result instanceof Response && $login_result->is_error() ) {
				return $this->response_service->register_success_no_login();
			}
		}

		// The payload goes through, so a `redirect_to` carried all the way
		// from the login step — via the "no account, sign up" hand-off — is
		// where a brand new account lands. That is the longest route the flow
		// takes, and the one that made this feature worth having.
		return $this->response_service->register_success(
			$this->get_redirect_url( null, $register_request->get_raw_data() )
		);
	}

	/**
	 * Whether the registration carries no login name of its own.
	 *
	 * @param Register_Request $register_request The register request DTO.
	 * @return bool
	 */
	protected function login_is_missing( Register_Request $register_request ): bool {
		return '' === trim( (string) $register_request->get_username() );
	}

	/**
	 * The generator that names accounts which arrive without a username.
	 *
	 * Built on first use rather than through the constructor: Pro's handler
	 * extends this one and passes the constructor's arguments through, so a new
	 * parameter would be a break for it. A subclass or test overrides this to
	 * substitute one.
	 *
	 * @return Username_Generator
	 */
	protected function username_generator(): Username_Generator {
		return $this->username_generator ??= new Username_Generator();
	}

	/**
	 * Create the account, naming it again if a generated login was just taken.
	 *
	 * `wp_users.user_login` has no unique index, so the generator's existence
	 * check cannot be the whole guarantee: two sign-ups can pick the same free
	 * name in the same instant and `wp_insert_user()` refuses the second with
	 * `existing_user_login`. When the name was ours to choose, choosing again is
	 * the right answer -- the generator now sees the winner and moves on. A name
	 * the visitor typed is never swapped, so that error is reported as it is.
	 *
	 * @param array<string, mixed> $user_data        Data for `wp_insert_user()`.
	 * @param Register_Request     $register_request The register request DTO.
	 * @param bool                 $login_generated  Whether `user_login` was generated.
	 * @return int|Response User id, or the failure.
	 */
	private function create_account( array $user_data, Register_Request $register_request, bool $login_generated ): int|Response {
		$result  = $this->user_repository->create( $user_data );
		$retries = 2;

		while (
			$login_generated
			&& $result instanceof Response
			&& $result->is_error()
			&& 'existing_user_login' === $result->get_code()
			&& $retries-- > 0
		) {
			$user_data['user_login'] = $this->username_generator()->for_registration(
				$register_request->get_email(),
				$register_request->get_phone()
			);

			$result = $this->user_repository->create( $user_data );
		}

		return $result;
	}

	/**
	 * Prepare user data for registration.
	 *
	 * @param Register_Request $register_request The register request DTO.
	 * @return array User data for registration.
	 */
	protected function prepare_user_data( Register_Request $register_request ): array {
		/*
		 * One name. This read `general.auth_default_role` while the only field
		 * that writes a default role is the one in Setup › Access, so the
		 * setting was ignored and every registration got the hard-coded
		 * fallback. The unit test set the reader's key too, which is why a
		 * green suite proved nothing about it.
		 */
		$register_request->ensure_role( Auth_Common::default_registration_role() );
		$user_data = $register_request->to_user_data();

		/*
		 * A form is allowed to leave the username out, but `wp_insert_user()` is
		 * not: an empty `user_login` is `empty_user_login`, which registration
		 * reported as "User creation failed". Both this handler and Pro's OTP
		 * branch build the account from here, so the name is made here, before
		 * the filter -- an integration sees the login the account will get.
		 *
		 * A name the visitor typed is never replaced.
		 */
		if ( $this->login_is_missing( $register_request ) ) {
			$user_data['user_login'] = $this->username_generator()->for_registration(
				$register_request->get_email(),
				$register_request->get_phone()
			);

			// "u48213907" is a poor thing to greet someone by.
			if ( empty( $user_data['display_name'] ) ) {
				$full_name = trim( (string) ( $user_data['first_name'] ?? '' ) . ' ' . (string) ( $user_data['last_name'] ?? '' ) );

				if ( '' !== $full_name ) {
					$user_data['display_name'] = $full_name;
				}
			}

			/*
			 * Audit FA-20. In the `email` and `phone` modes the login is made
			 * from the address's local part or the number's digits, and
			 * WordPress publishes `user_nicename` -- which defaults to the login
			 * -- in author URLs, `?author=N` redirects and the REST users list.
			 * The login stays what the site chose (people sign in with it); the
			 * public slug of a NEW account is made non-identifying instead.
			 * Existing accounts are not touched.
			 */
			if ( empty( $user_data['user_nicename'] )
				&& Username_Generator::MODE_GENERATED !== Auth_Common::registration_username_mode()
				/**
				 * Filters whether a new account whose username was made from its
				 * email address or phone number gets a non-identifying public
				 * profile slug (`user_nicename`).
				 *
				 * @since 1.2.0
				 *
				 * @param bool $private Whether to. Default true.
				 */
				&& $this->do_filter( 'auth/private_profile_slug', true )
			) {
				$user_data['user_nicename'] = $this->username_generator()->generate();
			}
		}

		$filtered_data = $this->do_filter( 'auth/prepare_user_data', $user_data );

		// Ensure we always return an array
		return is_array( $filtered_data ) ? $filtered_data : $user_data;
	}

	/**
	 * Check if user already exists with provided credentials.
	 *
	 * @param Register_Request $register_request Register request DTO.
	 * @return bool|array True if user doesn't exist, error response array if exists.
	 */
	protected function check_user_exists( Register_Request $register_request ): bool|Response {
		$shadowing = $this->shadowing_refusal( $register_request );

		if ( null !== $shadowing ) {
			return $shadowing;
		}

		// Check username
		if ( $register_request->get_username() ) {
			$user = $this->user_lookup_service->find_by_username( $register_request->get_username() );
			if ( $user ) {
				return $this->response_service->username_exists_error();
			}
		}

		// Check email
		if ( $register_request->get_email() ) {
			$user = $this->user_lookup_service->find_by_email( $register_request->get_email() );
			if ( $user ) {
				return $this->response_service->email_exists_error();
			}
		}

		// Check phone if provided
		if ( $register_request->get_phone() ) {
			$user = $this->user_lookup_service->find_by_phone( $register_request->get_phone() );
			if ( $user ) {
				return $this->response_service->phone_exists_error();
			}
		}

		return true;
	}

	/**
	 * Refuse a username that is somebody else's sign-in identifier.
	 *
	 * AUDIT FA-05 / HUBU-07. WordPress accepts `victim@example.com` as a login
	 * name, and a login name was looked up before an address, so registering
	 * that name captured the victim's sign-in and password recovery. The
	 * lookup now prefers the address; this stops the name being taken at all:
	 *
	 * - a username that is an email address must be the registrant's OWN
	 *   address (a site whose form asks for both may well get the same
	 *   value twice);
	 * - a username that is a phone number must be the registrant's own number
	 *   or a number no account holds. Purely numeric usernames (a national ID,
	 *   a member number) stay allowed -- only one that IS another account's
	 *   phone is refused.
	 *
	 * Generated usernames never reach this: they are made after it, and the
	 * generator keeps them out of both shapes.
	 *
	 * @param Register_Request $register_request Register request DTO.
	 * @return Response|null A refusal, or null when the username is fine.
	 */
	protected function shadowing_refusal( Register_Request $register_request ): ?Response {
		$login = trim( (string) $register_request->get_username() );

		if ( '' === $login ) {
			return null;
		}

		$as_address = Email_Address::try_from( $login );

		if ( null !== $as_address ) {
			$own = Email_Address::try_from( (string) $register_request->get_email() );

			return null !== $own && $own->equals( $as_address ) ? null : $this->invalid_username();
		}

		$as_phone = Phone_Number::try_from( $login );

		if ( null === $as_phone ) {
			return null;
		}

		$own = Phone_Number::try_from( (string) $register_request->get_phone() );

		if ( null !== $own && $own->equals( $as_phone ) ) {
			return null;
		}

		return $this->user_lookup_service->find_by_phone( $as_phone->full() ) instanceof WP_User
			? $this->invalid_username()
			: null;
	}

	/**
	 * The refusal for a username that cannot be used.
	 *
	 * @return Response
	 */
	private function invalid_username(): Response {
		return $this->response_service->field_error(
			'username',
			/* translators: %s: field name. */
			sprintf( __( 'The %s field has an invalid format.', 'hubu-panel' ), __( 'Username', 'hubu-panel' ) )
		);
	}

	/**
	 * Trigger registration hooks.
	 *
	 * @param int              $user_id          Created user ID.
	 * @param Register_Request $register_request Register request DTO.
	 * @return void
	 */
	protected function trigger_registration_hooks( int $user_id, Register_Request $register_request ): void {
		/**
		 * Action fired before user registration.
		 *
		 * @since 1.0.0
		 *
		 * @param Register_Request $register_request Register request DTO.
		 */
		$this->do_action( 'auth/before_register', $register_request );

		/**
		 * Action fired after user registration.
		 *
		 * @since 1.0.0
		 *
		 * @param int             $user_id          Created user ID.
		 * @param Register_Request $register_request Register request DTO.
		 */
		$this->do_action( 'auth/after_register', $user_id, $register_request );

		/**
		 * Legacy hook for backward compatibility.
		 *
		 * @deprecated Use hubu_auth_after_register instead.
		 *
		 * @param int $user_id Created user ID.
		 */
		$this->do_action( 'auth/user_register', $user_id );
	}

	/**
	 * Check if auto-login is enabled.
	 *
	 * @return bool True if auto-login is enabled.
	 */
	protected function should_auto_login(): bool {
		/**
		 * Filter to enable/disable auto-login after registration.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $auto_login Whether to auto-login user after registration.
		 */
		return $this->do_filter( 'auth/register_auto_login', true );
	}

	/**
	 * Auto-login user after registration.
	 *
	 * @param int $user_id User ID to login.
	 * @return bool|Response True on success, Response on failure.
	 */
	protected function auto_login_user( int $user_id ): bool|Response {
		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return Response::error(
				'user_not_found',
				__( 'User not found for auto-login.', 'hubu-panel' )
			);
		}

		/*
		 * Through the issuer, not by hand.
		 *
		 * This method used to set the cookie and the current user itself and
		 * fire no `wp_login`, so every integration keyed on that action --
		 * analytics, security logs, last-login trackers, membership plugins,
		 * the WooCommerce session handoff -- silently skipped every account
		 * created through registration. That is the same defect the audit
		 * filed as A-14 against the OTP path, in a second place it does not
		 * name, which is the argument for one issuer rather than two fixes.
		 *
		 * It also passed `is_ssl()` as the third argument where the issuer
		 * omits it. Both are correct today; only one of them cannot be turned
		 * into A-4 by a later edit.
		 */
		$session = $this->session_issuer->issue(
			User_Lookup_Service::summarize( $user ),
			Auth_Method::registration( __( 'Registration', 'hubu-panel' ) ),
			false
		);

		if ( ! $session->is_success() ) {
			return $session;
		}

		/**
		 * Action fired after auto-login.
		 *
		 * @since 1.0.0
		 *
		 * @param WP_User $user Logged in user.
		 */
		$this->do_action( 'auth/register_auto_login_success', $user );

		return true;
	}

	/**
	 * Get redirect URL after successful registration.
	 *
	 * @param WP_User|null        $user         Registered user (if auto-login enabled).
	 * @param array<string,mixed> $request_data The step's own payload, so a
	 *                                          `redirect_to` that arrived in a
	 *                                          JSON body is not lost.
	 * @return string Redirect URL.
	 */
	public function get_redirect_url( ?WP_User $user = null, array $request_data = array() ): string {
		$redirect_url = $this->get_default_redirect_url( 'general.auth_registration_redirect_enabled', 'general.auth_registration_redirect_url.url', $user, $request_data );

		/**
		 * Filter registration redirect URL.
		 *
		 * @since 1.0.0
		 *
		 * @param string       $redirect_url Redirect URL.
		 * @param WP_User|null $user         Registered user.
		 */
		return $this->do_filter( 'auth/register_redirect_url', $redirect_url, $user );
	}
}

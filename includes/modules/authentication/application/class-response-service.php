<?php
/**
 * Response_Service — the module's catalogue of named outcomes.
 *
 * WHAT THIS CLASS STOPPED DOING
 *
 * It used to build the wire body: an associative array, escaped, with the
 * envelope keys written out by hand in twenty places. That made it a second
 * place the wire contract was defined, and the audit's A-18 is the bill for
 * that — four mutually incompatible shapes came out of these methods, one of
 * which had no `success` key at all.
 *
 * It now returns `Hubu\Response`. The edge is the only layer that produces a
 * body, through `Rest_Helper::respond()` (R3.27, R3.29), and there is exactly
 * one definition of the envelope: `Response::to_array()`.
 *
 * What is left is worth keeping and is not about the wire at all: one place
 * that owns the ~20 (code, title, body) triples this module answers with, so
 * a message is not retyped slightly differently in three handlers, and one
 * place the published `auth/*_response` filters fire from.
 *
 * TWO FIXES ARE INVISIBLE UNLESS NAMED
 *
 * 1. `success()` used to hard-code `code => 'success'`, discarding the machine
 *    key of every successful outcome. `otp_created` reached the browser as
 *    `success`, leaving the client nothing to branch on but translated text —
 *    which R3.31 forbids for good reason. The code is now a required argument.
 *
 * 2. `esc_html()` is gone from every builder. Escaping belongs at output, not
 *    at the point an outcome is described: applying it here double-encoded any
 *    display name containing an apostrophe, so "O'Brien" reached the page as
 *    "O&amp;#039;Brien" (A-22). JSON needs no HTML escaping; the consumer
 *    escapes when it renders.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Core\Redirect_Target;
use Hubu\Core\User_Meta_Keys;
use Hubu\Response;
use Hubu\Traits\Hooker;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the authentication module's outcomes.
 */
class Response_Service {

	use Hooker;

	/**
	 * Response types.
	 */
	const TYPE_SUCCESS = 'success';
	const TYPE_ERROR   = 'error';
	const TYPE_WARNING = 'warning';
	const TYPE_INFO    = 'info';

	/**
	 * Common response codes.
	 */
	const CODE_SUCCESS                 = 'success';
	const CODE_EMPTY_FORM              = 'empty_form';
	const CODE_INVALID_USER            = 'invalid_user';
	const CODE_INVALID_PASSWORD        = 'invalid_password';
	const CODE_INVALID_TOKEN           = 'invalid_token';
	const CODE_USER_EXISTS             = 'user_exists';
	const CODE_INTERNAL_ERROR          = 'internal_error';
	const CODE_VALIDATION_FAILED       = 'validation_failed';
	const CODE_MISSING_REQUIRED_FIELDS = 'missing_required_fields';
	const CODE_RATE_LIMITED            = 'rate_limited';

	// -- The four generic builders ----------------------------------------

	/**
	 * A successful outcome.
	 *
	 * `$code` is REQUIRED and is the fix for A-18's fourth row: this method
	 * used to write `code => 'success'` regardless of what had actually
	 * succeeded, so a client could not tell "you are signed in" from "a code
	 * has been issued" without reading a translated sentence.
	 *
	 * @param string $code  Stable snake_case machine key for the outcome.
	 * @param string $title Short, translated headline.
	 * @param string $body  Translated detail, may be empty.
	 * @param array  $data  Payload, merged at the top level of the envelope.
	 * @return Response
	 */
	public function success( string $code, string $title, string $body = '', array $data = array() ): Response {
		return Response::success( $code, $title, $body, $data );
	}

	/**
	 * A failed outcome.
	 *
	 * @param string $code  Stable snake_case machine key.
	 * @param string $title Short, translated headline.
	 * @param string $body  Translated detail, may be empty.
	 * @param array  $data  Payload, merged at the top level of the envelope.
	 * @return Response
	 */
	public function error( string $code, string $title, string $body = '', array $data = array() ): Response {
		return Response::error( $code, $title, $body, $data );
	}

	/**
	 * An outcome the user must act on, but which is not a failure of the
	 * request — a duplicate email, a missing field.
	 *
	 * @param string $code  Stable snake_case machine key.
	 * @param string $title Short, translated headline.
	 * @param string $body  Translated detail, may be empty.
	 * @param array  $data  Payload, merged at the top level of the envelope.
	 * @return Response
	 */
	public function warning( string $code, string $title, string $body = '', array $data = array() ): Response {
		return Response::warning( $code, $title, $body, $data );
	}

	/**
	 * A step in a flow: the request succeeded and something else has to
	 * happen next (R3.32).
	 *
	 * @param string $code  Stable snake_case machine key.
	 * @param string $title Short, translated headline.
	 * @param string $body  Translated detail, may be empty.
	 * @param array  $data  Payload, merged at the top level of the envelope.
	 * @return Response
	 */
	public function info( string $code, string $title, string $body = '', array $data = array() ): Response {
		return Response::info( $code, $title, $body, $data );
	}

	// -- Named outcomes ----------------------------------------------------

	/**
	 * One of the module's standard errors, by code.
	 *
	 * @param string $error_type One of the `CODE_*` constants.
	 * @return Response
	 */
	public function common_error( string $error_type ): Response {
		switch ( $error_type ) {
			case self::CODE_EMPTY_FORM:
				return $this->error(
					self::CODE_EMPTY_FORM,
					__( 'Complete the form', 'hubu-panel' ),
					__( 'Form data not provided.', 'hubu-panel' )
				);

			case self::CODE_INVALID_USER:
				return $this->error(
					self::CODE_INVALID_USER,
					__( 'User not found!', 'hubu-panel' ),
					__( 'If you have not registered, please sign-up first', 'hubu-panel' )
				);

			case self::CODE_INVALID_PASSWORD:
				return $this->error(
					self::CODE_INVALID_PASSWORD,
					__( 'Password is wrong!', 'hubu-panel' ),
					__( 'If you do not remember the password, click Forgot password', 'hubu-panel' )
				);

			case self::CODE_INVALID_TOKEN:
				return $this->error(
					self::CODE_INVALID_TOKEN,
					__( 'Access denied!', 'hubu-panel' ),
					__( 'Please use the link sent and do not change it', 'hubu-panel' )
				);

			case self::CODE_USER_EXISTS:
				return $this->warning(
					self::CODE_USER_EXISTS,
					__( 'User already exists!', 'hubu-panel' ),
					__( 'If you are a member of the site, please sign in', 'hubu-panel' )
				);

			case self::CODE_INTERNAL_ERROR:
				return $this->error(
					self::CODE_INTERNAL_ERROR,
					__( 'An error has occurred!', 'hubu-panel' ),
					__( 'Please contact the system administrator', 'hubu-panel' )
				);

			case self::CODE_RATE_LIMITED:
				return $this->error(
					self::CODE_RATE_LIMITED,
					__( 'Too many attempts!', 'hubu-panel' ),
					__( 'Please wait before trying again', 'hubu-panel' )
				);

			default:
				return $this->error(
					self::CODE_INTERNAL_ERROR,
					__( 'Unknown error', 'hubu-panel' ),
					__( 'An unknown error occurred', 'hubu-panel' )
				);
		}
	}

	/**
	 * A validation failure, with the field-level detail preserved.
	 *
	 * @param Response|array $validation_error What the validator answered.
	 * @return Response
	 */
	public function validation_error( $validation_error ): Response {
		/*
		 * Any non-successful outcome, not only an error.
		 *
		 * This asked `is_error()`, and a weak password is a WARNING -- so it
		 * fell past this branch, past the array branch, and into the fallback
		 * that embeds the object under `validation_error` and loses the
		 * message. The user was told "Validation failed." and nothing else
		 * (N-2's sibling, and part of what made N-4 hard to see).
		 *
		 * The TYPE is preserved rather than flattened to `error`: a warning is
		 * something the user can fix, and R3.30 maps the two differently.
		 */
		if ( $validation_error instanceof Response && ! $validation_error->is_success() ) {
			$builder = $validation_error->is_warning() ? 'warning' : 'error';

			return $this->{$builder}(
				self::CODE_VALIDATION_FAILED,
				$validation_error->get_title() ?: __( 'Validation failed', 'hubu-panel' ),
				$validation_error->get_message(),
				array( 'validation_errors' => $validation_error->get_data() )
			);
		}

		if ( is_array( $validation_error ) ) {
			return $this->error(
				self::CODE_VALIDATION_FAILED,
				__( 'Validation failed', 'hubu-panel' ),
				'',
				array( 'validation_errors' => $validation_error )
			);
		}

		return $this->error(
			self::CODE_VALIDATION_FAILED,
			__( 'Validation failed', 'hubu-panel' ),
			'',
			array( 'validation_error' => $validation_error )
		);
	}

	/**
	 * "A code is on its way; go and type it."
	 *
	 * THIS IS THE ONE A-18 SHAPE THAT WAS NOT AN ENVELOPE AT ALL. It shipped
	 * `multiple: true`, no `success` key, its real payload buried two levels
	 * deep under `actions.inputs`, and — the detail that gives the game away —
	 * an `auth_by` that was a one-element array holding a comma-joined string:
	 *
	 *     'auth_by' => array( implode( ',', array_keys( $inputs_data ) ) )
	 *
	 * so a client wanting to know the channels had to split a string out of an
	 * array of length one. Alongside it sat fixed `email` and `phone` keys,
	 * which is why adding a third channel would have been an envelope change.
	 *
	 * It is now a conformant `info` outcome (R3.32) whose destinations are a
	 * LIST. A fourth channel costs nothing.
	 *
	 * @param string                           $purpose      `login`, `register` or `reset`.
	 * @param string                           $token        The server-issued verification token.
	 * @param array<int, array<string,string>> $destinations `[{channel, destination}]`, destination MASKED.
	 * @param string                           $redirect_url Where the client should go next.
	 * @return Response
	 */
	/**
	 * The `redirect_to` payload entry, when there is one to carry.
	 *
	 * Every step of a multi-step flow has to hand this on or the destination
	 * is lost the moment the browser moves to the next page — which is the
	 * whole of the feature. One helper so the three step responses cannot
	 * disagree about the key's name or about whether an empty value belongs in
	 * the envelope.
	 *
	 * ABSENT WHEN EMPTY, deliberately: a `redirect_to` of `''` in the envelope
	 * is a client carrying an empty string forward and eventually navigating
	 * to the current page.
	 *
	 * Distinct from `redirect_url`, which is where the FLOW goes next — the
	 * two-steps page, the sign-up page. This is where the USER goes when the
	 * flow is done. Two different questions, and answering both with one key
	 * is what would make a hand-off overwrite the destination.
	 *
	 * @param string $redirect_to The validated target, or ''.
	 * @return array<string,string>
	 */
	private function carried_redirect_to( string $redirect_to ): array {
		return Redirect_Target::carried( $redirect_to );
	}

	public function two_steps_response( string $purpose, string $token, array $destinations, string $redirect_url = '', string $redirect_to = '' ): Response {
		return $this->info(
			'two_steps',
			__( 'Verification code sent', 'hubu-panel' ),
			__( 'Enter the code we just sent you.', 'hubu-panel' ),
			array(
				'purpose'      => $purpose,
				'token'        => $token,
				'destinations' => $destinations,
				'redirect_url' => $redirect_url,
			) + $this->carried_redirect_to( $redirect_to ) + array()
		);
	}

	/**
	 * "Which of these ways would you like to prove who you are?"
	 *
	 * Was `{code:'select_method', type:'action', password:bool, otp:bool}` —
	 * two booleans named after the two methods that existed, so a third one
	 * could not be offered without changing the contract, and with no
	 * `success` key for a client to branch on.
	 *
	 * @param array<int, array<string,string>> $methods `[{id, label, destination}]`.
	 * @return Response
	 */
	public function select_method_response( array $methods, string $redirect_to = '' ): Response {
		/*
		 * One way in is not a choice. An account that can only use a password
		 * (the site has codes off, or the account has nowhere to receive one)
		 * was still told "Choose how to sign in. Select one of the options
		 * below." above a lone password field. Say what is true instead.
		 */
		$only_password = 1 === count( $methods ) && 'password' === ( $methods[0]['id'] ?? '' );

		return $this->info(
			'select_method',
			$only_password ? __( 'Enter your password', 'hubu-panel' ) : __( 'Choose how to sign in', 'hubu-panel' ),
			$only_password ? __( 'Type your password to sign in.', 'hubu-panel' ) : __( 'Select one of the options below.', 'hubu-panel' ),
			array( 'methods' => $methods ) + $this->carried_redirect_to( $redirect_to )
		);
	}

	/**
	 * "No such account — sign up instead", carrying the submitted values
	 * forward so the sign-up form arrives pre-filled.
	 *
	 * The code changes from `register` to `account_not_found`, because
	 * `register` named what the CLIENT should do next rather than what the
	 * server found, and a code is the stable key a client branches on.
	 * `redirect_url` already says where to go.
	 *
	 * Disclosing that no account exists is a ratified product decision, not an
	 * oversight: the sign-up funnel depends on it, and throttling is the
	 * control that makes it safe (ADR-0004 decision 10).
	 *
	 * @param array<string,string> $identifier   The submitted identifier fields.
	 * @param string               $redirect_url The sign-up page.
	 * @return Response
	 */
	public function account_not_found_response( array $identifier, string $redirect_url = '', string $redirect_to = '' ): Response {
		return $this->info(
			'account_not_found',
			__( 'You should register', 'hubu-panel' ),
			__( 'We could not find an account for those details.', 'hubu-panel' ),
			array(
				'identifier'   => $identifier,
				'redirect_url' => $redirect_url,
			) + $this->carried_redirect_to( $redirect_to ) + array()
		);
	}

	/**
	 * One or more required fields were not submitted.
	 *
	 * @param array<int,string> $fields Human-readable field labels.
	 * @return Response
	 */
	public function missing_required_fields_warning( array $fields ): Response {
		$fields = array_values( $fields );

		if ( 1 === count( $fields ) ) {
			$message = sprintf(
				/* translators: %s: Field name */
				__( 'The %s field is required.', 'hubu-panel' ),
				reset( $fields )
			);
		} else {
			/*
			 * FINDING N-44. This built the sentence with
			 * `$last = array_pop( $fields )`, which MUTATES `$fields` -- and
			 * the mutated array is what went into the payload below. So
			 * `missing_fields` always dropped the last missing field: two
			 * missing fields shipped one, three shipped two.
			 *
			 * Pinned as a known defect in Phase 7 and deferred as "belongs
			 * with the other message defects"; the browser verification put it
			 * back in view, with the live body reading "The First Name and Last
			 * Name fields are required" beside `missing_fields: ["First Name"]`.
			 *
			 * A client highlighting the inputs from that array never highlights
			 * the last one, so the user fills in the field it marked,
			 * resubmits, and is told the same thing about a field nothing
			 * points at.
			 *
			 * Invisible with exactly one missing field, which is the common
			 * case and the reason it survived: that branch does not pop.
			 *
			 * `$labels` is a copy, so the payload keeps every field.
			 */
			$labels = $fields;
			$last   = array_pop( $labels );

			$message = sprintf(
				/* translators: 1: Comma-separated list of fields, 2: Last field name */
				__( 'The %1$s and %2$s fields are required.', 'hubu-panel' ),
				implode( ', ', $labels ),
				$last
			);
		}

		return $this->warning(
			self::CODE_MISSING_REQUIRED_FIELDS,
			__( 'Missing required fields', 'hubu-panel' ),
			$message,
			array( 'missing_fields' => $fields )
		);
	}

	/**
	 * The privacy-policy box was not ticked.
	 *
	 * One answer for both plugins' handlers, so the wording (and its
	 * translation) lives in Free's text domain once, whichever branch asked.
	 *
	 * @return Response
	 */
	public function consent_required_warning(): Response {
		return $this->missing_required_fields_warning( array( __( 'Privacy policy & terms', 'hubu-panel' ) ) );
	}

	// -- Login -------------------------------------------------------------

	/**
	 * A completed sign-in.
	 *
	 * @param WP_User $user         The account that signed in.
	 * @param string  $redirect_url Where to send them.
	 * @return Response
	 */
	public function login_success( WP_User $user, string $redirect_url ): Response {
		$response = $this->success(
			'login_success',
			__( 'Login successful!', 'hubu-panel' ),
			/* translators: %s: display name of the logged-in user. */
			sprintf( __( 'Welcome back, %s', 'hubu-panel' ), $user->display_name ),
			array(
				'redirect_url' => $redirect_url,
				'user'         => array(
					'ID'           => $user->ID,
					'display_name' => $user->display_name,
					'user_email'   => $user->user_email,
				),
			)
		);

		/**
		 * Filter the login success outcome.
		 *
		 * The payload is a `Hubu\Response`, not an array. It used to be the
		 * wire body, which made every listener a second place the envelope was
		 * defined; a listener now changes the OUTCOME and the edge still owns
		 * the body.
		 *
		 * @since 1.0.0
		 *
		 * @param Response $response The outcome.
		 * @param WP_User  $user     The authenticated user.
		 */
		return $this->as_response( $this->do_filter( 'auth/login_success_response', $response, $user ), $response );
	}

	/**
	 * No account matched the identifier.
	 *
	 * @return Response
	 */
	public function login_invalid_user(): Response {
		return $this->error(
			self::CODE_INVALID_USER,
			__( 'User not found!', 'hubu-panel' ),
			__( 'If you have not registered, please sign-up first', 'hubu-panel' )
		);
	}

	/**
	 * The account exists and the password was wrong.
	 *
	 * @return Response
	 */
	public function login_invalid_password(): Response {
		return $this->error(
			self::CODE_INVALID_PASSWORD,
			__( 'Password is wrong!', 'hubu-panel' ),
			__( 'If you do not remember the password, click Forgot password', 'hubu-panel' )
		);
	}

	// -- Registration ------------------------------------------------------

	/**
	 * The account was created and signed in.
	 *
	 * @param string $redirect_url Where to send them.
	 * @return Response
	 */
	public function register_success( string $redirect_url ): Response {
		$response = $this->success(
			'register_success',
			__( 'Registration successful!', 'hubu-panel' ),
			__( 'Welcome! Your account has been created successfully.', 'hubu-panel' ),
			array( 'redirect_url' => $redirect_url )
		);

		/**
		 * Filter the registration success outcome.
		 *
		 * @since 1.0.0
		 *
		 * @param Response $response The outcome.
		 */
		return $this->as_response( $this->do_filter( 'auth/register_success_response', $response ), $response );
	}

	/**
	 * The account was created but auto-login is off or failed.
	 *
	 * @return Response
	 */
	public function register_success_no_login(): Response {
		$response = $this->success(
			'register_success_no_login',
			__( 'Registration successful!', 'hubu-panel' ),
			__( 'Your account has been created. Please check your email for login instructions.', 'hubu-panel' )
		);

		/**
		 * Filter the registration-without-login success outcome.
		 *
		 * @since 1.0.0
		 *
		 * @param Response $response The outcome.
		 */
		return $this->as_response( $this->do_filter( 'auth/register_success_no_login_response', $response ), $response );
	}

	/**
	 * The site is not accepting new accounts.
	 *
	 * An `error`, not a `warning`: a warning is defined on this class as
	 * something the user must act on -- a duplicate email, a missing field --
	 * and there is no version of this form the visitor could fill in that
	 * would succeed. Nothing they did is wrong.
	 *
	 * The body deliberately does not say WHEN registration might reopen or
	 * why it is closed; the admin who turned the switch off is the only one
	 * who knows, and guessing on their behalf in a translated string is worse
	 * than saying less.
	 *
	 * @since 3.2.0
	 *
	 * @return Response
	 */
	public function registration_disabled_error(): Response {
		return $this->error(
			'registration_disabled',
			__( 'Registration is closed', 'hubu-panel' ),
			__( 'This site is not accepting new accounts at the moment.', 'hubu-panel' )
		);
	}

	/**
	 * That username is taken.
	 *
	 * @return Response
	 */
	public function username_exists_error(): Response {
		return $this->warning(
			'username_exists',
			__( 'Username already exists!', 'hubu-panel' ),
			__( 'Sorry, that username already exists, choose another one', 'hubu-panel' )
		);
	}

	/**
	 * That email address is taken.
	 *
	 * @return Response
	 */
	public function email_exists_error(): Response {
		return $this->warning(
			'email_exists',
			__( 'Email already exists!', 'hubu-panel' ),
			__( 'If you are a member of the site, please sign in', 'hubu-panel' )
		);
	}

	/**
	 * That phone number is taken.
	 *
	 * @return Response
	 */
	public function phone_exists_error(): Response {
		return $this->warning(
			'phone_exists',
			__( 'Phone number already exists!', 'hubu-panel' ),
			__( 'If you are a member of the site, please sign in', 'hubu-panel' )
		);
	}

	/**
	 * The sign-up form carried none of the unique fields.
	 *
	 * NOTE: no production caller. Kept because the sign-up flow ought to
	 * answer this and does not (see the Phase 7 findings), so deleting it
	 * would remove the answer as well as the gap.
	 *
	 * @return Response
	 */
	public function unique_field_required_error(): Response {
		return $this->warning(
			'unique_field_required',
			__( 'No unique field provided!', 'hubu-panel' ),
			__( 'You must enter at least one of the unique registration fields', 'hubu-panel' )
		);
	}

	/**
	 * One named field is invalid.
	 *
	 * NOTE: no production caller either — and it is the ONLY firing site of
	 * the published `auth/field_labels` filter, so deleting it would silently
	 * make that hook dead in the way A-16 was.
	 *
	 * @param string $field_name    The field's machine name.
	 * @param string $error_message Why it is invalid, translated.
	 * @return Response
	 */
	public function field_error( string $field_name, string $error_message ): Response {
		return $this->warning(
			'field_error',
			/* translators: %s: field label. */
			sprintf( __( 'The %s is invalid', 'hubu-panel' ), $this->get_field_label( $field_name ) ),
			$error_message,
			array( 'field' => $field_name )
		);
	}

	// -- Password recovery -------------------------------------------------

	/**
	 * The password was changed.
	 *
	 * @param string $redirect_url Where to send them next; '' for nowhere.
	 * @return Response
	 */
	public function reset_success( string $redirect_url = '' ): Response {
		/*
		 * FINDING N-51, reported from a real site: after a successful reset
		 * the page said "Password reset successfully" and STAYED THERE.
		 *
		 * Both clients redirect on `response.success && response.redirect_url`
		 * — and this response carried no `redirect_url`, so there was nothing
		 * to redirect to. The user is left on a reset form holding the
		 * password they just set, with no way onward but the "Back to login"
		 * link.
		 *
		 * Its sibling `forgot_success()` has always taken one. The two success
		 * responses of one flow disagreeing about whether a flow has a next
		 * step is the whole defect; the sentence below was never the problem.
		 *
		 * Optional, and empty means "no redirect": a caller that has nowhere
		 * particular to send somebody must be able to say so, and a `''`
		 * dropped into the envelope would have the client navigate to the
		 * current page.
		 */
		$data = '' === $redirect_url ? array() : array( 'redirect_url' => $redirect_url );

		$response = $this->success(
			'reset_success',
			__( 'Password reset successfully', 'hubu-panel' ),
			__( 'Your password has been updated successfully.', 'hubu-panel' ),
			$data
		);

		/**
		 * Filter the password-reset success outcome.
		 *
		 * @since 1.0.0
		 *
		 * @param Response $response The outcome.
		 */
		return $this->as_response( $this->do_filter( 'auth/reset_success_response', $response ), $response );
	}

	/**
	 * A recovery email is on its way.
	 *
	 * @param string $redirect_url Where to send them.
	 * @return Response
	 */
	public function forgot_success( string $redirect_url ): Response {
		$response = $this->success(
			'forgot_success',
			__( 'Reset email sent!', 'hubu-panel' ),
			__( 'Reset email sent to your email please check it.', 'hubu-panel' ),
			array(
				'redirect_url' => $redirect_url,
				'wait'         => 3000,
			)
		);

		/**
		 * Filter the forgot-password success outcome.
		 *
		 * @since 1.0.0
		 *
		 * @param Response $response The outcome.
		 */
		return $this->as_response( $this->do_filter( 'auth/forgot_success_response', $response ), $response );
	}

	/**
	 * The reset key is missing, expired or has been tampered with.
	 *
	 * @return Response
	 */
	public function reset_invalid_key(): Response {
		return $this->error(
			self::CODE_INVALID_TOKEN,
			__( 'Access denied!', 'hubu-panel' ),
			__( 'Please use the link sent and do not change it', 'hubu-panel' )
		);
	}

	/**
	 * The reset link names an account that cannot be reset.
	 *
	 * @return Response
	 */
	public function reset_invalid_user(): Response {
		return $this->error(
			self::CODE_INVALID_USER,
			__( 'User not found!', 'hubu-panel' ),
			__( 'Invalid user for password reset.', 'hubu-panel' )
		);
	}

	/**
	 * No account matched the identifier on the recovery form.
	 *
	 * @return Response
	 */
	public function forgot_invalid_user(): Response {
		return $this->error(
			self::CODE_INVALID_USER,
			__( 'User not found!', 'hubu-panel' ),
			__( 'If you have not registered, please sign-up first', 'hubu-panel' )
		);
	}

	// -- Helpers -----------------------------------------------------------

	/**
	 * Keep a filter's return value if it is still an outcome, else fall back.
	 *
	 * The `auth/*_response` filters are public API, and a listener that
	 * returns the wrong type must not be able to turn a successful sign-in
	 * into a `TypeError` on the way out — which is finding N-19, in a second
	 * place. A callback that forgets to return gets ignored, not obeyed.
	 *
	 * @param mixed    $filtered What the filter returned.
	 * @param Response $fallback The outcome that was passed to it.
	 * @return Response
	 */
	private function as_response( $filtered, Response $fallback ): Response {
		return $filtered instanceof Response ? $filtered : $fallback;
	}

	/**
	 * Human-readable label for a field name.
	 *
	 * @param string $field_name The field's machine name.
	 * @return string
	 */
	private function get_field_label( string $field_name ): string {
		$labels = $this->do_filter(
			'auth/field_labels',
			array(
				'username'              => __( 'Username', 'hubu-panel' ),
				'email'                 => __( 'Email', 'hubu-panel' ),
				'password'              => __( 'Password', 'hubu-panel' ),
				User_Meta_Keys::phone() => __( 'Phone number', 'hubu-panel' ),
				'first_name'            => __( 'First name', 'hubu-panel' ),
				'last_name'             => __( 'Last name', 'hubu-panel' ),
			)
		);

		return is_array( $labels ) && isset( $labels[ $field_name ] )
			? (string) $labels[ $field_name ]
			: ucfirst( str_replace( '_', ' ', $field_name ) );
	}
}

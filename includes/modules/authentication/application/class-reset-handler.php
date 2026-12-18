<?php

/**
 * Reset Handler
 *
 * Handles password reset and forgot password requests using the new service architecture.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Handlers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Authentication\Domain\Dto\Reset_Request;
use Hubu\Helper;
use Hubu\Notification\Notifier;
use Hubu\Response;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Reset_Handler class.
 *
 * Handles password reset and forgot password requests with clean separation of concerns.
 */
class Reset_Handler extends Abstract_Auth_Handler {

	/**
	 * Handle reset/forgot password request.
	 *
	 * @param array $request_data Raw request data from form submission.
	 * @return Response Response array with success/error status and message.
	 */
	public function handle( array $request_data ): Response {
		// Create and validate reset request DTO
		$reset_request     = new Reset_Request( $request_data, $this->validation_service );
		$validation_result = $reset_request->validate();

		if ( $validation_result instanceof Response && ! $validation_result->is_success() ) {
			return $validation_result;
		}

		// Handle based on request type
		if ( $reset_request->get_type() === 'reset' ) {
			return $this->handle_password_reset( $reset_request );
		} else {
			return $this->handle_forgot_password( $reset_request );
		}
	}

	/**
	 * Handle password reset with key and new password.
	 *
	 * @param Reset_Request $reset_request Reset request DTO.
	 * @return array Response array.
	 */
	private function handle_password_reset( Reset_Request $reset_request ): Response {
		// Verify reset key
		$key_check = $this->user_repository->verify_reset_key(
			$reset_request->get_reset_key(),
			$reset_request->get_reset_user()
		);

		if ( $key_check instanceof Response && $key_check->is_error() ) {
			return $this->response_service->reset_invalid_key();
		}

		/*
		 * The account the KEY was issued to, as `check_password_reset_key()`
		 * returned it (audit FA-16). A second, cached lookup by the submitted
		 * login could only ever disagree with it.
		 */
		$user = $key_check instanceof WP_User
			? $key_check
			: $this->user_lookup_service->find_by_username( $reset_request->get_reset_user() );

		if ( ! $user instanceof WP_User ) {
			return $this->response_service->reset_invalid_user();
		}

		$new_password = $reset_request->get_password();

		/*
		 * WordPress's own reset events, fired as core's `reset_password()`
		 * fires them (audit FA-16): security and audit plugins hear about a
		 * Hubu reset, and core's `wp_password_change_notification()` -- hooked
		 * to `after_password_reset` -- tells the administrator, as it does for
		 * a reset made on wp-login.php.
		 */
		do_action( 'password_reset', $user, $new_password ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own action.

		// Update password
		$password_update = $this->user_repository->update_password( $user->ID, $new_password );
		if ( $password_update instanceof Response && $password_update->is_error() ) {
			return $this->response_service->error(
				'password_update_failed',
				__( 'Password update failed', 'hubu-panel' ),
				$password_update->get_message(),
				$password_update->get_data()
			);
		}

		do_action( 'after_password_reset', $user, $new_password ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own action.

		// The new password already invalidates every cookie (their hash
		// fragment changes); this also removes the stored session tokens, so
		// whoever knew the old password is not left with a session either.
		Account_Status_Gate::end_sessions( (int) $user->ID );

		// Trigger hooks
		$this->trigger_password_reset_hooks( $user );

		// The login page, so a completed reset lands somewhere useful (N-51).
		// `forgot_success()` has always been given this; the reset half was
		// not, and the page simply stopped.
		return $this->response_service->reset_success( $this->get_login_redirect_url() );
	}

	/**
	 * Handle forgot password request - send reset email.
	 *
	 * `protected`, and a SEAM. Everything narrow about Free's recovery is
	 * either in the DTO's validation or in `find_user_for_reset()`, and both
	 * are things Pro overrides — Pro's recovery form is built from
	 * `auth_password_reset_fields`, so its identifier may be an email address or a
	 * phone number.
	 *
	 * Pro therefore validates with its own DTO and calls THIS, rather than
	 * `handle()`, which would re-validate through Free's `Reset_Request` and
	 * refuse a phone twice over — once for `empty_username` and once for the
	 * username PATTERN, which has no `+` in it (finding N-1).
	 *
	 * @param Reset_Request $reset_request Reset request DTO.
	 * @return Response
	 */
	protected function handle_forgot_password( Reset_Request $reset_request ): Response {
		// Find user by identifier
		$user = $this->find_user_for_reset( $reset_request->get_identifier() );
		if ( $user instanceof Response && $user->is_error() ) {
			return $this->response_service->error(
				'user_lookup_failed',
				__( 'User lookup failed', 'hubu-panel' ),
				$user->get_message(),
				$user->get_data()
			);
		}

		if ( ! $user ) {
			// Audit FA-04: the answer an existing account gets, and nothing
			// sent, so this form cannot be used to test who is registered.
			return $this->discloses_unknown_accounts()
				? $this->response_service->forgot_invalid_user()
				: $this->response_service->forgot_success( $this->get_login_redirect_url() );
		}

		// Generate and send reset email
		$email_result = $this->send_reset_email( $user );
		if ( $email_result instanceof Response && $email_result->is_error() ) {
			return $this->response_service->error(
				'email_send_failed',
				__( 'Email sending failed', 'hubu-panel' ),
				$email_result->get_message(),
				$email_result->get_data()
			);
		}

		// Trigger hooks
		$this->trigger_forgot_password_hooks( $user );

		return $this->response_service->forgot_success( $this->get_login_redirect_url() );
	}

	/**
	 * Find user for password reset by username or email.
	 *
	 * @param string $identifier Username or email.
	 * @return WP_User|Response|null User object, Response on error, null if not found.
	 */
	protected function find_user_for_reset( string $identifier ): WP_User|Response|null {
		/*
		 * An address is looked up as an address first, then as a login name
		 * (audit FA-05): a login name equal to somebody else's address must not
		 * capture that person's recovery link. A non-address is a login name
		 * only -- `find_by_email()` would answer it with a truthy
		 * `invalid_email` Response (N-8), which is why the lookup service
		 * never asks it.
		 */
		$user = $this->user_lookup_service->find_by_login_identifier( $identifier );

		// Anything that is not an account is "not found" to a recovery form: it
		// must not say more than that about why.
		if ( ! $user instanceof WP_User ) {
			return null;
		}

		/*
		 * FINDING N-50, a latent TypeError on the most ordinary failure there
		 * is. `find_by_username()` and `find_by_email()` are documented
		 * `WP_User|false|Response` -- `false` meaning "no such account" -- and
		 * this method is declared `WP_User|Response|null`. So `false` was
		 * returned against a type that does not include it, and somebody
		 * typing an email address that is not registered got an HTTP 500
		 * instead of a refusal.
		 *
		 * The same shape as the wrong-number TypeError in
		 * `Pro_Login_Handler::resolve_account()`: `false` and `Response` are
		 * two different answers and only the `Response` half was ever
		 * considered.
		 *
		 * `null` is what the signature already promises for "not found", and
		 * `handle_forgot_password()` treats it identically -- `if ( ! $user )`
		 * -- so nothing downstream changes.
		 */
		return $user;
	}

	/**
	 * Send password reset email to user.
	 *
	 * Returns the notification module's own Response verbatim. It already
	 * distinguishes "sent", "partially sent", "scheduled" and every failure
	 * mode with a proper code and message, so re-deriving a coarser result
	 * here would only throw that detail away — the predecessor did exactly
	 * that, collapsing a rich Response into a bool and then inventing a
	 * generic `email_send_failed` error from it.
	 *
	 * @param WP_User $user User object.
	 * @return Response Success or error, as reported by the notification module.
	 */
	protected function send_reset_email( WP_User $user ): Response {
		/*
		 * The account as WordPress holds it NOW, not as Hubu's lookup cache
		 * remembered it (audit FA-08): a reset link must go to the current
		 * address, never to one the account changed away from minutes ago.
		 */
		$current = get_userdata( (int) $user->ID );
		$user    = $current instanceof WP_User ? $current : $user;

		// Generate reset key
		$reset_key = $this->user_repository->generate_password_reset_key( $user->ID );
		if ( $reset_key instanceof Response && $reset_key->is_error() ) {
			return $reset_key;
		}

		// Generate reset link
		$reset_link = $this->generate_reset_link( $user, $reset_key );

		// Prepare email data. The body is no longer carried here — it is the
		// registered `auth_password_reset_email` template, declared on
		// hubu/notification/templates by Hubu\Authentication\Authentication.
		$email_data = [
			'to'        => $user->user_email,
			'variables' => [
				'link'    => $reset_link,
				'subject' => Helper::get_settings( 'general.email_reset_pass_title', __( 'Password Reset', 'hubu-panel' ) ),
			],
		];

		/**
		 * Filter reset email data before sending.
		 *
		 * SHAPE CHANGED in 1.1.0. The array no longer carries a `message` key:
		 * the body now comes from the registered `auth_password_reset_email`
		 * notification template (declared on `hubu/notification/templates` by
		 * Hubu\Authentication\Authentication) and is editable in the
		 * notification settings panel. A callback that writes
		 * `$email_data['message']` therefore has NO effect on what is sent.
		 *
		 * That is deliberately not honoured rather than quietly re-supported:
		 * routing a filtered `message` back in as literal content would
		 * reintroduce the content-vs-template ambiguity the notification
		 * rebuild removed, and would mean two different places could each
		 * claim to own the body. Instead, a callback that touches the key gets
		 * a `_doing_it_wrong()` notice naming the template that superseded it —
		 * emitted ONLY when a callback actually set `message`, so a
		 * well-behaved integrator never sees it.
		 *
		 * `to` and `variables` ARE honoured. `to` used to be computed here and
		 * then thrown away (the builder hard-coded the user's address), which
		 * is the same lie in miniature; a callback may now redirect the
		 * recipient. Anything else the callback adds is ignored.
		 *
		 * @since 1.0.0
		 * @since 1.0.0 `message` removed — see above. `to` is now actually used.
		 *
		 * @param array   $email_data Email data array: `to` (string) and `variables` (array).
		 * @param WP_User $user       User object.
		 * @param string  $reset_key  Reset key.
		 */
		$filtered = $this->do_filter( 'auth/reset_email_data', $email_data, $user, $reset_key );

		$email_data = self::reconcile_reset_email_data( $email_data, $filtered );

		// Event name is `password_reset`, not `user_registered`. The old name
		// was simply wrong, and it was load-bearing: the email channel
		// derives its fallback subject from the event, so a password reset
		// went out titled "[Site] User Registered".
		//
		// dispatch() returns a Hubu\Response — never a bool, and never throws
		// for a business problem — so it is returned as-is. The caller
		// already tests `instanceof Response && is_error()`.
		return Notifier::trigger( 'password_reset' )
			->to( $email_data['to'] )
			->template( 'auth_password_reset_email' )
			->with( $email_data['variables'] )
			->via( [ 'email' ] )
			->user( $user->ID )
			->dispatch();
	}

	/**
	 * Reduce whatever `auth/reset_email_data` returned back to the two keys
	 * this handler actually consumes, warning about the one that silently
	 * stopped working.
	 *
	 * Private and static so it can be exercised directly — the surrounding
	 * handler needs four collaborating services and a WP_User, and a
	 * shape-drift warning that is only reachable through a full password-reset
	 * round trip is a warning nobody can prove still fires.
	 *
	 * @param array $before Data as this handler built it.
	 * @param mixed $after  Whatever the filter returned — a callback may return anything.
	 * @return array{to: string, variables: array}
	 */
	private static function reconcile_reset_email_data( array $before, $after ): array {
		if ( ! is_array( $after ) ) {
			return $before;
		}

		// Only a callback can have introduced this key — the handler never
		// sets it — so its presence is proof that someone is still writing a
		// body that no longer reaches the mailer.
		if ( array_key_exists( 'message', $after ) && ! array_key_exists( 'message', $before ) ) {
			self::warn_reset_email_key_superseded( 'message', 'auth_password_reset_email' );
		}

		$to = $before['to'];
		if ( isset( $after['to'] ) && is_string( $after['to'] ) && '' !== trim( $after['to'] ) ) {
			$to = trim( $after['to'] );
		}

		$variables = $before['variables'];
		if ( isset( $after['variables'] ) && is_array( $after['variables'] ) ) {
			$variables = $after['variables'];
		}

		return [
			'to'        => $to,
			'variables' => $variables,
		];
	}

	/**
	 * Tell whoever owns the callback that the key they set is dead, and what
	 * replaced it.
	 *
	 * `_doing_it_wrong()` is the WordPress-native channel for this: it surfaces
	 * as a PHP notice under WP_DEBUG and fires `doing_it_wrong_run`, which
	 * logging plugins already listen to. Guarded by function_exists() so the
	 * unit runner (which never boots WordPress) can load this class.
	 *
	 * @param string $key         The dead array key.
	 * @param string $template_id Notification template that owns the body now.
	 * @return void
	 */
	private static function warn_reset_email_key_superseded( string $key, string $template_id ): void {
		if ( ! function_exists( '_doing_it_wrong' ) ) {
			return;
		}

		_doing_it_wrong(
			'hubu/auth/reset_email_data',
			sprintf(
				/* translators: 1: filter array key, 2: notification template id. */
				esc_html__(
					'A callback set $email_data[\'%1$s\'], which is no longer read. The password-reset email body now comes from the "%2$s" notification template (filter it on hubu/notification/templates, or edit it in the notification settings panel).',
					'hubu-panel'
				),
				esc_html( $key ),
				esc_html( $template_id )
			),
			'1.1.0'
		);
	}

	/**
	 * Generate password reset link.
	 *
	 * @param WP_User $user      User object.
	 * @param string  $reset_key Reset key.
	 * @return string Reset link URL.
	 */
	protected function generate_reset_link( WP_User $user, string $reset_key ): string {
		$base_url   = $this->get_reset_page_url();
		$user_login = rawurlencode( $user->user_login );

		$reset_url = add_query_arg(
			[
				'action' => 'rp',
				'key'    => $reset_key,
				'user'   => $user_login,
			],
			$base_url
		);

		/**
		 * Filter reset link URL.
		 *
		 * @since 1.0.0
		 *
		 * @param string  $reset_url Reset URL.
		 * @param WP_User $user      User object.
		 * @param string  $reset_key Reset key.
		 */
		return $this->do_filter( 'auth/reset_link_url', $reset_url, $user, $reset_key );
	}

	/**
	 * Trigger password reset hooks.
	 *
	 * @param WP_User $user User object.
	 * @return void
	 */
	protected function trigger_password_reset_hooks( WP_User $user ): void {
		/**
		 * Action fired after password reset.
		 *
		 * @since 1.0.0
		 *
		 * @param WP_User $user User object.
		 */
		$this->do_action( 'auth/after_password_reset', $user );

		/**
		 * Legacy hook for backward compatibility.
		 *
		 * @deprecated Use hubu_auth_after_password_reset instead.
		 *
		 * @param WP_User $user User object.
		 */
		$this->do_action( 'auth/after_reset_password', $user );
	}

	/**
	 * Trigger forgot password hooks.
	 *
	 * @param WP_User $user User object.
	 * @return void
	 */
	protected function trigger_forgot_password_hooks( WP_User $user ): void {
		/**
		 * Action fired after forgot password email sent.
		 *
		 * @since 1.0.0
		 *
		 * @param WP_User $user User object.
		 */
		$this->do_action( 'auth/after_forgot_password', $user );

		/**
		 * Legacy hook for backward compatibility.
		 *
		 * @deprecated Use hubu_auth_after_forgot_password instead.
		 *
		 * @param WP_User $user User object.
		 */
		$this->do_action( 'auth/after_forgot_password', $user );
	}

	/**
	 * Get redirect URL after successful password reset.
	 *
	 * @return string Redirect URL.
	 */
	public function get_reset_redirect_url(): string {
		return $this->get_login_page_url();
	}

	/**
	 * Get redirect URL after forgot password email sent.
	 *
	 * @return string Redirect URL.
	 */
	public function get_forgot_redirect_url(): string {
		$reset_page_url = $this->get_reset_page_url();
		return add_query_arg( 'step', 'check-email', $reset_page_url );
	}
}

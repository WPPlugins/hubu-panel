<?php
/**
 * Base Service class.
 *
 * Provides common functionality for all services.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Authentication\Application\Rate_Limiter;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\User_Meta_Keys;
use Hubu\Response;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Base_Service abstract class.
 */
abstract class Base_Service {

	use Hooker;

	/**
	 * The limiter action current-password checks count against.
	 */
	protected const PASSWORD_THROTTLE_ACTION = 'panel_password';

	/**
	 * Create a success outcome.
	 *
	 * @param string $title Success title.
	 * @param string $body  Success message body.
	 * @param array  $data  Payload, merged at the top level of the envelope.
	 *
	 * @return Response
	 */
	protected function success_response( $title, $body, $data = [] ): Response {
		return Response::success( 'success', $title, $body, $data );
	}

	/**
	 * Create an error outcome.
	 *
	 * @param string $code Error code — the stable machine key the frontend
	 *                     branches on, and what maps to the HTTP status.
	 * @param string $title Error title.
	 * @param string $body  Error message body.
	 * @param array  $data  Payload, merged at the top level of the envelope.
	 *
	 * @return Response
	 */
	protected function error_response( $code, $title, $body, $data = [] ): Response {
		return Response::error( $code, $title, $body, $data );
	}

	/**
	 * Create a warning outcome.
	 *
	 * @param string $code  Warning code.
	 * @param string $title Warning title.
	 * @param string $body  Warning message body.
	 * @param array  $data  Payload, merged at the top level of the envelope.
	 *
	 * @return Response
	 */
	protected function warning_response( $code, $title, $body, $data = [] ): Response {
		return Response::warning( $code, $title, $body, $data );
	}

	/**
	 * Check if user is logged in and get current user ID.
	 *
	 * @return int|false User ID if logged in, false otherwise.
	 */
	protected function get_current_user_id() {
		$user_id = get_current_user_id();

		if ( ! $user_id ) {
			return false;
		}

		return $user_id;
	}

	/**
	 * Validate that the user is logged in.
	 *
	 * @return Response|true True if user is logged in, error outcome otherwise.
	 */
	protected function validate_user_logged_in() {
		if ( ! $this->get_current_user_id() ) {
			return $this->error_response(
				'not_logged_in',
				esc_html__( 'Authentication Required', 'hubu-panel' ),
				esc_html__( 'You must be logged in to perform this action.', 'hubu-panel' )
			);
		}

		return true;
	}

	/**
	 * Check the member's current password, throttled.
	 *
	 * Asked before a password change and before an email or phone change that
	 * is saved at once. Without a limit, a hijacked session could guess the
	 * password at REST speed (security audit FP-07). The authentication
	 * module's limiter keeps the count, per account and per address; the
	 * allowance is `hubu/auth/rate_limit` for `panel_password`.
	 *
	 * @param int    $user_id  The account.
	 * @param string $password What the member typed.
	 * @return Response|true True when it matches, an error outcome otherwise.
	 */
	protected function check_current_password( int $user_id, string $password ) {
		$limiter = $this->password_limiter();
		$subject = 'user:' . $user_id;

		if ( ! $limiter->attempt( self::PASSWORD_THROTTLE_ACTION, $subject ) ) {
			return $this->error_response(
				'rate_limited',
				esc_html__( 'Too many attempts!', 'hubu-panel' ),
				esc_html__( 'Please wait before trying again', 'hubu-panel' )
			);
		}

		if ( '' === $password || ! $this->password_matches( $user_id, $password ) ) {
			return $this->error_response(
				'invalid_current_password',
				esc_html__( 'Invalid Password', 'hubu-panel' ),
				esc_html__( 'Your current password is incorrect.', 'hubu-panel' )
			);
		}

		$limiter->reset( self::PASSWORD_THROTTLE_ACTION, $subject );

		return true;
	}

	/**
	 * Whether a password is the account's. A seam, so a test can answer it.
	 *
	 * @param int    $user_id  The account.
	 * @param string $password Plain password.
	 * @return bool
	 */
	protected function password_matches( int $user_id, string $password ): bool {
		$user = get_userdata( $user_id );

		return is_object( $user ) && wp_check_password( $password, (string) $user->user_pass, $user_id );
	}

	/**
	 * The limiter for current-password checks. A seam, so a test can count.
	 *
	 * @return Rate_Limiter
	 */
	protected function password_limiter(): Rate_Limiter {
		return new Rate_Limiter();
	}

	protected function forms_standard_naming(): array {
		$names = [
			'firstname'    => 'first_name',
			'lastname'     => 'last_name',
			'username'     => 'user_login',
			'email'        => 'user_email',
			'password'     => 'user_pass',
			'display-name' => 'display_name',
			'nicename'     => 'user_nicename',
			'description'  => 'nickname',
			'url'          => 'user_url',
			'role'         => 'user_role',
			'phone'        => User_Meta_Keys::phone(),
		];
		return $this->do_filter( 'panel/fields_standard_naming', $names );
	}

	/**
	 * Sanitize field value based on field type.
	 *
	 * @param mixed  $value Field value to sanitize.
	 * @param string $type Field type.
	 * @param array  $field_config Additional field configuration.
	 * @return mixed Sanitized value.
	 */
	protected function sanitize_field_value( $value, $type, $field_config = [] ) {
		if ( empty( $value ) && $value !== '0' ) {
			return '';
		}

		switch ( $type ) {
			case 'email':
				return sanitize_email( $value );

			case 'url':
				return esc_url_raw( $value );

			case 'phone':
				// Sanitising only — whether these three parts add up to a
				// phone number is Phone_Number's decision, made once, further
				// down the call chain. The part names come from the value
				// object so the shape has one spelling.
				//
				// Every array shape is now sanitised part-wise, not just one
				// carrying 'full'. An array without it used to fall through to
				// sanitize_text_field(), which returns '' for an array — so
				// the parts were DISCARDED before anything got to judge them,
				// and Profile_Service would then read that '' as "the user
				// cleared their number" and delete a stored one. Keeping the
				// parts is what lets the decision be made where it belongs.
				if ( is_array( $value ) ) {
					return [
						Phone_Number::PART_FULL    => sanitize_text_field( $value[ Phone_Number::PART_FULL ] ?? '' ),
						Phone_Number::PART_MAIN    => sanitize_text_field( $value[ Phone_Number::PART_MAIN ] ?? '' ),
						Phone_Number::PART_COUNTRY => sanitize_text_field( $value[ Phone_Number::PART_COUNTRY ] ?? '' ),
					];
				}
				// Handle phone as string (legacy format)
				return sanitize_text_field( $value );

			case 'textarea':
				return sanitize_textarea_field( $value );

			case 'number':
				return is_numeric( $value ) ? (int) $value : 0;

			case 'text':
			case 'password':
			default:
				return sanitize_text_field( $value );
		}
	}
}

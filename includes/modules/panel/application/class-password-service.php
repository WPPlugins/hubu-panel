<?php
/**
 * Password Service class.
 *
 * Handles user password changes.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Logger;
use Hubu\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Password_Service class.
 */
class Password_Service extends Base_Service {

	/**
	 * Update user password.
	 *
	 * @param array $params Password data.
	 * @return Response Outcome of the use-case.
	 */
	public function update_password( $params ): Response {
		// Validate user is logged in
		$user_validation = $this->validate_user_logged_in();
		if ( $user_validation !== true ) {
			return $user_validation;
		}

		// Validate and sanitize input parameters
		$password_data = $this->normalize_password_params( $params );

		if ( ! $password_data ) {
			return $this->error_response(
				'empty_form',
				esc_html__( 'Complete the form', 'hubu-panel' ),
				esc_html__( 'Password form data not provided.', 'hubu-panel' )
			);
		}

		// Get current user
		$current_user_id = (int) $this->get_current_user_id();

		// Verify current password, throttled (security audit FP-07).
		$password_check = $this->check_current_password( $current_user_id, (string) $password_data['current_password'] );
		if ( true !== $password_check ) {
			return $password_check;
		}

		// Validate new password
		$password_validation = $this->validate_new_password(
			$password_data['new_password'],
			$password_data['confirm_password']
		);

		if ( $password_validation !== true ) {
			return $password_validation;
		}

		// Allow filtering of password data before update
		$password_data = apply_filters( 'hubu_before_password_update', $password_data, $current_user_id );

		// Update the password
		$update_result = wp_update_user(
			[
				'ID'        => $current_user_id,
				'user_pass' => $password_data['new_password'],
			]
		);

		// Handle update errors
		if ( is_wp_error( $update_result ) ) {
			// The detail is for the log; a member gets the generic outcome (FP-06).
			Logger::log( 'Password update failed: ' . $update_result->get_error_message(), Logger::ERROR, 'panel' );

			return $this->error_response(
				'update_failed',
				esc_html__( 'Update Failed', 'hubu-panel' ),
				esc_html__( 'The request could not be completed. Please try again.', 'hubu-panel' )
			);
		}

		self::chose_password( $current_user_id );

		// Allow actions after password update
		do_action( 'hubu_after_password_update', $current_user_id );

		return $this->success_response(
			esc_html__( 'Password Updated', 'hubu-panel' ),
			esc_html__( 'Your password has been successfully changed.', 'hubu-panel' )
		);
	}

	/**
	 * Record that the member now has a password of their own: clears
	 * WordPress' "generated password" marker, which
	 * `Profile_Service::asks_password_for_identity_change()` reads. Core
	 * clears it on its own reset and in wp-admin; this covers the panel and
	 * Hubu's reset form (`hubu_auth_user_password_set`).
	 *
	 * @since 1.3.1
	 *
	 * @param int|string $user_id The account.
	 * @return void
	 */
	public static function chose_password( $user_id ): void {
		$user_id = (int) $user_id;

		if ( $user_id > 0 && get_user_meta( $user_id, 'default_password_nag', true ) ) {
			delete_user_meta( $user_id, 'default_password_nag' );
		}
	}

	/**
	 * Normalize and sanitize password parameters.
	 *
	 * @param array $params Raw parameters from request.
	 * @return array|false Normalized parameters or false if empty.
	 */
	private function normalize_password_params( $params ) {
		if ( empty( $params ) ) {
			return false;
		}

		$required_fields = [ 'current_password', 'new_password', 'confirm_new_password' ];

		foreach ( $required_fields as $field ) {
			if ( empty( $params[ $field ] ) ) {
				return false;
			}
		}

		return [
			'current_password' => $params['current_password'],
			'new_password'     => $params['new_password'],
			'confirm_password' => $params['confirm_new_password'],
		];
	}

	/**
	 * Validate new password.
	 *
	 * @param string $new_password New password.
	 * @param string $confirm_password Confirmation of new password.
	 * @return Response|true True if valid, error outcome otherwise.
	 */
	private function validate_new_password( $new_password, $confirm_password ) {
		// Check if passwords match
		if ( $new_password !== $confirm_password ) {
			return $this->error_response(
				'passwords_not_match',
				esc_html__( 'Passwords Do Not Match', 'hubu-panel' ),
				esc_html__( 'Your new password and confirmation do not match.', 'hubu-panel' )
			);
		}

		// Check password strength
		$password_strength = $this->check_password_strength( $new_password );
		if ( $password_strength !== true ) {
			return $password_strength;
		}

		return true;
	}

	/**
	 * Check password strength.
	 *
	 * @param string $password Password to check.
	 * @return Response|true True if strong enough, error outcome otherwise.
	 */
	private function check_password_strength( $password ) {
		// Check minimum length
		if ( strlen( $password ) < 8 ) {
			return $this->error_response(
				'password_too_short',
				esc_html__( 'Password Too Short', 'hubu-panel' ),
				esc_html__( 'Your password must be at least 8 characters long.', 'hubu-panel' )
			);
		}

		// Check for lowercase letters
		if ( ! preg_match( '/[a-z]/', $password ) ) {
			return $this->error_response(
				'password_no_lowercase',
				esc_html__( 'Password Too Weak', 'hubu-panel' ),
				esc_html__( 'Your password must include at least one lowercase letter.', 'hubu-panel' )
			);
		}

		// Check for numbers or symbols
		if ( ! preg_match( '/[0-9\W]/', $password ) ) {
			return $this->error_response(
				'password_no_number_symbol',
				esc_html__( 'Password Too Weak', 'hubu-panel' ),
				esc_html__( 'Your password must include at least one number or symbol.', 'hubu-panel' )
			);
		}

		// Allow additional password strength checks via filter
		$custom_strength_check = apply_filters( 'hubu_password_strength_check', true, $password );
		if ( $custom_strength_check !== true ) {
			return $custom_strength_check;
		}

		return true;
	}
}

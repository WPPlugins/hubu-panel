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
		$current_user_id = $this->get_current_user_id();
		$user            = get_user_by( 'ID', $current_user_id );

		// Verify current password
		if ( ! wp_check_password( $password_data['current_password'], $user->data->user_pass, $current_user_id ) ) {
			return $this->error_response(
				'invalid_current_password',
				esc_html__( 'Invalid Password', 'hubu-panel' ),
				esc_html__( 'Your current password is incorrect.', 'hubu-panel' )
			);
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
			return $this->error_response(
				'update_failed',
				esc_html__( 'Update Failed', 'hubu-panel' ),
				$update_result->get_error_message()
			);
		}

		// Allow actions after password update
		do_action( 'hubu_after_password_update', $current_user_id );

		return $this->success_response(
			esc_html__( 'Password Updated', 'hubu-panel' ),
			esc_html__( 'Your password has been successfully changed.', 'hubu-panel' )
		);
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

<?php
/**
 * Reset Request DTO
 *
 * Data Transfer Object for password reset requests
 * Encapsulates reset form data with validation and normalization.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\DTO
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Domain\Dto;

use Hubu\Response;
use Hubu\Authentication\Application\Validation_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Reset_Request class
 *
 * Handles password reset request data transfer and validation
 */
class Reset_Request {

	/**
	 * The username/email identifier for forgot password
	 *
	 * @var string|null
	 */
	public ?string $username = null;

	/**
	 * The new password for reset
	 *
	 * @var string|null
	 */
	public ?string $password = null;

	/**
	 * The password confirmation
	 *
	 * @var string|null
	 */
	public ?string $confirm_password = null;

	/**
	 * The reset token/key
	 *
	 * @var string|null
	 */
	public ?string $reset_key = null;

	/**
	 * The user login for reset
	 *
	 * @var string|null
	 */
	public ?string $reset_user = null;

	/**
	 * Request type (forgot or reset)
	 *
	 * @var string
	 */
	public string $type;

	/**
	 * Raw request data
	 *
	 * @var array
	 */
	private array $raw_data;

	/**
	 * Validation service instance
	 *
	 * @var Validation_Service
	 */
	private Validation_Service $validator;

	/**
	 * Constructor
	 *
	 * @param array              $data The raw request data
	 * @param Validation_Service $validator The validation service
	 */
	public function __construct( array $data, Validation_Service $validator ) {
		$this->raw_data  = $data;
		$this->validator = $validator;
		$this->determine_type();
		$this->normalize_data();
	}

	/**
	 * Determine request type based on available data
	 *
	 * @return void
	 */
	private function determine_type(): void {
		if ( ! empty( $this->raw_data['token'] ) && ! empty( $this->raw_data['user'] ) ) {
			$this->type = 'reset';
		} else {
			$this->type = 'forgot';
		}
	}

	/**
	 * Normalize the request data
	 *
	 * @return void
	 */
	private function normalize_data(): void {
		if ( $this->type === 'forgot' ) {
			$this->username = $this->validator->sanitize_field_value(
				'username',
				'text',
				$this->raw_data['username'] ?? ''
			);
		} else {
			$this->password         = $this->raw_data['password'] ?? '';
			$this->confirm_password = $this->raw_data['confirm_password'] ?? '';
			$this->reset_key        = sanitize_text_field( $this->raw_data['token'] ?? '' );
			$this->reset_user       = sanitize_text_field( $this->raw_data['user'] ?? '' );
		}
	}

	/**
	 * Validate the reset request
	 *
	 * @return true|Response True if valid, Response if validation fails
	 */
	public function validate(): bool|Response {
		if ( $this->type === 'forgot' ) {
			return $this->validate_forgot_request();
		} else {
			return $this->validate_reset_request();
		}
	}

	/**
	 * Validate forgot password request
	 *
	 * @return true|Response
	 */
	private function validate_forgot_request(): bool|Response {
		if ( empty( $this->username ) ) {
			return Response::error(
				'empty_username',
				__( 'Validation Error', 'hubu-panel' ),
				__( 'Username or email is required.', 'hubu-panel' )
			);
		}

		$validation_data = [ 'username' => $this->username ];
		$required_fields = [ 'username' ];

		// Held to the sign-in identifier's rules, not the new-username pattern:
		// this field takes an email address as well, and a login name WordPress
		// allows (a space, a non-Latin letter) must still be able to recover.
		return $this->validator->validate_form_data(
			$validation_data,
			$required_fields,
			array( 'username' => $this->validator->login_identifier_rules() )
		);
	}

	/**
	 * Validate password reset request
	 *
	 * @return true|Response
	 */
	private function validate_reset_request(): bool|Response {
		// Check required fields
		if ( empty( $this->password ) || empty( $this->reset_key ) || empty( $this->reset_user ) ) {
			return Response::error(
				'missing_fields',
				__( 'Validation Error', 'hubu-panel' ),
				__( 'All fields are required for password reset.', 'hubu-panel' )
			);
		}

		// Validate password strength
		$password_validation = $this->validator->validate_password_strength( $this->password );
		if ( $password_validation instanceof Response && ! $password_validation->is_success() ) {
			return $password_validation;
		}

		// Validate password confirmation if provided
		if ( ! empty( $this->confirm_password ) ) {
			$confirmation_validation = $this->validator->validate_password_confirmation(
				$this->password,
				$this->confirm_password
			);
			if ( $confirmation_validation instanceof Response && $confirmation_validation->is_error() ) {
				return $confirmation_validation;
			}
		}

		return true;
	}

	/**
	 * Check if the request is empty
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		if ( $this->type === 'forgot' ) {
			return empty( $this->username );
		} else {
			return empty( $this->password ) || empty( $this->reset_key ) || empty( $this->reset_user );
		}
	}

	/**
	 * Get request type
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Check if this is a forgot password request
	 *
	 * @return bool
	 */
	public function is_forgot_request(): bool {
		return $this->type === 'forgot';
	}

	/**
	 * Check if this is a password reset request
	 *
	 * @return bool
	 */
	public function is_reset_request(): bool {
		return $this->type === 'reset';
	}

	/**
	 * Get username for forgot password
	 *
	 * @return string|null
	 */
	public function get_username(): ?string {
		return $this->username;
	}

	/**
	 * Get new password
	 *
	 * @return string|null
	 */
	public function get_password(): ?string {
		return $this->password;
	}

	/**
	 * Get reset key/token
	 *
	 * @return string|null
	 */
	public function get_reset_key(): ?string {
		return $this->reset_key;
	}

	/**
	 * Get reset user
	 *
	 * @return string|null
	 */
	public function get_reset_user(): ?string {
		return $this->reset_user;
	}

	/**
	 * Get forgot password data
	 *
	 * @return array
	 */
	public function get_forgot_data(): array {
		return [
			'username' => $this->username,
		];
	}

	/**
	 * Get reset password data
	 *
	 * @return array
	 */
	public function get_reset_data(): array {
		return [
			'password' => $this->password,
			'token'    => $this->reset_key,
			'user'     => $this->reset_user,
		];
	}

	/**
	 * Get identifier for user lookup (username for forgot requests)
	 *
	 * @return string|null
	 */
	public function get_identifier(): ?string {
		return $this->username;
	}

	/**
	 * Get raw data
	 *
	 * @return array
	 */
	public function get_raw_data(): array {
		return $this->raw_data;
	}

	/**
	 * Convert to array
	 *
	 * @return array
	 */
	public function to_array(): array {
		return [
			'type'             => $this->type,
			'username'         => $this->username,
			'password'         => $this->password,
			'confirm_password' => $this->confirm_password,
			'reset_key'        => $this->reset_key,
			'reset_user'       => $this->reset_user,
		];
	}
}

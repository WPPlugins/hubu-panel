<?php
/**
 * Login Request DTO
 *
 * Data Transfer Object for login requests
 * Encapsulates login form data with validation and normalization.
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
 * Login_Request class
 *
 * Handles login request data transfer and validation
 */
class Login_Request {

	/**
	 * The username/email/phone identifier
	 *
	 * @var string
	 */
	public string $username;

	/**
	 * The password
	 *
	 * @var string
	 */
	public string $password;

	/**
	 * Remember me flag
	 *
	 * @var bool
	 */
	public bool $remember;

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
		$this->normalize_data();
	}

	/**
	 * Normalize the request data
	 *
	 * @return void
	 */
	private function normalize_data(): void {
		$this->username = $this->validator->sanitize_field_value(
			'username',
			'text',
			$this->raw_data['username'] ?? ''
		);

		$this->password = $this->raw_data['password'] ?? '';
		$this->remember = ! empty( $this->raw_data['remember'] );
	}

	/**
	 * Validate the login request
	 *
	 * @return true|Response True if valid, Response if validation fails
	 */
	public function validate(): bool|Response {
		$required_fields = [ 'username', 'password' ];

		$validation_data = [
			'username' => $this->username,
			'password' => $this->password,
		];

		/*
		 * The identifier is whatever the account is FOUND by, so it is not held
		 * to the rule for choosing a NEW username.
		 *
		 * `username` carries `^[a-zA-Z0-9._-]+$`, which is right for a sign-up
		 * and wrong here twice over: the Login main field defaults to username
		 * AND email, the form labels itself "Email or Username", and an address
		 * has an `@` -- so on a default install signing in with your email was
		 * refused with "Validation failed."; and WordPress itself allows
		 * spaces and more in a username, so those accounts could not sign in
		 * either. Length is still bounded, at the longest an address can be.
		 * A wrong identifier is answered by the lookup, which is where it
		 * belongs.
		 */
		$identifier_rules = $this->validator->login_identifier_rules();

		return $this->validator->validate_form_data(
			$validation_data,
			$required_fields,
			array( 'username' => $identifier_rules )
		);
	}

	/**
	 * Check if the request is empty
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return empty( $this->username ) || empty( $this->password );
	}

	/**
	 * Get credentials array for wp_signon
	 *
	 * @return array
	 */
	public function get_credentials(): array {
		return [
			'user_login'    => $this->username,
			'user_password' => $this->password,
			'remember'      => $this->remember,
		];
	}

	/**
	 * Get the username identifier
	 *
	 * @return string
	 */
	public function get_username(): string {
		return $this->username;
	}

	/**
	 * Get the password
	 *
	 * @return string
	 */
	public function get_password(): string {
		return $this->password;
	}

	/**
	 * Get remember me flag
	 *
	 * @return bool
	 */
	public function should_remember(): bool {
		return $this->remember;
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
			'username' => $this->username,
			'password' => $this->password,
			'remember' => $this->remember,
		];
	}
}

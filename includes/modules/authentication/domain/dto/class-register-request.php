<?php
/**
 * Register Request DTO
 *
 * Data Transfer Object for registration requests
 * Encapsulates registration form data with validation and normalization.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\DTO
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Domain\Dto;

use WP_Error;
use Hubu\Authentication\Auth_Form;
use Hubu\Response;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\Role_Policy;
use Hubu\Core\User_Meta_Keys;
use Hubu\Authentication\Application\Validation_Service;

defined( 'ABSPATH' ) || exit;

/**
 * Register_Request class
 *
 * Handles registration request data transfer and validation
 */
class Register_Request {

	/**
	 * User login (username)
	 *
	 * @var string|null
	 */
	public ?string $user_login = null;

	/**
	 * User email
	 *
	 * @var string|null
	 */
	public ?string $user_email = null;

	/**
	 * User password
	 *
	 * @var string|null
	 */
	public ?string $user_pass = null;

	/**
	 * Whether the password was generated here, because the form sent none.
	 *
	 * @var bool
	 */
	private bool $password_generated = false;

	/**
	 * First name
	 *
	 * @var string|null
	 */
	public ?string $first_name = null;

	/**
	 * Last name
	 *
	 * @var string|null
	 */
	public ?string $last_name = null;

	/**
	 * Display name
	 *
	 * @var string|null
	 */
	public ?string $display_name = null;

	/**
	 * User URL
	 *
	 * @var string|null
	 */
	public ?string $user_url = null;

	/**
	 * User role
	 *
	 * @var string|null
	 */
	public ?string $role = null;

	/**
	 * Meta input data
	 *
	 * @var array
	 */
	public array $meta_input = [];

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
	 * Auth Form instance
	 *
	 * @var Auth_Form|null
	 */
	private ?Auth_Form $auth_form;

	/**
	 * Form fields data
	 *
	 * @var array
	 */
	private array $form_fields = [];

	/**
	 * Standard field mapping
	 *
	 * @var array
	 */
	private array $standard_mapping;

	/**
	 * Constructor
	 *
	 * @param array              $data The raw request data
	 * @param Validation_Service $validator The validation service
	 * @param Auth_Form|null     $auth_form The auth form instance
	 */
	public function __construct( array $data, Validation_Service $validator, Auth_Form $auth_form ) {
		$this->raw_data    = $data;
		$this->validator   = $validator;
		$this->auth_form   = $auth_form;
		$this->form_fields = $this->auth_form->get_register_form_fields_data();
		$this->initialize_standard_mapping();
		$this->normalize_data();
	}

	/**
	 * Initialize standard field mapping
	 *
	 * @return void
	 */
	private function initialize_standard_mapping(): void {
		$this->standard_mapping = [
			'firstname'    => 'first_name',
			'lastname'     => 'last_name',
			'username'     => 'user_login',
			'email'        => 'user_email',
			'password'     => 'user_pass',
			'display-name' => 'display_name',
			'nicename'     => 'user_nicename',
			'description'  => 'description',
			'url'          => 'user_url',
			'role'         => 'role',
			'phone'        => User_Meta_Keys::phone(),
		];
	}

	/**
	 * Normalize the request data
	 * Only includes fields that are defined in the registration form.
	 *
	 * @return void
	 */
	private function normalize_data(): void {
		foreach ( $this->raw_data as $name => $value ) {
			// Skip confirmation fields and privacy policy
			if ( 0 === strpos( $name, 'confirm-' ) || $name === 'privacy-policy' ) {
				continue;
			}

			// Check if field exists in form_fields
			$field_exists = isset( $this->form_fields[ $name ] );

			// Handle phone number specially. The decomposition lives in
			// Phone_Number, which also decides what incomplete input means:
			// this used to write three empty strings under the phone key
			// family, which reads back identically to "no phone" for every
			// consumer while still creating the meta rows. Lenient, because
			// the value comes straight off a public registration form.
			if ( $name === 'phone' && is_array( $value ) && $field_exists ) {
				$phone = Phone_Number::try_from( $value );

				if ( $phone !== null ) {
					$this->meta_input = array_merge( $this->meta_input, $phone->to_meta() );
				}

				continue;
			}

			// Handle array values
			if ( is_array( $value ) && ! empty( $this->standard_mapping[ $name ] ) && is_array( $this->standard_mapping[ $name ] ) && $field_exists ) {
				foreach ( $value as $key => $val ) {
					$this->meta_input[ $this->standard_mapping[ $name ][ $key ] ] = $this->sanitize_value( $name, $val );
				}
				continue;
			}

			// The role a visitor picks is never taken on trust: only a role the
			// admin offered on this field AND that hands out no elevated
			// capability is kept. Anything else falls back to the default role
			// in `ensure_role()`. (A posted `role=administrator` used to create
			// an administrator.)
			if ( 'role' === $name ) {
				$this->role = $field_exists ? $this->offered_role( $value ) : null;
				continue;
			}

			// Handle standard fields
			if ( isset( $this->standard_mapping[ $name ] ) && $field_exists ) {
				$standard_field  = $this->standard_mapping[ $name ];
				$sanitized_value = $this->sanitize_value( $name, $value );

				if ( property_exists( $this, $standard_field ) ) {
					$this->$standard_field = $sanitized_value;
				} else {
					$this->meta_input[ $standard_field ] = $sanitized_value;
				}
				continue;
			}

			// Handle custom fields only if they exist in form_fields, and never
			// under a key that would rewrite privileges, sessions or Hubu's own
			// identity records (`wp_capabilities`, `session_tokens`, …).
			if ( $field_exists && ! User_Meta_Keys::is_protected( (string) $name ) && ! User_Meta_Keys::is_protected( (string) ( $this->form_fields[ $name ]['key'] ?? $name ) ) ) {
				$this->meta_input[ $name ] = $this->sanitize_value( $name, $value );
			}
			// Fields not in form_fields are dropped
		}

		// Ensure password is set
		$this->ensure_password();
	}

	/**
	 * The posted role, if the form offers it and a visitor may hold it.
	 *
	 * @param mixed $value The posted value.
	 * @return string|null The role slug, or null to use the default role.
	 */
	private function offered_role( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$role    = sanitize_key( $value );
		$offered = Role_Policy::filter_self_assignable( $this->form_fields['role']['roles'] ?? array() );

		return in_array( $role, $offered, true ) ? $role : null;
	}

	/**
	 * Sanitize field value
	 *
	 * @param string $field_name The field name
	 * @param mixed  $value The field value
	 * @return mixed The sanitized value
	 */
	private function sanitize_value( string $field_name, $value ) {
		// Determine field type based on name
		$field_type = $this->get_field_type( $field_name );
		return $this->validator->sanitize_field_value( $field_name, $field_type, $value );
	}

	/**
	 * Get field type based on field name
	 *
	 * @param string $field_name The field name
	 * @return string The field type
	 */
	private function get_field_type( string $field_name ): string {
		$type_mapping = [
			'email'                 => 'email',
			'user_email'            => 'email',
			'url'                   => 'url',
			'user_url'              => 'url',
			User_Meta_Keys::phone() => 'phone',
			'phone'                 => 'phone',
			'description'           => 'textarea',
		];

		return $type_mapping[ $field_name ] ?? 'text';
	}

	/**
	 * Validate the registration request
	 *
	 * @param array $required_fields List of required fields
	 * @return true|WP_Error True if valid, WP_Error if validation fails
	 */
	/**
	 * Validate the registration request
	 *
	 * @param array $required_fields List of required fields
	 * @return true|WP_Error True if valid, WP_Error if validation fails
	 */
	public function validate( array $required_fields = [] ): bool|Response {
		$validation_data = array_merge( $this->to_user_data(), $this->meta_input );

		// Filter out null values
		$validation_data = array_filter(
			$validation_data,
			function ( $value ) {
				return $value !== null && $value !== '';
			}
		);

		/*
		 * FINDING N-4, and it was two mistakes compounding.
		 *
		 * This method was declared `: bool|WP_Error` and its last line returns
		 * `$this->validator->validate_form_data()`, which answers
		 * `bool|Response`. So ANY registration whose validation genuinely
		 * failed returned a `Response` from a method typed for `WP_Error` --
		 * a TypeError, which is to say an HTTP 500 on the sign-up route for
		 * the entirely ordinary case of a form filled in wrongly.
		 *
		 * And the guards below were `is_wp_error()`, which is never true of a
		 * `Response`. So a weak password was not even DETECTED as a failure:
		 * it fell through to the form check, and only the return type stopped
		 * it -- with a 500 rather than the message it had prepared.
		 *
		 * The rule underneath is R3.23: `Hubu\Response` is the Application
		 * outcome type. Every other `validate()` in this module already
		 * answered one; the two register DTOs were the exception, which is
		 * exactly why N-4 only ever bit registration.
		 *
		 * `true !== $result` rather than `is_error()`: a weak password is a
		 * WARNING, and checking for an error specifically would have let it
		 * through again.
		 */
		if ( ! empty( $this->user_pass ) ) {
			$password_validation = $this->validator->validate_password_strength( $this->user_pass );

			if ( true !== $password_validation ) {
				return $password_validation;
			}

			if ( ! empty( $this->raw_data['confirm_password'] ) ) {
				$confirmation_validation = $this->validator->validate_password_confirmation(
					$this->user_pass,
					(string) $this->raw_data['confirm_password']
				);

				if ( true !== $confirmation_validation ) {
					return $confirmation_validation;
				}
			}
		}

		return $this->validator->validate_form_data( $validation_data, $required_fields );
	}



	/**
	 * Check if request has at least one unique field
	 *
	 * @param array $unique_fields List of unique field names
	 * @return bool
	 */
	public function has_unique_field( array $unique_fields ): bool {
		$all_data = array_merge( $this->to_user_data(), $this->meta_input );

		foreach ( $unique_fields as $field ) {
			if ( ! empty( $all_data[ $field ] ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Get user data for wp_insert_user
	 *
	 * @return array
	 */
	public function to_user_data(): array {
		$user_data = [];

		// Add core WordPress user fields
		$core_fields = [
			'user_login',
			'user_email',
			'user_pass',
			'first_name',
			'last_name',
			'display_name',
			'user_url',
			'role',
		];

		foreach ( $core_fields as $field ) {
			if ( $this->$field !== null ) {
				$user_data[ $field ] = $this->$field;
			}
		}

		// Add meta input
		if ( ! empty( $this->meta_input ) ) {
			$user_data['meta_input'] = $this->meta_input;
		}

		return $user_data;
	}

	/**
	 * Set default password if not provided
	 *
	 * @return void
	 */
	public function ensure_password(): void {
		if ( empty( $this->user_pass ) ) {
			$this->user_pass          = wp_generate_password( 15, true, true );
			$this->password_generated = true;
		}
	}

	/**
	 * Whether the account gets a password its owner never chose or saw.
	 *
	 * @return bool
	 */
	public function password_was_generated(): bool {
		return $this->password_generated;
	}

	/**
	 * Set default role
	 *
	 * @param string $default_role The default role
	 * @return void
	 */
	public function ensure_role( string $default_role ): void {
		if ( empty( $this->role ) ) {
			$this->role = $default_role;
		}
	}

	/**
	 * Get username
	 *
	 * @return string|null
	 */
	public function get_username(): ?string {
		return $this->user_login;
	}

	/**
	 * Get email
	 *
	 * @return string|null
	 */
	public function get_email(): ?string {
		return $this->user_email;
	}

	/**
	 * Get phone number
	 *
	 * @return string|null
	 */
	public function get_phone(): ?string {
		$phone = Phone_Number::try_from_meta( $this->meta_input );

		return $phone === null ? null : $phone->full();
	}

	/**
	 * Get password
	 *
	 * @return string|null
	 */
	public function get_password(): ?string {
		return $this->user_pass;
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
		return array_merge(
			$this->to_user_data(),
			[
				'raw_data' => $this->raw_data,
			]
		);
	}

	/**
	 * Validate required fields
	 *
	 * @return true|array True if all required fields are present, array of missing fields otherwise
	 */
	public function validate_required_fields(): bool|array {
		if ( empty( $this->form_fields ) ) {
			return true; // No form fields defined, nothing to validate
		}

		$missing_fields = [];
		$all_data       = array_merge( $this->to_user_data(), $this->meta_input );

		foreach ( $this->form_fields as $field_name => $field_config ) {
			// Check if field is required
			if ( ! empty( $field_config['required'] ) ) {
				$field_key = $field_config['key'] ?? $field_name;

				// Check if the field exists in the data
				$field_exists = false;

				// Check in standard fields
				if ( isset( $all_data[ $field_key ] ) && ! empty( $all_data[ $field_key ] ) ) {
					$field_exists = true;
				}

				// Check in meta fields
				if ( ! $field_exists && isset( $all_data['meta_input'][ $field_key ] ) && ! empty( $all_data['meta_input'][ $field_key ] ) ) {
					$field_exists = true;
				}

				// For phone field, check special meta keys
				if ( $field_name === 'phone' && ! empty( $all_data['meta_input'][ User_Meta_Keys::phone() ] ) ) {
					$field_exists = true;
				}

				// If field doesn't exist, add to missing fields
				if ( ! $field_exists ) {
					$missing_fields[] = $field_config['label'] ?? $field_name;
				}
			}
		}

		// If there are missing fields, return error
		if ( ! empty( $missing_fields ) ) {
			return $missing_fields;
		}

		return true;
	}
}

<?php
/**
 * Validation Service for Authentication Module
 *
 * Centralizes all validation logic for authentication operations
 * following Single Responsibility Principle and DRY principles.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Services
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Core\Identity\Email_Address;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Helpers\Phone_Config;
use Hubu\Core\User_Meta_Keys;
use Hubu\Response;
use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Validation_Service class
 *
 * Handles all validation operations for authentication module
 */
class Validation_Service {

	use Hooker;

	/**
	 * The most digits any phone number can carry. FORMAT, not policy.
	 *
	 * E.164 caps a number at fifteen digits, so this is not a rule this module
	 * chose and not something a site can be more permissive than -- it is what
	 * the notation permits, and it is the same ceiling intl-tel-input enforces.
	 * Length POLICY is the site's, and lives in the phone element's
	 * `minlength`/`maxlength` settings.
	 *
	 * There is deliberately no matching floor. There was one -- ten digits --
	 * and it was invented: valid E.164 numbers run to seven or eight digits in
	 * plenty of countries, so it refused real numbers and no setting could
	 * relax it. `Phone_Number` owns the structural minimum, once, for the whole
	 * plugin.
	 */
	private const PHONE_MAX_DIGITS = 15;

	/**
	 * Validation rules for different field types
	 *
	 * @var array
	 */
	private array $validation_rules;

	/**
	 * Sanitization rules for different field types
	 *
	 * @var array
	 */
	private array $sanitization_rules;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->initialize_rules();
	}

	/**
	 * Initialize validation and sanitization rules
	 *
	 * @return void
	 */
	private function initialize_rules(): void {
		$this->validation_rules = $this->do_filter(
			'auth/validation_rules',
			[
				'email'                 => [
					'format'     => 'email',
					'max_length' => 254,
				],
				'username'              => [
					'min_length' => 1,
					'max_length' => 60,
					'pattern'    => '/^[a-zA-Z0-9._-]+$/',
				],
				'password'              => [
					'min_length' => 1,
					'max_length' => 255,
				],
				User_Meta_Keys::phone() => $this->phone_rules(),
				'first_name'            => [
					'max_length' => 50,
				],
				'last_name'             => [
					'max_length' => 50,
				],
			]
		);

		// These are CALLABLE NAMES crossing a published filter, not calls: a
		// site may already have replaced any of them. They stay WordPress
		// function names on purpose — swapping in a value-object method would
		// change the shape third-party code filters — so the guarantee the
		// Username value object adds (a non-empty result) is applied where the
		// sanitised value is USED, at the lookup, not here.
		$this->sanitization_rules = $this->do_filter(
			'auth/sanitization_rules',
			[
				'name' => [
					'username'              => 'sanitize_user',
					'email'                 => 'sanitize_email',
					User_Meta_Keys::phone() => 'sanitize_text_field',
				],
				'type' => [
					'text'     => 'sanitize_text_field',
					'textarea' => 'sanitize_textarea_field',
					'email'    => 'sanitize_email',
					'phone'    => 'sanitize_text_field',
				],
			]
		);
	}

	/**
	 * The phone rule, carrying a length only where the site set one.
	 *
	 * FINDING N-36, and the shape of the fix matters more than the numbers.
	 *
	 * The rule used to carry `'max_length' => 15` unconditionally, measured by
	 * `validate_field()` against `strlen( $value )` -- the RAW submitted string.
	 * The format branch measured the same 15 against digits only. Same number,
	 * two different quantities, and `max_length` ran first, so:
	 *
	 *     +491512345678901    16 chars, 15 digits  ->  REFUSED as too long
	 *     +1 (555) 123-4567   17 chars, 11 digits  ->  REFUSED as too long
	 *
	 * Both are valid. The first is fifteen digits, which is precisely what
	 * `PHONE_MAX_DIGITS` exists to allow; the second uses only separators
	 * `Phone_Number::PATTERN` explicitly permits. Latent in the browser flow,
	 * because intl-tel-input posts the compact form -- and not latent at all on
	 * the wp-admin user screen, where an administrator types by hand.
	 *
	 * A length policy is not this module's to invent. Valid numbers are seven
	 * characters in one country and sixteen in another, and the client already
	 * has a per-country answer: intl-tel-input's `isValidNumber()`, which is
	 * libphonenumber. So the ONLY length rules applied here are the ones an
	 * admin explicitly set on the phone element, and when they have set none
	 * the keys are simply absent -- `validate_field()` guards each one with
	 * `isset()`, so absence already means "do not check". Nothing else is left
	 * to enforce but the format itself.
	 *
	 * @return array<string, mixed>
	 */
	private function phone_rules(): array {
		$rules = array( 'format' => 'phone' );

		$limits = Phone_Config::length_limits( Phone_Config::CONTEXT_AUTH );

		if ( null !== $limits['min'] ) {
			$rules['min_length'] = $limits['min'];
		}

		if ( null !== $limits['max'] ) {
			$rules['max_length'] = $limits['max'];
		}

		return $rules;
	}

	/**
	 * Validate form data against defined rules
	 *
	 * @param array                $data            The data to validate
	 * @param array                $required_fields List of required fields
	 * @param array<string, array> $rule_overrides  Rules to apply to a field in place of the configured ones, by
	 *                                              field name. The sign-in form uses it: its identifier is
	 *                                              whatever the account was found by, not a new username.
	 * @return true|Response True if valid, Response if validation fails
	 */
	public function validate_form_data( array $data, array $required_fields = [], array $rule_overrides = [] ): bool|Response {
		$errors = [];

		// Check required fields
		foreach ( $required_fields as $field ) {
			if ( empty( $data[ $field ] ) ) {
				/* translators: %s: field name. */
				$errors[ $field ] = sprintf( __( 'The %s field is required.', 'hubu-panel' ), $field );
			}
		}

		// Validate each field according to its rules
		foreach ( $data as $field => $value ) {
			if ( empty( $value ) && ! in_array( $field, $required_fields ) ) {
				continue;
			}

			$validation_result = $this->validate_field( $field, $value, $rule_overrides[ $field ] ?? null );
			if ( $validation_result instanceof Response && $validation_result->is_error() ) {
				/*
				 * The sentence `validate_field()` builds is its TITLE (N-2: it
				 * passes it as the second argument of `Response::error()`), so
				 * `get_message()` alone is always '' and every field-level
				 * refusal reached the user as "Validation failed." with no
				 * reason. Take the message when there is one, the sentence
				 * otherwise.
				 */
				$errors[ $field ] = '' !== $validation_result->get_message() ? $validation_result->get_message() : $validation_result->get_title();
			}
		}

		if ( ! empty( $errors ) ) {
			// Create a single error message containing all field errors
			$error_message = '';
			foreach ( $errors as $field => $message ) {
				$error_message .= sprintf( '%s', $message );
			}
			$error_message = rtrim( $error_message, ' ' );

			return Response::error( 'validation_failed', __( 'Validation failed.', 'hubu-panel' ), $error_message, $errors );
		}

		return true;
	}

	/**
	 * The rules the sign-in identifier is held to.
	 *
	 * @return array<string, int>
	 */
	public function login_identifier_rules(): array {
		/**
		 * Filters the rules applied to the identifier typed on the sign-in form.
		 *
		 * Deliberately separate from the `username` rule in
		 * `hubu/auth/validation_rules`, which governs choosing a new username.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, int> $rules `min_length` and `max_length`.
		 */
		$rules = $this->do_filter(
			'auth/login_identifier_rules',
			array(
				'min_length' => 1,
				'max_length' => 254,
			)
		);

		return is_array( $rules ) ? $rules : array();
	}

	/**
	 * Validate a single field
	 *
	 * @param string                    $field_name The field name
	 * @param mixed                     $value      The field value
	 * @param array<string, mixed>|null $rules      Rules to use instead of the field's configured ones.
	 * @return true|Response True if valid, Response if validation fails
	 */
	public function validate_field( string $field_name, $value, ?array $rules = null ): bool|Response {
		$rules ??= $this->validation_rules[ $field_name ] ?? null;

		if ( null === $rules ) {
			return true; // No rules defined, consider valid
		}

		// Required validation
		if ( ! empty( $rules['required'] ) && empty( $value ) ) {
			return Response::error(
				'field_required',
				/* translators: %s: field label. */
				sprintf( __( 'The %s field is required.', 'hubu-panel' ), $field_name )
			);
		}

		if ( empty( $value ) ) {
			return true; // Empty non-required field is valid
		}

		// Length validations
		if ( isset( $rules['min_length'] ) && strlen( $value ) < $rules['min_length'] ) {
			return Response::error(
				'field_too_short',
				sprintf(
					/* translators: 1: field label, 2: minimum number of characters. */
					__( 'The %1$s field must be at least %2$d characters long.', 'hubu-panel' ),
					$field_name,
					$rules['min_length']
				)
			);
		}

		if ( isset( $rules['max_length'] ) && strlen( $value ) > $rules['max_length'] ) {
			return Response::error(
				'field_too_long',
				sprintf(
					/* translators: 1: field label, 2: maximum number of characters. */
					__( 'The %1$s field must not exceed %2$d characters.', 'hubu-panel' ),
					$field_name,
					$rules['max_length']
				)
			);
		}

		// Format validations
		if ( isset( $rules['format'] ) ) {
			$format_result = $this->validate_format( $rules['format'], $value );
			if ( $format_result instanceof Response && $format_result->is_error() ) {
				return $format_result;
			}
		}

		// Pattern validation
		if ( isset( $rules['pattern'] ) && ! preg_match( $rules['pattern'], $value ) ) {
			return Response::error(
				'invalid_format',
				/* translators: %s: field label. */
				sprintf( __( 'The %s field has an invalid format.', 'hubu-panel' ), $field_name )
			);
		}

		return true;
	}

	/**
	 * Validate field format
	 *
	 * @param string $format The format type
	 * @param string $value The value to validate
	 * @return true|Response True if valid, Response if invalid
	 */
	private function validate_format( string $format, string $value ): bool|Response {
		switch ( $format ) {
			case 'email':
				if ( Email_Address::try_from( $value ) === null ) {
					return Response::error( 'invalid_email', __( 'Please enter a valid email address.', 'hubu-panel' ) );
				}
				break;

			case 'phone':
				// Two questions, two owners. "Is this a phone number at all"
				// is Phone_Number's, asked once for the whole plugin; "is it
				// long enough for this site" is policy and stays here, where
				// the auth/validation_rules filter can reach it. normalized()
				// is the digits-only form this used to compute inline.
				$phone = Phone_Number::try_from( $value );

				if ( $phone === null ) {
					return Response::error( 'invalid_phone', __( 'Please enter a valid phone number.', 'hubu-panel' ) );
				}

				if ( strlen( $phone->normalized() ) > self::PHONE_MAX_DIGITS ) {
					return Response::error( 'invalid_phone', __( 'Please enter a valid phone number.', 'hubu-panel' ) );
				}
				break;

			case 'url':
				if ( ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
					return Response::error( 'invalid_url', __( 'Please enter a valid URL.', 'hubu-panel' ) );
				}
				break;
		}

		return true;
	}

	/**
	 * Sanitize field value based on field name or type
	 *
	 * @param string $field_name The field name
	 * @param string $field_type The field type
	 * @param mixed  $value The value to sanitize
	 * @return mixed The sanitized value
	 */
	public function sanitize_field_value( string $field_name, string $field_type, $value ) {
		// Sanitize by field name first
		if ( isset( $this->sanitization_rules['name'][ $field_name ] ) ) {
			$sanitizer = $this->sanitization_rules['name'][ $field_name ];
			return call_user_func( $sanitizer, $value );
		}

		// Sanitize by field type
		if ( isset( $this->sanitization_rules['type'][ $field_type ] ) ) {
			$sanitizer = $this->sanitization_rules['type'][ $field_type ];
			return call_user_func( $sanitizer, $value );
		}

		// Default sanitization
		return sanitize_text_field( $value );
	}

	/**
	 * Validate password strength
	 *
	 * @param string $password The password to validate
	 * @return true|Response True if strong enough, Response if weak
	 */
	public function validate_password_strength( string $password ): bool|Response {
		$configured     = Helper::get_settings( 'general.auth_password_policy_enabled', null );
		$strong_enabled = (bool) $configured;
		$min_length     = $strong_enabled ? (int) Helper::get_settings( 'general.auth_password_min_length', 6 ) : 1;

		/*
		 * Audit FA-13. With the policy never configured, a one-character
		 * password was accepted for a new account and for a reset. A site that
		 * never saved the policy now gets the NIST SP 800-63B floor of eight
		 * characters (and nothing else); a policy the administrator saved --
		 * on or off -- is honoured exactly as before. Only NEW passwords are
		 * measured: signing in with an existing one never comes here.
		 */
		if ( null === $configured ) {
			/**
			 * Filters the minimum length of a new password on a site that never
			 * configured Hubu's password policy.
			 *
			 * @since 1.2.0
			 *
			 * @param int $min_length Minimum length. Default 8.
			 */
			$min_length = (int) $this->do_filter( 'auth/default_password_min_length', 8 );
		}
		if ( $min_length < 1 ) {
			$min_length = 1; }
		if ( $min_length > 128 ) {
			$min_length = 128; }

		if ( strlen( $password ) < $min_length ) {
			return Response::warning(
				'weak_password',
				/* translators: %d: minimum password length. */
				sprintf( __( 'Password must be at least %d characters long.', 'hubu-panel' ), $min_length )
			);
		}

		// Build strength requirements from settings
		$selected              = $strong_enabled ? (array) Helper::get_settings( 'general.auth_password_strength_requirements', [] ) : [];
		$strength_requirements = [
			'require_uppercase'     => in_array( 'require_uppercase', $selected, true ),
			'require_lowercase'     => in_array( 'require_lowercase', $selected, true ),
			'require_numbers'       => in_array( 'require_numbers', $selected, true ),
			'require_special_chars' => in_array( 'require_special_chars', $selected, true ),
		];

		// Collect all missing complexity requirements to provide a single, clear message
		$missing = [];
		if ( $strength_requirements['require_uppercase'] && ! preg_match( '/[A-Z]/', $password ) ) {
			$missing[] = __( 'an uppercase letter (A-Z)', 'hubu-panel' );
		}
		if ( $strength_requirements['require_lowercase'] && ! preg_match( '/[a-z]/', $password ) ) {
			$missing[] = __( 'a lowercase letter (a-z)', 'hubu-panel' );
		}
		if ( $strength_requirements['require_numbers'] && ! preg_match( '/\d/', $password ) ) {
			$missing[] = __( 'a number (0-9)', 'hubu-panel' );
		}
		if ( $strength_requirements['require_special_chars'] && ! preg_match( '/[^a-zA-Z0-9]/', $password ) ) {
			$missing[] = __( 'a special character (e.g. !@#$)', 'hubu-panel' );
		}

		if ( ! empty( $missing ) ) {
			// Format list: x, y and z
			$formatted = '';
			$count     = count( $missing );
			if ( $count === 1 ) {
				$formatted = $missing[0];
			} elseif ( $count === 2 ) {
				$formatted = $missing[0] . __( ' and ', 'hubu-panel' ) . $missing[1];
			} else {
				$last      = array_pop( $missing );
				$formatted = implode( ', ', $missing ) . __( ', and ', 'hubu-panel' ) . $last;
			}

			return Response::warning(
				'weak_password',
				__( 'Password is not strong enough', 'hubu-panel' ),
				/* translators: %s: comma-separated list of required character types, e.g. "an uppercase letter, a number". */
				sprintf( __( 'It must contain %s.', 'hubu-panel' ), $formatted )
			);
		}

		return true;
	}

	/**
	 * Validate that passwords match
	 *
	 * @param string $password The password
	 * @param string $confirm_password The confirmation password
	 * @return true|Response True if they match, Response if they don't
	 */
	public function validate_password_confirmation( string $password, string $confirm_password ): bool|Response {
		if ( $password !== $confirm_password ) {
			return Response::error( 'password_mismatch', __( 'Passwords do not match.', 'hubu-panel' ) );
		}

		return true;
	}

	/**
	 * Process phone number - convert Persian/Arabic numerals to English
	 *
	 * @param string $phone The phone number
	 * @return string The processed phone number
	 */
	public function process_phone_number( string $phone ): string {
		// Persian numerals
		$persian = [ '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' ];
		// Arabic numerals
		$arabic = [ '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' ];
		// English numerals
		$english = [ '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' ];

		// Convert Persian and Arabic numerals to English
		$phone = str_replace( $persian, $english, $phone );
		$phone = str_replace( $arabic, $english, $phone );

		return $phone;
	}

	/**
	 * Get validation rules for a specific field
	 *
	 * @param string $field_name The field name
	 * @return array The validation rules
	 */
	public function get_field_rules( string $field_name ): array {
		return $this->validation_rules[ $field_name ] ?? [];
	}

	/**
	 * Add or update validation rules for a field
	 *
	 * @param string $field_name The field name
	 * @param array  $rules The validation rules
	 * @return void
	 */
	public function add_field_rules( string $field_name, array $rules ): void {
		$this->validation_rules[ $field_name ] = array_merge(
			$this->validation_rules[ $field_name ] ?? [],
			$rules
		);
	}
}

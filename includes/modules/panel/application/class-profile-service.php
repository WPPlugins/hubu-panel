<?php
/**
 * Profile Service class.
 *
 * Handles user profile updates.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Core\Identity\Email_Address;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\Identity\Phone_Uniqueness;
use Hubu\Core\User_Meta_Keys;
use Hubu\Logger;
use Hubu\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Profile_Service class.
 */
class Profile_Service extends Base_Service {

	/**
	 * Update user profile information.
	 *
	 * @param array $params User profile data.
	 * @return Response Outcome of the use-case.
	 */
	public function update_profile( $params ): Response {
		try {
			// Validate user authentication
			$user_validation = $this->validate_user_logged_in();
			if ( $user_validation !== true ) {
				return $user_validation;
			}

			// Allow pre-processing of parameters
			$params = $this->do_filter( 'panel/profile/update_params', $params );
			// Normalize and validate input parameters
			$user_data = $this->normalize_profile_params( $params );

			// Return error if normalization failed
			if ( $user_data instanceof Response ) {
				return $user_data;
			}

			// Check if any data was provided for update
			if ( ! $user_data ) {
				return $this->error_response(
					'empty_form',
					esc_html__( 'Complete the form', 'hubu-panel' ),
					esc_html__( 'No valid data provided for profile update.', 'hubu-panel' )
				);
			}

			// Get current user ID
			$current_user_id = $this->get_current_user_id();

			// Validate email if changed
			if ( ! empty( $user_data['user_email'] ) ) {
				$email_validation = $this->validate_email( $user_data['user_email'], $current_user_id );
				if ( $email_validation !== true ) {
					return $email_validation;
				}
			}

			// A phone number is a sign-in identifier, so it is unique like the
			// email address, by the rule registration applies.
			if ( ! empty( $user_data[ User_Meta_Keys::phone() ] ) ) {
				$phone_validation = $this->validate_phone( (string) $user_data[ User_Meta_Keys::phone() ], (int) $current_user_id );
				if ( $phone_validation !== true ) {
					return $phone_validation;
				}
			}

			// Allow filtering data before update
			$user_data = $this->do_filter( 'panel/profile/before_update', $user_data, $current_user_id );

			// Allow custom validation before update
			$custom_validation = $this->do_filter( 'panel/profile/validate_update', true, $user_data, $current_user_id );
			if ( $custom_validation !== true ) {
				if ( is_string( $custom_validation ) ) {
					return $this->error_response(
						'custom_validation_failed',
						esc_html__( 'Validation Failed', 'hubu-panel' ),
						esc_html( $custom_validation )
					);
				}
				return $this->error_response(
					'custom_validation_failed',
					esc_html__( 'Validation Failed', 'hubu-panel' ),
					esc_html__( 'Profile update validation failed.', 'hubu-panel' )
				);
			}

			/*
			 * A changed email or phone may have to be proven before it is
			 * written ("Verify before saving a change"). Held changes leave
			 * the save, so the old value stays on the account; a refusal
			 * (the new value belongs to another account, no code could be
			 * sent) stops the whole save, so nothing is half-applied.
			 */
			$held  = null;
			$guard = Identity_Change_Guard::from_hooks();

			if ( $guard->is_active() ) {
				[ $user_data, $held ] = $guard->screen(
					(int) $current_user_id,
					$user_data,
					( new Account_Form_Service() )->fields_data(),
					$this->current_identifiers( (int) $current_user_id ),
					Panel_Helper::get_endpoint_url( 'account' )
				);

				if ( null !== $held && ! $held->is_success() ) {
					return $held;
				}
			}

			/*
			 * An email address or phone number that is written now, not held
			 * for a code above, is a sign-in identifier changing with no proof
			 * at all: whoever holds the session could take the account over
			 * through a reset sent to the new one. So it needs the current
			 * password (security audit FP-02).
			 */
			$confirmation = $this->confirm_identity_change( (int) $current_user_id, $user_data, $params );
			if ( true !== $confirmation ) {
				return $confirmation;
			}

			// Update core user fields
			$update_result = $this->update_core_user_fields( $user_data, $current_user_id );
			if ( is_wp_error( $update_result ) ) {
				$this->log_error( 'Profile update failed', $update_result->get_error_message() );

				return $this->error_response(
					'update_failed',
					esc_html__( 'Update Failed', 'hubu-panel' ),
					$this->public_error_message( $update_result )
				);
			}

			// Update user meta fields
			$meta_update_result = $this->update_user_meta_fields( $user_data, $current_user_id );
			if ( is_wp_error( $meta_update_result ) ) {
				$this->log_error( 'Profile meta update failed', $meta_update_result->get_error_message() );

				return $this->error_response(
					'meta_update_failed',
					esc_html__( 'Update Failed', 'hubu-panel' ),
					esc_html__( 'The request could not be completed. Please try again.', 'hubu-panel' )
				);
			}

			// Execute post-update actions
			$this->do_action( 'panel/profile/after_update', $current_user_id, $user_data );

			// The rest is saved; the held change continues into its code step.
			if ( null !== $held ) {
				return $held;
			}

			// Allow customization of success messages
			$success_title = $this->do_filter(
				'panel/profile/success_title',
				esc_html__( 'Profile Updated', 'hubu-panel' )
			);

			$success_message = $this->do_filter(
				'panel/profile/success_message',
				esc_html__( 'Your profile has been successfully updated.', 'hubu-panel' ),
				$user_data
			);

			return $this->success_response( $success_title, $success_message );

		} catch ( \Exception $e ) {
			// Log error for debugging; the member gets no internals (FP-06).
			$this->log_error( 'Profile update error', $e->getMessage() );

			return $this->error_response(
				'unexpected_error',
				esc_html__( 'Unexpected Error', 'hubu-panel' ),
				esc_html__( 'The request could not be completed. Please try again.', 'hubu-panel' )
			);
		}
	}

	/**
	 * The words a member may see for a failed core update.
	 *
	 * WordPress's own validation messages ("that email address is already
	 * used") help the member and say nothing about the server, so they are
	 * passed on; anything else (a database error, a third-party filter's
	 * text) is logged by the caller and replaced (security audit FP-06).
	 *
	 * @param \WP_Error $error The failure.
	 * @return string
	 */
	private function public_error_message( \WP_Error $error ): string {
		$explained = [
			'existing_user_email',
			'existing_user_login',
			'empty_user_login',
			'invalid_username',
			'user_login_too_long',
			'user_nicename_too_long',
			'user_url_too_long',
			'user_display_name_too_long',
		];

		if ( in_array( $error->get_error_code(), $explained, true ) ) {
			return esc_html( $error->get_error_message() );
		}

		return esc_html__( 'The request could not be completed. Please try again.', 'hubu-panel' );
	}

	/**
	 * Ask for the current password when a sign-in identifier is written now.
	 *
	 * "Now" means after `Identity_Change_Guard` took out what a gate (Pro's
	 * verified change) holds for a code: proving the new address or number is
	 * the stronger check, so those need no password. A change of letter case
	 * in the address is not a change; clearing the phone number is.
	 *
	 * Not asked of a member who has no password of their own to give (see
	 * `asks_password_for_identity_change()`), so an account made by code
	 * sign-in can still change its address or number.
	 *
	 * @param int                  $user_id   The account.
	 * @param array<string, mixed> $user_data The normalised save, held changes removed.
	 * @param mixed                $params    The submitted form (reads `current_password`).
	 * @return Response|true
	 */
	private function confirm_identity_change( int $user_id, array $user_data, $params ) {
		$changed = $this->changed_identifiers( $user_id, $user_data );

		if ( [] === $changed ) {
			return true;
		}

		if ( ! self::asks_password_for_identity_change( $user_id, $changed ) ) {
			return true;
		}

		$password = is_array( $params ) && isset( $params['current_password'] ) && is_string( $params['current_password'] ) ? $params['current_password'] : '';

		if ( '' === $password ) {
			return $this->error_response(
				'current_password_required',
				esc_html__( 'Invalid Password', 'hubu-panel' ),
				esc_html__( 'Current password is required', 'hubu-panel' )
			);
		}

		return $this->check_current_password( $user_id, $password );
	}

	/**
	 * Whether changing these identifiers, without a code, asks this member
	 * for the current password. Also read by the account form, to show the
	 * box only when it is needed.
	 *
	 * Rule: asked, unless the member has no password of their own to give.
	 * Free reads that from WordPress' own marker for a password the member
	 * did not choose, `default_password_nag` (set by core when it generates
	 * one, cleared when the member sets one); Pro and other sign-in plugins
	 * report what they know through `hubu/panel/profile/member_knows_password`
	 * (a code-only site, an account made by code sign-up). Such a member
	 * changes the address or number as before, and Pro's verified change
	 * still asks for a code to the new value when it is on.
	 *
	 * @since 1.3.1
	 *
	 * @param int      $user_id The account.
	 * @param string[] $changed `email` and/or `phone`.
	 * @return bool
	 */
	public static function asks_password_for_identity_change( int $user_id, array $changed ): bool {
		/**
		 * Filter whether changing an email address or phone number from the
		 * panel, without a code, needs the current password at all.
		 *
		 * @since 1.3.1
		 *
		 * @param bool     $required Default true.
		 * @param int      $user_id  The account.
		 * @param string[] $changed  `email` and/or `phone`.
		 */
		if ( ! apply_filters( 'hubu/panel/profile/identity_change_requires_password', true, $user_id, $changed ) ) {
			return false;
		}

		/**
		 * Filter whether this member has a password of their own, one they
		 * could type to confirm a change.
		 *
		 * @since 1.3.1
		 *
		 * @param bool $knows   Default: false when WordPress marks the account's
		 *                      password as generated (`default_password_nag`).
		 * @param int  $user_id The account.
		 */
		return (bool) apply_filters( 'hubu/panel/profile/member_knows_password', ! get_user_meta( $user_id, 'default_password_nag', true ), $user_id );
	}

	/**
	 * Which sign-in identifiers this save writes with a different value.
	 *
	 * @param int                  $user_id   The account.
	 * @param array<string, mixed> $user_data The normalised save.
	 * @return string[] `email` and/or `phone`.
	 */
	private function changed_identifiers( int $user_id, array $user_data ): array {
		$current = $this->current_identifiers( $user_id );
		$changed = [];

		if ( isset( $user_data['user_email'] ) ) {
			$new = Email_Address::try_from( (string) $user_data['user_email'] );
			$old = Email_Address::try_from( $current['email'] );

			if ( null === $new ? null !== $old : ( null === $old || ! $new->equals( $old ) ) ) {
				$changed[] = 'email';
			}
		}

		if ( array_key_exists( User_Meta_Keys::phone(), $user_data ) ) {
			$new = Phone_Number::try_from_meta( $user_data );
			$old = Phone_Number::try_from( $current['phone'] );

			if ( null === $new ? null !== $old : ( null === $old || ! $new->equals( $old ) ) ) {
				$changed[] = 'phone';
			}
		}

		return $changed;
	}

	/**
	 * Normalize and sanitize profile parameters.
	 *
	 * @param array $params Raw parameters from request.
	 * @return array|false|Response Normalized parameters, false when empty, or an error outcome.
	 */
	private function normalize_profile_params( $params ) {
		if ( empty( $params ) ) {
			return false;
		}

		// Get allowed fields from account form (simplified structure)
		$allowed_fields = ( new Account_Form_Service() )->fields_data();

		// Get standard naming mapping
		$standard_naming = $this->forms_standard_naming();

		$normalized        = [];
		$validation_errors = [];

		// Allow filtering input parameters before normalization
		$params = $this->do_filter( 'panel/profile/before_normalize_params', $params );

		// Process each allowed field
		foreach ( $allowed_fields as $field_name => $field_config ) {
			$field_key   = $field_config['key'] ?? '';
			$field_type  = $field_config['type'] ?? 'text';
			$field_label = $field_config['label'] ?? $field_name;
			$is_required = ( $field_config['required'] ?? '' ) === 'required';
			$is_disabled = ! empty( $field_config['disable'] );

			// Skip disabled fields
			if ( $is_disabled ) {
				continue;
			}

			// Map field name to standard naming. A custom field keeps its own
			// meta key: one named `password` or `role` must not become
			// `user_pass` or a role (security audit FP-05).
			$input_key = $field_name;
			if ( empty( $field_config['custom'] ) && isset( $standard_naming[ $field_name ] ) ) {
				$storage_key = $standard_naming[ $field_name ];
			} else {
				$storage_key = $field_key;
			}

			// Check for user data
			$user_value = $params[ $input_key ] ?? null;

			// Validate required fields
			if ( $is_required && ( empty( $user_value ) && $user_value !== '0' ) ) {
				$validation_errors['required'][] = $field_label;
				continue;
			}

			// If data is provided, sanitize and store
			if ( isset( $params[ $input_key ] ) ) {
				// A choice is saved as the option the admin defined, matched
				// with entities decoded on both sides; an unmatched value is
				// refused by validate_field_value() below.
				if ( in_array( $field_type, Account_Form_Service::CHOICE_TYPES, true ) && ! empty( $field_config['options'] ) ) {
					$user_value = Account_Form_Service::match_choice( $user_value, $field_config['options'] ) ?? $user_value;
				}

				$sanitized_value = $this->sanitize_field_value( $user_value, $field_type, $field_config );

				// Additional validation for different field types
				$validation_result = $this->validate_field_value( $sanitized_value, $field_type, $field_name, $field_label, $field_config );

				if ( $validation_result !== true ) {
					$validation_errors['invalid'][] = $validation_result;
					continue;
				}

				// Special processing for phone field. Phone_Number owns the
				// three-key decomposition; this branch guarded on 'full' and
				// then read 'main' unguarded, so a half-filled payload still
				// noticed. The legacy single-string shape goes through the same
				// factory, so both shapes now agree.
				//
				// THREE outcomes, not two, because this is the one UPDATE path
				// among the migrated sites and it has a stored value to protect:
				//
				// a usable number  -> write the whole key family
				// a blank submission -> CLEAR the whole key family. The form
				// posts phone[full]/[main]/[country], so a user emptying the
				// field posts three empty strings; update_meta_fields() reads
				// '' as "delete this key". Writing nothing here would leave
				// the old number on the account.
				// anything else (unparseable, half-filled) -> touch nothing,
				// and leave the stored number alone.
				if ( $field_type === 'phone' ) {
					$processed = $this->process_phone_number( $sanitized_value );
					$phone     = Phone_Number::try_from( $processed );

					if ( $phone !== null ) {
						$normalized = array_merge( $normalized, $phone->to_meta() );
					} elseif ( Phone_Number::input_is_blank( $processed ) ) {
						$normalized = array_merge( $normalized, Phone_Number::cleared_meta() );
					}
				} else {
					$normalized[ $storage_key ] = $sanitized_value;
				}
			}
		}

		// Check validation errors
		if ( ! empty( $validation_errors ) ) {
			$error_messages = [];

			// Required field errors
			if ( ! empty( $validation_errors['required'] ) ) {
				$error_messages[] = sprintf(
					/* translators: %s: comma-separated list of the missing field labels. */
					esc_html__( 'The following required fields are missing: %s', 'hubu-panel' ),
					esc_html( implode( ', ', array_map( 'strval', $validation_errors['required'] ) ) )
				);
			}

			// Field validation errors
			if ( ! empty( $validation_errors['invalid'] ) ) {
				$error_messages = array_merge( $error_messages, $validation_errors['invalid'] );
			}

			return $this->error_response(
				'validation_failed',
				esc_html__( 'Validation Failed', 'hubu-panel' ),
				implode( ' ', $error_messages )
			);
		}

		// Allow filtering normalized parameters
		$normalized = $this->do_filter( 'panel/profile/after_normalize_params', $normalized, $params );

		return empty( $normalized ) ? false : $normalized;
	}

	/**
	 * Validate email address.
	 *
	 * @param string $email Email address to validate.
	 * @param int    $user_id Current user ID.
	 * @return Response|true True if valid, error outcome otherwise.
	 */
	private function validate_email( $email, $user_id ) {
		// Check if email is valid. Lenient factory: an invalid address here is
		// an ordinary typo on a profile form, not a programming error.
		if ( Email_Address::try_from( $email ) === null ) {
			return $this->error_response(
				'invalid_email',
				esc_html__( 'Invalid Email', 'hubu-panel' ),
				esc_html__( 'Please enter a valid email address.', 'hubu-panel' )
			);
		}

		// Allow custom email validation before checking existence
		$custom_validation = $this->do_filter( 'panel/profile/validate_email', true, $email, $user_id );
		if ( $custom_validation !== true ) {
			if ( $custom_validation instanceof Response ) {
				return $custom_validation; // Filter supplied its own outcome.
			}
			return $this->error_response(
				'email_validation_failed',
				esc_html__( 'Email Validation Failed', 'hubu-panel' ),
				is_string( $custom_validation ) ? esc_html( $custom_validation ) : esc_html__( 'Email validation failed.', 'hubu-panel' )
			);
		}

		// Check if email is already in use by another user
		$existing_user = get_user_by( 'email', $email );
		if ( $existing_user && $existing_user->ID != $user_id ) {
			return $this->error_response(
				'email_exists',
				esc_html__( 'Email Already in Use', 'hubu-panel' ),
				esc_html__( 'This email address is already registered to another account.', 'hubu-panel' )
			);
		}

		return true;
	}

	/**
	 * Refuse a phone number another account already holds.
	 *
	 * The site's one uniqueness rule (`Phone_Uniqueness`), asked here for a
	 * clear message; the guard on the phone key would refuse the write anyway.
	 * The account's own number is always kept, even one an older site lets a
	 * second account hold too.
	 *
	 * @param string $phone   The canonical number about to be saved.
	 * @param int    $user_id Current user ID.
	 * @return Response|true True if free (or already this account's), error outcome otherwise.
	 */
	private function validate_phone( string $phone, int $user_id ) {
		$number  = Phone_Number::try_from( $phone );
		$current = Phone_Number::try_from( $this->current_identifiers( $user_id )['phone'] );

		if ( null === $number || ( null !== $current && $current->equals( $number ) ) ) {
			return true;
		}

		if ( $this->phone_uniqueness()->is_taken( $number, $user_id ) ) {
			return $this->error_response(
				'phone_exists',
				esc_html__( 'Phone Number Already in Use', 'hubu-panel' ),
				esc_html__( 'This phone number is already registered to another account.', 'hubu-panel' )
			);
		}

		return true;
	}

	/**
	 * The site's phone uniqueness rule. A seam so a test can answer it.
	 *
	 * @return Phone_Uniqueness
	 */
	protected function phone_uniqueness(): Phone_Uniqueness {
		return isset( hubu()->phone_uniqueness ) ? hubu()->phone_uniqueness : new Phone_Uniqueness();
	}

	/**
	 * The email address and phone number on the account now.
	 *
	 * @param int $user_id The account.
	 * @return array{email: string, phone: string}
	 */
	private function current_identifiers( int $user_id ): array {
		$user = get_userdata( $user_id );

		return [
			'email' => is_object( $user ) && isset( $user->user_email ) ? (string) $user->user_email : '',
			'phone' => (string) get_user_meta( $user_id, User_Meta_Keys::phone(), true ),
		];
	}

	/**
	 * Update core WordPress user fields.
	 *
	 * @param array $user_data Normalized user data.
	 * @param int   $user_id User ID to update.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 */
	private function update_core_user_fields( $user_data, $user_id ) {
		// Core WordPress fields stored directly in users table
		$core_fields = [
			'user_email',
			'user_login',
			'user_pass',
			'user_nicename',
			'user_url',
			'display_name',
			'first_name',
			'last_name',
			'nickname',
			'description',
		];

		try {
			$user_update_data = [
				'ID' => $user_id,
			];

			// Process core fields for update
			foreach ( $user_data as $field_key => $field_value ) {
				if ( in_array( $field_key, $core_fields, true ) ) {
					$user_update_data[ $field_key ] = $field_value;
				}
			}

			// If only ID is present, no update needed
			if ( count( $user_update_data ) <= 1 ) {
				return true;
			}

			// Allow filtering user update data
			$user_update_data = $this->do_filter( 'panel/profile/core_user_update_data', $user_update_data, $user_id );

			// Update user
			$result = wp_update_user( $user_update_data );

			// Check update result
			if ( is_wp_error( $result ) ) {
				return $result; // Return WordPress error
			}

			return true;

		} catch ( \Exception $e ) {
			// Logged by the caller; never shown (public_error_message()).
			return new \WP_Error( 'core_update_exception', $e->getMessage() );
		}
	}

	/**
	 * Update user meta fields.
	 *
	 * @param array $user_data Normalized user data.
	 * @param int   $user_id User ID to update.
	 * @return true|\WP_Error True on success, WP_Error on failure.
	 */
	private function update_user_meta_fields( $user_data, $user_id ) {
		// Core fields that should not be stored as meta
		$core_fields = [
			'user_email',
			'user_login',
			'user_pass',
			'user_nicename',
			'user_url',
			'display_name',
			'first_name',
			'last_name',
			'nickname',
			'description',
		];

		$phone_keys = array_keys( Phone_Number::cleared_meta() );

		try {
			// Process meta fields
			foreach ( $user_data as $field_key => $field_value ) {
				// Skip core fields
				if ( in_array( $field_key, $core_fields, true ) ) {
					continue;
				}

				// Determine appropriate prefix for meta key
				$meta_key = $field_key;

				// Add prefix if field doesn't start with hubu_ and is Hubu-specific
				if ( 0 !== strpos( $field_key, 'hubu_' ) && $this->is_hubu_specific_field( $field_key ) ) {
					$meta_key = 'hubu_' . $field_key;
				}

				// Allow filtering meta key and value before storage
				$meta_key   = $this->do_filter( 'panel/profile/user_meta_key', $meta_key, $field_key );
				$meta_value = $this->do_filter( 'panel/profile/user_meta_value', $field_value, $meta_key, $user_id );

				/*
				 * The last word on what a form may write (security audit
				 * FP-05): a key WordPress or Hubu protects is skipped, however
				 * it was reached (a custom field named `phone` gains the
				 * `hubu_` prefix above). Only the phone element's own branch,
				 * which validated the number, writes the phone key family.
				 */
				if ( User_Meta_Keys::is_protected( (string) $meta_key ) && ! in_array( $field_key, $phone_keys, true ) ) {
					$this->log_error( 'Profile save skipped a protected meta key', (string) $meta_key );
					continue;
				}

				// Update meta field
				if ( $meta_value === '' || $meta_value === null ) {
					$result = delete_user_meta( $user_id, $meta_key );
					if ( $result === false && get_user_meta( $user_id, $meta_key, true ) !== '' ) {
						return new \WP_Error(
							'meta_delete_failed',
							/* translators: %s: meta field key. */
							sprintf( esc_html__( 'Failed to delete meta field: %s', 'hubu-panel' ), $meta_key )
						);
					}
				} else {
					$result = update_user_meta( $user_id, $meta_key, $meta_value );
					if ( $result === false && get_user_meta( $user_id, $meta_key, true ) !== $meta_value ) {
						return new \WP_Error(
							'meta_update_failed',
							/* translators: %s: meta field key. */
							sprintf( esc_html__( 'Failed to update meta field: %s', 'hubu-panel' ), $meta_key )
						);
					}
				}
			}

			return true;

		} catch ( \Exception $e ) {
			return new \WP_Error( 'meta_exception', $e->getMessage() );
		}
	}

	/**
	 * Check if field is specific to Hubu plugin.
	 *
	 * @param string $field_key Field key to check.
	 * @return bool True if field is Hubu-specific.
	 */
	private function is_hubu_specific_field( $field_key ) {
		$hubu_fields = $this->do_filter(
			'panel/profile/specific_meta_fields',
			[
				'phone',
				'address',
				'bio',
				'company',
				'position',
				'website',
				'avatar',
				'social_links',
			]
		);

		return in_array( $field_key, $hubu_fields, true );
	}

	/**
	 * Validate field value based on field type.
	 *
	 * @param mixed  $value      Field value to validate.
	 * @param string $type       Field type.
	 * @param string $field_name Field name.
	 * @param string $field_label Field label for error messages.
	 * @param array  $field_config Field metadata (`options` for a choice field).
	 * @return bool|string True if valid, error message otherwise.
	 */
	private function validate_field_value( $value, $type, $field_name, $field_label, $field_config = [] ) {
		if ( empty( $value ) && $value !== '0' ) {
			return true; // Empty fields already checked in required validation
		}

		// The label is admin-authored text inside a message (FP-04).
		$label = esc_html( (string) $field_label );

		switch ( $type ) {
			case 'email':
				if ( Email_Address::try_from( $value ) === null ) {
					return sprintf(
						/* translators: %s: field label. */
						esc_html__( '%s is not a valid email address.', 'hubu-panel' ),
						$label
					);
				}
				break;

			case 'url':
				if ( ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
					return sprintf(
						/* translators: %s: field label. */
						esc_html__( '%s is not a valid URL.', 'hubu-panel' ),
						$label
					);
				}
				break;

			case 'number':
				if ( ! is_numeric( $value ) ) {
					return sprintf(
						/* translators: %s: field label. */
						esc_html__( '%s must be a number.', 'hubu-panel' ),
						$label
					);
				}
				break;

			case 'select':
			case 'radio':
			case 'checkbox':
				// One of the options the field offers, and nothing else
				// (security audit FP-05). A field declared with no options
				// has nothing to check against and is left as it was.
				// Compared as sanitised, since the submitted value was.
				$options = $field_config['options'] ?? null;
				$offered = is_array( $options ) ? array_map( static fn( $option ): string => sanitize_text_field( (string) $option ), $options ) : [];

				if ( [] !== $offered && ( ! is_scalar( $value ) || ! in_array( (string) $value, $offered, true ) ) ) {
					return sprintf(
						/* translators: %s: field label. */
						esc_html__( 'The %s is invalid', 'hubu-panel' ),
						$label
					);
				}
				break;
		}

		// Allow custom validation through filters
		$custom_validation = $this->do_filter(
			'panel/profile/validate_field_value',
			true,
			$value,
			$type,
			$field_name,
			$field_label
		);

		return is_string( $custom_validation ) ? esc_html( $custom_validation ) : $custom_validation;
	}

	/**
	 * Process phone number for standardization.
	 *
	 * @param mixed $phone_number Raw phone number (string or array).
	 * @return mixed Processed phone number (string or array with keys: full, main, country).
	 */
	private function process_phone_number( $phone_number ) {
		// If phone number is already an array with expected structure, return it as is
		if ( is_array( $phone_number ) && isset( $phone_number[ Phone_Number::PART_FULL ] ) ) {
			return $this->do_filter( 'panel/profile/process_phone_array', $phone_number, $phone_number );
		}

		// If it's a string, return it as is (processing done on client side)
		return $this->do_filter( 'panel/profile/process_phone_number', $phone_number );
	}

	/**
	 * Log error messages for debugging.
	 *
	 * @param string $title   Error title.
	 * @param string $message Error message.
	 * @return void
	 */
	private function log_error( $title, $message ) {
		Logger::log( sprintf( '%s: %s', $title, $message ), Logger::ERROR, 'panel' );

		// Allow additional error handling operations through actions
		$this->do_action( 'panel/profile/service_error', $title, $message );
	}
}

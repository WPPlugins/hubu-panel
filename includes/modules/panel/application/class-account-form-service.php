<?php
/**
 * Read side of the account settings form.
 *
 * Turns the admin-authored field list (the `hubu_panel_account_form` option, built in
 * the Account Form admin screen) into the field definitions the account endpoint
 * renders and the profile service validates against.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Core\User_Meta_Keys;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Account_Form_Service class.
 */
class Account_Form_Service {

	use Hooker;

	/**
	 * Option holding the admin-authored field list.
	 */
	public const OPTION = 'hubu_panel_account_form';

	/**
	 * Element setting: prove a changed value before it is saved.
	 *
	 * Offered on the email and phone elements only (the identifiers an
	 * account is verified by). On by default, read as on for rows saved
	 * before the setting existed.
	 */
	public const CHANGE_VERIFICATION_KEY = 'panel_change_verification_enabled';

	/**
	 * Built-in element types that carry {@see self::CHANGE_VERIFICATION_KEY}.
	 */
	private const VERIFIABLE_TYPES = [ 'email', 'phone' ];

	/**
	 * Field types whose value must be one of the field's declared options.
	 */
	public const CHOICE_TYPES = [ 'select', 'radio', 'checkbox' ];

	/**
	 * What a field type may look like. The type names a template
	 * (`fields/{type}.php`), so it must never carry a path (security audit
	 * FP-10); a theme can still add a type of its own under this shape.
	 */
	private const TYPE_PATTERN = '/^[a-z][a-z0-9_-]{0,31}$/';

	/**
	 * What a custom field's meta key may look like (security audit FP-05).
	 * Leading underscores are WordPress's "protected meta" convention.
	 */
	private const META_KEY_PATTERN = '/^[A-Za-z][A-Za-z0-9_-]{0,63}$/';

	/**
	 * Keys a custom field may never write, besides `User_Meta_Keys::is_protected()`:
	 * the users-table columns a member cannot edit on their own WordPress
	 * profile either (the email address has its own checked element), what
	 * `wp_update_user()` reads as a role, and the avatar record, which has its
	 * own validated path.
	 */
	private const DENIED_META_KEYS = [
		'id',
		'user_login',
		'user_pass',
		'user_email',
		'user_nicename',
		'user_registered',
		'user_activation_key',
		'user_status',
		'role',
		'roles',
		'user_role',
		'hubu_panel_avatar',
		// The password boxes' names: a field under one of them would store the
		// typed password in plain text.
		'current_password',
		'new_password',
		'confirm_new_password',
	];

	/**
	 * The user whose values populate the form, once resolved.
	 *
	 * @var \WP_User|null
	 */
	private ?object $user;

	/**
	 * @param object|null $user User to build for; defaults to the current user,
	 *                          resolved lazily.
	 */
	public function __construct( ?object $user = null ) {
		$this->user = $user;
	}

	/**
	 * The user, resolved on first use.
	 *
	 * Deliberately not resolved in the constructor: this service is wired into
	 * the module container, which is built on `init` priority 5. Calling
	 * `wp_get_current_user()` that early caches whatever `determine_current_user`
	 * has decided at the time, which is before plugins that filter it have all
	 * run. Resolving at render time is both correct and one less reason to
	 * construct anything eagerly.
	 *
	 * @return \WP_User|object
	 */
	private function user(): object {
		if ( null === $this->user ) {
			$this->user = wp_get_current_user();
		}

		return $this->user;
	}

	/**
	 * The admin-authored field rows.
	 *
	 * Guards every access: on a fresh install UPF has not written the option
	 * yet, and the `account` key is absent until the screen is first saved.
	 * Reading it unguarded is what used to leave the field list uninitialised.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		$option = get_option( self::OPTION );

		if ( ! is_array( $option ) || ! isset( $option['account'] ) || ! is_array( $option['account'] ) ) {
			return [];
		}

		/**
		 * The account form's stored rows, before rendering and validation
		 * read them: both read this one list, so they always agree. The
		 * multilingual layer translates labels and drops rows hidden in the
		 * request's language here.
		 *
		 * @since 1.1.0
		 *
		 * @param array<int, array<string, mixed>> $rows Rows as stored.
		 */
		$rows = $this->do_filter( 'panel/account_form_rows', $option['account'] );

		return is_array( $rows ) ? array_values( $rows ) : [];
	}

	/**
	 * The built-in fields, with the current user's values.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function default_elements(): array {
		$fields = [
			'firstname' => [
				'key'   => 'first_name',
				'value' => get_user_meta( $this->user()->ID, 'first_name', true ),
				'name'  => 'firstname',
				'type'  => 'text',
			],
			'lastname'  => [
				'key'   => 'last_name',
				'value' => get_user_meta( $this->user()->ID, 'last_name', true ),
				'name'  => 'lastname',
				'type'  => 'text',
			],
			'username'  => [
				'key'     => 'user_login',
				'value'   => $this->user()->user_login,
				'name'    => 'username',
				'disable' => true,
				'type'    => 'text',
			],
			'email'     => [
				'key'   => 'user_email',
				'value' => $this->user()->user_email,
				'name'  => 'email',
				'type'  => 'email',
			],
			'phone'     => [
				'key'   => 'phone',
				'value' => get_user_meta( $this->user()->ID, User_Meta_Keys::phone(), true ),
				'name'  => 'phone',
				'type'  => 'phone',
			],
		];

		return $this->do_filter( 'panel/account_form_default_elements_structure', $fields );
	}

	/**
	 * Field definitions ready for the account template.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function fields(): array {
		$defaults   = $this->default_elements();
		$normalized = [];

		// Keys the field templates print without checking. Rows saved from the
		// settings screen carry them all; the shipped defaults a fresh install
		// renders from have no `class`, which put a PHP warning in the form.
		$display = [
			'class'    => '',
			'label'    => '',
			'required' => '',
			'disable'  => false,
		];

		foreach ( $this->rows() as $field ) {
			$type  = $field['_type'] ?? '';
			$field = array_merge( $display, $field );

			if ( isset( $defaults[ $type ] ) ) {
				$normalized[] = array_merge( $field, $defaults[ $type ] );
				continue;
			}

			/*
			 * A row that is neither a built-in nor a custom field with a meta
			 * key is DROPPED, and it used to be emitted as-is.
			 *
			 * That produced a row with no `type`, and the account template
			 * renders `'fields/' . $field['type']` -- so the page emitted
			 * "Undefined array key \"type\"" straight into the user's profile
			 * form, followed by an empty half-width column that pushed the
			 * rest of the layout sideways.
			 *
			 * It is reachable from the shipped admin screen: the Custom Field
			 * group's "Meta key" input has no `required`, so saving one with
			 * that box empty writes exactly this row. Older option data can
			 * carry `_type` values no group ever wrote, which is the other
			 * way in.
			 *
			 * Dropped rather than defaulted to `text`, because there is
			 * nowhere for such a field to read from or save to -- the meta key
			 * IS the storage. Rendering it would put an input on the page that
			 * silently discards whatever the user types, which is worse than
			 * not rendering it.
			 *
			 * `fields_data()` below has always skipped these. The two
			 * disagreeing was the defect: a field server-side validation
			 * refuses to know about was still being handed to the renderer.
			 * `test_the_two_readings_of_a_row_agree_on_which_rows_SURVIVE`
			 * pins them together.
			 */
			if ( empty( $field['meta_key'] ) || ! self::is_custom_field_usable( $field['meta_key'], $type ) ) {
				continue;
			}

			$field['name']  = $field['meta_key'];
			$field['type']  = $type;
			$field['value'] = get_user_meta( $this->user()->ID, $field['meta_key'], true );
			unset( $field['meta_key'], $field['_type'] );

			$normalized[] = $field;
		}

		return $this->do_filter( 'panel/account_form_fields', $normalized );
	}

	/**
	 * The meta keys custom fields store members' answers under, with their
	 * labels: what the personal data exporter and eraser cover.
	 *
	 * Built from the stored rows, so it reads no user and is safe to call
	 * from a privacy request about someone else.
	 *
	 * @since 1.3.1
	 *
	 * @return array<string, string> Meta key => label.
	 */
	public function custom_fields(): array {
		$defaults = $this->default_elements_types();
		$keys     = [];

		foreach ( $this->rows() as $row ) {
			$type     = (string) ( $row['_type'] ?? '' );
			$meta_key = (string) ( $row['meta_key'] ?? '' );

			if ( in_array( $type, $defaults, true ) || '' === $meta_key || ! self::is_custom_field_usable( $meta_key, $type ) ) {
				continue;
			}

			$keys[ $meta_key ] = wp_strip_all_tags( (string) ( $row['label'] ?? '' ) ) ?: $meta_key;
		}

		return $keys;
	}

	/**
	 * The built-in field types (the keys of `default_elements()`), without
	 * reading a user.
	 *
	 * @return string[]
	 */
	private function default_elements_types(): array {
		return [ 'firstname', 'lastname', 'username', 'email', 'phone' ];
	}

	/**
	 * Field metadata keyed by field name, for server-side validation.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields_data(): array {
		$defaults = $this->default_elements();
		$data     = [];

		foreach ( $this->rows() as $field ) {
			$type = $field['_type'] ?? '';

			if ( ! empty( $defaults[ $type ] ) ) {
				$data[ $defaults[ $type ]['name'] ] = [
					'key'      => $defaults[ $type ]['key'],
					'label'    => $field['label'] ?? '',
					'type'     => $defaults[ $type ]['type'],
					'required' => $field['required'] ?? false,
					// The username is shown, never saved: an empty one made the
					// whole save fail (security audit FP-14).
					'disable'  => 'username' === $type ? true : ( $field['disable'] ?? false ),
				];

				if ( in_array( $type, self::VERIFIABLE_TYPES, true ) ) {
					$data[ $defaults[ $type ]['name'] ][ self::CHANGE_VERIFICATION_KEY ] = self::verifies_changes( $field );
				}
				continue;
			}

			if ( empty( $field['meta_key'] ) || ! self::is_custom_field_usable( $field['meta_key'], $type ) ) {
				continue;
			}

			$data[ $field['meta_key'] ] = [
				'key'      => $field['meta_key'],
				'label'    => $field['label'] ?? '',
				'type'     => $type,
				'required' => $field['required'] ?? false,
				'disable'  => $field['disable'] ?? false,
				// Stored under its own meta key, never mapped onto a built-in
				// name (`password` would otherwise become `user_pass`).
				'custom'   => true,
			];

			if ( in_array( $type, self::CHOICE_TYPES, true ) ) {
				$data[ $field['meta_key'] ]['options'] = self::option_values( $field['options'] ?? [] );
			}
		}

		/**
		 * Filter the account form's server-side field metadata.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, array<string, mixed>> $data Field metadata keyed by field name.
		 */
		return $this->do_filter( 'panel/account_form_fields_data', $data );
	}

	/**
	 * Whether a stored element row asks for a change to be proven first.
	 *
	 * Only an absent key means "never configured", so it takes the default
	 * (on); a switcher saved off stores `''`, which must read as off.
	 *
	 * @param array<string, mixed> $row A stored element row.
	 * @return bool
	 */
	public static function verifies_changes( array $row ): bool {
		$value = $row[ self::CHANGE_VERIFICATION_KEY ] ?? null;

		return null === $value || (bool) $value;
	}

	/**
	 * Whether a field type can name a template: a plain name, never a path.
	 *
	 * @param mixed $type Field type.
	 * @return bool
	 */
	public static function is_valid_type( $type ): bool {
		return is_string( $type ) && 1 === preg_match( self::TYPE_PATTERN, $type );
	}

	/**
	 * Whether a member may write this meta key through a custom field.
	 *
	 * Refuses anything that is not a plain key, starts with an underscore, is
	 * a users-table column or role, or is a key Hubu or WordPress protects
	 * (`User_Meta_Keys::is_protected()`: capabilities, sessions, phone,
	 * account status, verification records, and `hubu/user_meta/protected_keys`).
	 *
	 * @param mixed $meta_key Meta key.
	 * @return bool
	 */
	public static function is_writable_meta_key( $meta_key ): bool {
		if ( ! is_string( $meta_key ) || 1 !== preg_match( self::META_KEY_PATTERN, $meta_key ) ) {
			return false;
		}

		return ! in_array( strtolower( $meta_key ), self::DENIED_META_KEYS, true ) && ! User_Meta_Keys::is_protected( $meta_key );
	}

	/**
	 * Whether a custom field row can be rendered and saved at all.
	 *
	 * A row failing this is dropped from both readings, as a row with no meta
	 * key always was: it has nowhere safe to read from or save to.
	 *
	 * @param mixed $meta_key Meta key.
	 * @param mixed $type     Field type.
	 * @return bool
	 */
	private static function is_custom_field_usable( $meta_key, $type ): bool {
		return self::is_valid_type( $type ) && self::is_writable_meta_key( $meta_key );
	}

	/**
	 * The offered option a submitted choice stands for, as the option is
	 * stored, or null when it is none of them.
	 *
	 * Compared with every layer of HTML entities decoded on both sides: the
	 * settings screen stores "Sales & Marketing" as "Sales &amp;amp;
	 * Marketing" while the browser submits the plain text, so an exact
	 * comparison refused a valid option every time. The stored form is what
	 * is returned, and saved, so the form shows it selected again.
	 *
	 * @since 1.3.1
	 *
	 * @param mixed $submitted What the member submitted.
	 * @param mixed $options   Option values, as `fields_data()` lists them.
	 * @return string|null
	 */
	public static function match_choice( $submitted, $options ): ?string {
		if ( ! is_scalar( $submitted ) || ! is_array( $options ) ) {
			return null;
		}

		$wanted = self::plain_text( (string) $submitted );

		foreach ( $options as $option ) {
			if ( is_scalar( $option ) && self::plain_text( (string) $option ) === $wanted ) {
				return (string) $option;
			}
		}

		return null;
	}

	/**
	 * Text with every layer of HTML entities decoded, so `&`, `&amp;` and
	 * `&amp;amp;` read as the same character.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function plain_text( string $text ): string {
		// Bounded: each pass removes one layer, and no real value has more
		// than a few.
		for ( $pass = 0; $pass < 5; $pass++ ) {
			$decoded = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			if ( $decoded === $text ) {
				break;
			}

			$text = $decoded;
		}

		return trim( $text );
	}

	/**
	 * The values a choice field offers, as strings.
	 *
	 * @param mixed $options The row's `options` repeater: `[ [ 'text' => …, 'value' => … ], … ]`.
	 * @return string[]
	 */
	private static function option_values( $options ): array {
		$values = [];

		foreach ( is_array( $options ) ? $options : [] as $option ) {
			if ( is_array( $option ) && isset( $option['value'] ) && is_scalar( $option['value'] ) ) {
				$values[] = (string) $option['value'];
			}
		}

		return $values;
	}
}

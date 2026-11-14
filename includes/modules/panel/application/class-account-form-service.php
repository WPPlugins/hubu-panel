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
			if ( empty( $field['meta_key'] ) ) {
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
					'disable'  => $field['disable'] ?? false,
				];

				if ( in_array( $type, self::VERIFIABLE_TYPES, true ) ) {
					$data[ $defaults[ $type ]['name'] ][ self::CHANGE_VERIFICATION_KEY ] = self::verifies_changes( $field );
				}
				continue;
			}

			if ( empty( $field['meta_key'] ) ) {
				continue;
			}

			$data[ $field['meta_key'] ] = [
				'key'      => $field['meta_key'],
				'label'    => $field['label'] ?? '',
				'type'     => $type,
				'required' => $field['required'] ?? false,
				'disable'  => $field['disable'] ?? false,
			];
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
}

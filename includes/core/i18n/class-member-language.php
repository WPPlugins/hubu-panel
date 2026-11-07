<?php
/**
 * A member's own language: where it is written (spec 2026-11-06 §5.3, C7, C8).
 *
 * Stored in WordPress's own profile `locale` (P2), so `get_user_locale()`,
 * `switch_to_user_locale()` and the recipient-language lookup all read the
 * same value. Empty means "the site default".
 *
 * Written in exactly three places, and never on login (C8: one visit to
 * `/en/` must not flip a Persian member's emails for good):
 * - at registration, from the language the sign-up page was shown in;
 * - when they choose one in the account form's "Language" field;
 * - when they choose one in the panel's language picker ({@see Language_Switch}).
 *
 * Inert while Hubu has one language: no field, nothing written.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Member_Language class.
 */
final class Member_Language {

	/** Name of the account form field. */
	public const FIELD = 'hubu_language';

	/**
	 * Constructor.
	 *
	 * @param Language_Context $context Language context.
	 */
	public function __construct( private Language_Context $context ) {
	}

	/**
	 * Wire WordPress hooks (Hubu's own published filters).
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'hubu/auth/prepare_user_data', array( $this, 'registration_locale' ) );
		add_filter( 'hubu/panel/account_form_fields', array( $this, 'add_field' ) );
		add_filter( 'hubu/panel/account_form_fields_data', array( $this, 'add_field_data' ) );
		add_filter( 'hubu/panel/profile/before_update', array( $this, 'save_choice' ), 10, 2 );
	}

	/**
	 * Give a new account the language of the page it registered on.
	 *
	 * Free's and Pro's registration both build `wp_insert_user()` data
	 * through this filter. Only a language other than the site default is
	 * written, so "empty = default" stays true and a default-language member
	 * follows a later change of the site's default.
	 *
	 * @param mixed $user_data `wp_insert_user()` data.
	 * @return mixed
	 */
	public function registration_locale( $user_data ) {
		if ( ! is_array( $user_data ) || ! empty( $user_data['locale'] ) || ! $this->is_on() ) {
			return $user_data;
		}

		$language = $this->context->current();

		if ( ! $language->is_default() ) {
			$user_data['locale'] = $language->locale();
		}

		return $user_data;
	}

	/**
	 * Add the "Language" field to the account form while members have more
	 * than one language: installed WordPress language packs alone add none.
	 *
	 * @param mixed $fields Rendered account form fields.
	 * @return mixed
	 */
	public function add_field( $fields ) {
		if ( ! is_array( $fields ) || count( $this->context->public_languages() ) < 2 || ! is_user_logged_in() ) {
			return $fields;
		}

		$current = $this->member_language( get_current_user_id() );
		$options = array();

		foreach ( $this->context->public_languages() as $language ) {
			$options[] = array(
				'value' => $language->code(),
				'text'  => $language->native_name(),
			);
		}

		$fields[] = array(
			'name'        => self::FIELD,
			'type'        => 'select',
			'label'       => __( 'Language', 'hubu-panel' ),
			'value'       => $current->code(),
			'options'     => $options,
			'class'       => '',
			'required'    => '',
			'disable'     => false,
			'placeholder' => '',
			'autofocus'   => false,
			'tabindex'    => '',
		);

		return $fields;
	}

	/**
	 * Let server-side validation accept the field.
	 *
	 * @param mixed $data Field metadata keyed by field name.
	 * @return mixed
	 */
	public function add_field_data( $data ) {
		if ( ! is_array( $data ) || ! $this->context->is_active() ) {
			return $data;
		}

		$data[ self::FIELD ] = array(
			'key'      => self::FIELD,
			'label'    => __( 'Language', 'hubu-panel' ),
			'type'     => 'select',
			'required' => false,
			'disable'  => false,
		);

		return $data;
	}

	/**
	 * Store the chosen language as the member's `locale`, and take the field
	 * out of the data so it is never saved as a meta key of its own.
	 *
	 * An unknown code is ignored rather than stored: the value comes from the
	 * browser. Choosing the default language clears the locale (empty =
	 * default).
	 *
	 * @param mixed $user_data Data about to be written.
	 * @param int   $user_id   Member.
	 * @return mixed
	 */
	public function save_choice( $user_data, $user_id = 0 ) {
		if ( ! is_array( $user_data ) || ! array_key_exists( self::FIELD, $user_data ) ) {
			return $user_data;
		}

		$code = is_string( $user_data[ self::FIELD ] ) ? sanitize_key( $user_data[ self::FIELD ] ) : '';
		unset( $user_data[ self::FIELD ] );

		$language = '' === $code ? null : $this->context->language( $code );

		if ( null !== $language && (int) $user_id > 0 ) {
			update_user_meta( (int) $user_id, 'locale', $language->is_default() ? '' : $language->locale() );
		}

		return $user_data;
	}

	/**
	 * The member's language: their profile locale's, else the default.
	 *
	 * @param int $user_id Member.
	 * @return Language
	 */
	public function member_language( int $user_id ): Language {
		$locale = (string) get_user_meta( $user_id, 'locale', true );

		return ( '' === $locale ? null : $this->context->for_locale( $locale ) ) ?? $this->context->default();
	}

	/**
	 * Whether the site has more than one language.
	 *
	 * @return bool
	 */
	private function is_on(): bool {
		return Language_Context::MODE_DARK !== $this->context->mode();
	}
}

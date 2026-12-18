<?php

/**
 * The Login helpers.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication;

use MyThemeShop\Helpers\Param;
use Hubu\Authentication\Application\Username_Generator;
use Hubu\Core\Redirect_Target;
use Hubu\Core\Role_Policy;
use Hubu\Helper;
use Hubu\Helpers\Endpoint_URL;

defined( 'ABSPATH' ) || exit;

/**
 * Auth class.
 */
class Auth_Common {

	/**
	 * Fill in the presentation keys every field partial reads unguarded.
	 *
	 * FINDINGS N-43 and N-45. The ten partials under `views/fields/` read
	 * `$field->class`, `->required`, `->placeholder` and friends with no guard,
	 * and `$field` is a `stdClass` built from an array whose keys vary by field
	 * -- so WHICH partial warns depends entirely on how an admin configured the
	 * form. Two did on this install: the privacy-policy checkbox
	 * (`checkbox.php`, no `class`) and the reset-password field
	 * (`password.php`, no `class`), both printing "Undefined property:
	 * stdClass::$class" into the page.
	 *
	 * Fixed HERE, once, rather than by adding `isset()` to a hundred template
	 * lines: the partials are theme-overridable (R2.5), so a site's own copy of
	 * `phone.php` would not get the guards and would warn again. What a
	 * template can rely on is this function's business.
	 *
	 * ONLY keys whose ABSENCE CARRIES NO MEANING are defaulted, which is why
	 * this list is shorter than the set of keys the partials read:
	 *
	 * - `label` is NOT defaulted. `checkbox.php` guards it with `isset()` to
	 *   decide whether to render a group heading above the options, and a lone
	 *   checkbox correctly has none -- defaulting it to `''` would make that
	 *   guard true and render an empty `<label>` on every checkbox.
	 * - `tabindex`, `maxlength`, `minlength`, `autofocus` and `disable` are not
	 *   defaulted either: every partial guards them with `! empty()` or
	 *   `isset()` and emits the attribute only when set, which is the correct
	 *   behaviour for all five.
	 *
	 * `value` and `required` ARE defaulted, and to `''` specifically, so the
	 * `! empty( $field->value )` guards several partials use keep answering
	 * exactly as they do today.
	 *
	 * @param array<string,mixed> $field One field's definition.
	 * @return array<string,mixed>
	 */
	public static function field_view( array $field ): array {
		$field = array_merge(
			array(
				'name'        => '',
				'type'        => 'text',
				'class'       => '',
				'required'    => '',
				'placeholder' => '',
				'value'       => '',
				'options'     => [],
			),
			$field
		);

		/**
		 * Filter one field's definition immediately before it is rendered.
		 *
		 * The last point a site can reach a field, after the form-level
		 * filters and after these defaults.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string,mixed> $field The field, with presentation keys filled in.
		 */
		return (array) apply_filters( 'hubu/auth/field_view', $field );
	}

	/**
	 * Inline style that sizes the auth-page logo.
	 *
	 * The logo used to take its `width`/`height` from the media library. An SVG
	 * declares its own intrinsic size (often thousands of pixels), so the image
	 * rendered at that size and burst out of the card. The height now comes from
	 * the "Logo height" setting, clamped to a sane range; the width follows the
	 * aspect ratio and can never exceed the container.
	 *
	 * @param mixed $logo The `general.auth_basic_logo` setting.
	 * @return string A value for the `style` attribute.
	 */
	public static function logo_style( $logo ): string {
		$height = is_array( $logo ) && isset( $logo['height'] ) ? (int) $logo['height'] : 0;
		if ( $height < 16 || $height > 80 ) {
			$height = $height > 80 ? 80 : 32;
		}

		return sprintf( 'height:%dpx;width:auto;max-width:100%%;', $height );
	}

	public static function is_auth_page(): bool {
		$page_id = (int) get_option( 'hubu_auth_page_id' );

		// The page or any translation of it (W-01): without this the sign-in
		// form never rendered on `/en/…` (Phase 0, F2).
		return ( $page_id && \Hubu\Core\I18n\Pages::is_current( $page_id ) ) || apply_filters( 'hubu_is_auth_page', false );
	}

	/**
	 * Whether the site accepts new accounts at all.
	 *
	 * ONE reader for `auth_registration_enabled`, because it has three
	 * consumers that have to agree: Free's `Register_Handler`, Pro's
	 * `Pro_Register_Handler` -- whose OTP branch never reaches Free's -- and
	 * the views that decide whether to offer the form. Three call sites each
	 * reading the option and casting it their own way is precisely how
	 * `up_phone`/`hubu_phone` killed reset-by-SMS for months.
	 *
	 * THE UNSAVED CASE IS THE WHOLE CARE HERE. UPF only writes defaults for a
	 * screen somebody has saved, so many sites store no value at all. Such a
	 * site now follows WordPress's own "Anyone can register" (audit FA-06)
	 * rather than a hard-coded `true`, which opened sites that had closed
	 * registration. The one site that changes is one that never saved Setup >
	 * Access AND keeps WordPress registration off -- which is the site that
	 * did not want strangers creating accounts. Saving the Hubu switch on
	 * reopens it.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True when new registrations are accepted.
	 */
	public static function registration_is_open(): bool {
		$configured = Helper::get_settings( 'general.auth_registration_enabled', null );

		/*
		 * AUDIT FA-06 / HUBU-15. "Never saved" used to mean OPEN, whatever the
		 * site's own Settings › General › "Anyone can register" said, so a
		 * site that had closed registration opened it the moment Hubu was
		 * activated. Now:
		 *
		 *     Hubu's setting saved (on or off)  -> it decides, as before
		 *     never saved, site predates this   -> open, as before
		 *     never saved, fresh install         -> WordPress's own choice
		 *
		 * No existing site sees a change; see Registration_Default.
		 */
		$is_open = null === $configured
			? Registration_Default::unsaved_value()
			: (bool) $configured;

		/**
		 * Filters whether the site accepts new registrations.
		 *
		 * Fires for the handlers AND the views, so an integration that closes
		 * signup cannot end up hiding the form while the endpoint still
		 * creates accounts, or the reverse.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $is_open Whether registration is open.
		 */
		return (bool) apply_filters( 'hubu/auth/registration_enabled', $is_open );
	}

	/**
	 * Whether the privacy-policy box is on offer and was not ticked.
	 *
	 * The checkbox is required in the browser and nowhere else, so the consent
	 * a site collects it for could be skipped by posting the form without it.
	 * One reader, as for `registration_is_open()`, because the standard branch
	 * and Pro's code branch both create accounts and must agree.
	 *
	 * THE DEFAULT IS `true`, the same as the field's own: the form shows the box
	 * on a site that never saved the setting, so the server has to ask for it
	 * there too.
	 *
	 * @since 1.0.0
	 *
	 * @param array<string,mixed> $request_data The submitted fields.
	 * @return bool True when consent is required and absent.
	 */
	public static function registration_consent_missing( array $request_data ): bool {
		if ( ! Helper::get_settings( 'general.auth_registration_privacy_policy_enabled', true ) ) {
			return false;
		}

		return empty( $request_data['privacy-policy'] );
	}

	/**
	 * The role a new registration receives.
	 *
	 * ONE reader, for the same reason as `registration_is_open()`: Free's
	 * `Register_Handler` and Pro's OTP branch both create accounts, and Pro's
	 * branch had a literal `'subscriber'` while Free's passed the raw setting to
	 * a `string` parameter.
	 *
	 * The setting is a UPF `select` whose declared default is a one-element
	 * LIST, and a saved value is the same shape. Handing that straight to
	 * `Register_Request::ensure_role( string )` is a `TypeError`, which made
	 * every sign-up on a site with a saved role a fatal. A bare string from an
	 * older save is read as well.
	 *
	 * A role that no longer exists, or `administrator` (which the field excludes
	 * from its own list, but a hand-edited option or an import could carry),
	 * falls back to `subscriber`: a typo must not hand out the wrong privileges,
	 * and WordPress itself would refuse to create a user with an unknown role.
	 *
	 * @since 1.0.0
	 *
	 * @return string A registered role slug, never administrator.
	 */
	public static function default_registration_role(): string {
		$configured = Helper::get_settings( 'general.auth_registration_default_role', 'subscriber' );
		$role       = is_array( $configured ) ? reset( $configured ) : $configured;
		$role       = is_string( $role ) ? $role : '';

		// Any role that hands over the site (manages users, plugins or options)
		// is refused here as well, not only `administrator`: a setting written
		// by anything other than an administrator must not mint one.
		if ( '' === $role || 'administrator' === $role || null === get_role( $role ) || Role_Policy::grants_site_control( $role ) ) {
			return 'subscriber';
		}

		return $role;
	}

	/**
	 * How a login name is made when a registration did not supply one.
	 *
	 * ONE reader, for the same reason as `registration_is_open()`: Free's
	 * `Register_Handler` and Pro's OTP branch both create accounts through
	 * `prepare_user_data()`, and they must agree on the strategy.
	 *
	 * THE DEFAULT IS `email`, and so is the fallback for anything unreadable: UPF
	 * only writes defaults for a screen somebody has saved, so a site that never
	 * opened Setup > Access has no stored value. A saved value from a radio is a
	 * string; a list from a hand-edited option is read as its first element, and
	 * an unknown word falls back rather than reaching the generator.
	 *
	 * @since 1.2.0
	 *
	 * @return string One of the `Username_Generator::MODE_*` constants.
	 */
	public static function registration_username_mode(): string {
		$configured = Helper::get_settings( 'general.auth_registration_username_mode', Username_Generator::MODE_EMAIL );
		$mode       = is_array( $configured ) ? reset( $configured ) : $configured;
		$modes      = array( Username_Generator::MODE_EMAIL, Username_Generator::MODE_PHONE, Username_Generator::MODE_GENERATED );

		if ( ! is_string( $mode ) || ! in_array( $mode, $modes, true ) ) {
			$mode = Username_Generator::MODE_EMAIL;
		}

		/**
		 * Filters how a missing username is made at registration.
		 *
		 * @since 1.2.0
		 *
		 * @param string $mode `email`, `phone` or `generated`.
		 */
		$filtered = apply_filters( 'hubu/auth/registration_username_mode', $mode );

		return is_string( $filtered ) && in_array( $filtered, $modes, true ) ? $filtered : $mode;
	}

	/**
	 * Id of the page the authentication endpoints hang off.
	 *
	 * Reads the canonical option first — the same source `is_auth_page()` and
	 * `Query::get_endpoints_mask()` use — with the raw setting as fallback.
	 *
	 * @since 1.0.0
	 *
	 * @return int Zero when no auth page is configured.
	 */
	public static function get_auth_page_id(): int {
		return (int) ( get_option( 'hubu_auth_page_id' ) ?: Helper::get_settings( 'general.auth_page' ) );
	}

	/**
	 * Permalink of the authentication page.
	 *
	 * @since 1.0.0
	 *
	 * @return string Empty string when no auth page is configured.
	 */
	public static function get_auth_url(): string {
		$page_id = self::get_auth_page_id();

		// In the visitor's language (W-02).
		return \Hubu\Core\I18n\Pages::hubu_url( $page_id );
	}

	/**
	 * URL of an authentication endpoint, e.g. get_endpoint_url('register').
	 *
	 * @since 1.0.0
	 *
	 * @param string $endpoint Endpoint key or slug, e.g. 'two-steps'.
	 * @param string $value    Optional sub-value.
	 *
	 * @return string
	 */
	public static function get_endpoint_url( string $endpoint, string $value = '' ): string {
		return Endpoint_URL::get( self::endpoint_slug( $endpoint ), $value, self::get_auth_url() );
	}

	/**
	 * A link to another auth page that keeps this request's `redirect_to`.
	 *
	 * For the links between the auth pages — sign in, sign up, forgot
	 * password — so a visitor who arrived to reach a particular page and
	 * wandered to the sign-up form still lands on that page at the end. A link
	 * built with get_endpoint_url() alone drops the destination on the way.
	 *
	 * @since 1.0.2
	 *
	 * @param string $endpoint Endpoint key, or '' for the sign-in page itself.
	 * @return string Empty string when no auth page is configured.
	 */
	public static function carried_url( string $endpoint = '' ): string {
		$url = '' === $endpoint ? self::get_auth_url() : self::get_endpoint_url( $endpoint );

		return Redirect_Target::appended( $url, Redirect_Target::requested() );
	}

	/**
	 * Resolve the slug an authentication endpoint key is registered under.
	 *
	 * The keys are fixed but `hubu/auth/get_query_vars` lets integrations rename
	 * the slugs, so the map is the live answer rather than the key itself.
	 *
	 * @since 1.0.0
	 *
	 * @param string $endpoint Endpoint key or slug.
	 *
	 * @return string
	 */
	public static function endpoint_slug( string $endpoint ): string {
		$slugs = (array) apply_filters( 'hubu/auth/get_query_vars', Query::default_query_vars() );

		return isset( $slugs[ $endpoint ] ) && '' !== $slugs[ $endpoint ] ? (string) $slugs[ $endpoint ] : $endpoint;
	}

	public static function get_login_form_fields() {
		$login_fields = [
			[
				'type'        => 'text',
				'name'        => 'username',
				'label'       => esc_html( self::get_login_methods_title() ),
				'placeholder' => esc_html( self::get_login_methods_title() ),
				'required'    => 'required',
				'class'       => '',
				'autofocus'   => true,
				'tabindex'    => 1,
				// The longest an email address can be: this field also takes one.
				'maxlength'   => 254,
				'minlength'   => 1,
			],
			[
				'type'        => 'password',
				'name'        => 'password',
				'label'       => esc_html__( 'Password', 'hubu-panel' ),
				'placeholder' => esc_html__( '············', 'hubu-panel' ),
				'required'    => 'required',
				'class'       => '',
				'forgot'      => true,
				'confirm'     => false,
				'tabindex'    => 2,
			],
			[
				'type'     => 'checkbox',
				'name'     => 'remember',
				'required' => 'optional',
				'class'    => '',
				'tabindex' => 3,
				'options'  => [
					[
						'value' => 'remember',
						'text'  => esc_html__( 'Remember Me', 'hubu-panel' ),
					],
				],
			],
		];

		return apply_filters( 'hubu/auth/login_form_fields', $login_fields );
	}
	public static function get_login_form_buttons() {
		$login_buttons = [
			[
				'type'  => 'submit',
				'text'  => esc_html__( 'Sign in', 'hubu-panel' ),
				'id'    => 'login_btn',
				'color' => 'primary',
				'class' => '',
			],
		];

		return apply_filters( 'hubu/auth/login_form_buttons', $login_buttons );
	}

	public static function get_forgot_form_fields() {
		$forgot_fields = [
			[
				'type'        => 'text',
				'name'        => 'username',
				'label'       => esc_html( self::get_forgot_pass_methods_title() ),
				'placeholder' => esc_html( self::get_forgot_pass_methods_title() ),
				'required'    => 'required',
				'autofocus'   => true,
				'tabindex'    => 1,
			],
		];

		return apply_filters( 'hubu/auth/forgot_pass_form_fields', $forgot_fields );
	}

	/**
	 * Retrieves the form fields for the password reset form.
	 *
	 * This method returns an array of form fields that are required for the password reset form.
	 * The array includes field names as keys and field attributes as values.
	 *
	 * @return array An array of form fields for the password reset form.
	 */
	public static function get_reset_form_fields() {
		$reset_fields = [
			[
				'type'        => 'password',
				'name'        => 'password',
				'label'       => esc_html__( 'New Password', 'hubu-panel' ),
				'placeholder' => esc_html__( '············', 'hubu-panel' ),
				'required'    => 'required',
				'forgot'      => false,
				'tabindex'    => 1,
			],
			[
				'type'        => 'password',
				'name'        => 'confirm_password',
				'label'       => esc_html__( 'Confirm Password', 'hubu-panel' ),
				'placeholder' => esc_html__( '············', 'hubu-panel' ),
				'required'    => 'required',
				'equalTo'     => 'password',
				'forgot'      => false,
				'tabindex'    => 2,
			],
		];

		return apply_filters( 'hubu/auth/reset_pass_form_fields', $reset_fields );
	}

	public static function get_login_methods_title(): string {
		$methods = Helper::get_settings( 'general.auth_login_fields' );

		// Unsaved on a fresh install: use the setting's declared default.
		return self::get_auth_methods_title( is_array( $methods ) ? $methods : array( 'username', 'email' ) );
	}

	public static function get_forgot_pass_methods_title(): string {
		return self::get_auth_methods_title( Helper::get_settings( 'general.auth_password_reset_fields' ) );
	}

	public static function get_auth_methods_title( $methods ): string {
		/*
		 * FINDING N-46, a first-run bug. `$methods` comes from
		 * `Helper::get_settings( 'general.auth_login_fields' )`, which answers
		 * FALSE for a setting nobody has saved -- and `foreach` over `false`
		 * is a warning printed into the login page.
		 *
		 * So this fired on exactly one kind of site: a fresh install, before
		 * an administrator had opened the authentication settings. Which is
		 * every install, on its first login page view, and is why no amount of
		 * clicking around a configured site finds it. Surfaced by a unit test
		 * whose harness has no saved settings -- the same condition.
		 */
		$methods = is_array( $methods ) ? $methods : array();
		$title   = '';

		foreach ( $methods as $method ) {
			if ( $method == 'phone' ) {
				continue;
			}
			$title .= self::get_unique_field_title( $method ) . esc_html__( ' or ', 'hubu-panel' );
		}

		return rtrim( $title, esc_html__( ' or ', 'hubu-panel' ) );
	}

	public static function get_unique_field_title( $key ) {
		$fields = self::get_unique_fields();

		return $fields[ $key ] ?? '';
	}

	public static function get_unique_fields(): array {
		$basic  = [
			'email'    => esc_html__( 'Email', 'hubu-panel' ),
			'username' => esc_html__( 'Username', 'hubu-panel' ),
			'phone'    => esc_html__( 'Phone number', 'hubu-panel' ),
		];
		$unique = array_merge( $basic, self::get_auth_form_unique_fields() );

		return apply_filters( 'hubu/auth/authentication_unique_fields', $unique );
	}

	private static function get_auth_form_unique_fields(): array {
		// Nothing is stored until the form builder is first saved, which on a
		// fresh install means no `auth_form` key at all.
		$settings = Helper::get_settings( 'auth_form' );
		$options  = is_array( $settings ) ? ( $settings['auth_form'] ?? [] ) : [];
		$fields   = [];
		if ( ! empty( $options ) ) {
			foreach ( $options as $field ) {
				if ( ! empty( $field['unique'] ) ) {
					$fields[ $field['key'] ] = $field['label'];
				}
			}
		}

		return $fields;
	}

	/**
	 * Mask sensitive parts of destination for privacy.
	 *
	 * @param string $identifier Email or phone to mask.
	 * @param string $type       Type of identifier ('email' or 'phone').
	 * @return string Masked identifier.
	 */
	public static function mask( string $identifier, string $type ): string {
		if ( $type === 'email' ) {
			// Mask email: j***@example.com
			$parts = explode( '@', $identifier );
			if ( count( $parts ) !== 2 ) {
				return $identifier; // Invalid email format, return as is
			}

			$name   = $parts[0];
			$domain = $parts[1];

			if ( strlen( $name ) <= 1 ) {
				return $identifier; // Too short to mask
			}

			$masked_name = substr( $name, 0, 1 ) . str_repeat( '*', strlen( $name ) - 1 );
			return $masked_name . '@' . $domain;
		}
		if ( $type === 'phone' ) {
			// Mask phone: +1******1234 (keep country code and last 4 digits)
			$length = strlen( $identifier );

			if ( $length <= 4 ) {
				return $identifier; // Too short to mask
			}

			// Keep first 2 chars (usually country code) and last 4 digits
			$prefix        = substr( $identifier, 0, 2 );
			$suffix        = substr( $identifier, -4 );
			$masked_middle = str_repeat( '*', $length - 6 );

			return $prefix . $masked_middle . $suffix;
		}

		return $identifier; // Fallback for unknown channel types
	}
}

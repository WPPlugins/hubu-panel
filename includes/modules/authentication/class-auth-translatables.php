<?php
/**
 * The authentication settings the multilingual layer knows about
 * (spec 2026-11-06, Phase 4 pilot: the sign-in screens' texts).
 *
 * Declares, on `hubu/i18n/settings`:
 * - VARIES: the auth screens' titles and subtitles (Appearance ▸ Auth screens)
 *   and the locked-account message (Authentication ▸ Security);
 * - SHARED: the security settings next to them, so the language switcher can
 *   show the admin they are the same in every language (spec D2).
 *
 * It is also the one home of the auth screens' default texts: the settings
 * field and the untouched-default rule (spec R1) read the same strings, so
 * they can never drift.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Authentication
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Authentication;

defined( 'ABSPATH' ) || exit;

/**
 * Auth_Translatables class.
 */
final class Auth_Translatables {

	/**
	 * Hook the declarations in. Cheap: a filter callback.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'hubu/i18n/settings', array( self::class, 'declare_settings' ) );
	}

	/**
	 * The auth screens' default texts, translated in the current language.
	 *
	 * @return array<string, string>
	 */
	public static function screen_defaults(): array {
		return array(
			'login_title'                 => esc_html__( 'Login to your account 👋', 'hubu-panel' ),
			'login_subtitle'              => esc_html__( 'Please sign-in to your account and start the adventure', 'hubu-panel' ),
			'register_title'              => esc_html__( 'Register as new user ✍️', 'hubu-panel' ),
			'register_subtitle'           => esc_html__( 'Please complete the sign-up form to experience our site as a user', 'hubu-panel' ),
			'forgot_title'                => esc_html__( 'Forgot Password? 🔒', 'hubu-panel' ),
			'forgot_subtitle'             => esc_html__( 'Enter your information and we will send you instructions to reset your password', 'hubu-panel' ),
			'reset_title'                 => esc_html__( 'Reset Password 🔒', 'hubu-panel' ),
			'reset_subtitle'              => esc_html__( 'Enter your new password, a pass that you will remember', 'hubu-panel' ),
			'forgot_check_email_title'    => esc_html__( 'Check your email ✉️', 'hubu-panel' ),
			'forgot_check_email_subtitle' => esc_html__( "Password reset link has been sent to your email, check it. \nIf you did not receive the email in your inbox, check the spam folder", 'hubu-panel' ),
		);
	}

	/**
	 * `hubu/i18n/settings` callback.
	 *
	 * @param mixed $map Declarations so far.
	 * @return array
	 */
	public static function declare_settings( $map ): array {
		$map = is_array( $map ) ? $map : array();

		$screens = array(
			'login'              => __( 'Login', 'hubu-panel' ),
			'register'           => __( 'Register', 'hubu-panel' ),
			'forgot'             => __( 'Forgot password', 'hubu-panel' ),
			'reset'              => __( 'Reset password', 'hubu-panel' ),
			'forgot_check_email' => __( 'Forgot check email', 'hubu-panel' ),
		);

		foreach ( $screens as $screen => $screen_label ) {
			foreach ( array( 'title', 'subtitle' ) as $part ) {
				$key = $screen . '_' . $part;

				$map['hubu_options'][ 'auth_basic_tabs.' . $key ] = array(
					'class'   => 'varies',
					'section' => 'auth_graphic',
					'type'    => 'title' === $part ? 'text' : 'textarea',
					/* translators: 1: auth screen ("Login"), 2: "Title" or "Subtitle". */
					'label'   => sprintf( __( '%1$s · %2$s', 'hubu-panel' ), $screen_label, 'title' === $part ? __( 'Title', 'hubu-panel' ) : __( 'Subtitle', 'hubu-panel' ) ),
					'default' => static fn(): string => self::screen_defaults()[ $key ],
				);
			}
		}

		$map['hubu_options']['auth_basic_logo.text'] = array(
			'class'   => 'varies',
			'section' => 'auth_graphic',
			'type'    => 'text',
			'label'   => __( 'Logo text', 'hubu-panel' ),
		);

		$map['hubu_options']['auth_locked_account_message'] = array(
			'class'   => 'varies',
			'section' => 'auth_security',
			'type'    => 'textarea',
			'label'   => __( 'Message shown to a locked account', 'hubu-panel' ),
		);

		// Per language: where each flow sends people afterwards (an English
		// visitor may belong on /en/shop). The switches that turn the
		// redirects on stay shared.
		foreach ( array(
			'auth_login_redirect_url.url'          => __( 'Redirect after sign-in', 'hubu-panel' ),
			'auth_registration_redirect_url.url'   => __( 'Redirect after sign-up', 'hubu-panel' ),
			'auth_password_reset_redirect_url.url' => __( 'Redirect after password reset', 'hubu-panel' ),
		) as $key => $label ) {
			$map['hubu_options'][ $key ] = array(
				'class'   => 'varies',
				'section' => 'auth_redirects',
				'control' => 'url',
				'label'   => $label,
			);
		}

		// Shared, declared so the language switcher can name them as locked.
		$shared = array(
			'auth_password_policy_enabled'          => __( 'Require strong passwords', 'hubu-panel' ),
			'auth_password_min_length'              => __( 'Minimum password length', 'hubu-panel' ),
			'auth_throttle_login_attempts'          => __( 'Sign-in attempts allowed', 'hubu-panel' ),
			'auth_throttle_registration_attempts'   => __( 'Sign-ups allowed', 'hubu-panel' ),
			'auth_throttle_password_reset_attempts' => __( 'Recovery requests allowed', 'hubu-panel' ),
			'auth_throttle_lockout_seconds'         => __( 'Lockout after the allowance runs out', 'hubu-panel' ),
		);

		foreach ( $shared as $key => $label ) {
			$map['hubu_options'][ $key ] = array(
				'class'   => 'shared',
				'section' => 'auth_security',
				'label'   => $label,
			);
		}

		foreach ( array(
			'auth_template'         => __( 'Graphic', 'hubu-panel' ),
			'auth_basic_logo.logo'  => __( 'Logo', 'hubu-panel' ),
			'auth_basic_background' => __( 'Background', 'hubu-panel' ),
		) as $key => $label ) {
			$map['hubu_options'][ $key ] = array(
				'class'   => 'shared',
				'section' => 'auth_graphic',
				'label'   => $label,
			);
		}

		return $map;
	}
}

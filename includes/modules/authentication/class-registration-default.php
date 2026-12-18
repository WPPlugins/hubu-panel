<?php
/**
 * Registration_Default — what "Allow registration" means on a site that never
 * saved it.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Authentication;

defined( 'ABSPATH' ) || exit;

/*
 * AUDIT FA-06 / HUBU-15, and the constraint that came with it: existing sites
 * must not change.
 *
 * The switch is registered with a default, but UPF stores a default only once
 * somebody saves the screen, so most sites have NO stored value -- and "no
 * value" used to mean OPEN, whatever WordPress's own Settings › General ›
 * "Anyone can register" said. A site that had closed registration in WordPress
 * opened it the moment Hubu was activated.
 *
 * The fix applies to NEW installs only:
 *
 *     fresh install                  -> follows `users_can_register`
 *     site that already ran Hubu     -> open, exactly as before; `true` is
 *                                       stored for the missing key, so the
 *                                       settings screen shows it and saving
 *                                       the screen keeps it
 *
 * The decision is made once per site and recorded in `MARKER`. "Already ran
 * Hubu" is read from the plugin's own install record before the upgrade
 * routine moves it forward: `hubu_version` older than the running version
 * (modules boot at `init`; `Updates::do_updates()` bumps the version on
 * `admin_init`), or -- for a site re-activated from fresh files, where
 * activation has already rewritten `hubu_version` -- settings that were
 * stored before this rule existed.
 */

/**
 * Decides, once, how a never-saved registration switch reads.
 */
final class Registration_Default {

	/**
	 * Option recording the decision. Internal; not a setting.
	 */
	public const MARKER = 'hubu_auth_registration_default';

	/**
	 * The site predates the rule: a never-saved switch is open.
	 */
	public const LEGACY = 'legacy';

	/**
	 * A fresh install: a never-saved switch follows WordPress.
	 */
	public const MEMBERSHIP = 'membership';

	/**
	 * Where the switch is stored.
	 */
	private const SETTINGS_OPTION = 'hubu_options';

	/**
	 * The switch's key inside it.
	 */
	private const SETTING_KEY = 'auth_registration_enabled';

	/**
	 * How a switch nobody saved reads on this site.
	 *
	 * @return bool
	 */
	public static function unsaved_value(): bool {
		return self::LEGACY === self::resolve() ? true : (bool) get_option( 'users_can_register' );
	}

	/**
	 * The site's rule, deciding it on first call.
	 *
	 * @return string `LEGACY` or `MEMBERSHIP`.
	 */
	public static function resolve(): string {
		$recorded = get_option( self::MARKER );

		if ( self::LEGACY === $recorded || self::MEMBERSHIP === $recorded ) {
			return $recorded;
		}

		$rule = self::site_predates_rule() ? self::LEGACY : self::MEMBERSHIP;

		if ( self::LEGACY === $rule ) {
			self::store_open_switch();
		}

		update_option( self::MARKER, $rule, true );

		return $rule;
	}

	/**
	 * Whether this site ran Hubu before the rule existed.
	 *
	 * @return bool
	 */
	private static function site_predates_rule(): bool {
		$installed = get_option( 'hubu_version' );
		$running   = function_exists( 'hubu' ) && isset( hubu()->version ) ? (string) hubu()->version : '';

		if ( is_string( $installed ) && '' !== $installed && '' !== $running && version_compare( $installed, $running, '<' ) ) {
			return true;
		}

		$settings = get_option( self::SETTINGS_OPTION );

		return is_array( $settings ) && array() !== $settings;
	}

	/**
	 * Store today's behaviour for the missing key.
	 *
	 * @return void
	 */
	private static function store_open_switch(): void {
		$settings = get_option( self::SETTINGS_OPTION );
		$settings = is_array( $settings ) ? $settings : array();

		if ( array_key_exists( self::SETTING_KEY, $settings ) ) {
			return;
		}

		$settings[ self::SETTING_KEY ] = true;

		update_option( self::SETTINGS_OPTION, $settings );
	}
}

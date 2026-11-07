<?php
/**
 * The WordPress locale state the multilingual layer reads and changes.
 *
 * A port (guide R3.33a): `Language_Context` never calls `switch_to_locale()`
 * or `get_user_locale()` itself, so its switching contract can be unit-tested
 * against a fake, including the case Phase 0 proved, where a provider's
 * locale filter makes core's switch a no-op.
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
 * Locale_Environment_Interface.
 */
interface Locale_Environment_Interface {

	/**
	 * The admin's multilingual setting (`multilingual_mode`): `auto` (on when
	 * a multilingual plugin is active), `on` or `off`.
	 *
	 * @return string
	 */
	public function multilingual_mode(): string;

	/**
	 * The site locale (`get_locale()`).
	 *
	 * @return string
	 */
	public function site_locale(): string;

	/**
	 * The current user's locale, the site's when they set none (`get_user_locale()`).
	 *
	 * @return string
	 */
	public function user_locale(): string;

	/**
	 * The site's configured language (Settings › General, `WPLANG`), which no
	 * plugin or request changes. `en_US` when none is set.
	 *
	 * @return string
	 */
	public function site_language(): string;

	/**
	 * The language the logged-in member chose (user meta `locale`), or ''
	 * when they chose none or nobody is logged in.
	 *
	 * @return string
	 */
	public function member_locale(): string;

	/**
	 * The language a visitor chose on the panel or sign-in pages (the
	 * `hubu_lang` cookie), or ''.
	 *
	 * @return string
	 */
	public function chosen_language(): string;

	/**
	 * The language a multilingual plugin remembers for this visitor (WPML's
	 * or Polylang's language cookie, as the request arrived), or ''.
	 *
	 * @return string
	 */
	public function plugin_language(): string;

	/**
	 * Tell the multilingual plugin this visitor's language, so the rest of
	 * the site follows the choice made in Hubu (its cookie, when it keeps one).
	 *
	 * @param string $code The plugin's own language code.
	 * @return void
	 */
	public function remember_plugin_language( string $code ): void;

	/**
	 * The browser's languages in order of preference (`Accept-Language`).
	 *
	 * @return string[]
	 */
	public function browser_languages(): array;

	/**
	 * Locales with a WordPress translation installed, `en_US` included.
	 *
	 * @return string[]
	 */
	public function installed_locales(): array;

	/**
	 * A wp-admin screen (not an AJAX or REST request).
	 *
	 * @return bool
	 */
	public function is_admin_screen(): bool;

	/**
	 * Someone is logged in.
	 *
	 * @return bool
	 */
	public function is_logged_in(): bool;

	/**
	 * Every plugin has loaded, so providers can be detected.
	 *
	 * @return bool
	 */
	public function plugins_loaded(): bool;

	/**
	 * Core `switch_to_locale()`.
	 *
	 * @param string $locale Locale.
	 * @return bool Whether core switched (false when it already "is" that locale).
	 */
	public function switch_locale( string $locale ): bool;

	/**
	 * Core `restore_previous_locale()`.
	 *
	 * @return void
	 */
	public function restore_locale(): void;

	/**
	 * Reload Hubu's own text domains (Free and Pro) in `$locale`.
	 *
	 * @param string $locale Locale.
	 * @return void
	 */
	public function reload_textdomains( string $locale ): void;
}

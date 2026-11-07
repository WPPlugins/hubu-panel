<?php
/**
 * Multilingual layer hook catalogue — every tag the layer applies or fires.
 *
 * Public API (guide R2.10). Each published tag has a row in this folder's
 * README.md with its arguments, `@since` and `@stability`.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

use Hubu\Core\Hook_Catalogue;

defined( 'ABSPATH' ) || exit;

/**
 * I18n_Hooks class.
 */
final class I18n_Hooks extends Hook_Catalogue {

	/**
	 * Filter. Supply a Language_Provider_Interface for a multilingual plugin
	 * Hubu does not know. Args: `null|Language_Provider_Interface`.
	 */
	public const PROVIDER = 'hubu/i18n/provider';

	/**
	 * Filter. The languages of the generic filter provider, as arrays with
	 * `locale` plus optional `provider_code`, `name`, `native_name`, `is_rtl`,
	 * `is_default`. Two or more switch the provider on. Args: `array`.
	 */
	public const LANGUAGES = 'hubu/i18n/languages';

	/**
	 * Filter. The current language code for the generic filter provider.
	 * Args: `null|string`.
	 */
	public const CURRENT_LANGUAGE = 'hubu/i18n/current_language';

	/**
	 * Filter. Whose language wins on logged-in pages when a provider is
	 * active: `auto` (the provider's, spec D4), `provider`, or `user`.
	 * Args: `string`.
	 */
	public const LANGUAGE_SOURCE = 'hubu/i18n/language_source';

	/**
	 * Filter. Declare settings as `text`, `per_language` or `shared`, as
	 * `option => path => entry` (see Setting_Class_Registry). Undeclared keys
	 * are shared. Args: `array`.
	 */
	public const SETTINGS = 'hubu/i18n/settings';

	/**
	 * Filter. Whether a front-end page's Hubu REST/AJAX requests are tagged
	 * with its language (`X-Hubu-Lang`). Default: true on the panel and auth
	 * pages. Add a page that embeds Hubu UI elsewhere. Args: `bool`.
	 */
	public const TAG_REQUESTS = 'hubu/i18n/tag_requests';

	/**
	 * Action, internal. Both plugins reload their text domain in the given
	 * locale. Fired by Language_Context when core's switch did not.
	 * Args: `string $locale`.
	 */
	public const INTERNAL_RELOAD_TEXTDOMAINS = 'hubu/i18n/internal/reload_textdomains';
}

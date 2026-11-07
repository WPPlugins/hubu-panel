<?php
/**
 * Picks the language provider for this site.
 *
 * Order (spec v2 §5.3): a provider supplied through `hubu/i18n/provider`,
 * then WPML, Polylang, TranslatePress, the generic filter provider, and
 * finally WordPress core.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

use Hubu\Core\I18n\Providers\Core_Provider;
use Hubu\Core\I18n\Providers\Filter_Provider;
use Hubu\Core\I18n\Providers\Polylang_Provider;
use Hubu\Core\I18n\Providers\Translatepress_Provider;
use Hubu\Core\I18n\Providers\Wpml_Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Provider_Detector class.
 */
final class Provider_Detector {

	/**
	 * Constructor.
	 *
	 * @param Locale_Environment_Interface       $environment WordPress locale state.
	 * @param Language_Provider_Interface[]|null $candidates  Override for the built-in list (tests).
	 */
	public function __construct(
		private Locale_Environment_Interface $environment,
		private ?array $candidates = null
	) {
	}

	/**
	 * The provider to use.
	 *
	 * @return Language_Provider_Interface
	 */
	public function detect(): Language_Provider_Interface {
		$custom = I18n_Hooks::filter( I18n_Hooks::PROVIDER, null );

		if ( $custom instanceof Language_Provider_Interface && $custom->is_active() ) {
			return $custom;
		}

		$candidates = $this->candidates ?? array(
			new Wpml_Provider(),
			new Polylang_Provider(),
			new Translatepress_Provider(),
			new Filter_Provider(),
		);

		foreach ( $candidates as $candidate ) {
			if ( $candidate instanceof Language_Provider_Interface && $candidate->is_active() ) {
				return $candidate;
			}
		}

		return new Core_Provider( $this->environment );
	}
}

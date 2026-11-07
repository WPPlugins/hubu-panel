<?php
/**
 * WordPress core as the language provider: no multilingual plugin.
 *
 * Languages are the installed WordPress translations, the default is the site
 * locale. It never decides a "current" language itself: in native mode the
 * language is the member's own locale, or the site's for visitors (spec §5.1,
 * P4), and Language_Context applies that rule.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n\Providers
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n\Providers;

use Hubu\Core\I18n\Language;
use Hubu\Core\I18n\Language_Provider_Interface;
use Hubu\Core\I18n\Locale_Environment_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Core_Provider class.
 */
final class Core_Provider implements Language_Provider_Interface {

	/**
	 * Languages, built once.
	 *
	 * @var Language[]|null
	 */
	private ?array $languages = null;

	/**
	 * Constructor.
	 *
	 * @param Locale_Environment_Interface $environment WordPress locale state.
	 */
	public function __construct( private Locale_Environment_Interface $environment ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'core';
	}

	/**
	 * Core is always available; whether the layer is dark is decided from
	 * how many languages it reports.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function languages(): array {
		if ( null !== $this->languages ) {
			return $this->languages;
		}

		$site = $this->environment->site_locale();
		$list = array(
			Language::create(
				array(
					'locale'     => $site,
					'is_default' => true,
				)
			),
		);

		foreach ( $this->environment->installed_locales() as $locale ) {
			if ( $locale !== $site && '' !== $locale ) {
				$list[] = Language::create( array( 'locale' => $locale ) );
			}
		}

		$this->languages = Language::disambiguate( $list );

		return $this->languages;
	}

	/**
	 * {@inheritDoc}
	 */
	public function current_code(): ?string {
		return null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function capabilities(): array {
		return array( self::CAP_SWITCH );
	}

	/**
	 * {@inheritDoc}
	 */
	public function translate_object_id( int $id, string $type, string $provider_code ): ?int {
		return $id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function localize_url( string $url, string $provider_code ): string {
		return $url;
	}

	/**
	 * Core switching is the core locale, which Language_Context drives.
	 *
	 * @param string $provider_code Target.
	 * @return bool Always false: nothing to restore here.
	 */
	public function switch_to( string $provider_code ): bool {
		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore(): void {
	}
}

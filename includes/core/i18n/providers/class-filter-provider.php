<?php
/**
 * A provider built from two filters, for any multilingual setup Hubu does
 * not know (spec v2 §5.3, "Filter_Provider").
 *
 * ```php
 * add_filter( 'hubu/i18n/languages', fn() => array(
 *     array( 'locale' => 'fa_IR', 'provider_code' => 'fa', 'is_default' => true ),
 *     array( 'locale' => 'en_US', 'provider_code' => 'en' ),
 * ) );
 * add_filter( 'hubu/i18n/current_language', fn() => my_site_language() );
 * ```
 *
 * It maps no content and localises no URL; a site needing those supplies a
 * full Language_Provider_Interface through `hubu/i18n/provider` instead.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n\Providers
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n\Providers;

use Hubu\Core\I18n\I18n_Hooks;
use Hubu\Core\I18n\Language;
use Hubu\Core\I18n\Language_Provider_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Filter_Provider class.
 */
final class Filter_Provider implements Language_Provider_Interface {

	/**
	 * Languages, built once.
	 *
	 * @var Language[]|null
	 */
	private ?array $languages = null;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'filter';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return count( $this->languages() ) > 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function languages(): array {
		if ( null !== $this->languages ) {
			return $this->languages;
		}

		$rows = I18n_Hooks::filter( I18n_Hooks::LANGUAGES, array() );
		$list = array();

		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			if ( ! is_array( $row ) || '' === trim( (string) ( $row['locale'] ?? '' ) ) ) {
				continue;
			}
			$list[] = Language::create( $row );
		}

		// Exactly one default: the first flagged, else the first listed.
		$has_default = false;
		foreach ( $list as $language ) {
			$has_default = $has_default || $language->is_default();
		}
		if ( ! $has_default && array() !== $list ) {
			$first   = $list[0];
			$list[0] = Language::create(
				array(
					'locale'        => $first->locale(),
					'provider_code' => $first->provider_code(),
					'code'          => $first->code(),
					'name'          => $first->name(),
					'native_name'   => $first->native_name(),
					'is_rtl'        => $first->is_rtl(),
					'is_default'    => true,
				)
			);
		}

		usort( $list, static fn( Language $a, Language $b ): int => (int) $b->is_default() - (int) $a->is_default() );

		$this->languages = Language::disambiguate( $list );

		return $this->languages;
	}

	/**
	 * {@inheritDoc}
	 */
	public function current_code(): ?string {
		$code = I18n_Hooks::filter( I18n_Hooks::CURRENT_LANGUAGE, null );

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function capabilities(): array {
		return array();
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
	 * {@inheritDoc}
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

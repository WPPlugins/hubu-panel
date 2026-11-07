<?php
/**
 * Polylang as a language provider.
 *
 * Uses Polylang's public `pll_*` API. Polylang has no documented "switch
 * language" call, so switching sets `PLL()->curlang`, which is what its own
 * code reads and what its locale filter follows (Phase 0 test 0.4).
 *
 * Polylang free cannot share one slug across translations (Phase 0 F4): do
 * not assume a translated page has the default page's slug.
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

defined( 'ABSPATH' ) || exit;

/**
 * Polylang_Provider class.
 */
final class Polylang_Provider implements Language_Provider_Interface {

	/**
	 * Polylang language objects (or null) to restore, innermost last.
	 *
	 * @var array<int, object|null>
	 */
	private array $previous = array();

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
		return 'polylang';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return function_exists( 'pll_languages_list' ) && function_exists( 'PLL' ) && count( $this->languages() ) > 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function languages(): array {
		if ( null !== $this->languages ) {
			return $this->languages;
		}

		$this->languages = array();

		if ( ! function_exists( 'PLL' ) || ! isset( PLL()->model ) ) {
			return $this->languages;
		}

		$default = function_exists( 'pll_default_language' ) ? (string) pll_default_language() : '';
		$list    = array();

		foreach ( (array) PLL()->model->get_languages_list() as $language ) {
			if ( ! is_object( $language ) || empty( $language->slug ) || empty( $language->locale ) ) {
				continue;
			}

			$list[] = Language::create(
				array(
					'locale'        => (string) $language->locale,
					'provider_code' => (string) $language->slug,
					'name'          => (string) ( $language->name ?? '' ),
					'native_name'   => (string) ( $language->name ?? '' ),
					'is_rtl'        => isset( $language->is_rtl ) ? (bool) $language->is_rtl : null,
					'is_default'    => (string) $language->slug === $default,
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
		if ( ! function_exists( 'pll_current_language' ) ) {
			return null;
		}

		$code = pll_current_language();

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function capabilities(): array {
		return array( self::CAP_CONTENT_MAPPING, self::CAP_URL_LOCALIZATION, self::CAP_SWITCH, self::CAP_OWNS_LOCALE );
	}

	/**
	 * {@inheritDoc}
	 */
	public function translate_object_id( int $id, string $type, string $provider_code ): ?int {
		if ( post_type_exists( $type ) ) {
			$translated = function_exists( 'pll_get_post' ) ? pll_get_post( $id, $provider_code ) : null;
		} else {
			$translated = function_exists( 'pll_get_term' ) ? pll_get_term( $id, $provider_code ) : null;
		}

		return is_numeric( $translated ) && (int) $translated > 0 ? (int) $translated : null;
	}

	/**
	 * The provider code of the language a post is written in, or null.
	 *
	 * @param int $id Post ID.
	 * @return string|null
	 */
	public function post_language( int $id ): ?string {
		$code = function_exists( 'pll_get_post_language' ) ? pll_get_post_language( $id, 'slug' ) : null;

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function localize_url( string $url, string $provider_code ): string {
		if ( ! function_exists( 'PLL' ) || ! isset( PLL()->links_model, PLL()->model ) ) {
			return $url;
		}

		$language = PLL()->model->get_language( $provider_code );

		return $language ? (string) PLL()->links_model->switch_language_in_link( $url, $language ) : $url;
	}

	/**
	 * {@inheritDoc}
	 */
	public function switch_to( string $provider_code ): bool {
		if ( ! function_exists( 'PLL' ) || ! isset( PLL()->model ) ) {
			return false;
		}

		$language = PLL()->model->get_language( $provider_code );

		if ( ! $language ) {
			return false;
		}

		$this->previous[] = PLL()->curlang ?? null;
		PLL()->curlang    = $language;

		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore(): void {
		if ( array() === $this->previous || ! function_exists( 'PLL' ) ) {
			return;
		}

		PLL()->curlang = array_pop( $this->previous );
	}
}

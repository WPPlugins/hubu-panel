<?php
/**
 * WPML as a language provider.
 *
 * Uses only WPML's documented filter/action API, never its tables. WPML's
 * codes can carry a region (`en-us`, Phase 0 test 0.2), which is why
 * Language keeps the provider code next to Hubu's normalised one.
 *
 * Detection is by `ICL_SITEPRESS_VERSION`, not by the `wpml_*` filters:
 * Polylang answers those filters too (its WPML compatibility layer), and
 * would otherwise be mistaken for WPML.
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
 * Wpml_Provider class.
 */
final class Wpml_Provider implements Language_Provider_Interface {

	/**
	 * Provider codes to switch back to, innermost last.
	 *
	 * @var string[]
	 */
	private array $previous = array();

	/**
	 * Languages, built once.
	 *
	 * @var Language[]|null
	 */
	private ?array $languages = null;

	/**
	 * Constructor.
	 *
	 * @param bool|null $installed Override for the installed check (tests); null reads the WPML constant.
	 */
	public function __construct( private ?bool $installed = null ) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'wpml';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		$installed = $this->installed ?? defined( 'ICL_SITEPRESS_VERSION' );

		if ( ! $installed ) {
			return false;
		}

		// An unfinished setup wizard has no usable language set.
		if ( ! apply_filters( 'wpml_setting', false, 'setup_complete' ) ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.
			return false;
		}

		return count( $this->languages() ) > 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function languages(): array {
		if ( null !== $this->languages ) {
			return $this->languages;
		}

		$default = (string) apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.
		$rows    = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.
		$list    = array();

		foreach ( is_array( $rows ) ? $rows : array() as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$code   = (string) ( $row['code'] ?? $key );
			$locale = (string) ( $row['default_locale'] ?? '' );

			if ( '' === $code || '' === $locale ) {
				continue;
			}

			// Direction comes from the locale, never from `wpml_is_rtl`: that
			// filter reports the CURRENT language whatever code it is given
			// (verified on WPML 5.3.0), which made English read as RTL on a
			// Persian page.
			$list[] = Language::create(
				array(
					'locale'        => $locale,
					'provider_code' => $code,
					'name'          => (string) ( $row['translated_name'] ?? $row['english_name'] ?? '' ),
					'native_name'   => (string) ( $row['native_name'] ?? '' ),
					'is_default'    => $code === $default,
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
		$code = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.

		return is_string( $code ) && '' !== $code && 'all' !== $code ? $code : null;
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
		$translated = apply_filters( 'wpml_object_id', $id, $type, false, $provider_code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.

		return is_numeric( $translated ) && (int) $translated > 0 ? (int) $translated : null;
	}

	/**
	 * The provider code of the language a post is written in, or null.
	 *
	 * @param int $id Post ID.
	 * @return string|null
	 */
	public function post_language( int $id ): ?string {
		$details = apply_filters( 'wpml_post_language_details', null, $id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.

		return is_array( $details ) && ! empty( $details['language_code'] ) ? (string) $details['language_code'] : null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function localize_url( string $url, string $provider_code ): string {
		$localized = apply_filters( 'wpml_permalink', $url, $provider_code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.

		return is_string( $localized ) && '' !== $localized ? $localized : $url;
	}

	/**
	 * {@inheritDoc}
	 */
	public function switch_to( string $provider_code ): bool {
		$this->previous[] = (string) $this->current_code();

		do_action( 'wpml_switch_language', $provider_code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.

		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore(): void {
		if ( array() === $this->previous ) {
			return;
		}

		$previous = array_pop( $this->previous );

		// An empty previous code means "the request's language": WPML restores
		// it when switched to null.
		do_action( 'wpml_switch_language', '' === $previous ? null : $previous ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own API.
	}
}

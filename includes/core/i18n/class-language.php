<?php
/**
 * One language a site serves.
 *
 * The value object every part of the multilingual layer passes around, so no
 * caller reads a locale string and guesses its direction or code again
 * (spec 2026-11-06 §4.1). Pure: no WordPress calls.
 *
 * Three identifiers, each for one job:
 * - `code()`          Hubu's own key: the normalised base subtag (`fa`, `en`).
 *                     Stores and caches are keyed by it, so a site that moves
 *                     from WPML (`en-us`) to Polylang (`en`) keeps its data.
 * - `provider_code()` What the multilingual plugin calls it, needed to switch.
 * - `locale()`        The WordPress locale (`fa_IR`), needed for gettext.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 * @api
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Language class.
 */
final class Language {

	/**
	 * Base subtags of the languages written right to left.
	 *
	 * Used only when a provider does not say. WordPress's own list lives in
	 * each locale's translation (`text direction`), which is not loaded for a
	 * language the request is not in.
	 */
	private const RTL_BASES = array( 'ar', 'arc', 'ary', 'azb', 'ckb', 'dv', 'fa', 'haz', 'he', 'ku', 'ps', 'sd', 'ug', 'ur', 'yi' );

	/**
	 * Constructor. Use {@see self::create()}.
	 *
	 * @param string $code          Normalised code.
	 * @param string $provider_code Provider's own code.
	 * @param string $locale        WordPress locale.
	 * @param string $name          English name.
	 * @param string $native_name   Name in the language itself.
	 * @param bool   $is_rtl        Right to left.
	 * @param bool   $is_default    The site's default language.
	 */
	private function __construct(
		private string $code,
		private string $provider_code,
		private string $locale,
		private string $name,
		private string $native_name,
		private bool $is_rtl,
		private bool $is_default
	) {
	}

	/**
	 * Build a language from loose provider data.
	 *
	 * Only `locale` is required. A missing `provider_code` falls back to the
	 * locale, a missing `code` to the normalised provider code, and a missing
	 * `is_rtl` to the base-subtag list.
	 *
	 * @param array{locale:string, provider_code?:string, code?:string, name?:string, native_name?:string, is_rtl?:bool|null, is_default?:bool} $data Data.
	 * @return self
	 * @throws \InvalidArgumentException When the locale is empty.
	 */
	public static function create( array $data ): self {
		$locale = trim( (string) ( $data['locale'] ?? '' ) );

		if ( '' === $locale ) {
			throw new \InvalidArgumentException( 'A language needs a locale.' );
		}

		$provider_code = trim( (string) ( $data['provider_code'] ?? '' ) );
		$provider_code = '' === $provider_code ? $locale : $provider_code;

		$code = trim( (string) ( $data['code'] ?? '' ) );
		$code = '' === $code ? self::normalise_code( $provider_code ) : strtolower( $code );

		$name = trim( (string) ( $data['name'] ?? '' ) );

		$is_rtl = $data['is_rtl'] ?? null;

		return new self(
			$code,
			$provider_code,
			$locale,
			'' === $name ? $locale : $name,
			trim( (string) ( $data['native_name'] ?? '' ) ) ?: ( '' === $name ? $locale : $name ),
			null === $is_rtl ? self::is_rtl_locale( $locale ) : (bool) $is_rtl,
			(bool) ( $data['is_default'] ?? false )
		);
	}

	/**
	 * The base subtag of a language code or locale, lower case.
	 *
	 * `fa_IR` → `fa`, `en-us` → `en`, `pt-BR` → `pt`. A value whose base is
	 * not two or three letters is returned lower-cased and hyphenated as it is,
	 * so an unusual provider code is never mangled into a collision.
	 *
	 * @param string $raw Code or locale.
	 * @return string
	 */
	public static function normalise_code( string $raw ): string {
		$value = str_replace( '_', '-', strtolower( trim( $raw ) ) );
		$base  = explode( '-', $value )[0];

		return 1 === preg_match( '/^[a-z]{2,3}$/', $base ) ? $base : $value;
	}

	/**
	 * Whether a locale is written right to left, by its base subtag.
	 *
	 * @param string $locale Locale or code.
	 * @return bool
	 */
	public static function is_rtl_locale( string $locale ): bool {
		return in_array( self::normalise_code( $locale ), self::RTL_BASES, true );
	}

	/**
	 * Give each language a unique `code()`.
	 *
	 * Two active languages with the same base subtag (`pt_BR` and `pt_PT`)
	 * would share one store. Those, and only those, are re-keyed by their full
	 * locale (`pt-br`, `pt-pt`), as the spec's collision rule says (§3, v2
	 * §5.5). Order is kept.
	 *
	 * @param Language[] $languages Languages.
	 * @return Language[]
	 */
	public static function disambiguate( array $languages ): array {
		$counts = array();
		foreach ( $languages as $language ) {
			$counts[ $language->code ] = ( $counts[ $language->code ] ?? 0 ) + 1;
		}

		$out = array();
		foreach ( $languages as $language ) {
			if ( $counts[ $language->code ] > 1 ) {
				$language       = clone $language;
				$language->code = str_replace( '_', '-', strtolower( $language->locale ) );
			}
			$out[] = $language;
		}

		return $out;
	}

	/**
	 * Hubu's code.
	 *
	 * @return string
	 */
	public function code(): string {
		return $this->code;
	}

	/**
	 * The provider's code.
	 *
	 * @return string
	 */
	public function provider_code(): string {
		return $this->provider_code;
	}

	/**
	 * WordPress locale.
	 *
	 * @return string
	 */
	public function locale(): string {
		return $this->locale;
	}

	/**
	 * BCP 47 tag for `lang` attributes and `Intl` (`fa-IR`).
	 *
	 * @return string
	 */
	public function tag(): string {
		return str_replace( '_', '-', $this->locale );
	}

	/**
	 * English name.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
	}

	/**
	 * Name in the language itself.
	 *
	 * @return string
	 */
	public function native_name(): string {
		return $this->native_name;
	}

	/**
	 * Right to left.
	 *
	 * @return bool
	 */
	public function is_rtl(): bool {
		return $this->is_rtl;
	}

	/**
	 * `rtl` or `ltr`.
	 *
	 * @return string
	 */
	public function direction(): string {
		return $this->is_rtl ? 'rtl' : 'ltr';
	}

	/**
	 * The site's default language.
	 *
	 * @return bool
	 */
	public function is_default(): bool {
		return $this->is_default;
	}

	/**
	 * Same language.
	 *
	 * @param Language $other Other.
	 * @return bool
	 */
	public function equals( Language $other ): bool {
		return $this->code === $other->code;
	}
}

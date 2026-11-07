<?php
/**
 * Hubu's own list of languages (unified plan 2026-11-07, U0).
 *
 * Hubu owns its languages: the site's language is always the first (the
 * default), and the admin adds the others. A multilingual plugin is never
 * the source of this list; it may only suggest languages to add.
 *
 * Each added language can be a draft (`public = false`): admins can already
 * write its texts, members never get it.
 *
 * Stored in the `hubu_languages` option as a list of
 * `{ locale, name, native_name, is_rtl, public }`. The main language is not
 * chosen here: it is the site's language, or, with a multilingual plugin, that
 * plugin's default (the language visitors get at the site's root).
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
 * Language_Registry class.
 */
final class Language_Registry {

	/** Option name. */
	public const OPTION = 'hubu_languages';

	/**
	 * Reads the stored list.
	 *
	 * @var callable
	 */
	private $loader;

	/**
	 * Stored rows, read once.
	 *
	 * @var array<int, array{locale: string, name: string, native_name: string, is_rtl: bool, public: bool}>|null
	 */
	private ?array $rows = null;

	/**
	 * Languages built from the rows, read once.
	 *
	 * @var Language[]|null
	 */
	private ?array $languages = null;

	/**
	 * Constructor.
	 *
	 * @param Locale_Environment_Interface $environment WordPress locale state.
	 * @param callable|null                $loader      Returns the stored list (tests); the option otherwise.
	 */
	public function __construct( private Locale_Environment_Interface $environment, ?callable $loader = null ) {
		$this->loader = $loader ?? static fn() => function_exists( 'get_option' ) ? get_option( self::OPTION, array() ) : array();
	}

	/**
	 * Every language, the main one first, drafts included.
	 *
	 * @param string|null $main_locale The main language's locale; the site's language when null.
	 * @return Language[]
	 */
	public function languages( ?string $main_locale = null ): array {
		$main = $main_locale ?? $this->environment->site_language();

		if ( null !== $this->languages && $this->languages[0]->locale() === $main ) {
			return $this->languages;
		}

		$own  = $this->row_for( $main );
		$list = array(
			Language::create(
				array(
					'locale'      => $main,
					'name'        => $own['name'] ?? self::display_name( $main, 'en_US' ),
					'native_name' => $own['native_name'] ?? self::display_name( $main, $main ),
					'is_default'  => true,
				)
			),
		);

		foreach ( $this->rows() as $row ) {
			if ( $row['locale'] === $main ) {
				continue;
			}

			$list[] = Language::create(
				array(
					'locale'      => $row['locale'],
					'name'        => '' !== $row['name'] ? $row['name'] : self::display_name( $row['locale'], 'en_US' ),
					'native_name' => '' !== $row['native_name'] ? $row['native_name'] : self::display_name( $row['locale'], $row['locale'] ),
					'is_rtl'      => $row['is_rtl'],
				)
			);
		}

		$this->languages = Language::disambiguate( $list );

		return $this->languages;
	}

	/**
	 * A language's name in another language (`fa_IR` in `fa_IR` → «فارسی»),
	 * or the locale when PHP's intl extension is missing.
	 *
	 * @param string $locale    Locale to name.
	 * @param string $in_locale Language of the name.
	 * @return string
	 */
	public static function display_name( string $locale, string $in_locale ): string {
		if ( ! class_exists( '\Locale' ) ) {
			return $locale;
		}

		$name = (string) \Locale::getDisplayLanguage( $locale, $in_locale );

		if ( '' === $name || $name === $locale ) {
			return $locale;
		}

		return function_exists( 'mb_convert_case' ) ? mb_convert_case( mb_substr( $name, 0, 1 ), MB_CASE_UPPER ) . mb_substr( $name, 1 ) : ucfirst( $name );
	}

	/**
	 * Whether members can get a language. The default always can.
	 *
	 * @param Language $language Language.
	 * @return bool
	 */
	public function is_public( Language $language ): bool {
		if ( $language->is_default() ) {
			return true;
		}

		$row = $this->row_for( $language->locale() );

		return null !== $row && $row['public'];
	}

	/**
	 * The stored rows, normalised: unknown keys dropped, duplicates and
	 * empty locales skipped, order kept.
	 *
	 * @return array<int, array{locale: string, name: string, native_name: string, is_rtl: bool, public: bool}>
	 */
	public function rows(): array {
		if ( null !== $this->rows ) {
			return $this->rows;
		}

		$this->rows = self::normalise( call_user_func( $this->loader ) );

		return $this->rows;
	}

	/**
	 * Clean a submitted or stored list.
	 *
	 * @param mixed $raw List of rows.
	 * @return array<int, array{locale: string, name: string, native_name: string, is_rtl: bool, public: bool}>
	 */
	public static function normalise( $raw ): array {
		$out  = array();
		$seen = array();

		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$locale = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $row['locale'] ?? '' ) );

			if ( '' === $locale || isset( $seen[ $locale ] ) ) {
				continue;
			}

			$seen[ $locale ] = true;
			$out[]           = array(
				'locale'      => $locale,
				'name'        => self::text( $row['name'] ?? '' ),
				'native_name' => self::text( $row['native_name'] ?? '' ),
				'is_rtl'      => array_key_exists( 'is_rtl', $row ) ? (bool) $row['is_rtl'] : Language::is_rtl_locale( $locale ),
				'public'      => ! empty( $row['public'] ),
			);
		}

		return $out;
	}

	/**
	 * Forget what was read (after a save).
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->rows      = null;
		$this->languages = null;
	}

	/**
	 * The stored row of a locale.
	 *
	 * @param string $locale Locale.
	 * @return array{locale: string, name: string, native_name: string, is_rtl: bool, public: bool}|null
	 */
	private function row_for( string $locale ): ?array {
		foreach ( $this->rows() as $row ) {
			if ( $row['locale'] === $locale ) {
				return $row;
			}
		}

		return null;
	}

	/**
	 * A plain one-line string.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function text( $value ): string {
		$value = is_scalar( $value ) ? (string) $value : '';

		return trim( sanitize_text_field( $value ) );
	}
}

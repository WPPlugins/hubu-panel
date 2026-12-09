<?php
/**
 * The bundled translation that stands in for a regional locale.
 *
 * The plugin ships one translation per language, under the one locale that
 * language is usually written in: `hubu-panel-es_ES.mo`, `-de_DE.mo`,
 * `-fr_FR.mo`, `-ar.mo`, `-tr_TR.mo`, `-pt_BR.mo`. WordPress reads `{domain}-{locale}.mo`
 * for the exact locale and nothing else, so a site in Mexican Spanish (es_MX),
 * Austrian German (de_AT), Canadian French (fr_CA) or Moroccan Arabic (ary)
 * found no file and showed English, although a translation of its language
 * was sitting in the same folder.
 *
 * The match is by language. An exact file always wins, so a locale that ships
 * its own (or is given one later) is never overridden, and only the plugin's
 * own `languages/` folder is ever redirected: a language pack from WordPress.org
 * or the site's own override in `WP_LANG_DIR` is left exactly as it is.
 *
 * Hubu Panel Pro carries its own copy of this class (`HubuPro\Core`), so that
 * neither plugin needs the other's files to read its translation.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Locale_Fallback class.
 */
final class Locale_Fallback {

	/**
	 * The locale each language's bundled file is named for, by language code.
	 *
	 * `ary` (Moroccan Arabic) reads the Arabic file: it is Modern Standard
	 * Arabic, the written language every Arabic locale shares. Portuguese is
	 * shipped as Brazilian Portuguese, the larger audience, so `pt_PT` and
	 * `pt_AO` read it rather than English.
	 *
	 * @var array<string, string>
	 */
	private const SHIPPED = [
		'ar'  => 'ar',
		'ary' => 'ar',
		'de'  => 'de_DE',
		'es'  => 'es_ES',
		'fa'  => 'fa_IR',
		'fr'  => 'fr_FR',
		'it'  => 'it_IT',
		'nl'  => 'nl_NL',
		'pt'  => 'pt_BR',
		'tr'  => 'tr_TR',
	];

	/**
	 * The locale whose bundled file stands in for the given one.
	 *
	 * @param string $locale A WordPress locale, such as `es_MX` or `de_DE_formal`.
	 * @return string The stand-in (`es_ES`, `de_DE`); empty when the locale is the
	 *                shipped one already, or its language ships no translation.
	 */
	public static function for_locale( string $locale ): string {
		$parts    = preg_split( '/[_-]/', $locale, 2 );
		$language = strtolower( is_array( $parts ) ? (string) $parts[0] : '' );
		$shipped  = self::SHIPPED[ $language ] ?? '';

		return $shipped === $locale ? '' : $shipped;
	}

	/**
	 * The file to load in place of one that is not there.
	 *
	 * Only a file named `{domain}-{locale}.mo` inside the plugin's own
	 * languages folder is replaced, and only when it does not exist.
	 *
	 * @param string $mofile    The path WordPress is about to load.
	 * @param string $domain    The text domain that load is for.
	 * @param string $directory The plugin's languages folder, without a trailing slash.
	 * @return string The path to load: the stand-in's, or `$mofile` unchanged.
	 */
	public static function mofile( string $mofile, string $domain, string $directory ): string {
		$prefix = $directory . '/' . $domain . '-';

		if ( 0 !== strpos( $mofile, $prefix ) || '.mo' !== substr( $mofile, -3 ) || is_readable( $mofile ) ) {
			return $mofile;
		}

		$stand_in = self::for_locale( substr( $mofile, strlen( $prefix ), -3 ) );

		if ( '' === $stand_in ) {
			return $mofile;
		}

		$candidate = $prefix . $stand_in . '.mo';

		return is_readable( $candidate ) ? $candidate : $mofile;
	}
}

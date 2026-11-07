<?php
/**
 * Cache keys for anything that holds rendered, translatable text.
 *
 * The rule that replaced W-06 (spec R9): no cache Hubu ships today holds
 * translated text, but any future one must build its key here, so the same
 * entry is never served in two languages. Caches of users and counts are
 * language-neutral and do not need it.
 *
 * Pure: no WordPress calls.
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
 * Cache_Key class.
 */
final class Cache_Key {

	/**
	 * `$base` with the language appended, or `$base` itself when there is no
	 * language (the layer is dark), so single-language sites keep their keys.
	 *
	 * @param string $base          Key without language.
	 * @param string $language_code Hubu language code, or ''.
	 * @return string
	 */
	public static function for_text( string $base, string $language_code ): string {
		$code = strtolower( trim( $language_code ) );

		return '' === $code ? $base : $base . ':lang=' . $code;
	}
}

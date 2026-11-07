<?php
/**
 * Translations for JavaScript bundles, built from the plugin's loaded .mo.
 *
 * Why this exists: WordPress's own route (`wp_set_script_translations()`)
 * reads one JSON file per script, generated per locale by WP-CLI's
 * `i18n make-json`. Nothing in Hubu's build produced those files, so every
 * string in every bundle shipped untranslated (ADR-0007 A11).
 *
 * This takes the other road (ADR-0008 §7). The strings of a bundle are listed
 * at build time in `{bundle}.i18n.php` (build/i18n-manifest-plugin.cjs). At
 * enqueue time, attach() looks each one up in the translations WordPress has
 * already loaded for the text domain, and prints the result as `wp.i18n`
 * locale data before the bundle runs. No JSON files, no WP-CLI, and it works
 * with anything that writes an .mo or .l10n.php file — Loco Translate,
 * TranslatePress, WordPress.org language packs.
 *
 * Only the manifest's strings are sent, and only when at least one of them is
 * translated, so an English site prints nothing at all.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Script_Translations class.
 */
final class Script_Translations {

	/**
	 * Print a bundle's locale data before the bundle runs.
	 *
	 * Call after `wp_register_script()`/`wp_enqueue_script()` for `$handle`, and
	 * add `wp-i18n` to that script's dependencies.
	 *
	 * @param string $handle        Script handle the data is attached to.
	 * @param string $manifest_file Absolute path to `{bundle}.i18n.php`.
	 * @return bool Whether locale data was attached.
	 */
	public static function attach( string $handle, string $manifest_file ): bool {
		if ( ! is_readable( $manifest_file ) ) {
			return false;
		}

		$manifest = include $manifest_file;

		if ( ! is_array( $manifest ) || empty( $manifest['domain'] ) || ! is_string( $manifest['domain'] ) ) {
			return false;
		}

		$translations = get_translations_for_domain( $manifest['domain'] );

		// The same locale PHP loaded its strings in (spec §5.2); exactly
		// determine_locale() when no multilingual plugin is active.
		$locale = function_exists( 'hubu' ) && isset( hubu()->i18n )
			? hubu()->i18n->textdomain_locale( determine_locale() )
			: determine_locale();

		$data = self::locale_data(
			$manifest,
			self::entries_of( $translations ),
			self::headers_of( $translations ),
			$locale
		);

		if ( null === $data ) {
			return false;
		}

		// JSON_HEX_TAG turns < and > into < / >: a translation that
		// contains "</script>" or "<!--" cannot end or confuse the inline
		// script element. Unicode stays unescaped so Persian stays compact.
		$flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP;

		return wp_add_inline_script(
			$handle,
			sprintf(
				'wp.i18n.setLocaleData( %s, %s );',
				wp_json_encode( $data, $flags ),
				wp_json_encode( $manifest['domain'], $flags )
			),
			'before'
		);
	}

	/**
	 * The locale data for a manifest, in the shape `wp.i18n.setLocaleData()` takes.
	 *
	 * Pure — no WordPress calls — so it is unit-testable with plain objects.
	 *
	 * @param array    $manifest `{ domain: string, strings: array<int, array{0: string, 1: string, 2: string}> }`.
	 * @param object[] $entries  Translation entries: objects with `singular`, `context` and `translations`.
	 *                           A singular may hold `singular\0plural` (WordPress 6.5+ files).
	 * @param array    $headers  Translation headers, e.g. `Plural-Forms`. Keys are compared case-insensitively.
	 * @param string   $locale   The locale the data is for.
	 * @return array|null Null when none of the manifest's strings is translated.
	 */
	public static function locale_data( array $manifest, array $entries, array $headers, string $locale ): ?array {
		$wanted = array();

		foreach ( (array) ( $manifest['strings'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) || ! isset( $row[0] ) || '' === (string) $row[0] ) {
				continue;
			}
			$wanted[ self::key( (string) ( $row[1] ?? '' ), (string) $row[0] ) ] = true;
		}

		$data = array();

		foreach ( $entries as $entry ) {
			if ( ! is_object( $entry ) || ! isset( $entry->singular ) ) {
				continue;
			}

			$singular = explode( "\0", (string) $entry->singular )[0];
			$key      = self::key( (string) ( $entry->context ?? '' ), $singular );

			if ( ! isset( $wanted[ $key ] ) ) {
				continue;
			}

			$forms = array_values( array_map( 'strval', (array) ( $entry->translations ?? array() ) ) );

			if ( array() === $forms || '' === implode( '', $forms ) ) {
				continue;
			}

			$data[ $key ] = $forms;
		}

		if ( array() === $data ) {
			return null;
		}

		$plural_forms = 'nplurals=2; plural=(n != 1);';
		foreach ( $headers as $name => $value ) {
			if ( 'plural-forms' === strtolower( (string) $name ) && '' !== trim( (string) $value ) ) {
				$plural_forms = trim( (string) $value );
			}
		}

		return array(
			'' => array(
				'domain'       => (string) $manifest['domain'],
				'lang'         => $locale,
				'plural-forms' => $plural_forms,
			),
		) + $data;
	}

	/**
	 * The lookup key `wp.i18n` uses: `context\u0004msgid`, or `msgid` alone.
	 *
	 * @param string $context Context, or ''.
	 * @param string $msgid   Original string.
	 * @return string
	 */
	private static function key( string $context, string $msgid ): string {
		return '' === $context ? $msgid : $context . "\4" . $msgid;
	}

	/**
	 * Entries of a WordPress translations object, whichever API it speaks.
	 *
	 * `Translations`/`MO` expose a public keyed array; `WP_Translations` (6.5+)
	 * builds a list through a magic getter; `NOOP_Translations` has none.
	 *
	 * @param object $translations What get_translations_for_domain() returned.
	 * @return object[]
	 */
	private static function entries_of( $translations ): array {
		$entries = is_object( $translations ) ? $translations->entries : array();

		return is_array( $entries ) ? array_values( $entries ) : array();
	}

	/**
	 * Headers of a WordPress translations object.
	 *
	 * @param object $translations What get_translations_for_domain() returned.
	 * @return array
	 */
	private static function headers_of( $translations ): array {
		$headers = is_object( $translations ) ? $translations->headers : array();

		return is_array( $headers ) ? $headers : array();
	}
}

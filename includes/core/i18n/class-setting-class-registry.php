<?php
/**
 * Which settings are shared by every language and which may vary per
 * language (unified plan 2026-11-07, U1).
 *
 * Modules declare their own keys on `hubu/i18n/settings`:
 *
 *     add_filter( 'hubu/i18n/settings', function ( array $map ) {
 *         $map['hubu_options']['auth_basic_tabs.login_title'] = array(
 *             'class'   => 'varies',
 *             'section' => 'auth_graphic',
 *             'type'    => 'text',               // text | textarea | html
 *             'control' => 'text',               // text | url | select | switch
 *             'label'   => __( 'Login title', 'hubu-panel' ),
 *             'default' => fn() => __( 'Login to your account 👋', 'hubu-panel' ),
 *         );
 *         return $map;
 *     } );
 *
 * Two classes only:
 * - `varies`: inherits the default language's value until a language sets
 *   its own. With the `text` control it is a text (a translation: stale
 *   detection, untouched-default repair); with `url`, `select` or `switch` it
 *   is a value.
 * - `shared`: one value for every language, locked outside the default.
 *
 * The 2026-11-06 classes `text` and `per_language` are read as `varies`.
 *
 * A key nobody declared is SHARED: the safe default (spec §9.5). Shared keys
 * may still be declared, so the admin sees what is locked and why.
 *
 * `default` is a callable, evaluated inside the target language, that gives
 * the code-level default: it is what lets an untouched default follow
 * gettext into every language (spec R1).
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Setting_Class_Registry class.
 */
final class Setting_Class_Registry {

	public const SHARED = 'shared';
	public const VARIES = 'varies';

	/** Read as VARIES (2026-11-06 declarations). */
	public const PER_LANGUAGE = 'per_language';

	/** Read as VARIES (2026-11-06 declarations). */
	public const TEXT = 'text';

	/** Section id meaning "every declared option key" (the settings page). */
	public const ALL = 'all';

	/** Key a declarer sets to true when its list is not complete yet. */
	public const INCOMPLETE = '__incomplete';

	/**
	 * Declarations, once modules have made them.
	 *
	 * @var array<string, array<string, array>>|null
	 */
	private ?array $entries = null;

	/**
	 * Whether the declarations are being collected right now.
	 *
	 * @var bool
	 */
	private bool $computing = false;

	/**
	 * Every declaration: `option => path => entry`.
	 *
	 * Collected through the filter, and remembered only once WordPress has
	 * loaded, so an early read cannot freeze an incomplete set.
	 *
	 * @return array<string, array<string, array>>
	 */
	public function entries(): array {
		if ( null !== $this->entries ) {
			return $this->entries;
		}

		// A declarer that reads a setting while declaring would ask for the
		// declarations again through the overlay: answer "none" to the nested
		// call (the overlay then leaves options as they are) instead of
		// recursing.
		if ( $this->computing ) {
			return array();
		}

		$this->computing = true;

		try {
			$raw = I18n_Hooks::filter( I18n_Hooks::SETTINGS, array() );
		} finally {
			$this->computing = false;
		}

		$entries  = array();
		$complete = true;

		// A declarer that cannot give its full list right now (it is being
		// asked while still building its own data) sets INCOMPLETE; the set is
		// then used for this read but not remembered.
		if ( is_array( $raw ) && ! empty( $raw[ self::INCOMPLETE ] ) ) {
			$complete = false;
		}
		unset( $raw[ self::INCOMPLETE ] );

		foreach ( is_array( $raw ) ? $raw : array() as $option => $paths ) {
			if ( ! is_string( $option ) || ! is_array( $paths ) ) {
				continue;
			}

			foreach ( $paths as $path => $entry ) {
				if ( ! is_string( $path ) || '' === $path || ! is_array( $entry ) ) {
					continue;
				}

				$class = (string) ( $entry['class'] ?? self::SHARED );
				$type  = (string) ( $entry['type'] ?? 'text' );

				$entries[ $option ][ $path ] = array(
					'class'       => in_array( $class, array( self::VARIES, self::PER_LANGUAGE, self::TEXT ), true ) ? self::VARIES : self::SHARED,
					'section'     => (string) ( $entry['section'] ?? '' ),
					'type'        => in_array( $type, array( 'text', 'textarea', 'html' ), true ) ? $type : 'text',
					'label'       => (string) ( $entry['label'] ?? $path ),
					'default'     => isset( $entry['default'] ) && is_callable( $entry['default'] ) ? $entry['default'] : null,
					'legacy'      => isset( $entry['legacy'] ) && is_array( $entry['legacy'] ) ? array_values( array_filter( $entry['legacy'], 'is_string' ) ) : array(),
					// Per-language settings: the control the view draws.
					'control'     => in_array( $entry['control'] ?? 'text', array( 'text', 'url', 'select', 'switch' ), true ) ? (string) ( $entry['control'] ?? 'text' ) : 'text',
					'options'     => $entry['options'] ?? array(),
					// T3: a text kept in the content translations table, not an option.
					'storage'     => 'table' === ( $entry['storage'] ?? '' ) ? 'table' : 'option',
					'object_type' => (string) ( $entry['object_type'] ?? '' ),
					'object_id'   => (int) ( $entry['object_id'] ?? 0 ),
					'field'       => (string) ( $entry['field'] ?? '' ),
					// Where the screen edits it, when the input name is not the
					// path (rows of a list): { list, key, field, mode? }.
					'dom'         => self::dom_hint( $entry['dom'] ?? null ),
				);
			}
		}

		if ( $complete && did_action( 'wp_loaded' ) ) {
			$this->entries = $entries;
		}

		return $entries;
	}

	/**
	 * A key's class; undeclared keys are shared.
	 *
	 * @param string $option Option name.
	 * @param string $path   Dotted path.
	 * @return string
	 */
	public function class_of( string $option, string $path ): string {
		return $this->entries()[ $option ][ $path ]['class'] ?? self::SHARED;
	}

	/**
	 * Whether a declaration is a text (as opposed to a url, choice or switch).
	 *
	 * @param array $entry Registry entry.
	 * @return bool
	 */
	public static function is_text( array $entry ): bool {
		return self::VARIES === ( $entry['class'] ?? '' ) && 'text' === ( $entry['control'] ?? 'text' );
	}

	/**
	 * The varying texts of one option.
	 *
	 * @param string $option Option name.
	 * @return array<string, array>
	 */
	public function texts( string $option ): array {
		return array_filter( $this->entries()[ $option ] ?? array(), array( self::class, 'is_text' ) );
	}

	/**
	 * The varying values (url, choice, switch) of one option.
	 *
	 * @param string $option Option name.
	 * @return array<string, array>
	 */
	public function per_language( string $option ): array {
		return array_filter(
			$this->entries()[ $option ] ?? array(),
			static fn( array $entry ): bool => self::VARIES === $entry['class'] && ! self::is_text( $entry )
		);
	}

	/**
	 * A clean screen-location hint, or null.
	 *
	 * `list` is the input name of a repeating list, `key` the value of the
	 * row's identity input (`key_field`, `_key` by default), `field` the input
	 * inside that row. `mode` `append` adds the control as a new line after
	 * that field instead of replacing it.
	 *
	 * @param mixed $dom Declared hint.
	 * @return array{list: string, key_field: string, key: string, field: string, mode: string}|null
	 */
	private static function dom_hint( $dom ): ?array {
		// A record of a resource list (announcements): edited in that
		// record's own form, `record_list` being the list's field id.
		if ( is_array( $dom ) && ! empty( $dom['record_list'] ) && ! empty( $dom['record'] ) && ! empty( $dom['field'] ) ) {
			return array(
				'record_list' => sanitize_key( (string) $dom['record_list'] ),
				'record'      => (string) (int) $dom['record'],
				'field'       => sanitize_key( (string) $dom['field'] ),
				'mode'        => 'replace',
			);
		}

		if ( ! is_array( $dom ) || empty( $dom['list'] ) || ! isset( $dom['key'] ) || empty( $dom['field'] ) ) {
			return null;
		}

		return array(
			'list'      => (string) $dom['list'],
			'key_field' => sanitize_key( (string) ( $dom['key_field'] ?? '_key' ) ),
			'key'       => (string) $dom['key'],
			'field'     => (string) $dom['field'],
			'mode'      => 'append' === ( $dom['mode'] ?? '' ) ? 'append' : 'replace',
		);
	}

	/**
	 * A declaration's choices for a `select` control, `value => label`.
	 *
	 * @param array $entry Registry entry.
	 * @return array<string, string>
	 */
	public static function options_of( array $entry ): array {
		$options = $entry['options'] ?? array();
		$options = is_callable( $options ) ? call_user_func( $options ) : $options;

		return is_array( $options ) ? array_map( 'strval', $options ) : array();
	}

	/**
	 * Every declaration of one settings section, `option => path => entry`.
	 *
	 * @param string $section Section id.
	 * @return array<string, array<string, array>>
	 */
	public function for_section( string $section ): array {
		// The settings page holds every tab in one form.
		if ( self::ALL === $section ) {
			return array_map(
				static fn( array $paths ): array => array_filter( $paths, static fn( array $entry ): bool => 'table' !== $entry['storage'] ),
				$this->entries()
			);
		}

		$out = array();

		foreach ( $this->entries() as $option => $paths ) {
			foreach ( $paths as $path => $entry ) {
				if ( $entry['section'] === $section ) {
					$out[ $option ][ $path ] = $entry;
				}
			}
		}

		return $out;
	}

	/**
	 * Section ids that have at least one text.
	 *
	 * @return string[]
	 */
	public function translatable_sections(): array {
		$sections = array();

		foreach ( $this->entries() as $paths ) {
			foreach ( $paths as $entry ) {
				if ( self::SHARED !== $entry['class'] && '' !== $entry['section'] ) {
					$sections[ $entry['section'] ] = true;
				}
			}
		}

		return array_keys( $sections );
	}

	/**
	 * Whether the declarations are final for this request.
	 *
	 * @return bool
	 */
	public function is_settled(): bool {
		return null !== $this->entries;
	}

	/**
	 * Forget the collected set.
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->entries = null;
	}
}

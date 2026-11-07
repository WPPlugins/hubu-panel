<?php
/**
 * Translated settings at the read boundary (spec 2026-11-06 §3 R6, §4.2).
 *
 * `Hubu\Settings` hands every settings group through apply() before a value
 * is read, through both `get()` and `get_raw()`. So the plugin's ~170
 * `get_settings()` calls receive the request's language with no change of
 * their own, nested values included (`general.auth_basic_tabs` is an array
 * of texts).
 *
 * For each declared TEXT key, in the request's language L:
 * 1. L is not the default and has a translation → the translation.
 * 2. The stored value is an UNTOUCHED code default — it equals the
 *    default rendered in ANY site language, because UPF writes defaults in
 *    whichever language the saving admin used, and endpoint reconcile used
 *    to store whatever the request spoke (spec R1, Phase 0 test 0.7) → the
 *    code default rendered in L. This also repairs the default language on
 *    a site whose stored "default" text is in another language.
 * 3. Otherwise the stored value.
 *
 * Translations (1) need a multilingual plugin, which is the only way a
 * request is in a non-default language. The untouched-default repair (2)
 * runs on every site, single-language ones included (owner, 2026-11-06,
 * amending D9): a Persian site whose stored login title is the ENGLISH
 * default showed English to Persian visitors. It is a bug fix, and it only
 * ever replaces a stored code default with the same default in the reader's
 * language; text an admin wrote is never touched.
 *
 * Kept cheap where there is no multilingual plugin: there the stored value
 * is compared with the default in the request's language (already loaded)
 * and with the source English text (read by bypassing gettext, no locale
 * switch). Only multilingual sites compare with every site language.
 *
 * Off before `wp_loaded` (modules declare their keys on init) and before the
 * provider has decided the language.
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
 * Settings_Overlay class.
 */
final class Settings_Overlay {

	/**
	 * Overlaid groups, `code|raw|group => options`, for this request.
	 *
	 * @var array<string, mixed>
	 */
	private array $memo = array();

	/**
	 * Code defaults rendered per language, `path|code => text`.
	 *
	 * @var array<string, string>
	 */
	private array $defaults = array();

	/**
	 * Whether a default is being read in its source language right now.
	 *
	 * @var bool
	 */
	private static bool $reading_source = false;

	/**
	 * Whether a default is being read in its source language right now. A
	 * default callback that memoises per locale keys on this, or it would
	 * hand back the translated text it cached earlier.
	 *
	 * @return bool
	 */
	public static function reading_source(): bool {
		return self::$reading_source;
	}

	/**
	 * Constructor.
	 *
	 * @param Language_Context       $context  Language context.
	 * @param Translation_Store      $store    Translations.
	 * @param Setting_Class_Registry $registry Key classes.
	 * @param array<string, string>  $groups   `Settings` group id => option name.
	 */
	public function __construct(
		private Language_Context $context,
		private Translation_Store $store,
		private Setting_Class_Registry $registry,
		private array $groups = array( 'general' => 'hubu_options' )
	) {
	}

	/**
	 * Wire cache invalidation.
	 *
	 * @return void
	 */
	public function register(): void {
		foreach ( $this->groups as $option ) {
			add_action( 'update_option_' . $option, array( $this, 'flush' ) );
		}
	}

	/**
	 * Whether translations apply on this request.
	 *
	 * @return bool
	 */
	public function is_on(): bool {
		return did_action( 'wp_loaded' ) && $this->context->is_ready();
	}

	/**
	 * One settings group, in the request's language.
	 *
	 * @param string $group_id `Settings` group id (`general`).
	 * @param mixed  $options  The group's options.
	 * @param bool   $raw      Whether these are the raw (un-normalised) options.
	 * @return mixed
	 */
	public function apply( string $group_id, $options, bool $raw ) {
		if ( ! is_array( $options ) || ! isset( $this->groups[ $group_id ] ) || ! $this->is_on() ) {
			return $options;
		}

		$option    = $this->groups[ $group_id ];
		$texts     = $this->registry->texts( $option );
		$overrides = $this->registry->per_language( $option );

		if ( array() === $texts && array() === $overrides ) {
			return $options;
		}

		$language = $this->context->current();
		$key      = $language->code() . '|' . (int) $raw . '|' . $group_id;

		if ( array_key_exists( $key, $this->memo ) ) {
			return $this->memo[ $key ];
		}

		foreach ( $texts as $path => $entry ) {
			$value = $this->resolve( $language, $option, $path, $entry, self::get_path( $options, $path ) );

			if ( null !== $value ) {
				$options = self::set_path( $options, $path, $value );
			}
		}

		// Per-language settings: the language's own value where it set one,
		// otherwise the default language's (inheritance is real, never a copy).
		if ( ! $language->is_default() && array() !== $overrides ) {
			$stored = $this->store->overrides( $language->code(), $option );

			foreach ( $overrides as $path => $entry ) {
				if ( array_key_exists( $path, $stored ) ) {
					$options = self::set_path( $options, $path, $stored[ $path ] );
				}
			}
		}

		// Remembered only once the declarations are final (see
		// Setting_Class_Registry::INCOMPLETE).
		if ( $this->registry->is_settled() ) {
			$this->memo[ $key ] = $options;
		}

		return $options;
	}

	/**
	 * One text in one language, or null to keep the stored value.
	 *
	 * @param Language $language  Language.
	 * @param string   $option    Option name.
	 * @param string   $path      Dotted path.
	 * @param array    $entry     Registry entry.
	 * @param mixed    $canonical Stored value.
	 * @return string|null
	 */
	public function resolve( Language $language, string $option, string $path, array $entry, $canonical ): ?string {
		if ( ! $language->is_default() ) {
			$translated = $this->store->texts( $language->code(), $option )[ $path ] ?? '';

			if ( '' !== trim( $translated ) ) {
				return $translated;
			}
		}

		if ( null !== $entry['default'] && $this->is_untouched( $path, $entry, $canonical ) ) {
			return $this->default_in( $path, $entry, $language );
		}

		return null;
	}

	/**
	 * Whether a stored value is a code default left as it was: never saved,
	 * or equal to the default in one of the site's languages.
	 *
	 * @param string $path      Dotted path.
	 * @param array  $entry     Registry entry.
	 * @param mixed  $canonical Stored value.
	 * @return bool
	 */
	public function is_untouched( string $path, array $entry, $canonical ): bool {
		if ( null === $canonical || '' === $canonical ) {
			return true;
		}

		if ( ! is_string( $canonical ) ) {
			return false;
		}

		$needle = self::normalise( $canonical );

		// A former code default (an older release's wording, which the
		// settings screen saved verbatim) is just as untouched.
		foreach ( (array) ( $entry['legacy'] ?? array() ) as $former ) {
			if ( is_string( $former ) && '' !== $former && self::normalise( $former ) === $needle ) {
				return true;
			}
		}

		// Cheapest first: the request's own language needs no switch, and the
		// source text needs none either.
		if ( self::normalise( $this->default_in( $path, $entry, $this->context->current() ) ) === $needle
			|| self::normalise( $this->source_default( $path, $entry ) ) === $needle
		) {
			return true;
		}

		// Every other site language, on multilingual sites only: each costs a
		// locale switch (once per request, memoised).
		if ( ! $this->context->is_active() ) {
			return false;
		}

		foreach ( $this->context->languages() as $language ) {
			if ( self::normalise( $this->default_in( $path, $entry, $language ) ) === $needle ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The code default in its source language (the English msgid), read by
	 * bypassing translations for the call rather than switching locale. Every
	 * text domain is bypassed: a default may be another plugin's string (the
	 * WooCommerce endpoints' "Orders").
	 *
	 * @param string $path  Dotted path.
	 * @param array  $entry Registry entry.
	 * @return string
	 */
	public function source_default( string $path, array $entry ): string {
		$key = $path . '|source';

		if ( isset( $this->defaults[ $key ] ) ) {
			return $this->defaults[ $key ];
		}

		$plain   = static fn( $translation, $text ) => $text;
		$context = static fn( $translation, $text ) => $text;

		add_filter( 'gettext', $plain, PHP_INT_MAX, 2 );
		add_filter( 'gettext_with_context', $context, PHP_INT_MAX, 2 );
		self::$reading_source = true;

		try {
			$this->defaults[ $key ] = (string) call_user_func( $entry['default'] );
		} finally {
			self::$reading_source = false;
			remove_filter( 'gettext', $plain, PHP_INT_MAX );
			remove_filter( 'gettext_with_context', $context, PHP_INT_MAX );
		}

		return $this->defaults[ $key ];
	}

	/**
	 * The code default rendered in a language.
	 *
	 * @param string   $path     Dotted path.
	 * @param array    $entry    Registry entry.
	 * @param Language $language Language.
	 * @return string
	 */
	public function default_in( string $path, array $entry, Language $language ): string {
		$code = $language->code();
		$key  = $path . '|' . $code;

		if ( isset( $this->defaults[ $key ] ) ) {
			return $this->defaults[ $key ];
		}

		// One switch per language, not per key: a switch reloads text
		// domains, and a page asks for dozens of defaults.
		$this->context->with_language(
			$code,
			function () use ( $code, $key, $entry ): void {
				foreach ( $this->registry->entries() as $paths ) {
					foreach ( $paths as $other => $declared ) {
						if ( null !== $declared['default'] && ! isset( $this->defaults[ $other . '|' . $code ] ) ) {
							$this->defaults[ $other . '|' . $code ] = (string) call_user_func( $declared['default'] );
						}
					}
				}

				if ( ! isset( $this->defaults[ $key ] ) ) {
					$this->defaults[ $key ] = (string) call_user_func( $entry['default'] );
				}
			}
		);

		return $this->defaults[ $key ];
	}

	/**
	 * Forget overlaid groups (an option changed).
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->memo = array();
	}

	/**
	 * A value at a dotted path, or null.
	 *
	 * @param array  $data Data.
	 * @param string $path Dotted path.
	 * @return mixed
	 */
	public static function get_path( array $data, string $path ) {
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $data ) || ! array_key_exists( $segment, $data ) ) {
				return null;
			}
			$data = $data[ $segment ];
		}

		return $data;
	}

	/**
	 * `$data` with `$value` at a dotted path, creating arrays on the way.
	 *
	 * @param array  $data  Data.
	 * @param string $path  Dotted path.
	 * @param mixed  $value Value.
	 * @return array
	 */
	public static function set_path( array $data, string $path, $value ): array {
		$segments = explode( '.', $path );
		$first    = array_shift( $segments );

		if ( array() === $segments ) {
			$data[ $first ] = $value;
			return $data;
		}

		$child          = isset( $data[ $first ] ) && is_array( $data[ $first ] ) ? $data[ $first ] : array();
		$data[ $first ] = self::set_path( $child, implode( '.', $segments ), $value );

		return $data;
	}

	/**
	 * Text compared the way an admin would read it: tags and whitespace
	 * runs ignored.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function normalise( string $text ): string {
		$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}

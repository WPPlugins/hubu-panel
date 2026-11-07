<?php
/**
 * Where translated settings live (spec 2026-11-06 §4.3, T2).
 *
 * One option per language, `hubu_i18n_{code}`, never autoloaded, so a request
 * loads only the language it serves. The canonical value stays exactly where
 * it is (`hubu_options`) and is the default language's: no migration.
 *
 *     hubu_i18n_en = [
 *       'settings/hubu_options' => [
 *         'values' => [ 'auth_basic_tabs.login_title' => 'Sign in', 'auth_redirect.url' => '/en/', … ],
 *         'hash'   => [ 'auth_basic_tabs.login_title' => md5( original at save ) ],
 *       ],
 *     ]
 *
 * One `values` branch holds everything a language sets differently: texts
 * and values alike (unified plan U1). The 2026-11-06 branches `text` and
 * `override` are still read, and {@see self::migrate()} folds them in.
 *
 * The hash is what makes "Original changed" visible: when the default
 * language's text is edited after a translation was written, the two no
 * longer match.
 *
 * `hubu_i18n_meta` (autoloaded, tiny) holds the canonical language stamp the
 * Overview check compares with the provider's default (spec R3).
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
 * Translation_Store class.
 */
final class Translation_Store {

	/** Prefix of the per-language options. */
	public const OPTION_PREFIX = 'hubu_i18n_';

	/** The meta option. */
	public const META_OPTION = 'hubu_i18n_meta';

	/**
	 * Loaded languages, for this request.
	 *
	 * @var array<string, array>
	 */
	private array $cache = array();

	/**
	 * The stored data of one language.
	 *
	 * @param string $code Language code.
	 * @return array
	 */
	public function language( string $code ): array {
		$code = self::sanitize_code( $code );

		if ( '' === $code ) {
			return array();
		}

		if ( ! isset( $this->cache[ $code ] ) ) {
			$stored               = get_option( self::OPTION_PREFIX . $code, array() );
			$this->cache[ $code ] = is_array( $stored ) ? $stored : array();
		}

		return $this->cache[ $code ];
	}

	/**
	 * Translated texts of one settings group, `path => text`.
	 *
	 * @param string $code   Language code.
	 * @param string $option Canonical option name (`hubu_options`).
	 * @return array<string, string>
	 */
	public function texts( string $code, string $option ): array {
		return array_filter( $this->values( $code, $option ), 'is_string' );
	}

	/**
	 * Everything one language sets differently in a group, `path => value`.
	 *
	 * @param string $code   Language code.
	 * @param string $option Canonical option name.
	 * @return array<string, mixed>
	 */
	public function values( string $code, string $option ): array {
		return self::group_values( $this->language( $code )[ 'settings/' . $option ] ?? array() );
	}

	/**
	 * A stored group's values, the 2026-11-06 branches folded in.
	 *
	 * @param mixed $group Stored group.
	 * @return array<string, mixed>
	 */
	private static function group_values( $group ): array {
		if ( ! is_array( $group ) ) {
			return array();
		}

		$out = array();

		foreach ( array( 'text', 'override', 'values' ) as $branch ) {
			if ( isset( $group[ $branch ] ) && is_array( $group[ $branch ] ) ) {
				$out = array_merge( $out, $group[ $branch ] );
			}
		}

		return $out;
	}

	/**
	 * A group in the current shape: `values` and `hash` only.
	 *
	 * @param mixed $group Stored group.
	 * @return array{values: array, hash: array}
	 */
	private static function current_shape( $group ): array {
		return array(
			'values' => self::group_values( $group ),
			'hash'   => is_array( $group ) && isset( $group['hash'] ) && is_array( $group['hash'] ) ? $group['hash'] : array(),
		);
	}

	/**
	 * Fold the 2026-11-06 branches of every stored language into `values`.
	 * Safe to run again: a migrated language is left as it is.
	 *
	 * @return int How many languages were rewritten.
	 */
	public function migrate(): int {
		$count = 0;

		foreach ( $this->stored_codes() as $code ) {
			$data    = $this->language( $code );
			$changed = false;

			foreach ( $data as $key => $group ) {
				if ( 0 === strpos( (string) $key, 'settings/' ) && is_array( $group ) && ( isset( $group['text'] ) || isset( $group['override'] ) ) ) {
					$data[ $key ] = self::current_shape( $group );
					$changed      = true;
				}
			}

			if ( $changed ) {
				$this->put_language( $code, $data );
				++$count;
			}
		}

		return $count;
	}

	/**
	 * Hashes of the originals each translation was written against.
	 *
	 * @param string $code   Language code.
	 * @param string $option Canonical option name.
	 * @return array<string, string>
	 */
	public function hashes( string $code, string $option ): array {
		$group = $this->language( $code )[ 'settings/' . $option ]['hash'] ?? array();

		return is_array( $group ) ? $group : array();
	}

	/**
	 * Write translations of one group. An empty text deletes that
	 * translation, so the original is used again.
	 *
	 * @param string                $code      Language code.
	 * @param string                $option    Canonical option name.
	 * @param array<string, string> $texts     `path => text`.
	 * @param array<string, string> $originals `path => original at the time of writing`.
	 * @return bool Whether the option was written.
	 */
	public function save_texts( string $code, string $option, array $texts, array $originals ): bool {
		$code = self::sanitize_code( $code );

		if ( '' === $code ) {
			return false;
		}

		$data  = $this->language( $code );
		$key   = 'settings/' . $option;
		$group = self::current_shape( $data[ $key ] ?? array() );

		foreach ( $texts as $path => $text ) {
			$path = (string) $path;
			$text = (string) $text;

			if ( '' === trim( $text ) ) {
				unset( $group['values'][ $path ], $group['hash'][ $path ] );
				continue;
			}

			$group['values'][ $path ] = $text;
			$group['hash'][ $path ]   = md5( (string) ( $originals[ $path ] ?? '' ) );
		}

		$data[ $key ]         = $group;
		$this->cache[ $code ] = $data;

		// add_option() for a new language so autoload is set to "no" on
		// creation; update_option() keeps whatever autoload it already has.
		if ( false === get_option( self::OPTION_PREFIX . $code, false ) ) {
			return add_option( self::OPTION_PREFIX . $code, $data, '', false );
		}

		update_option( self::OPTION_PREFIX . $code, $data, false );

		return true;
	}

	/**
	 * Per-language values of one settings group, `path => value`.
	 *
	 * @param string $code   Language code.
	 * @param string $option Canonical option name.
	 * @return array<string, mixed>
	 */
	public function overrides( string $code, string $option ): array {
		return $this->values( $code, $option );
	}

	/**
	 * Write per-language values of one group. A path in `$clear` goes back to
	 * "same as the default language" (its override is removed, so a later
	 * change of the default is followed again).
	 *
	 * @param string               $code   Language code.
	 * @param string               $option Canonical option name.
	 * @param array<string, mixed> $set    `path => value` to store.
	 * @param string[]             $clear  Paths to remove.
	 * @return bool
	 */
	public function save_overrides( string $code, string $option, array $set, array $clear ): bool {
		$code = self::sanitize_code( $code );

		if ( '' === $code ) {
			return false;
		}

		$data  = $this->language( $code );
		$key   = 'settings/' . $option;
		$group = self::current_shape( $data[ $key ] ?? array() );

		foreach ( $clear as $path ) {
			unset( $group['values'][ (string) $path ], $group['hash'][ (string) $path ] );
		}

		foreach ( $set as $path => $value ) {
			$group['values'][ (string) $path ] = $value;
		}

		$data[ $key ] = $group;

		$this->put_language( $code, $data );
		$this->cache[ $code ] = $data;

		return true;
	}

	/**
	 * The meta option: `canonical_language`, `canonical_locale`, `version`.
	 *
	 * @return array
	 */
	public function meta(): array {
		$meta = get_option( self::META_OPTION, array() );

		return is_array( $meta ) ? $meta : array();
	}

	/**
	 * Record which language the canonical values are in, once.
	 *
	 * @param Language $language The provider's default language.
	 * @return void
	 */
	public function stamp_canonical( Language $language ): void {
		$meta = $this->meta();

		if ( ! empty( $meta['canonical_language'] ) ) {
			return;
		}

		$meta['canonical_language'] = $language->code();
		$meta['canonical_locale']   = $language->locale();
		$meta['version']            = 1;

		update_option( self::META_OPTION, $meta, true );
	}

	/**
	 * Replace the meta option (the swap tool).
	 *
	 * @param array $meta Meta.
	 * @return void
	 */
	public function put_meta( array $meta ): void {
		update_option( self::META_OPTION, $meta, true );
	}

	/**
	 * Replace one language's whole data (the swap tool).
	 *
	 * @param string $code Language code.
	 * @param array  $data Data; empty deletes the option.
	 * @return void
	 */
	public function put_language( string $code, array $data ): void {
		$code = self::sanitize_code( $code );

		if ( '' === $code ) {
			return;
		}

		unset( $this->cache[ $code ] );

		if ( array() === $data ) {
			delete_option( self::OPTION_PREFIX . $code );
			return;
		}

		if ( false === get_option( self::OPTION_PREFIX . $code, false ) ) {
			add_option( self::OPTION_PREFIX . $code, $data, '', false );
			return;
		}

		update_option( self::OPTION_PREFIX . $code, $data, false );
	}

	/**
	 * Codes of every language that has stored translations.
	 *
	 * @return string[]
	 */
	public function stored_codes(): array {
		global $wpdb;

		$like  = $wpdb->esc_like( self::OPTION_PREFIX ) . '%';
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $like ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A listing of our own option names; nothing to cache.
		$codes = array();

		foreach ( (array) $names as $name ) {
			$code = substr( (string) $name, strlen( self::OPTION_PREFIX ) );
			// Only language codes: not `meta`, not `swap_backup`.
			if ( '' !== self::sanitize_code( $code ) ) {
				$codes[] = $code;
			}
		}

		return $codes;
	}

	/**
	 * Forget what was loaded (after an external write).
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->cache = array();
	}

	/**
	 * A code safe to use in an option name.
	 *
	 * @param string $code Code.
	 * @return string
	 */
	public static function sanitize_code( string $code ): string {
		$code = strtolower( trim( $code ) );

		return 1 === preg_match( '/^[a-z]{2,3}(-[a-z0-9]{2,8})?$/', $code ) ? $code : '';
	}
}

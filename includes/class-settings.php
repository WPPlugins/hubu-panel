<?php
/**
 * The settings functionality of the plugin.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

defined( 'ABSPATH' ) || exit;

/**
 * Settings class.
 */
class Settings {


	/**
	 * Hold option data.
	 *
	 * @var array
	 */
	private $keys = [];

	/**
	 * Options holder.
	 *
	 * @var array
	 */
	private $options = null;

	/**
	 * Read-boundary overlay (multilingual layer), or null.
	 *
	 * @var callable|null
	 */
	private $overlay = null;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$this->add_options( 'general', 'hubu_options' );
		$this->add_options( 'auth_form', 'hubu_auth_form' );
		// $this->add_options('login', 'hubu-options-login');
	}

	/**
	 * Add new option data.
	 *
	 * @param string $id Unique id.
	 * @param string $key Option key.
	 */
	public function add_options( $id, $key ) {
		if ( ! empty( $id ) && ! empty( $key ) ) {
			$this->keys[ $id ] = $key;

			// Lazy-Load options.
			if ( ! is_null( $this->options ) ) {
				$options = get_option( $key, [] );
				$options = $this->normalize_it( $options );

				$this->options[ $id ] = $options;
			}
		}
	}

	/**
	 * Get settings keys.
	 *
	 * @return array
	 */
	public function get_keys() {
		return $this->keys;
	}

	/**
	 * Get Setting.
	 *
	 * @param string $field_id ID of field to get.
	 * @param mixed  $default (Optional) Default value.
	 * @return mixed
	 */
	public function get( $field_id = '', $default = false ) {
		$opts = $this->overlaid( $this->get_options(), false );
		$ids  = explode( '.', $field_id );

		foreach ( $ids as $id ) {
			if ( is_null( $opts ) ) {
				break;
			}
			$opts = isset( $opts[ $id ] ) ? $opts[ $id ] : null;
		}

		if ( is_null( $opts ) ) {
			return $default;
		}

		return $opts;
	}

	/**
	 * Get a setting exactly as it is stored, WITHOUT normalize_data()'s type
	 * coercion.
	 *
	 * `get()` runs every stored value through {@see self::normalize_data()},
	 * which turns the string literals 'true'/'on' into `true`, 'false'/'off'
	 * into `false`, and '0'/'1' into an `int`. That coercion is load-bearing
	 * for the plugin's ~180 checkbox/switcher call sites and MUST NOT be
	 * removed — a UPF switcher stores '0'/'1', and a setting stored as the
	 * literal 'off' would read back as a truthy string in every
	 * `if ( Helper::get_settings( … ) )` guard in the plugin, silently
	 * inverting it.
	 *
	 * It is wrong, however, for a free-text setting — an admin whose entire
	 * email-template body is the word `off` must get that word back, not
	 * `false`. This method is the additive escape hatch for exactly those
	 * long-text settings: same dotted-path resolution, same `$default`
	 * contract, no coercion. Reach it through
	 * `Hubu\Helper::get_settings_raw()`, the documented front door.
	 *
	 * Reads the option directly rather than from the normalized cache, so
	 * there is nothing to keep in sync; `get_option()` is itself
	 * request-cached by WordPress.
	 *
	 * @param string $field_id ID of field to get (dotted, e.g. `general.foo`).
	 * @param mixed  $default (Optional) Default value.
	 * @return mixed
	 */
	public function get_raw( $field_id = '', $default = false ) {
		$ids   = explode( '.', (string) $field_id );
		$group = array_shift( $ids );

		if ( ! isset( $this->keys[ $group ] ) ) {
			return $default;
		}

		$opts = get_option( $this->keys[ $group ], [] );

		if ( null !== $this->overlay ) {
			$opts = call_user_func( $this->overlay, $group, $opts, true );
		}

		foreach ( $ids as $id ) {
			if ( ! is_array( $opts ) || ! isset( $opts[ $id ] ) ) {
				return $default;
			}
			$opts = $opts[ $id ];
		}

		return is_null( $opts ) ? $default : $opts;
	}

	/**
	 * Set value.
	 *
	 * IN-MEMORY ONLY, and it does NOT write the option. `get()` reads the
	 * normalized in-memory cache this touches, while `get_raw()` re-reads
	 * `get_option()` from the database — so after a `set()` the two accessors
	 * disagree about the same key for the rest of the request. That is
	 * knowingly left alone: this method has no production call sites, and
	 * making it write would turn a read-path helper into a persistence API
	 * nobody designed. If you are about to call it, persist the option
	 * yourself instead.
	 *
	 * @param string $group Setting group.
	 * @param string $id Setting id.
	 * @param string $value Setting value.
	 */
	public function set( $group, $id, $value ) {
		$this->options[ $group ][ $id ] = $value;
	}

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public function all() {
		return $this->get_options();
	}

	/**
	 * Get all settings.
	 *
	 * @return array
	 */
	public function all_raw() {
		$options = [];
		if ( ! empty( $this->keys ) ) {
			foreach ( $this->keys as $id => $key ) {
				$options[ $id ] = get_option( $key, [] );
			}
		}

		return $options;
	}

	/**
	 * Reset options
	 */
	public function reset() {
		$this->options = null;
		$this->get_options();
	}

	/**
	 * Translate settings at the read boundary (the multilingual layer).
	 *
	 * Called with `( string $group, mixed $options, bool $raw )` for each
	 * group a read touches, through both get() and get_raw(), and returns the
	 * group in the request's language. Without one, reads are untouched.
	 *
	 * @param callable|null $overlay The overlay, or null to remove it.
	 * @return void
	 */
	public function set_overlay( ?callable $overlay ): void {
		$this->overlay = $overlay;
	}

	/**
	 * Every group passed through the overlay, if there is one.
	 *
	 * @param array $options Options keyed by group.
	 * @param bool  $raw     Whether these are raw options.
	 * @return array
	 */
	private function overlaid( array $options, bool $raw ): array {
		if ( null === $this->overlay ) {
			return $options;
		}

		foreach ( $options as $group => $values ) {
			$options[ $group ] = call_user_func( $this->overlay, (string) $group, $values, $raw );
		}

		return $options;
	}

	/**
	 * Get options once for use throughout the plugin cycle.
	 *
	 * @return array
	 */
	private function get_options() {
		if ( is_null( $this->options ) && ! empty( $this->keys ) ) {
			$options = [];
			foreach ( $this->keys as $id => $key ) {
				$options[ $id ] = get_option( $key, [] );
			}

			$this->options = $this->normalize_it( $options );
		}

		return (array) $this->options;
	}

	/**
	 * Normalize option data
	 *
	 * @param mixed $options Array to normalize.
	 * @return mixed
	 */
	private function normalize_it( $options ) {
		foreach ( (array) $options as $key => $value ) {
			$options[ $key ] = is_array( $value ) ? $this->normalize_it( $value ) : $this->normalize_data( $value );
		}

		return $options;
	}

	/**
	 * Normalize option value.
	 *
	 * DO NOT REMOVE THIS COERCION. It is what makes a UPF checkbox/switcher
	 * value ('0'/'1', and historically 'on'/'off'/'true'/'false') read back as
	 * the bool/int every consumer expects. Deleting it would leave a setting
	 * stored as the literal 'off' as a TRUTHY STRING, silently inverting every
	 * `if ( Helper::get_settings( … ) )` guard in the plugin, and would break
	 * the strict comparison at
	 * `includes/frontend/class-frontend.php` (`true === Helper::get_settings( … )`)
	 * outright.
	 *
	 * The coercion is wrong only for free-text settings, where an admin's
	 * literal 'off' must survive. That case is served additively by
	 * {@see self::get_raw()} / `Hubu\Helper::get_settings_raw()` — use those
	 * instead of weakening this method.
	 *
	 * @param mixed $value Value to normalize.
	 * @return mixed
	 */
	private function normalize_data( $value ) {
		if ( 'true' === $value || 'on' === $value ) {
			$value = true;
		} elseif ( 'false' === $value || 'off' === $value ) {
			$value = false;
		} elseif ( '0' === $value || '1' === $value ) {
			$value = intval( $value );
		}

		return $value;
	}
}

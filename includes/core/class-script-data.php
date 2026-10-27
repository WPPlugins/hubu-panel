<?php
/**
 * Script_Data — the JavaScript objects Hubu's scripts read, `window.hubu` first.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Script_Data class.
 *
 * `Helper::add_json()` collects values here, and they reach the page through
 * WordPress's script API: as inline data on a handle with no file of its own.
 *
 * That handle is enqueued before anything else, so it heads the footer queue
 * and prints ahead of every footer script that reads the data, including the
 * ones that read it as soon as they load. It is dropped on a page that loads
 * no Hubu script, so the data (a REST nonce among it) stays off the pages that
 * have no use for it.
 *
 * This replaces the vendor JSON manager, which printed a script tag of its own
 * into the footer of every page, front end and admin alike. WordPress.org does
 * not accept hand-printed script tags.
 */
final class Script_Data {

	/**
	 * The script handle the data rides on.
	 */
	public const HANDLE = 'hubu-data';

	/**
	 * Values to print, by JavaScript object name, then by key.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private $objects = [];

	/**
	 * Whether this request already handed its data to WordPress.
	 *
	 * @var bool
	 */
	private $attached = false;

	/**
	 * Version the carrier is registered with. It has no file, so the version
	 * never reaches a URL, but WordPress expects one.
	 *
	 * @var string
	 */
	private $version;

	/**
	 * Put the carrier on the front end and in the admin.
	 *
	 * @param string $version The plugin's version.
	 */
	public function __construct( string $version ) {
		$this->version = $version;

		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue' ], 0 );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue' ], 0 );
		add_action( 'wp_print_footer_scripts', [ $this, 'attach' ], 1 );
		add_action( 'admin_print_footer_scripts', [ $this, 'attach' ], 1 );
	}

	/**
	 * Add a value to a JavaScript object.
	 *
	 * An array added under a key that already holds an array is merged into
	 * it; any other value replaces what the key held.
	 *
	 * @param string $key         Key within the object.
	 * @param mixed  $value       The value.
	 * @param string $object_name JavaScript variable name. It is printed as is,
	 *                            so it must be a valid identifier.
	 * @return void
	 */
	public function add( $key, $value, $object_name = 'hubu' ) {
		if ( empty( $key ) ) {
			return;
		}

		$current = $this->objects[ $object_name ][ $key ] ?? null;

		$this->objects[ $object_name ][ $key ] = is_array( $current ) && is_array( $value )
			? array_merge( $current, $value )
			: $value;
	}

	/**
	 * Remove a key from a JavaScript object.
	 *
	 * @param string $key         Key within the object.
	 * @param string $object_name JavaScript variable name.
	 * @return void
	 */
	public function remove( $key, $object_name = 'hubu' ) {
		unset( $this->objects[ $object_name ][ $key ] );
	}

	/**
	 * Register the carrier and queue it first.
	 *
	 * @return void
	 */
	public function enqueue() {
		wp_register_script( self::HANDLE, false, [], $this->version, true );
		wp_enqueue_script( self::HANDLE );
	}

	/**
	 * Hand the data to the carrier just before the footer scripts print, or
	 * drop the carrier from a page that loads no Hubu script.
	 *
	 * @return void
	 */
	public function attach() {
		if ( $this->attached ) {
			return;
		}

		$this->attached = true;

		$script = $this->script();

		if ( '' === $script || ! $this->page_loads_hubu_script() ) {
			wp_dequeue_script( self::HANDLE );
			return;
		}

		wp_add_inline_script( self::HANDLE, $script, 'before' );
	}

	/**
	 * The JavaScript that declares every object that holds a value.
	 *
	 * @return string
	 */
	public function script() {
		$script = '';

		foreach ( $this->objects as $object_name => $data ) {
			if ( empty( $data ) ) {
				continue;
			}

			// Top-level strings often arrive HTML-encoded, from translations and
			// saved options, and the scripts expect plain text. The vendor
			// manager decoded them too.
			foreach ( $data as $key => $value ) {
				if ( is_string( $value ) ) {
					$data[ $key ] = html_entity_decode( $value, ENT_QUOTES, 'UTF-8' );
				}
			}

			$script .= 'var ' . $object_name . ' = ' . wp_json_encode( $data ) . ';' . PHP_EOL;
		}

		return $script;
	}

	/**
	 * Does the page queue a Hubu script besides the carrier?
	 *
	 * Every Hubu and Hubu Pro script handle starts with "hubu".
	 *
	 * @return bool
	 */
	private function page_loads_hubu_script() {
		foreach ( wp_scripts()->queue as $handle ) {
			if ( self::HANDLE !== $handle && 0 === strpos( $handle, 'hubu' ) ) {
				return true;
			}
		}

		return false;
	}
}

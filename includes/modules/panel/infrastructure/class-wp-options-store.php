<?php
/**
 * WordPress-backed options store.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Infrastructure;

use Hubu\Panel\Domain\Options_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Wp_Options_Store class.
 *
 * The production {@see Options_Store_Interface}, wrapping the core option API.
 */
class Wp_Options_Store implements Options_Store_Interface {

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key           Option name.
	 * @param mixed  $default_value Value returned when the option is absent.
	 *
	 * @return mixed
	 */
	public function get( string $key, $default_value = false ) {
		return get_option( $key, $default_value );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Value to store.
	 *
	 * @return bool
	 */
	public function set( string $key, $value ): bool {
		return update_option( $key, $value );
	}
}

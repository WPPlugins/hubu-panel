<?php
/**
 * Options storage contract.
 *
 * A minimal seam over WordPress' option API so the endpoint lifecycle classes can
 * be unit-tested against an in-memory fake instead of the database.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Options_Store_Interface.
 */
interface Options_Store_Interface {

	/**
	 * Read an option value.
	 *
	 * @param string $key           Option name.
	 * @param mixed  $default_value Value returned when the option is absent.
	 *
	 * @return mixed
	 */
	public function get( string $key, $default_value = false );

	/**
	 * Persist an option value.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Value to store.
	 *
	 * @return bool True when the stored value changed.
	 */
	public function set( string $key, $value ): bool;
}

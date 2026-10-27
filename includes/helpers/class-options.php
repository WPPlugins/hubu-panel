<?php
/**
 * The Options helpers.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

use Hubu\Admin\Admin_Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Options class.
 */
trait Options {

	/**
	 * Option handler.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param  string $key   Option to perform action.
	 * @param  mixed  $value Pass null to get option,
	 *                       Pass false to delete option,
	 *                       Pass value to update option.
	 * @return mixed
	 */
	public static function option( $key, $value = null ) {
		$key = 'hubu_' . $key;

		if ( false === $value ) {
			return delete_option( $key );
		}

		if ( is_null( $value ) ) {
			return get_option( $key, [] );
		}

		return update_option( $key, $value );
	}

	/**
	 * Normalize option value.
	 *
	 * @param mixed $value Value to normalize.
	 * @return mixed
	 */
	public static function normalize_data( $value ) {

		if ( 'true' === $value || 'on' === $value ) {
			$value = true;
		} elseif ( 'false' === $value || 'off' === $value ) {
			$value = false;
		} elseif ( '0' === $value || '1' === $value ) {
			$value = intval( $value );
		}

		return $value;
	}

	/**
	 * Write the settings tree back to the option it is actually read from.
	 *
	 * This was `update_all_settings( $general, $titles, $sitemap )`, and it
	 * wrote three hyphenated options — `hubu-options-general`,
	 * `hubu-options-titles`, `hubu-options-sitemap` — that nothing has ever
	 * read. `Settings` binds exactly two option names, `hubu_options` and
	 * `hubu_auth_form`, so `Rest\Admin::update_mode()` was saving the setup
	 * mode into a fourth option nobody looks at. Titles and sitemaps are not
	 * Hubu features at all; they came over with the fork.
	 *
	 * One parameter, one option, and it is the one `Settings::get()` reads.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param array $settings The whole `general` tree, as stored.
	 * @return void
	 */
	public static function update_settings( array $settings ) {
		update_option( Admin_Settings::$prefix, $settings );
	}
}

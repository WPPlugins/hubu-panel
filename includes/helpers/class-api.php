<?php
/**
 * The API helpers.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

use Hubu\Admin\Admin_Helper;
use Hubu\Notice;

defined( 'ABSPATH' ) || exit;

/**
 * API class.
 */
trait Api {


	/**
	 * Add notification.
	 *
	 * Unless `screen` says otherwise, the notice appears on Hubu's own screens
	 * only, never across the rest of wp-admin (WordPress.org guideline 11).
	 *
	 * @param string $message Message string.
	 * @param array  $options Set of options.
	 */
	public static function add_notification( $message, $options = [] ) {
		$options['classes'] = ! empty( $options['classes'] ) ? $options['classes'] . ' hubu-notice' : 'hubu-notice';
		$options['screen']  = ! empty( $options['screen'] ) ? $options['screen'] : \Hubu\Helper::NOTICE_SCREEN;
		$notification       = compact( 'message', 'options' );

		/**
		 * Filter notification message & arguments before adding.
		 * Pass a falsy value to stop the notification from getting added.
		 */
		$notification = apply_filters( 'hubu/admin/add_notification', $notification );

		if ( empty( $notification ) || ! is_array( $notification ) ) {
			return;
		}

		hubu()->notification->add( $notification['message'], $notification['options'] );
	}

	/**
	 * Remove notification.
	 *
	 * @param string $notification_id Notification id.
	 */
	public static function remove_notification( $notification_id ) {
		hubu()->notification->remove_by_id( $notification_id );
	}

	/**
	 * Check if notification exists.
	 *
	 * @param string $notification_id Notification id.
	 */
	public static function has_notification( $notification_id ) {
		return hubu()->notification->has_notification( $notification_id );
	}

	/**
	 * Add Notice.
	 *
	 * @param string $key Exclusive key for category.
	 * @param string $message Message string.
	 * @param string $type Type of notice send.
	 */
	public static function add_notice( $key, $message, $type ) {
		if ( empty( $message ) ) {
			return;
		}
		hubu()->notice->set( $key, $message, $type );
	}

	/**
	 * Take the notices queued under one key, clearing them.
	 *
	 * The default used to be null, which read the "" queue while add_notice()
	 * had written to "notice" — so an argument-less call always came back empty.
	 *
	 * @param string $key Exclusive key for category.
	 * @return array Possibly empty list of ['message' => ..., 'type' => ...].
	 */
	public static function get_notice( $key = Notice::DEFAULT_KEY ) {
		return hubu()->notice->get( $key );
	}

	/**
	 * Get Setting.
	 *
	 * @param string $field_id The field id to get value for.
	 * @param mixed  $default The default value if no field found.
	 * @return mixed
	 */
	public static function get_settings( $field_id = '', $default = false ) {
		return hubu()->settings->get( $field_id, $default );
	}

	/**
	 * Get a setting exactly as stored, without the type coercion
	 * `get_settings()` applies.
	 *
	 * Use this — and only this — for free-text settings whose value must
	 * survive verbatim (email/SMS template bodies and subjects, anything an
	 * admin types into a textarea). `get_settings()` coerces the stored
	 * literals 'true'/'on' to `true`, 'false'/'off' to `false`, and '0'/'1' to
	 * an `int`, which is correct for checkboxes and switchers and wrong for
	 * prose: a template body consisting of the word `off` would otherwise come
	 * back as `false` and be discarded.
	 *
	 * @see \Hubu\Settings::get_raw()
	 *
	 * @param string $field_id The field id to get value for.
	 * @param mixed  $default The default value if no field found.
	 * @return mixed
	 */
	public static function get_settings_raw( $field_id = '', $default = false ) {
		return hubu()->settings->get_raw( $field_id, $default );
	}

	/**
	 * Add something to the JSON object.
	 *
	 * @param string $key Unique identifier.
	 * @param mixed  $value The data itself can be either a single or an array.
	 * @param string $object_name Name for the JavaScript object. Passed directly, so it should be qualified JS variable.
	 */
	public static function add_json( $key, $value, $object_name = 'hubu' ) {
		hubu()->json->add( $key, $value, $object_name );
	}

	/**
	 * Remove something from the JSON object.
	 *
	 * @param string $key Unique identifier.
	 * @param string $object_name Name for the JavaScript object. Passed directly, so it should be qualified JS variable.
	 */
	public static function remove_json( $key, $object_name = 'hubu' ) {
		hubu()->json->remove( $key, $object_name );
	}
}

<?php
/**
 * Fired when the plugin is uninstalled.
 *
 * Renamed from `unistall.php`. WordPress only ever looks for `uninstall.php`,
 * so under the old spelling none of this ran: cleanup never happened, and the
 * bugs below were never noticed because the file was unreachable.
 *
 * WHAT RUNS BY DEFAULT: only the scheduled-action cleanup. Deleting a site's
 * data stays opt-in behind `hubu_clear_data_on_uninstall`, which defaults to
 * false — uninstalling the plugin must not silently destroy content the site
 * owner may still want. To opt in, from a must-use plugin (regular plugins are
 * not loaded during uninstall):
 *
 *     add_filter( 'hubu_clear_data_on_uninstall', '__return_true' );
 *
 * WHAT WAS WRONG BEFORE (all fixed here):
 *
 *  - It called `\Hubu\Role_Manager\Capability_Manager::get()`, a class this
 *    plugin does not contain. Opting in would have fatalled mid-uninstall,
 *    after some data was already gone.
 *  - `option_name LIKE '%hubu%'` and `meta_key LIKE '%hubu%'` matched the
 *    substring anywhere, so any other plugin's or theme's option/meta whose
 *    name merely contained "hubu" was deleted too. Both queries also repeated
 *    the identical pattern twice in an `OR`, a leftover from the two different
 *    prefixes the upstream code this was derived from had.
 *  - It dropped seven tables that this plugin never creates (their CREATE
 *    TABLE statements are commented out in `class-installer.php`) while
 *    missing the one table it does: `hubu_notification_log`.
 *  - It used `{$wpdb->prefix}usermeta`, which does not exist on a multisite
 *    sub-site — user meta is network-global — so user cleanup silently failed
 *    there while running once per blog.
 *  - It cleared two WP-cron hooks that no longer exist, and none of the
 *    Action Scheduler actions the notification module actually registers.
 *
 * @link    https://hubu.pro
 * @since   1.0.0
 * @package HUBU
 */

// If uninstall was not called from WordPress, then exit.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/*
 * The variables below are file-scope, not global: this file is only ever
 * included by WordPress' uninstall_plugin() via `include_once` inside that
 * function, so every name here lives in that function's scope and is discarded
 * with it. Nothing reaches $GLOBALS, so there is no cross-plugin collision to
 * prefix away — phpcs simply cannot see which scope a file is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

/**
 * Cancel every background action the plugin queued.
 *
 * Runs unconditionally: leaving orphaned actions behind means Action Scheduler
 * keeps waking up for a hook nothing listens to any more. Guarded because
 * Action Scheduler ships inside this plugin's vendor directory, so it may
 * already be gone by the time WordPress deletes the files.
 *
 * @return void
 */
function hubu_uninstall_clear_scheduled_actions() {
	if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
		return;
	}

	$hooks = array(
		'hubu/notification/process_queued',
		'hubu/notification/process_batch',
		'hubu/notification/retry_delivery',
		'hubu/notification/purge_log',
	);

	foreach ( $hooks as $hook ) {
		as_unschedule_all_actions( $hook, array(), 'hubu-notification' );
	}
}

/**
 * Delete this plugin's options, including its transients.
 *
 * Prefix-anchored rather than a bare `%hubu%` substring match, so an unrelated
 * plugin's `my_hubuild_settings` survives. Transients need their own patterns:
 * WordPress stores them as `_transient_<name>`, which a `hubu\_%` pattern would
 * never match.
 *
 * @return void
 */
function hubu_uninstall_delete_options() {
	global $wpdb;

	$like = $wpdb->esc_like( 'hubu_' ) . '%';

	// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- Table name from $wpdb; every value is bound below. No caching layer to invalidate: the rows are being deleted for good, and wp_cache_flush() follows.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options}
			 WHERE option_name LIKE %s
			    OR option_name LIKE %s
			    OR option_name LIKE %s",
			$like,
			$wpdb->esc_like( '_transient_hubu_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_hubu_' ) . '%'
		)
	);
}

/**
 * Delete this plugin's post and term meta for the current site.
 *
 * User meta is handled separately by hubu_uninstall_delete_user_meta(): it is
 * network-global, so running it per blog would repeat the same delete.
 *
 * @return void
 */
function hubu_uninstall_delete_site_meta() {
	global $wpdb;

	$like = $wpdb->esc_like( 'hubu_' ) . '%';

	foreach ( array( $wpdb->postmeta, $wpdb->termmeta ) as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- Table name comes from $wpdb, not input; the pattern is bound. Deleting rows outright, so there is nothing to cache.
		$wpdb->query(
			$wpdb->prepare( "DELETE FROM {$table} WHERE meta_key LIKE %s", $like ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is a $wpdb property.
		);
	}
}

/**
 * Delete this plugin's user meta.
 *
 * Uses `$wpdb->usermeta` rather than `{$wpdb->prefix}usermeta`: on multisite
 * the users table is shared network-wide and a per-blog prefix names a table
 * that does not exist.
 *
 * @return void
 */
function hubu_uninstall_delete_user_meta() {
	global $wpdb;

	// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- Table name comes from $wpdb; the pattern is bound.
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
			$wpdb->esc_like( 'hubu_' ) . '%'
		)
	);
}

/**
 * Drop this plugin's tables for the current site.
 *
 * Only `hubu_notification_log` is listed because it is the only table the
 * plugin creates. Keep this list in step with the table managers rather than
 * with history: the previous version dropped tables from a schema this plugin
 * never had.
 *
 * @return void
 */
function hubu_uninstall_drop_tables() {
	global $wpdb;

	// hubu_translations: the multilingual layer's content translations (1.1.0).
	$tables = array( $wpdb->prefix . 'hubu_notification_log', $wpdb->prefix . 'hubu_translations' );

	foreach ( $tables as $table ) {
		// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- DROP TABLE takes no placeholders; the name is built from $wpdb->prefix plus a literal, never from input.
		$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
	}
}

/**
 * Delete this plugin's folders in the current site's uploads: the members'
 * profile pictures and the plugin's logs.
 *
 * Only the two folders the plugin writes, at their default places; a folder
 * moved by a filter is left where it is, since the filter is not loaded
 * here. The folders above them go too when nothing else is left in them.
 * The pre-1.2 log folder in wp-content/hubu-logs is not touched.
 *
 * @return void
 */
function hubu_uninstall_remove_files() {
	$uploads = wp_upload_dir( null, false );
	$base    = isset( $uploads['basedir'] ) ? realpath( (string) $uploads['basedir'] ) : false;

	if ( false === $base ) {
		return;
	}

	foreach ( array( 'hubu/avatars', 'hubu-panel/logs' ) as $relative ) {
		$path = realpath( $base . '/' . $relative );

		// Only inside uploads, and never uploads itself (a link could point anywhere).
		if ( false === $path || 0 !== strpos( $path, $base . DIRECTORY_SEPARATOR ) ) {
			continue;
		}

		hubu_uninstall_delete_tree( $path );

		$parent = dirname( $path );

		if ( $parent !== $base && is_dir( $parent ) && array() === array_diff( (array) scandir( $parent ), array( '.', '..', 'index.php', 'index.html', '.htaccess' ) ) ) {
			hubu_uninstall_delete_tree( $parent );
		}
	}
}

/**
 * Delete a folder and everything in it, without following links out of it.
 *
 * @param string $path Folder.
 * @return void
 */
function hubu_uninstall_delete_tree( $path ) {
	if ( is_link( $path ) || ! is_dir( $path ) ) {
		return;
	}

	foreach ( (array) scandir( $path ) as $name ) {
		if ( '.' === $name || '..' === $name ) {
			continue;
		}

		$item = $path . '/' . $name;

		if ( is_dir( $item ) && ! is_link( $item ) ) {
			hubu_uninstall_delete_tree( $item );
		} else {
			wp_delete_file( $item );
		}
	}

	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- WP_Filesystem may need credentials, which an uninstall request cannot ask for; this is the plugin's own folder, emptied above.
	rmdir( $path );
}

/**
 * Remove everything this plugin stored for the current site.
 *
 * @return void
 */
function hubu_uninstall_remove_site_data() {
	hubu_uninstall_delete_options();
	hubu_uninstall_delete_site_meta();
	hubu_uninstall_drop_tables();
	hubu_uninstall_remove_files();
}

hubu_uninstall_clear_scheduled_actions();

/**
 * Whether to delete all of this site's Hubu data on uninstall.
 *
 * Defaults to false: removing the plugin should not destroy content by
 * surprise. Add this filter from a must-use plugin, since ordinary plugins are
 * not loaded while WordPress runs uninstall.php.
 *
 * @since 1.0.0
 *
 * @param bool $clear Whether to delete all plugin data.
 */
if ( true !== apply_filters( 'hubu_clear_data_on_uninstall', false ) ) {
	return;
}

if ( ! is_multisite() ) {
	hubu_uninstall_remove_site_data();
	hubu_uninstall_delete_user_meta();
	wp_cache_flush();

	return;
}

global $wpdb;

// phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.DirectDatabaseQuery -- Table name from $wpdb; the query takes no input at all.
$blog_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs} WHERE archived = '0' AND spam = '0' AND deleted = '0'" );

foreach ( (array) $blog_ids as $blog_id ) {
	switch_to_blog( (int) $blog_id );
	hubu_uninstall_remove_site_data();
	restore_current_blog();
}

// Once, outside the loop: user meta is shared across the whole network.
hubu_uninstall_delete_user_meta();

wp_cache_flush();

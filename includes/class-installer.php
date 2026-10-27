<?php
/**
 * Plugin activation and deactivation functionality.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

use Hubu\Traits\Hooker;
use Hubu\Admin\Admin_Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Installer class.
 */
class Installer {


	use Hooker;

	/**
	 * Bind all events.
	 */
	public function __construct() {
		register_activation_hook( HUBU_FILE, [ $this, 'activation' ] );
		register_deactivation_hook( HUBU_FILE, [ $this, 'deactivation' ] );

		$this->action( 'wp', 'create_cron_jobs' );
		// `wpmu_new_blog` was deprecated in WordPress 5.1. Core still fires it
		// from `wp_insert_site()`, but only `if ( has_action( 'wpmu_new_blog' ) )`
		// — so this binding was itself what made every new site in a network
		// emit a deprecation notice under WP_DEBUG. `wp_initialize_site` is the
		// replacement, fires from the same function immediately before the
		// deprecated one, and hands over a WP_Site instead of a blog id.
		$this->action( 'wp_initialize_site', 'activate_blog' );
		$this->action( 'activate_blog', 'activate_blog' );
		$this->filter( 'wpmu_drop_tables', 'on_delete_blog' );
	}

	/**
	 * Do things when activating Hubu.
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 */
	public function activation( $network_wide = false ) {
		if ( ! is_multisite() || ! $network_wide ) {
			$this->activate();
			return;
		}

		$this->network_activate_deactivate( true );
	}

	/**
	 * Do things when deactivating Hubu.
	 *
	 * @param bool $network_wide Whether the plugin is being activated network-wide.
	 */
	public function deactivation( $network_wide = false ) {
		if ( ! is_multisite() || ! $network_wide ) {
			$this->deactivate();
			return;
		}

		$this->network_activate_deactivate( false );
	}

	/**
	 * Fired when a new site is created inside a network.
	 *
	 * The guard keeps this to the first site created in a request, which is
	 * what the `wpmu_new_blog` version of it did. It also means the
	 * `activate_blog` binding in the constructor — a super admin re-activating
	 * an archived site from Network Admin — has never reached the install,
	 * because re-activation does not create a site and so never fires
	 * `wp_initialize_site`. Left exactly as it was: whether a re-activated site
	 * should be re-installed is a decision, not a rename.
	 *
	 * @param WP_Site|int $site The new site, or a blog id from `activate_blog`.
	 */
	public function activate_blog( $site ) {
		if ( 1 !== did_action( 'wp_initialize_site' ) ) {
			return;
		}

		switch_to_blog( (int) ( is_object( $site ) ? $site->blog_id : $site ) );
		$this->activate();
		restore_current_blog();
	}

	/**
	 * Uninstall tables when MU blog is deleted.
	 *
	 * @param array $tables List of tables that will be deleted by WP.
	 * @return array
	 */
	public function on_delete_blog( $tables ) {
		global $wpdb;

		// $tables[] = $wpdb->prefix . 'hubu_404_logs';
		// $tables[] = $wpdb->prefix . 'hubu_redirections';
		// $tables[] = $wpdb->prefix . 'hubu_redirections_cache';
		// $tables[] = $wpdb->prefix . 'hubu_internal_links';

		return $tables;
	}

	/**
	 * Run network-wide activation/deactivation of the plugin.
	 *
	 * @param bool $activate True for plugin activation, false for de-activation.
	 *
	 * @copyright Copyright (C) 2008-2019, Yoast BV
	 * The following code is a derivative work of the code from the Yoast(https://github.com/Yoast/wordpress-seo/), which is licensed under GPL v3.
	 */
	private function network_activate_deactivate( $activate ) {
		global $wpdb;

		$blog_ids = $wpdb->get_col( "SELECT blog_id FROM $wpdb->blogs WHERE archived = '0' AND spam = '0' AND deleted = '0'" );
		if ( empty( $blog_ids ) ) {
			return;
		}

		foreach ( $blog_ids as $blog_id ) {
			$func = true === $activate ? 'activate' : 'deactivate';

			switch_to_blog( $blog_id );
			$this->$func();
			restore_current_blog();
		}
	}

	/**
	 * Runs on activation of the plugin.
	 */
	private function activate() {
		// Init to use the common filters.

		$current_version    = get_option( 'hubu_version', null );
		$current_db_version = get_option( 'hubu_db_version', null );

		$this->create_options();
		$this->create_cron_jobs();

		// Asset-cleanup replaced the panel's hardcoded theme stripping; keep
		// that behavior on for installs that predate the module.
		$active_modules = get_option( 'hubu_modules', [] );
		if ( is_array( $active_modules ) && ! in_array( 'asset-cleanup', $active_modules, true ) ) {
			$active_modules[] = 'asset-cleanup';
			update_option( 'hubu_modules', $active_modules );
		}

		if ( is_null( $current_version ) && is_null( $current_db_version ) ) {
			set_transient( '_hubu_activation_redirect', 1, 30 );
		}

		// Update to latest version.
		update_option( 'hubu_version', hubu()->version );
		update_option( 'hubu_db_version', hubu()->db_version );

		// Clear rollback option if necessary.
		if ( hubu()->version !== get_option( 'hubu_rollback_version' ) ) {
			delete_option( 'hubu_rollback_version' );
		}

		// Save install date.
		if ( false === boolval( get_option( 'hubu_install_date' ) ) ) {
			update_option( 'hubu_install_date', time() );
		}

		$this->clear_rewrite_rules( true );

		$this->do_action( 'activate' );
	}

	/**
	 * Runs on deactivation of the plugin.
	 */
	private function deactivate() {
		$this->clear_rewrite_rules( false );
		$this->remove_cron_jobs();
		Admin_Helper::deregister_user();
		$this->do_action( 'deactivate' );
	}

	/**
	 * Set up the database tables.
	 *
	 * @param mixed $modules Modules to create tables for.
	 * @return void
	 */
	public static function create_tables( $modules = [] ) {
		global $wpdb;

		$collate      = $wpdb->get_charset_collate();
		$table_schema = [];
		/*
		if (in_array('404-monitor', $modules, true)) {
			$table_schema[] = "CREATE TABLE {$wpdb->prefix}hubu_404_logs (
				id BIGINT(20) unsigned NOT NULL AUTO_INCREMENT,
				uri VARCHAR(255) NOT NULL,
				accessed DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
				times_accessed BIGINT(20) unsigned NOT NULL DEFAULT 1,
				referer VARCHAR(255) NOT NULL DEFAULT '',
				user_agent VARCHAR(255) NOT NULL DEFAULT '',
				PRIMARY KEY id (id),
				KEY uri (uri(191))
			) $collate;";
		}

		if (in_array('redirections', $modules, true)) {
			$table_schema[] = "CREATE TABLE {$wpdb->prefix}hubu_redirections (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				sources TEXT CHARACTER SET {$wpdb->charset} COLLATE {$wpdb->charset}_bin NOT NULL,
				url_to TEXT NOT NULL,
				header_code SMALLINT(4) UNSIGNED NOT NULL,
				hits BIGINT(20) UNSIGNED NOT NULL DEFAULT '0',
				status VARCHAR(25) NOT NULL DEFAULT 'active',
				created DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
				updated DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
				last_accessed DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY id (id),
				KEY status (status)
			) $collate;";

			$table_schema[] = "CREATE TABLE {$wpdb->prefix}hubu_redirections_cache (
				id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
				from_url TEXT CHARACTER SET {$wpdb->charset} COLLATE {$wpdb->charset}_bin NOT NULL,
				redirection_id BIGINT(20) UNSIGNED NOT NULL,
				object_id BIGINT(20) UNSIGNED NOT NULL DEFAULT '0',
				object_type VARCHAR(10) NOT NULL DEFAULT 'post',
				is_redirected TINYINT(1) NOT NULL DEFAULT '0',
				PRIMARY KEY id (id),
				KEY redirection_id (redirection_id)
			) $collate;";
		}

		if (in_array('link-counter', $modules, true)) {
			$table_schema[] = "CREATE TABLE {$wpdb->prefix}hubu_internal_links (
				id BIGINT(20) unsigned NOT NULL AUTO_INCREMENT,
				url VARCHAR(255) NOT NULL,
				post_id bigint(20) unsigned NOT NULL,
				target_post_id bigint(20) unsigned NOT NULL,
				type VARCHAR(8) NOT NULL,
				PRIMARY KEY id (id),
				KEY link_direction (post_id, type)
			) $collate;";

			$table_schema[] = "CREATE TABLE {$wpdb->prefix}hubu_internal_meta (
				object_id BIGINT(20) UNSIGNED NOT NULL,
				internal_link_count int(10) UNSIGNED NULL DEFAULT 0,
				external_link_count int(10) UNSIGNED NULL DEFAULT 0,
				incoming_link_count int(10) UNSIGNED NULL DEFAULT 0,
				PRIMARY KEY object_id (object_id)
			) $collate;";
		}
		*/
		$table_schema = apply_filters( 'hubu/admin/create_tables', $table_schema, $modules );

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		foreach ( $table_schema as $table ) {
			dbDelta( $table );
		}
	}

	/**
	 * Create options.
	 */
	private function create_options() {
		$this->create_misc_options();
	}

	/**
	 * Create misc options.
	 */
	private function create_misc_options() {
		$modules = [
			'panel',
			'authentication',
			'asset-cleanup',
			'analytics',
			'seo-analysis',
			'sitemap',
			'rich-snippet',
			'woocommerce',
			'buddypress',
			'bbpress',
			'acf',
			'web-stories',
			'content-ai',
		];
		add_option( 'hubu_modules', $modules );
		self::create_tables( $modules );
	}


	/**
	 * Create cron jobs.
	 */
	public function create_cron_jobs() {
		$midnight = strtotime( 'tomorrow midnight' );
		foreach ( $this->get_cron_jobs() as $job => $recurrence ) {
			if ( ! wp_next_scheduled( "hubu/{$job}" ) ) {
				wp_schedule_event( $midnight, $this->do_filter( "{$job}_recurrence", $recurrence ), "hubu/{$job}" );
			}
		}
	}

	/**
	 * Remove cron jobs.
	 */
	private function remove_cron_jobs() {
		foreach ( $this->get_cron_jobs() as $job => $recurrence ) {
			wp_clear_scheduled_hook( "hubu/{$job}" );
		}

		// Retired jobs that never had a handler; sites that scheduled them
		// before still get them cleared.
		foreach ( [ 'redirection/clean_trashed', 'links/internal_links' ] as $job ) {
			wp_clear_scheduled_hook( "hubu/{$job}" );
		}
	}

	/**
	 * Get cron jobs.
	 *
	 * Empty on purpose. The license refresh (`hubu/license_check`) belongs to
	 * Hubu Pro, which schedules it itself: the free plugin makes no license
	 * checks, and WordPress.org does not allow it to contact a server without
	 * the site owner's consent.
	 *
	 * @return array
	 */
	private function get_cron_jobs() {
		return [];
	}

	/**
	 * Clear rewrite rules.
	 *
	 * @param bool $activate True for plugin activation, false for de-activation.
	 */
	private function clear_rewrite_rules( $activate ) {
		if ( is_multisite() && ms_is_switched() ) {
			delete_option( 'rewrite_rules' );
			Helper::schedule_flush_rewrite();
			return;
		}

		// On activation.
		if ( $activate ) {
			Helper::schedule_flush_rewrite();
			return;
		}

		// On deactivation.
		add_action( 'shutdown', 'flush_rewrite_rules' );
	}
}

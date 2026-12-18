<?php
/**
 * Plugin activation and deactivation functionality.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      1.0.0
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
	 * Cron events that earlier builds scheduled and nothing handles.
	 *
	 * They belonged to a redirections module and a link counter this plugin
	 * never had. A site that ran such a build still carries the events in its
	 * cron array, firing into nothing every day, until something removes them.
	 * Deactivation did, but a site that never deactivates did not, so
	 * {@see \Hubu\Updates::clear_retired_jobs()} clears them once on its own.
	 *
	 * @since 1.0.3
	 */
	public const RETIRED_CRON_JOBS = [ 'hubu/redirection/clean_trashed', 'hubu/links/internal_links' ];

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
	 * Hubu Panel creates none itself. Modules add theirs through the
	 * `hubu/admin/create_tables` filter, which is why this still runs. (It once
	 * held the SQL for a 404 monitor, redirections and a link counter that this
	 * plugin never shipped; nothing creates those tables.)
	 *
	 * @param mixed $modules Modules to create tables for.
	 * @return void
	 */
	public static function create_tables( $modules = [] ) {
		$table_schema = apply_filters( 'hubu/admin/create_tables', [], $modules );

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
		// Only modules that exist. An earlier list also named an analytics,
		// SEO, sitemap, rich-snippet, BuddyPress, bbPress, ACF, Web Stories and
		// content-AI module; none of them was ever built, and a site that stored
		// those names keeps them harmlessly.
		$modules = [
			'panel',
			'authentication',
			'asset-cleanup',
			'woocommerce',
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

		self::clear_retired_cron_jobs();
	}

	/**
	 * Unschedule the retired cron events. Safe to call any number of times.
	 *
	 * @since 1.0.3
	 *
	 * @return void
	 */
	public static function clear_retired_cron_jobs(): void {
		foreach ( self::RETIRED_CRON_JOBS as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}

	/**
	 * Get cron jobs.
	 *
	 * Local housekeeping only. The license refresh (`hubu/license_check`)
	 * belongs to Hubu Pro, which schedules it itself: the free plugin makes no
	 * license checks, and WordPress.org does not allow it to contact a server
	 * without the site owner's consent.
	 *
	 * `logger/cleanup` keeps the log folder to its retention period and the
	 * legacy log folder private (`Logger::cleanup()`, security audit FP-12).
	 * It is scheduled on `wp` like every job here, so a site that updates
	 * without reactivating gets it too, and is cleared on deactivation.
	 *
	 * @return array
	 */
	private function get_cron_jobs() {
		return [
			'logger/cleanup' => 'daily',
		];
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

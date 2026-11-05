<?php
/**
 * Functions and actions related to updates.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

use Hubu\Traits\Hooker;


defined( 'ABSPATH' ) || exit;

/**
 * Updates class
 */
class Updates implements Runner {

	use Hooker;

	/**
	 * Option that records the retired cron events were cleared.
	 */
	private const RETIRED_JOBS_FLAG = 'hubu_retired_jobs_cleared';

	/**
	 * Updates that need to be run.
	 *
	 * Empty. It held one entry, `1.0.79`, which set Slack-sharing defaults on a
	 * `titles` settings tree this plugin does not have, writing to an option
	 * nothing reads, through an array key `Settings` never binds. It has been
	 * removed rather than kept for history: it could only ever have emitted an
	 * undefined-key warning.
	 *
	 * @var array
	 */
	private static $updates = [];

	/**
	 * Register hooks.
	 */
	public function hooks() {
		$this->action( 'admin_init', 'do_updates' );
	}

	/**
	 * Check if any update is required.
	 */
	public function do_updates() {
		$this->clear_retired_jobs();

		$installed_version = get_option( 'hubu_version', '1.0.0' );

		// Maybe it's the first install.
		if ( ! $installed_version ) {
			return;
		}

		if ( version_compare( $installed_version, hubu()->version, '<' ) ) {
			$this->perform_updates();
		}
	}

	/**
	 * Perform all updates.
	 */
	public function perform_updates() {
		$installed_version = get_option( 'hubu_version', '1.0.0' );

		foreach ( self::$updates as $version => $path ) {
			if ( version_compare( $installed_version, $version, '<' ) ) {
				include $path;
				update_option( 'hubu_version', $version );
			}
		}

		// Save install date.
		if ( false === boolval( get_option( 'hubu_install_date' ) ) ) {
			update_option( 'hubu_install_date', time() );
		}

		// Clear rollback option if necessary.
		if ( hubu()->version !== get_option( 'hubu_rollback_version' ) ) {
			delete_option( 'hubu_rollback_version' );
		}

		update_option( 'hubu_version', hubu()->version );
		update_option( 'hubu_db_version', hubu()->db_version );
	}

	/**
	 * Unschedule cron events that earlier builds left behind, once per site.
	 *
	 * Not tied to a version number, because a site can be on any version when it
	 * first sees this build. The flag makes it a single option read afterwards.
	 *
	 * @since 1.0.3
	 *
	 * @return void
	 */
	public function clear_retired_jobs(): void {
		if ( get_option( self::RETIRED_JOBS_FLAG ) ) {
			return;
		}

		Installer::clear_retired_cron_jobs();
		update_option( self::RETIRED_JOBS_FLAG, 1, false );
	}
}

<?php
/**
 * The admin bootstrap of the plugin.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Updates;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Admin_Init class.
 *
 * @codeCoverageIgnore
 */
class Admin_Init {

	use Hooker;

	/**
	 * The Constructor.
	 */
	public function __construct() {

		hubu()->admin        = new Admin();
		hubu()->admin_assets = new Assets();

		$this->load_review_reminders();
		$this->load_pro_teasers();

		$this->run(
			[
				hubu()->admin,
				hubu()->admin_assets,
				new Admin_Menu(),
				new Option_Center(),
				new Updates(),
			]
		);
		/**
		 * Fires when admin is loaded.
		 */
		$this->do_action( 'admin/loaded' );
	}

	/**
	 * Load review tab in metabox & footer notice.
	 */
	private function load_review_reminders() {
		if ( get_option( 'hubu_already_reviewed' ) ) {
			return;
		}

		$this->run( [ new Ask_Review() ] );
	}

	/**
	 * Load the Pro feature teasers in the settings panel.
	 *
	 * This, the Modules screen and the plugin-row link are the only places
	 * Free advertises Pro. There is no upgrade notice: an admin notice shows
	 * on every screen of the dashboard, which WordPress.org guideline 11 rules
	 * out. A teaser is product information on a settings screen the user
	 * chose to open, and it stays where the setting it describes would be.
	 * Sites that want it gone can return false from `hubu/pro_teasers/enabled`.
	 *
	 * `Pro_Teasers::hooks()` returns early when Pro is installed, so the
	 * construction here is free and side-effect-free either way.
	 */
	private function load_pro_teasers() {
		$this->run( [ new Pro_Teasers() ] );
	}

	/**
	 * Run all the runners.
	 *
	 * @param array $runners Instances of runner classes.
	 */
	private function run( $runners ) {
		foreach ( $runners as $runner ) {
			$runner->hooks();
		}
	}
}

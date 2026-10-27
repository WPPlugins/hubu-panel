<?php
/**
 * First-run creation of the panel page.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Admin;

use Hubu\Panel\Application\Template_Router;
use Hubu\Traits\Hooker;
use MyThemeShop\Helpers\Conditional;

defined( 'ABSPATH' ) || exit;

/**
 * Panel_Page_Installer class.
 *
 * Creates the "User Panel" page once, on the first admin request after the
 * module is activated, and points the panel settings at it.
 */
class Panel_Page_Installer {

	use Hooker;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		// Run directly: this object is built during `init` (priority 7), so
		// hooking an earlier `init` priority here would never fire.
		$this->install();
	}

	/**
	 * Create the panel page if the site has none yet.
	 *
	 * @return void
	 */
	public function install(): void {
		if ( (int) get_option( Admin::PAGE_OPTION, 0 ) > 0 ) {
			return;
		}

		// Page creation is a privileged, site-wide side effect: gate it before
		// anything is written (guide R5.9).
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}

		$page_id = $this->create_page();
		if ( ! $page_id || is_wp_error( $page_id ) ) {
			return;
		}

		update_option( Admin::PAGE_OPTION, $page_id );
		update_post_meta( $page_id, '_wp_page_template', Template_Router::PAGE_TEMPLATE );

		$options               = (array) get_option( 'hubu_options', [] );
		$options['panel_page'] = $page_id;
		update_option( 'hubu_options', $options );

		if ( Conditional::is_woocommerce_active() ) {
			update_option( 'woocommerce_myaccount_page_id', $page_id );
		}

		/**
		 * Fires once, right after the panel page has been created.
		 *
		 * @since 3.3.0
		 *
		 * @param int $page_id The new page's id.
		 */
		$this->do_action( 'panel/page_created', $page_id );
	}

	/**
	 * Insert the panel page.
	 *
	 * @return int|\WP_Error
	 */
	private function create_page() {
		$post_details = $this->do_filter(
			'panel/page_args',
			[
				'post_title'   => esc_html__( 'User Panel', 'hubu-panel' ),
				'post_name'    => 'panel',
				'post_content' => '[up_panel]',
				'post_status'  => 'publish',
				'post_author'  => get_current_user_id(),
				'post_type'    => 'page',
			]
		);

		return wp_insert_post( $post_details );
	}
}

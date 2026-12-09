<?php
/**
 * The admin pages of the plugin.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;
use Hubu\Runner;
use Hubu\Traits\Hooker;
use MyThemeShop\Admin\Page;
use MyThemeShop\Helpers\Param;

defined( 'ABSPATH' ) || exit;

/**
 * Admin_Menu class.
 *
 * @codeCoverageIgnore
 */
class Admin_Menu implements Runner {


	use Hooker;

	/**
	 * Register hooks.
	 */
	public function hooks() {
		$this->action( 'init', 'register_pages' );
		$this->action( 'admin_menu', 'fix_first_submenu', 999 );
		$this->action( 'admin_print_footer_scripts', 'open_help_link_in_new_tab' );
	}

	/**
	 * Open the "Help & Support" menu item in a new tab.
	 *
	 * WordPress gives a submenu item no way to set `target`, so the link is
	 * marked once the menu exists. Matches only the item added by
	 * fix_first_submenu(), by its address.
	 *
	 * @return void
	 */
	public function open_help_link_in_new_tab() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_print_inline_script_tag(
			'document.querySelectorAll( \'#adminmenu a[href^="https://hubu.pro/reference/"]\' ).forEach( function ( link ) { link.target = "_blank"; link.rel = "noopener noreferrer"; } );'
		);
	}

	/**
	 * Register admin pages for plugin.
	 */
	public function register_pages() {
		$this->maybe_deregister();

		// Dashboard / Welcome / About.
		new Page(
			'hubu',
			esc_html__( 'Hubu', 'hubu-panel' ),
			[
				'position'   => 50,
				'capability' => 'manage_options',
				// Hubu brand mark, mirrored from assets/admin/img/hubu-mark.svg.
				'icon'       => 'data:image/svg+xml;base64,' . \base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 18 18" width="20" height="20"><g fill="#fff"><rect x="0" y="0" width="8" height="8" rx="2"/><rect x="10" y="0" width="8" height="8" rx="2"/><rect x="0" y="10" width="8" height="8" rx="2"/><circle cx="14" cy="14" r="4"/></g></svg>' ),
				'render'     => Admin_Helper::get_view( 'dashboard' ),
				'classes'    => [],
				'assets'     => [
					'styles'  => [ 'hubu-dashboard' => '' ],
					'scripts' => [ 'hubu-dashboard' => '' ],
				],
				'is_network' => is_network_admin() && Helper::is_plugin_active_for_network(),
			]
		);
	}


	/**
	 * Reorder Hubu submenu items to the desired display order.
	 *
	 * Runs at admin_menu priority 999 — after all modules have registered
	 * their submenus — and reorders the global $submenu['hubu'] array
	 * based on a filterable slug list.
	 */
	public function reorder_submenus() {
		global $submenu;
		if ( ! isset( $submenu['hubu'] ) || empty( $submenu['hubu'] ) ) {
			return;
		}

		$desired_order = $this->do_filter(
			'admin/menu_order',
			[
				'hubu',                   // Dashboard
				'hubu-options',           // Settings
				'hubu-endpoints',         // Endpoints
				// Forms. The Account Form page is a tab of this one and has no
				// row of its own; see Hubu\Admin\Page_Tabs.
				'hubu-auth-form',
				'hubu-announcements',     // Announcements (Pro)
				'hubu-private-messages',  // Private Messages (Pro)
			]
		);

		$indexed = [];
		foreach ( $submenu['hubu'] as $item ) {
			$slug             = $item[2] ?? '';
			$indexed[ $slug ] = $item;
		}

		$ordered = [];
		foreach ( $desired_order as $slug ) {
			if ( isset( $indexed[ $slug ] ) ) {
				$ordered[] = $indexed[ $slug ];
				unset( $indexed[ $slug ] );
			}
		}

		foreach ( $indexed as $item ) {
			$ordered[] = $item;
		}

		$submenu['hubu'] = $ordered;
	}

	/**
	 * Fix first submenu name and add Help & Support link.
	 */
	public function fix_first_submenu() {
		global $submenu;
		if ( ! isset( $submenu['hubu'] ) ) {
			return;
		}

		$this->reorder_submenus();

		// The first item repeats the menu's own title, as registered above:
		// compare it translated, or a translated "Hubu" never matches.
		if ( esc_html__( 'Hubu', 'hubu-panel' ) === $submenu['hubu'][0][0] ) {
			if ( current_user_can( 'manage_options' ) ) {
				$submenu['hubu'][0][0] = esc_html__( 'Dashboard', 'hubu-panel' );
			} else {
				unset( $submenu['hubu'][0] );
			}
		}

		if ( empty( $submenu['hubu'] ) ) {
			return;
		}

		$submenu['hubu'][] = [ esc_html__( 'Help &amp; Support', 'hubu-panel' ) . '<i class="dashicons dashicons-external" style="font-size:12px;vertical-align:-2px;height:10px;"></i>', 'manage_options', 'https://hubu.pro/reference/?utm_source=plugin&utm_medium=admin-menu&utm_campaign=hubu-panel' ];

		// Store ID of first_menu item so we can use it in the Admin menu item.
		set_transient( 'hubu_first_submenu_id', array_values( $submenu['hubu'] )[0][2] );
	}


	/**
	 * Check for deactivation.
	 */
	private function maybe_deregister() {
		if ( ! current_user_can( 'manage_options' ) || 'deregister' !== Param::post( 'registration-action' ) ) {
			return;
		}

		$nonce = Param::post( '_wpnonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'hubu_register_product' ) ) {
			return;
		}

		Admin_Helper::deregister_user();
	}
}

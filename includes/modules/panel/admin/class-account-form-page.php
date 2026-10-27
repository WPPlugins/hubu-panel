<?php
/**
 * The Account Form admin screen.
 *
 * @since      3.3.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Admin;

use Hubu\Panel\Application\Account_Form_Service;
use Hubu\Traits\Hooker;
use MyThemeShop\Helpers\Param;
use UPF;

defined( 'ABSPATH' ) || exit;

/**
 * Account_Form_Page class.
 */
class Account_Form_Page {

	use Hooker;

	/**
	 * UPF option prefix.
	 */
	public const PREFIX = Account_Form_Service::OPTION;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$this->register_page();

		// The page keeps its own URL, its own storage and its own row in
		// `$submenu`; only the RENDERED row goes, because the page is reached
		// from the Forms tab strip instead. See hide_submenu_row() for why the
		// timing of that matters more than it looks.
		$this->action( 'admin_head', 'hide_submenu_row' );
		$this->filter( 'submenu_file', 'highlight_forms_row' );
	}

	/**
	 * Keep the Forms row highlighted while this page is open.
	 *
	 * `menu-header.php` marks the row whose slug matches `$submenu_file`, and
	 * this page's row is gone by then, so without this nothing is marked.
	 *
	 * @param string|null $submenu_file Slug WordPress intends to highlight.
	 * @return string|null
	 */
	public function highlight_forms_row( $submenu_file ) {
		return 'hubu-account-form' === Param::get( 'page' ) ? 'hubu-auth-form' : $submenu_file;
	}

	/**
	 * Drop this page's row from the Hubu submenu, at the last safe moment.
	 *
	 * `admin_head`, NOT `admin_menu`. WordPress resolves a plugin page by
	 * looking it up in `$submenu`: `get_admin_page_parent()` scans `$submenu`
	 * for the slug to find its parent, `user_can_access_admin_page()` turns
	 * that parent into the hook name it expects in `$_registered_pages`, and
	 * `wp-admin/includes/menu.php` calls that check and `wp_die()`s with
	 * "Sorry, you are not allowed to access this page." when it fails.
	 *
	 * Removing the row on `admin_menu` therefore did not hide a working page —
	 * it made the page unreachable, with a 403 that reads like a capability
	 * problem and is nothing of the kind. `remove_submenu_page()` leaves
	 * `$_registered_pages` alone, so the lookup fails on the parent, not on the
	 * registration.
	 *
	 * `admin_head` is after that whole chain (menu.php runs from admin.php long
	 * before the header) and after `get_admin_page_title()`, which
	 * `admin-header.php` calls at the top and which also reads `$submenu`. It
	 * is still before `menu-header.php` prints the menu. That window is where
	 * this belongs.
	 *
	 * @return void
	 */
	public function hide_submenu_row(): void {
		remove_submenu_page( 'hubu', 'hubu-account-form' );
	}

	/**
	 * Declare the UPF options page and load its fields.
	 *
	 * @return void
	 */
	public function register_page(): void {
		UPF::createOptions(
			self::PREFIX,
			$this->do_filter(
				'panel/admin/account_form_page_args',
				array(
					'framework_title'    => esc_html__( 'Account Form', 'hubu-panel' ),
					'framework_class'    => 'hubu-account-form',
					'menu_title'         => __( 'Account Form', 'hubu-panel' ),
					'menu_slug'          => 'hubu-account-form',
					'menu_parent'        => 'hubu',
					'menu_type'          => 'submenu',
					'footer_text'        => esc_html__( 'Management of hubu account settings Form', 'hubu-panel' ),
					'menu_position'      => 20,
					'menu_hidden'        => false,
					'show_bar_menu'      => false,
					'show_sub_menu'      => false,
					'show_in_network'    => false,
					'show_in_customizer' => false,
					'show_all_options'   => true,
					'ajax_save'          => false,
				)
			)
		);

		require_once dirname( __DIR__ ) . '/views/options/account-form.php';
	}
}

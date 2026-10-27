<?php
/**
 * The Panel module's admin side.
 *
 * Registers the Panel settings section and keeps the canonical panel-page id in
 * sync with the setting behind it.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Admin;

use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 *
 * Extends nothing on purpose: `Hubu\Module\Base` is the helper for admin screens
 * that render a `WP_List_Table` with screen options (guide R3.22), and this
 * screen renders neither.
 */
class Admin {

	use Hooker;

	/**
	 * Option holding the resolved panel page id.
	 */
	public const PAGE_OPTION = 'hubu_panel_page_id';

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$this->register_settings_section();
		$this->action( 'hubu/settings/save_after', 'update_page_global_option' );
	}

	/**
	 * Register the Panel settings section.
	 *
	 * @return void
	 */
	public function register_settings_section(): void {
		include_once dirname( __DIR__ ) . '/views/options/settings.php';
	}

	/**
	 * Mirror the selected panel page into its standalone option.
	 *
	 * Everything that detects the panel page reads this option, so it has to
	 * track the setting rather than the other way round.
	 *
	 * @return void
	 */
	public function update_page_global_option(): void {
		$page = Helper::get_settings( 'general.panel_page', true );
		update_option( self::PAGE_OPTION, (int) $page );
	}
}

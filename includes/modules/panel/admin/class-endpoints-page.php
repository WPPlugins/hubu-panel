<?php
/**
 * The Endpoints admin screen.
 *
 * @since      3.3.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Admin;

use Hubu\Helper;
use Hubu\Panel\Infrastructure\Endpoint_Repository;
use Hubu\Traits\Hooker;
use UPF;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoints_Page class.
 */
class Endpoints_Page {

	use Hooker;

	/**
	 * UPF option prefix / page slug root.
	 */
	public const PREFIX = Endpoint_Repository::OPTION;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		// Registered on `init` priority 7 by the composition root, which is
		// where UPF expects option pages to be declared.
		$this->register_page();

		// Regenerate rewrite rules whenever the endpoints option is saved, so a
		// newly added endpoint resolves on the next request without a second save.
		$this->action( 'upf_' . self::PREFIX . '_saved', 'schedule_flush' );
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
				'panel/admin/endpoints_page_args',
				array(
					'framework_title'    => esc_html__( 'Endpoints', 'hubu-panel' ),
					'framework_class'    => 'hubu-endpoints',
					'menu_title'         => __( 'Endpoints', 'hubu-panel' ),
					'menu_slug'          => 'hubu-endpoints',
					'menu_parent'        => 'hubu',
					'menu_type'          => 'submenu',
					'footer_text'        => esc_html__( 'Management of hubu Endpoints', 'hubu-panel' ),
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

		require_once dirname( __DIR__ ) . '/views/options/endpoint.php';
	}

	/**
	 * Schedule a rewrite flush after the endpoints option is saved.
	 *
	 * @return void
	 */
	public function schedule_flush(): void {
		Helper::schedule_flush_rewrite();
	}
}

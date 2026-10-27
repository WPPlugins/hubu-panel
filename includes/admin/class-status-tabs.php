<?php
/**
 * Status tabs handler.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

namespace Hubu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Class Status_Tabs
 *
 * Handles the registration and display of tabs in the Status page.
 */
class Status_Tabs {

	/**
	 * Class constructor.
	 */
	public function __construct() {
		$this->hooks();
	}

	/**
	 * Register hooks.
	 */
	private function hooks() {
		add_filter( 'hubu/admin/status_tabs', [ $this, 'register_example_tab' ] );
		add_filter( 'hubu/admin/status_view', [ $this, 'register_example_view' ], 10, 2 );
	}

	/**
	 * Register the example tab.
	 *
	 * @param array $tabs Current tabs.
	 * @return array Modified tabs.
	 */
	public function register_example_tab( $tabs ) {
		$tabs['example'] = [
			'label' => esc_html__( 'Example', 'hubu-panel' ),
			'icon'  => 'dashicons-admin-tools',
		];

		return $tabs;
	}

	/**
	 * Register the example tab view.
	 *
	 * @param string $file Current view file path.
	 * @param string $tab Current tab.
	 * @return string Modified view file path.
	 */
	public function register_example_view( $file, $tab ) {
		if ( 'example' === $tab ) {
			$file = Admin_Helper::get_view( 'status-example' );
		}

		return $file;
	}
}

// Initialize the class.
new Status_Tabs();

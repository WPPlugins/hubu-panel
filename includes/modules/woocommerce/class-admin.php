<?php
/**
 * The WooCommerce module - admin side functionality.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\WooCommerce
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\WooCommerce;

use Hubu\Admin\Admin_Helper;
use Hubu\Module\Base;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 */
class Admin extends Base {


	use Hooker;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$directory = __DIR__;
		$this->config(
			[
				'id'        => 'woocommerce',
				'directory' => $directory,
			]
		);
		parent::__construct();
		// Endpoints are contributed through Woo_Endpoint_Provider and managed by
		// Hubu\Panel\Application\Endpoint_Lifecycle; nothing to persist here.
	}

	/**
	 * Enqueue script to analyze product's short description.
	 */
	public function enqueue() {
		$screen = get_current_screen();
		if ( ! Admin_Helper::is_post_edit() || 'product' !== $screen->post_type || ! $this->do_filter( 'woocommerce/analyze_short_description', true ) ) {
			return;
		}

		wp_enqueue_script( 'hubu-description-analysis', hubu()->plugin_url() . 'includes/modules/woocommerce/assets/js/woocommerce.js', [ 'hubu-editor' ], hubu()->version, true );
	}
}

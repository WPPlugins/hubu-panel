<?php
/**
 * The Asset Cleanup module admin side functionality.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\AssetCleanup
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\AssetCleanup;

use Hubu\Module\Base;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 */
class Admin extends Base {

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$this->config(
			array(
				'directory' => __DIR__,
			)
		);
		parent::__construct();
		$this->register_settings_section();
	}

	/**
	 * Register the settings section.
	 */
	public function register_settings_section() {
		include_once $this->directory . '/views/options/settings.php';
	}
}

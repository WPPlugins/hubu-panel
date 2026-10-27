<?php
/**
 * The Asset Cleanup Module.
 *
 * Removes third-party theme/plugin CSS+JS from hubu panel and auth pages
 * so they render with hubu's design system only.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\AssetCleanup
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\AssetCleanup;

use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Asset_Cleanup class.
 */
class Asset_Cleanup {

	use Hooker;

	/**
	 * Module ID.
	 *
	 * @var string
	 */
	public $id;

	/**
	 * Module directory path.
	 *
	 * @var string
	 */
	public $directory;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$this->config(
			array(
				'id'        => 'asset-cleanup',
				'directory' => __DIR__,
			)
		);

		if ( is_admin() ) {
			new Admin();
		} else {
			( new Cleanup_Service() )->register();
		}

		$this->do_action( 'asset_cleanup/loaded' );
	}
}

<?php
/**
 * Global functionality of the plugin.
 *
 * Defines the functionality loaded both on admin and frontend.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

use Hubu\Traits\Ajax;
use Hubu\Traits\Meta;
use Hubu\Traits\Hooker;
use MyThemeShop\Helpers\Str;

defined( 'ABSPATH' ) || exit;

/**
 * Common class.
 */
class Common {

	use Hooker;
	use Ajax;
	use Meta;

	/**
	 * Constructor method.
	 */
	public function __construct() {
		// Nothing touches updates. WordPress core's per-plugin auto-update
		// toggle is the only control, as WordPress.org expects, and core
		// already tells admins when an update is available.
	}
}

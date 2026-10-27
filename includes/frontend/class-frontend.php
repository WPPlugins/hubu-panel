<?php
/**
 * The public-facing functionality of the plugin.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Frontend
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Frontend;

use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend class.
 *
 * Front-end work outside the modules: shared asset registration and the
 * deferred rewrite flush. Each module boots its own front end.
 */
class Frontend {

	use Hooker;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		( new Assets() )->hooks();
		$this->action( 'init', 'flush', 999 );

		/**
		 * Fires when frontend is included/loaded.
		 */
		$this->do_action( 'frontend/loaded' );
	}

	/**
	 * Flush the rewrite rules once if a flush was scheduled (frontend context).
	 */
	public function flush() {
		Helper::maybe_flush_rewrite();
	}
}

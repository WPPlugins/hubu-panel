<?php
/**
 * The Setup Wizard - configure the SEO settings in just a few steps.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Registration class.
 */
class Registration {

	use Hooker;

	/**
	 * Page slug.
	 *
	 * @var string
	 */
	private $slug = 'hubu-registration';

	/**
	 * The text string array.
	 *
	 * @var array
	 */
	protected $strings = null;

	/**
	 * Is registration invalid.
	 *
	 * @var bool
	 */
	public $invalid = false;

	/**
	 * The Constructor.
	 */
	public function __construct() {

		// Connecting an account is Hubu\Core\Connection's job; this only sends a first
		// activation to the dashboard.
		$this->action( 'admin_init', 'redirect_to_welcome' );
	}

	/**
	 * Redirect to welcome page.
	 *
	 * Redirect the user to the welcome page after plugin activation.
	 */
	public function redirect_to_welcome() {
		if ( ! $this->can_redirect() ) {
			return;
		}

		$this->invalid = Helper::is_invalid_activation();

		Helper::redirect( $this->welcome_url() );
		exit;
	}

	/**
	 * Where a first activation lands.
	 *
	 * Always the Hubu dashboard. There is no registration or wizard screen any
	 * more, and a site without a Pro licence is the normal state of the free
	 * plugin, so sending it to `hubu-registration` / `hubu-wizard` ended on
	 * WordPress's "not allowed to access this page" error straight after install.
	 *
	 * @return string
	 */
	public function welcome_url() {
		return Helper::get_admin_url();
	}

	/**
	 * Can redirect to setup/registration page after install.
	 *
	 * @return bool
	 */
	private function can_redirect() {
		if ( ! get_transient( '_hubu_activation_redirect' ) ) {
			return false;
		}

		delete_transient( '_hubu_activation_redirect' );

		// Read-only check of which admin screen is being viewed; it changes no
		// state, so there is no form submission for a nonce to protect. The
		// value is only ever compared against a fixed allowlist.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Screen detection, see above.

		// Bulk activation (plugins.php?activate-multi) must not hijack the screen.
		$bulk = isset( $_GET['activate-multi'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only screen detection, see above.

		if ( $bulk || in_array( $page, [ 'hubu', 'hubu-registration', 'hubu-wizard' ], true ) || ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Get view file to display.
	 *
	 * @param string $view View to display.
	 * @return string
	 */
	private function get_view( $view ) {
		if ( 'navigation' === $view ) {
			$view = 'no-navigation';
		}

		return hubu()->admin_dir() . "wizard/views/{$view}.php";
	}
}

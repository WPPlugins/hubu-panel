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

use Hubu\KB;
use Hubu\Helper;
use Hubu\Traits\Hooker;
use Hubu\Admin\Admin_Helper;
use MyThemeShop\Helpers\Param;
use Hubu\Helpers\Security;
use Hubu\Google\Authentication;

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

		// The activation state is resolved lazily on admin_init rather than here:
		// the constructor runs during plugin boot on every request, and this used
		// to fire a blocking HTTP call to the license server from there.
		$this->action( 'admin_init', 'redirect_to_welcome' );
		$this->action( 'admin_post_hubu_save_registration', 'save_registration' );
		$this->action( 'admin_init', 'handle_registration' );
	}

	/**
	 * Check for activation.
	 */
	public function handle_registration() {

		// Bail if already actived.
		if ( Helper::is_site_actived() ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$nonce = Param::get( 'nonce' );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'hubu_register_product' ) ) {
			return;
		}

		$status      = Param::get( 'hubu_connect' );
		$redirect_to = $status ? $this->get_registration_url( $status ) : false;
		if ( $redirect_to ) {
			Helper::redirect( $redirect_to );
			exit;
		}
	}

	/**
	 * Handle activation.
	 *
	 * @param  string $status Status parameter.
	 */
	private function get_registration_url( $status ) {
		if ( 'cancel' === $status ) {
			// User canceled activation.
			Helper::add_notification( __( 'Hubu plugin could not be connected.', 'hubu-panel' ), [ 'type' => 'error' ] );
			return Security::remove_query_arg_raw( [ 'hubu_connect', 'hubu_auth' ] );
		}

		if ( 'banned' === $status ) {
			// User or site banned.
			Helper::add_notification( __( 'Unable to connect Hubu.', 'hubu-panel' ), [ 'type' => 'error' ] );
			return Security::remove_query_arg_raw( [ 'hubu_connect', 'hubu_auth' ] );
		}

		$auth_data = 'ok' === $status ? $this->get_registration_params() : false;
		if ( $auth_data ) {
			Admin_Helper::get_registration_data(
				[
					'username'  => $auth_data['username'],
					'email'     => $auth_data['email'],
					'api_key'   => $auth_data['api_key'],
					'plan'      => $auth_data['plan'],
					'connected' => true,
				]
			);

			if ( 1 == Param::get( 'analytics' ) ) {
				// get_auth_url() is a permalink on this site, so the safe
				// variant's host allowlist is exactly what we want here.
				wp_safe_redirect( Authentication::get_auth_url() );
				exit;
			}

			// Back to the dashboard once the connection succeeds.
			if ( Param::get( 'page' ) === 'hubu-registration' ) {
				return Helper::get_admin_url();
			}

			return Security::remove_query_arg_raw( [ 'hubu_connect', 'hubu_auth', 'nonce' ] );
		}

		return false;
	}

	/**
	 * Check if 'hubu_auth' contains all the data we need, in the
	 * correct format.
	 *
	 * @return bool|array Whether the input is valid.
	 */
	private function get_registration_params() {
		$params = Param::get( 'hubu_auth' );
		if ( false === $params ) {
			return false;
		}

		// hubu.pro sends the account back as base64-encoded JSON; nothing in it
		// is trusted until each field has been sanitised below.
		$params = json_decode( base64_decode( (string) $params ), true );
		if (
			! is_array( $params ) ||
			! isset( $params['username'], $params['email'], $params['api_key'] ) ||
			! is_scalar( $params['username'] ) || ! is_scalar( $params['email'] ) || ! is_scalar( $params['api_key'] )
		) {
			return false;
		}

		return [
			'username' => sanitize_text_field( (string) $params['username'] ),
			'email'    => sanitize_email( (string) $params['email'] ),
			'api_key'  => sanitize_text_field( (string) $params['api_key'] ),
			'plan'     => isset( $params['plan'] ) && is_scalar( $params['plan'] ) ? sanitize_key( (string) $params['plan'] ) : '',
		];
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
	 * Execute save handler for current step.
	 */
	public function save_registration() {

		// If no form submission, bail.
		$referer = Param::post( '_wp_http_referer', get_dashboard_url() );
		if ( Param::post( 'step' ) !== 'register' ) {
			return Helper::redirect( $referer );
		}

		check_admin_referer( 'hubu-wizard', 'security' );
		if ( ! current_user_can( 'manage_options' ) ) {
			return Helper::redirect( $referer );
		}

		$this->redirect_to_connect( isset( $_POST['hubu_activate'] ) );
	}

	/**
	 * Authenticate registration.
	 *
	 * @param bool $activate Whether the site owner asked to connect (true) or to disconnect.
	 */
	private function redirect_to_connect( bool $activate ) {

		if ( ! $activate ) {
			Admin_Helper::deregister_user();
			return;
		}

		$url = Admin_Helper::get_activate_url( Helper::get_admin_url() );

		// Deliberately wp_redirect(): this leaves the site for hubu.pro's
		// activation flow, which wp_safe_redirect() would rewrite back to the
		// admin. The destination is built from plugin constants and admin_url(),
		// never from request input.
		wp_redirect( $url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External activation endpoint, see above.
		die();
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

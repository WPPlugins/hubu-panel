<?php
/**
 * The Authentication module admin functionality - Refactored Architecture.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication;

use MyThemeShop\Helpers\Param;
use Hubu\Helper;
use Hubu\Module\Base;
use Hubu\Traits\Ajax;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class - Handles authentication module admin functionality.
 *
 * This class follows the Single Responsibility Principle by focusing solely
 * on admin-side functionality for the authentication module.
 */
class Admin extends Base {

	use Ajax;

	/**
	 * Module directory path.
	 */
	protected string $directory;

	/**
	 * Constructor - Initialize admin functionality.
	 */
	public function __construct() {
		$this->directory = __DIR__;

		parent::__construct();
		$this->setup_hooks();
	}

	/**
	 * Setup WordPress hooks and filters.
	 */
	private function setup_hooks(): void {
		$this->action( 'init', 'register_settings_section', 8 );
		$this->action( 'hubu/settings/save_after', 'update_page_global_option' );
		// $this->ajax( 'remove_nginx_notice', 'remove_nginx_notice' );
	}

	/**
	 * Register admin page if needed.
	 *
	 * @deprecated 2.0.0 Admin pages are now handled by dedicated classes.
	 */
	public function register_admin_page(): void {
		// Admin pages are now handled by dedicated classes
		// This method is kept for backward compatibility
	}

	/**
	 * Register authentication settings section.
	 */
	public function register_settings_section(): void {
		$settings_file = $this->directory . '/views/options/auth-settings.php';

		if ( file_exists( $settings_file ) ) {
			include_once $settings_file;
		}

		/**
		 * Fires after authentication settings section is registered.
		 *
		 * @since 1.0.0
		 */
		do_action( 'hubu_auth_settings_registered' );
	}

	/**
	 * Update global authentication page option.
	 *
	 * Called after settings are saved to sync the auth page ID.
	 */
	public function update_page_global_option(): void {
		$page_id           = Helper::get_settings( 'general.auth_page', true );
		$sanitized_page_id = absint( $page_id );

		update_option( 'hubu_auth_page_id', $sanitized_page_id );

		/**
		 * Fires after auth page global option is updated.
		 *
		 * @since 1.0.0
		 * @param int $page_id The authentication page ID.
		 */
		do_action( 'hubu_auth_page_option_updated', $sanitized_page_id );
	}


	/**
	 * Remove nginx notice via AJAX.
	 *
	 * @since 1.0.0
	 */
	public function remove_nginx_notice(): void {
		check_ajax_referer( 'hubu-ajax-nonce', 'security' );
		$this->has_cap_ajax( 'manage_options' );

		update_option( 'hubu_remove_nginx_notice', true, false );

		/**
		 * Fires after nginx notice is removed.
		 *
		 * @since 1.0.0
		 */
		do_action( 'hubu_auth_nginx_notice_removed' );

		$this->success();
	}

	/**
	 * Get nginx configuration notice for authentication pages.
	 *
	 * @return string The notice HTML or empty string.
	 * @since 1.0.0
	 */
	private function get_nginx_notice(): string {
		// Check if we should show the notice
		if ( $this->should_hide_nginx_notice() ) {
			return '';
		}

		$server_software = sanitize_text_field( (string) Param::server( 'SERVER_SOFTWARE', '' ) );
		if ( ! $this->is_nginx_server( $server_software ) ) {
			return '';
		}

		$message = sprintf(
			/* translators: %s: configuration file link */
			__( 'Since you are using an NGINX server, you may need to add rewrite rules to your %s for authentication pages to work properly.', 'hubu-panel' ),
			'<a href="https://nginx.org/en/docs/http/ngx_http_rewrite_module.html" target="_blank" rel="noopener noreferrer">' . __( 'configuration file', 'hubu-panel' ) . '</a>'
		);

		return sprintf(
			'<div class="auth-nginx-notice notice notice-warning hubu-notice">'
			. '<p>%s <a href="#" class="auth-close-notice">%s</a></p>'
			. '</div>',
			$message,
			__( 'Dismiss', 'hubu-panel' )
		);
	}

	/**
	 * Check if nginx notice should be hidden.
	 *
	 * @return bool
	 */
	private function should_hide_nginx_notice(): bool {
		return get_option( 'hubu_remove_nginx_notice', false ) ||
				'hubu-options-authentication' !== Param::get( 'page' );
	}

	/**
	 * Check if server is running nginx.
	 *
	 * @param string $server_software Server software string.
	 * @return bool
	 */
	private function is_nginx_server( string $server_software ): bool {
		if ( empty( $server_software ) ) {
			return false;
		}

		$server_parts = explode( '/', $server_software );
		return in_array( 'nginx', array_map( 'strtolower', $server_parts ), true );
	}
}

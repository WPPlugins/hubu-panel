<?php
/**
 * Base Handler
 *
 * Base class for authentication handlers with common functionality.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Handlers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Core\Redirect_Target;

use Hubu\Authentication\Auth_Common;
use Hubu\Authentication\Application\Response_Service;
use Hubu\Authentication\Application\User_Lookup_Service;
use Hubu\Authentication\Application\Validation_Service;
use Hubu\Authentication\Domain\User_Repository_Interface;
use Hubu\Response;
use Hubu\Helper;
use Hubu\Panel\Application\Panel_Helper;
use Hubu\Traits\Hooker;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract_Auth_Handler class.
 *
 * Provides common functionality for authentication handlers.
 */
abstract class Abstract_Auth_Handler {

	use Hooker;

	/**
	 * Response service instance.
	 *
	 * @var Response_Service
	 */
	protected Response_Service $response_service;

	/**
	 * User lookup service instance.
	 *
	 * @var User_Lookup_Service
	 */
	protected User_Lookup_Service $user_lookup_service;

	/**
	 * User repository instance.
	 *
	 * @var User_Repository_Interface
	 */
	protected User_Repository_Interface $user_repository;

	/**
	 * Validation service instance.
	 *
	 * @var Validation_Service
	 */
	protected Validation_Service $validation_service;

	/**
	 * Constructor.
	 *
	 * @param Response_Service          $response_service     Response service instance.
	 * @param User_Lookup_Service       $user_lookup_service  User lookup service instance.
	 * @param User_Repository_Interface $user_repository      User repository instance.
	 * @param Validation_Service        $validation_service   Validation service instance.
	 */
	public function __construct(
		Response_Service $response_service,
		User_Lookup_Service $user_lookup_service,
		User_Repository_Interface $user_repository,
		Validation_Service $validation_service
	) {
		$this->response_service    = $response_service;
		$this->user_lookup_service = $user_lookup_service;
		$this->user_repository     = $user_repository;
		$this->validation_service  = $validation_service;
	}

	/**
	 * Handle authentication request.
	 *
	 * @param array $request_data Raw request data from form submission.
	 * @return Response Response array with success/error status and message.
	 */
	abstract public function handle( array $request_data ): Response;

	/**
	 * Get login page URL.
	 *
	 * @return string Login page URL.
	 */
	protected function get_login_page_url(): string {
		$login_page_id = Helper::get_settings( 'general.auth_login_page_id' );

		if ( $login_page_id ) {
			return \Hubu\Core\I18n\Pages::hubu_url( (int) $login_page_id );
		}

		return wp_login_url();
	}

	/**
	 * Get reset page URL.
	 *
	 * @return string Reset page URL.
	 */
	protected function get_reset_page_url(): string {
		return esc_url_raw( Auth_Common::get_endpoint_url( 'reset-password' ) );
	}

	/**
	 * Get login redirect URL.
	 *
	 * @return string Redirect URL.
	 */
	protected function get_login_redirect_url(): string {
		return esc_url_raw( Auth_Common::get_endpoint_url( 'login' ) );
	}

	/**
	 * Get default redirect URL.
	 *
	 * @param string              $setting_key Settings key for redirect status.
	 * @param string              $url_key Settings key for redirect URL.
	 * @param WP_User|null        $user         User object if available.
	 * @param array<string,mixed> $request_data The step's own payload, so a
	 *                                          JSON body is not lost.
	 * @return string Redirect URL.
	 */
	protected function get_default_redirect_url( string $setting_key, string $url_key, ?WP_User $user = null, array $request_data = array() ): string {
		// Default to home page or panel URL
		$redirect_url = home_url();

		// Set redirect URL to panel URL if panel is enabled
		$panel_url = Panel_Helper::get_panel_url();
		if ( ! empty( $panel_url ) ) {
			$redirect_url = $panel_url;
		}

		// Check for redirect URL in settings
		$redirect_status = Helper::get_settings( $setting_key, false );
		if ( $redirect_status ) {
			$redirect_url = Helper::get_settings( $url_key, $redirect_url );
		}

		/*
		 * Where the caller asked to be sent, if anywhere they may go.
		 *
		 * The step's own PAYLOAD is passed through, not just `$_REQUEST`: a
		 * JSON request body never reaches `$_REQUEST`, so a consumer that
		 * posts JSON — or a step that carries the destination in the envelope
		 * rather than in the URL — would otherwise lose it at the last moment,
		 * having carried it correctly the whole way.
		 */
		$requested = $this->requested_redirect_to( $request_data );

		return '' === $requested ? $redirect_url : $requested;
	}

	/**
	 * Where the caller asked to be sent after this flow finishes.
	 *
	 * Delegates to `Hubu\Core\Redirect_Target`, which is the ONE reading of
	 * `redirect_to` in the plugin. A multi-step flow asks this question four
	 * or five times per sign-in from four or five different classes, and four
	 * validations are four chances to disagree — the one that disagrees
	 * leniently is an open redirect. Same reasoning as `Phone_Number` and
	 * `User_Meta_Keys`.
	 *
	 * Kept as a `protected` seam so a handler can still override where its own
	 * flow looks, without any of them owning the security decision.
	 *
	 * @param array<string,mixed> $request_data The step's own payload.
	 * @return string A validated target, or '' for none.
	 */
	protected function requested_redirect_to( array $request_data = array() ): string {
		return Redirect_Target::requested( $request_data );
	}
}

<?php
/**
 * The panel REST edge.
 *
 * The only layer allowed to turn application outcomes into the wire: every
 * route unwraps a {@see Response} into the canonical envelope with a real HTTP
 * status (guide §3.9), and an escaped infrastructure fault becomes a 500 whose
 * detail stays in the log rather than the payload.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Rest
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Rest;

use Hubu\Core\Exceptions\Hubu_Exception;
use Hubu\Logger;
use Hubu\Panel\Application\Password_Service;
use Hubu\Panel\Application\Profile_Service;
use Hubu\Panel\Avatar;
use Hubu\Response;
use Hubu\Rest\Rest_Helper;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Panel_Rest_Controller class.
 */
class Panel_Rest_Controller extends WP_REST_Controller {

	/**
	 * Profile use-cases.
	 *
	 * @var Profile_Service
	 */
	private Profile_Service $profile;

	/**
	 * Password use-cases.
	 *
	 * @var Password_Service
	 */
	private Password_Service $password;

	/**
	 * Avatar feature composition.
	 *
	 * @var Avatar
	 */
	private Avatar $avatar;

	/**
	 * @param Profile_Service  $profile  Profile use-cases.
	 * @param Password_Service $password Password use-cases.
	 * @param Avatar           $avatar   Avatar feature composition.
	 */
	public function __construct( Profile_Service $profile, Password_Service $password, Avatar $avatar ) {
		$this->namespace = Rest_Helper::BASE . '/panel';
		$this->profile   = $profile;
		$this->password  = $password;
		$this->avatar    = $avatar;
	}

	/**
	 * Register the panel routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$routes = [
			'update-profile'  => [
				'callback' => [ $this, 'update_profile' ],
				/*
				 * No per-argument schema: the account form's fields are authored
				 * by the administrator (Account Form screen), so the accepted
				 * keys are only known at runtime. Profile_Service validates and
				 * sanitizes each submitted value against that saved definition
				 * and rejects anything not in it.
				 */
			],
			'update-password' => [
				'callback' => [ $this, 'update_password' ],
				'args'     => $this->password_args(),
			],
			'update-avatar'   => [
				'callback' => [ $this, 'update_avatar' ],
			],
			'delete-avatar'   => [
				'callback' => [ $this, 'delete_avatar' ],
			],
		];

		foreach ( $routes as $route => $args ) {
			$this->register_route( $route, $args );
		}
	}

	/**
	 * Register one route with the shared defaults.
	 *
	 * @param string $route Route path.
	 * @param array  $args  Route arguments.
	 *
	 * @return void
	 */
	private function register_route( string $route, array $args ): void {
		$defaults = [
			'methods'             => WP_REST_Server::CREATABLE,
			'permission_callback' => [ $this, 'can_manage_own_account' ],
		];

		register_rest_route( $this->namespace, '/' . $route, wp_parse_args( $args, $defaults ) );
	}

	/**
	 * Argument schema for the password route.
	 *
	 * Passwords are deliberately not run through `sanitize_text_field`: it would
	 * silently alter a legitimate password before it is compared or hashed.
	 * They are validated for presence here and for strength in the service.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function password_args(): array {
		$required_string = [
			'required'          => true,
			'type'              => 'string',
			'validate_callback' => static fn( $value ): bool => is_string( $value ) && '' !== $value,
		];

		// The names the security form posts and Password_Service reads. The
		// schema used to require `confirm_password`, a field nothing sends
		// (security audit FP-14).
		return [
			'current_password'     => $required_string,
			'new_password'         => $required_string,
			'confirm_new_password' => $required_string,
		];
	}

	/**
	 * Whether the current user may act on their own account.
	 *
	 * `read` is the baseline every registered role holds, which keeps this an
	 * explicit capability check (R3.13) rather than a bare logged-in test. Which
	 * roles may actually upload is a policy decision, enforced in the service so
	 * it can answer with a 403 envelope rather than a bare permission failure.
	 *
	 * @return bool
	 */
	public function can_manage_own_account() {
		return is_user_logged_in() && current_user_can( 'read' );
	}

	/**
	 * Update the current user's profile.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function update_profile( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_params();

		if ( empty( $params ) ) {
			return Rest_Helper::respond( $this->empty_request() );
		}

		return $this->dispatch( fn(): Response => $this->profile->update_profile( $params ) );
	}

	/**
	 * Update the current user's password.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function update_password( WP_REST_Request $request ): WP_REST_Response {
		$params = $request->get_params();

		if ( empty( $params ) ) {
			return Rest_Helper::respond( $this->empty_request() );
		}

		return $this->dispatch( fn(): Response => $this->password->update_password( $params ) );
	}

	/**
	 * Upload a new avatar for the current user.
	 *
	 * The image arrives as multipart form data, so it is read from $_FILES
	 * rather than the request params. The nonce is verified by the REST
	 * infrastructure before this runs.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function update_avatar( WP_REST_Request $request ): WP_REST_Response {
		$files = $request->get_file_params();
		$file  = isset( $files['avatar'] ) && is_array( $files['avatar'] ) ? $files['avatar'] : [];

		return $this->dispatch(
			fn(): Response => $this->avatar->service()->upload( get_current_user_id(), $file )
		);
	}

	/**
	 * Remove the current user's uploaded avatar.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function delete_avatar( WP_REST_Request $request ): WP_REST_Response {
		return $this->dispatch(
			fn(): Response => $this->avatar->service()->delete( get_current_user_id() )
		);
	}

	/**
	 * The outcome for a request that carried no data.
	 *
	 * A business outcome, so it is a Response (→ HTTP 400) rather than the bare
	 * `WP_Error` this edge used to return (R3.29).
	 *
	 * @return Response
	 */
	private function empty_request(): Response {
		return Response::error(
			'invalid_request',
			esc_html__( 'Nothing to save', 'hubu-panel' ),
			esc_html__( 'Sorry, no data found.', 'hubu-panel' )
		);
	}

	/**
	 * Run an application use-case and map its outcome onto the wire.
	 *
	 * The edge is the only layer allowed to do this (R3.27): expected outcomes
	 * become the canonical envelope with a real HTTP status, and an escaped
	 * infrastructure fault becomes a 500 without leaking its message.
	 *
	 * @param callable $use_case Returns a Hubu\Response.
	 *
	 * @return WP_REST_Response
	 */
	private function dispatch( callable $use_case ): WP_REST_Response {
		try {
			return Rest_Helper::respond( $use_case() );
		} catch ( Hubu_Exception $e ) {
			Logger::log( $e->getMessage(), Logger::ERROR, 'panel' );

			return Rest_Helper::respond(
				Response::error(
					'server_error',
					esc_html__( 'Something Went Wrong', 'hubu-panel' ),
					esc_html__( 'The request could not be completed. Please try again.', 'hubu-panel' )
				)
			);
		}
	}
}

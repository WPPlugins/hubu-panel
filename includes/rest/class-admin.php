<?php
/**
 * The Global functionality of the plugin.
 *
 * Defines the functionality loaded on admin.
 *
 * @since      1.0.15
 * @package    Hubu
 * @subpackage Hubu\Rest
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Rest;

use Hubu\Helper;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 */
class Admin extends WP_REST_Controller {

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->namespace = \Hubu\Rest\Rest_Helper::BASE;
	}

	/**
	 * Registers the routes for the objects of the controller.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/saveModule',
			[
				'methods'             => WP_REST_Server::EDITABLE,
				'callback'            => [ $this, 'save_module' ],
				'permission_callback' => [ '\\Hubu\\Rest\\Rest_Helper', 'can_manage_options' ],
				'args'                => $this->get_save_module_args(),
			]
		);
	}

	/**
	 * Save module state.
	 *
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return WP_REST_Response|WP_Error Response object on success, or WP_Error object on failure.
	 */
	public function save_module( WP_REST_Request $request ) {
		$module = $request->get_param( 'module' );
		$state  = $request->get_param( 'state' );

		Helper::update_modules( [ $module => $state ] );

		do_action( 'hubu/module_changed', $module, $state );
		return true;
	}

	/**
	 * Get save module endpoint arguments.
	 *
	 * Both values are checked here, before the callback runs: the module must
	 * be one the manager registered, and the state is either "on" or "off".
	 *
	 * @return array
	 */
	private function get_save_module_args() {
		return [
			'module' => [
				'type'              => 'string',
				'required'          => true,
				'description'       => esc_html__( 'Module slug', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_key',
				'validate_callback' => [ $this, 'is_registered_module' ],
			],
			'state'  => [
				'type'              => 'string',
				'required'          => true,
				'description'       => esc_html__( 'Module state either on or off', 'hubu-panel' ),
				'enum'              => [ 'on', 'off' ],
				'validate_callback' => 'rest_validate_request_arg',
			],
		];
	}

	/**
	 * Validate callback: the slug names a module the manager registered.
	 *
	 * @param mixed $value Submitted module slug.
	 * @return true|WP_Error
	 */
	public function is_registered_module( $value ) {
		if ( is_string( $value ) && isset( hubu()->manager->modules[ sanitize_key( $value ) ] ) ) {
			return true;
		}

		return new WP_Error(
			'rest_invalid_param',
			esc_html__( 'Unknown module.', 'hubu-panel' ),
			[ 'status' => 400 ]
		);
	}
}

<?php
/**
 * Authentication REST API Controller
 *
 * Handles REST API endpoints for authentication using the new handler architecture.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Rest
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Rest;

use Hubu\Authentication\Application\Abstract_Auth_Handler;
use Hubu\Authentication\Application\Login_Handler;
use Hubu\Authentication\Application\Register_Handler;
use Hubu\Authentication\Application\Reset_Handler;
use Hubu\Authentication\Application\Response_Service;
use Hubu\Authentication\Application\Rate_Limiter;
use Hubu\Authentication\Application\Request_Origin;
use Hubu\Response;
use Hubu\Rest\Rest_Helper;
use Hubu\Traits\Hooker;
use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Auth_Rest_Controller class.
 *
 * Modern REST API controller using dependency injection and handler pattern.
 */
class Auth_Rest_Controller extends WP_REST_Controller {

	use Hooker;

	/**
	 * Login handler instance.
	 *
	 * @var Login_Handler
	 */
	private Login_Handler $login_handler;

	/**
	 * Register handler instance.
	 *
	 * @var Register_Handler
	 */
	private Register_Handler $register_handler;

	/**
	 * Reset handler instance.
	 *
	 * @var Reset_Handler
	 */
	private Reset_Handler $reset_handler;

	/**
	 * Rate limiter for the public authentication endpoints.
	 *
	 * @var Rate_Limiter
	 */
	private Rate_Limiter $rate_limiter;

	/**
	 * Response service, reused for throttle responses.
	 *
	 * @var Response_Service
	 */
	private Response_Service $response_service;

	/**
	 * Constructor.
	 *
	 * FINDING N-17. This constructor used to declare NO parameters, and the
	 * composition root called it like this:
	 *
	 *     new Auth_Rest_Controller(
	 *         $response_service, $user_lookup_service,
	 *         $user_repository, $validation_service
	 *     )
	 *
	 * PHP discards extra arguments silently, so all four were thrown away and
	 * `initialize_handlers()` built four more of its own plus three handlers.
	 * The root looked like it did dependency injection and did not -- no
	 * injection, and no visible sign of its absence.
	 *
	 * It had a real cost rather than an aesthetic one. `User_Lookup_Service`
	 * keeps a per-instance cache AND its own resolved `unique_fields` array,
	 * so two instances could disagree about whether an account exists and
	 * about which identifier kinds may resolve one, depending on which
	 * instance a given call site happened to hold.
	 *
	 * Every collaborator is required, so the same mistake in reverse -- too
	 * few -- is an `ArgumentCountError` at boot instead of silence.
	 *
	 * @param Login_Handler    $login_handler    Login use case.
	 * @param Register_Handler $register_handler Sign-up use case.
	 * @param Reset_Handler    $reset_handler    Recovery use cases, both of them.
	 * @param Response_Service $response_service Wire-shape builder.
	 * @param Rate_Limiter     $rate_limiter     The throttle this edge owns.
	 */
	public function __construct(
		Login_Handler $login_handler,
		Register_Handler $register_handler,
		Reset_Handler $reset_handler,
		Response_Service $response_service,
		Rate_Limiter $rate_limiter
	) {
		$this->namespace = Rest_Helper::BASE . '/auth';

		$this->login_handler    = $login_handler;
		$this->register_handler = $register_handler;
		$this->reset_handler    = $reset_handler;
		$this->response_service = $response_service;
		$this->rate_limiter     = $rate_limiter;
	}

	/**
	 * The handler that serves one use case.
	 *
	 * This is the seam R2.8 requires. Pro used to reach the same end by
	 * registering the identical `hubu/v1/auth/{login,register,forgot}` routes
	 * at `rest_api_init` priority 9: WordPress merges same-route
	 * registrations into one handler array and dispatches the first entry
	 * whose methods match, so Pro's callback won and this controller's -- with
	 * its `args` schema and its throttle -- was loaded and never ran. That is
	 * order-dependent, invisible in review, and it silently removed rate
	 * limiting from every authentication endpoint on every Pro install.
	 *
	 * Now there is one edge. Pro varies the DECISION by returning its own
	 * handler here, and everything this controller does around that decision
	 * -- argument coercion, throttling, the empty-body guard, the response
	 * filters -- happens exactly once and for both tiers.
	 *
	 * Filtered per USE CASE rather than per handler property, because
	 * `$reset_handler` serves both `/forgot` and `/reset` and the two are not
	 * interchangeable: Pro owns recovery-by-code but the key-based reset link
	 * stays Free's. One filter over the shared property would have moved both.
	 *
	 * @param string                $use_case One of `login`, `register`, `forgot`, `reset`.
	 * @param Abstract_Auth_Handler $default  The handler this controller built.
	 * @return Abstract_Auth_Handler
	 */
	private function handler_for( string $use_case, Abstract_Auth_Handler $default ): Abstract_Auth_Handler {
		/**
		 * Filters the handler that serves one authentication use case.
		 *
		 * @since 1.0.0
		 *
		 * @param Abstract_Auth_Handler $handler  The handler that will run.
		 * @param string      $use_case `login`, `register`, `forgot` or `reset`.
		 */
		$handler = $this->do_filter( 'auth/handler/' . $use_case, $default, $use_case );

		// A callback that returns the wrong thing loses its substitution
		// rather than taking the edge down with it. `handle()` is called
		// unconditionally below, so an unchecked filter return would be a
		// fatal on a public endpoint.
		return $handler instanceof Abstract_Auth_Handler ? $handler : $default;
	}

	/**
	 * The argument schema for one route.
	 *
	 * The other half of R2.8, and the half the refactor plan understated. The
	 * plan says removing Pro's duplicate registration makes this controller's
	 * schema "apply on every install", as though that were free. It is not:
	 * `get_login_args()` marks `username` and `password` REQUIRED, because
	 * they are, for the password flow this controller was written for. Pro's
	 * identifier-first step posts neither -- a phone number alone is a valid
	 * `mode=check_user` submission -- so switching the schema on without a
	 * seam would answer every Pro login with `rest_missing_callback_param`
	 * before the request reached a handler.
	 *
	 * So the schema is a registry too. Pro relaxes what its own modes make
	 * optional and declares the fields they add. Both tiers still get one
	 * `sanitize_callback` per field, which is the A-5 gain that motivated
	 * this in the first place.
	 *
	 * @param string $use_case One of `login`, `register`, `forgot`, `reset`.
	 * @param array  $args     This controller's own schema.
	 * @return array
	 */
	private function args_for( string $use_case, array $args ): array {
		/**
		 * Filters the REST argument schema for one authentication route.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $args     The argument schema.
		 * @param string $use_case `login`, `register`, `forgot` or `reset`.
		 */
		$filtered = $this->do_filter( 'auth/rest/args/' . $use_case, $args, $use_case );

		return is_array( $filtered ) ? $filtered : $args;
	}

	/**
	 * Register REST API routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Login endpoint
		register_rest_route(
			$this->namespace,
			'/login',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_login' ],
				'permission_callback' => '__return_true',
				'args'                => $this->args_for( 'login', $this->get_login_args() ),
			]
		);

		// Register endpoint
		register_rest_route(
			$this->namespace,
			'/register',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_register' ],
				'permission_callback' => '__return_true',
				'args'                => $this->args_for( 'register', $this->get_register_args() ),
			]
		);

		// Forgot password endpoint
		register_rest_route(
			$this->namespace,
			'/forgot',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_forgot' ],
				'permission_callback' => '__return_true',
				'args'                => $this->args_for( 'forgot', $this->get_forgot_args() ),
			]
		);

		// Reset password endpoint
		register_rest_route(
			$this->namespace,
			'/reset',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'handle_reset' ],
				'permission_callback' => '__return_true',
				'args'                => $this->args_for( 'reset', $this->get_reset_args() ),
			]
		);
	}

	/**
	 * The one place this module produces a response body.
	 *
	 * R3.27 and R3.29: the edge unwraps `Hubu\Response` into the canonical
	 * envelope and nothing else does. Before this, four different shapes were
	 * hand-built across two plugins and a service class -- the audit's A-18 --
	 * and one of them shipped `success: false` on HTTP 200, which meant a
	 * `fetch()` caller had to parse the body to discover the request had
	 * failed.
	 *
	 * @param Response $outcome The application outcome.
	 * @return WP_REST_Response
	 */
	private function to_wire( Response $outcome ): WP_REST_Response {
		/**
		 * Filter the HTTP status an outcome is served with.
		 *
		 * The canonical map on `Rest_Helper` decides by default (R3.30), and
		 * that is the right answer: a `success: false` body must not ship as
		 * 200. This exists for the deployment that cannot take real statuses
		 * yet -- a client library that treats every non-2xx as a transport
		 * failure, or a proxy that rewrites error bodies -- so such a site can
		 * pin 200 without patching the plugin.
		 *
		 * @since 1.0.0
		 *
		 * @param int      $status  The mapped HTTP status.
		 * @param Response $outcome The outcome being served.
		 */
		$status = (int) $this->do_filter( 'auth/http_status', Rest_Helper::status_for( $outcome ), $outcome );

		return Rest_Helper::respond( $outcome, $status );
	}

	/**
	 * Apply the rate limit for a public authentication action.
	 *
	 * @param string $action Action key: login|register|forgot|reset.
	 * @param array  $params Request parameters, used to derive the subject.
	 * @return WP_REST_Response|null Response when throttled, null to proceed.
	 */
	private function throttle( string $action, array $params ): ?WP_REST_Response {
		if ( $this->rate_limiter->attempt( $action, $this->get_subject( $params ) ) ) {
			return null;
		}

		// 429 comes from the canonical map for `rate_limited`, so it is not
		// set by hand here; `Retry-After` is a transport header rather than
		// part of the outcome, which is why it is added after.
		$response = $this->to_wire( $this->response_service->common_error( Response_Service::CODE_RATE_LIMITED ) );

		$response->header( 'Retry-After', (string) $this->rate_limiter->get_retry_after( $action ) );

		return $response;
	}

	/**
	 * Refuse a request a page on another site made the visitor's browser send.
	 *
	 * AUDIT FA-10. These four routes are public, so WordPress asks for no
	 * nonce on them, and a cross-site form could sign a visitor into an
	 * account the attacker controls (whatever they then type in the panel is
	 * the attacker's to read), or create an account in their browser. A
	 * browser names the page that sent a request (`Origin`, `Sec-Fetch-Site`,
	 * `Referer`); one that names another site is refused. A client that is not
	 * a browser sends none of them and is unaffected, and a front end on
	 * another domain is allowed through `hubu/auth/allowed_origins`.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return WP_REST_Response|null A 403 when refused, null to proceed.
	 */
	private function cross_site_refusal( WP_REST_Request $request ): ?WP_REST_Response {
		$provenance = $this->provenance( $request );

		if ( array() === array_filter( $provenance ) || ! Request_Origin::is_cross_site( $provenance, Request_Origin::own_hosts() ) ) {
			return null;
		}

		return $this->to_wire(
			$this->response_service->error(
				'forbidden',
				__( 'Access denied!', 'hubu-panel' ),
				__( 'Please contact the system administrator', 'hubu-panel' )
			)
		);
	}

	/**
	 * Where the request says it came from.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array<string, string>
	 */
	private function provenance( WP_REST_Request $request ): array {
		// Core's request always carries its headers; a stand-in that does not
		// is read from the server variables they are built from.
		if ( ! is_callable( array( $request, 'get_header' ) ) ) {
			return Request_Origin::current_headers();
		}

		return array(
			'origin'         => (string) $request->get_header( 'origin' ),
			'sec_fetch_site' => (string) $request->get_header( 'sec_fetch_site' ),
			'referer'        => (string) $request->get_header( 'referer' ),
		);
	}

	/**
	 * Derive the throttling subject from the request parameters.
	 *
	 * Pairing the address with the submitted identity means one attacker
	 * cannot lock every user out by hammering a single account.
	 *
	 * @param array $params Request parameters.
	 * @return string
	 */
	private function get_subject( array $params ): string {
		foreach ( [ 'username', 'user_login', 'user_email', 'email', 'phone', 'user_phone' ] as $key ) {
			if ( ! empty( $params[ $key ] ) && is_scalar( $params[ $key ] ) ) {
				return (string) $params[ $key ];
			}
		}

		return '';
	}

	/**
	 * Handle login request.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_login( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_params();

		if ( empty( $params ) ) {
			return new WP_Error(
				'empty_request',
				__( 'Request data is required.', 'hubu-panel' ),
				[ 'status' => 400 ]
			);
		}

		$cross_site = $this->cross_site_refusal( $request );
		if ( null !== $cross_site ) {
			return $cross_site;
		}

		$throttle = $this->throttle( 'login', $params );
		if ( null !== $throttle ) {
			return $throttle;
		}

		/**
		 * Filter login request data before processing.
		 *
		 * @since 1.0.0
		 *
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$params = $this->do_filter( 'auth/rest/login_params', $params, $request );

		$result = $this->handler_for( 'login', $this->login_handler )->handle( $params );

		// A legitimate user should not stay throttled after proving who they are.
		if ( $result->is_success() ) {
			$this->rate_limiter->reset( 'login', $this->get_subject( $params ) );
		} elseif ( in_array( $result->get_code(), array( Response_Service::CODE_INVALID_PASSWORD, Response_Service::CODE_INVALID_USER ), true ) ) {
			// Only a refused credential fills the address-wide bucket; a
			// validation error or an intermediate step is not a guess.
			$this->rate_limiter->record_failure( 'login', $this->get_subject( $params ) );
		}

		/**
		 * Filter login response before returning.
		 *
		 * @since 1.0.0
		 *
		 * @param Response        $result  The application outcome.
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$result = $this->do_filter( 'auth/rest/login_response', $result, $params, $request );

		return $this->to_wire( $result );
	}

	/**
	 * Handle register request.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_register( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_params();

		if ( empty( $params ) ) {
			return new WP_Error(
				'empty_request',
				__( 'Request data is required.', 'hubu-panel' ),
				[ 'status' => 400 ]
			);
		}

		$cross_site = $this->cross_site_refusal( $request );
		if ( null !== $cross_site ) {
			return $cross_site;
		}

		$throttle = $this->throttle( 'register', $params );
		if ( null !== $throttle ) {
			return $throttle;
		}

		/**
		 * Filter register request data before processing.
		 *
		 * @since 1.0.0
		 *
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$params = apply_filters( 'hubu_auth_rest_register_params', $params, $request );

		$result = $this->handler_for( 'register', $this->register_handler )->handle( $params );

		/**
		 * Filter register response before returning.
		 *
		 * @since 1.0.0
		 *
		 * @param Response        $result  The application outcome.
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$result = apply_filters( 'hubu_auth_rest_register_response', $result, $params, $request );

		return $this->to_wire( $result );
	}

	/**
	 * Handle forgot password request.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_forgot( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_params();

		if ( empty( $params ) ) {
			return new WP_Error(
				'empty_request',
				__( 'Request data is required.', 'hubu-panel' ),
				[ 'status' => 400 ]
			);
		}

		$cross_site = $this->cross_site_refusal( $request );
		if ( null !== $cross_site ) {
			return $cross_site;
		}

		$throttle = $this->throttle( 'forgot', $params );
		if ( null !== $throttle ) {
			return $throttle;
		}

		/**
		 * Filter forgot password request data before processing.
		 *
		 * @since 1.0.0
		 *
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$params = apply_filters( 'hubu_auth_rest_forgot_params', $params, $request );

		$result = $this->handler_for( 'forgot', $this->reset_handler )->handle( $params );

		/**
		 * Filter forgot password response before returning.
		 *
		 * @since 1.0.0
		 *
		 * @param Response        $result  The application outcome.
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$result = apply_filters( 'hubu_auth_rest_forgot_response', $result, $params, $request );

		return $this->to_wire( $result );
	}

	/**
	 * Handle reset password request.
	 *
	 * @param WP_REST_Request $request REST request object.
	 * @return WP_REST_Response|WP_Error Response object.
	 */
	public function handle_reset( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$params = $request->get_params();

		if ( empty( $params ) ) {
			return new WP_Error(
				'empty_request',
				__( 'Request data is required.', 'hubu-panel' ),
				[ 'status' => 400 ]
			);
		}

		$cross_site = $this->cross_site_refusal( $request );
		if ( null !== $cross_site ) {
			return $cross_site;
		}

		$throttle = $this->throttle( 'reset', $params );
		if ( null !== $throttle ) {
			return $throttle;
		}

		/**
		 * Filter reset password request data before processing.
		 *
		 * @since 1.0.0
		 *
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$params = apply_filters( 'hubu_auth_rest_reset_params', $params, $request );

		$result = $this->handler_for( 'reset', $this->reset_handler )->handle( $params );

		/**
		 * Filter reset password response before returning.
		 *
		 * @since 1.0.0
		 *
		 * @param Response        $result  The application outcome.
		 * @param array           $params  Request parameters.
		 * @param WP_REST_Request $request REST request object.
		 */
		$result = apply_filters( 'hubu_auth_rest_reset_response', $result, $params, $request );

		return $this->to_wire( $result );
	}

	/**
	 * Get login endpoint arguments.
	 *
	 * @return array Endpoint arguments.
	 */
	private function get_login_args(): array {
		return [
			'username' => [
				'required'          => true,
				'type'              => 'string',
				'description'       => __( 'Username or email address.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => static function ( $value ) {
					return is_string( $value ) && '' !== trim( $value ) && strlen( $value ) <= 255;
				},
			],
			'password' => [
				'required'          => true,
				'type'              => 'string',
				'description'       => __( 'User password.', 'hubu-panel' ),
				// Deliberately not sanitized: passwords are compared verbatim.
				'validate_callback' => static function ( $value ) {
					return is_string( $value ) && '' !== $value;
				},
			],
			'remember' => [
				'required'          => false,
				'description'       => __( 'Remember user login.', 'hubu-panel' ),
				'default'           => false,
				/*
				 * NOT `'type' => 'boolean'`, and that was a live 400 on this
				 * route: `rest_invalid_param — remember is not of type
				 * boolean`.
				 *
				 * An HTML checkbox posts its `value` attribute, and this one's
				 * is the string `remember` -- `Auth_Common` builds the field
				 * with `'value' => 'remember'`, and `views/fields/checkbox.php`
				 * reuses that same string as the input's `id` and the label's
				 * `for`, so it is not free to change. WordPress validates a
				 * declared `boolean` with `rest_is_boolean()`, which accepts
				 * only true/false/0/1/'0'/'1'/'true'/'false' -- so the schema
				 * refused the exact string the plugin's own form sends, and
				 * ticking "Remember Me" made every sign-in fail at the ROUTE,
				 * before any handler ran. Free and Pro both, since the form and
				 * the schema are both Free's.
				 *
				 * Sanitized to a real bool here instead, with the same
				 * `! empty()` semantics `Login_Request` has always applied to
				 * the raw value, so nothing downstream sees a string.
				 */
				'sanitize_callback' => static function ( $value ) {
					if ( is_string( $value ) ) {
						// `rest_sanitize_boolean` handles 'false' and '0'.
						return rest_sanitize_boolean( $value );
					}

					return ! empty( $value );
				},
				'validate_callback' => static function ( $value ) {
					return is_scalar( $value ) || null === $value;
				},
			],
		];
	}

	/**
	 * Get register endpoint arguments.
	 *
	 * @return array Endpoint arguments.
	 */
	private function get_register_args(): array {
		return [
			'user_login' => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'Username.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_user',
			],
			'user_email' => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'Email address.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_email',
			],
			'user_pass'  => [
				'required'    => false,
				'type'        => 'string',
				'description' => __( 'User password.', 'hubu-panel' ),
			],
			'first_name' => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'First name.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_text_field',
			],
			'last_name'  => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'Last name.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_text_field',
			],
		];
	}

	/**
	 * Get forgot password endpoint arguments.
	 *
	 * @return array Endpoint arguments.
	 */
	private function get_forgot_args(): array {
		return [
			'username' => [
				'required'          => true,
				'type'              => 'string',
				'description'       => __( 'Username or email address.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_text_field',
			],
		];
	}

	/**
	 * Get reset password endpoint arguments.
	 *
	 * Every key is optional because one route serves two steps: asking for a
	 * reset (`username`) and setting the new password (`token`, `user`,
	 * `password`, `confirm_password`). `Reset_Request` decides which step a
	 * request is and what it lacks.
	 *
	 * @return array Endpoint arguments.
	 */
	private function get_reset_args(): array {
		$text = static function ( $value ) {
			return is_string( $value ) && strlen( $value ) <= 255;
		};

		// Deliberately not sanitized: passwords are compared verbatim.
		$password = static function ( $value ) {
			return is_string( $value ) && strlen( $value ) <= 4096;
		};

		return [
			'username'         => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'Username or email address.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => $text,
			],
			'token'            => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'Password reset key.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => $text,
			],
			'user'             => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'Username for password reset.', 'hubu-panel' ),
				'sanitize_callback' => 'sanitize_text_field',
				'validate_callback' => $text,
			],
			'password'         => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'New password.', 'hubu-panel' ),
				'validate_callback' => $password,
			],
			'confirm_password' => [
				'required'          => false,
				'type'              => 'string',
				'description'       => __( 'Confirm new password.', 'hubu-panel' ),
				'validate_callback' => $password,
			],
		];
	}
}

<?php

/**
 * The Authentication Module - Refactored Architecture.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication;

use Hubu\Authentication\Admin\User_Profile_Fields;
use Hubu\Authentication\Admin\User_Verification_Admin;
use Hubu\Authentication\Application\Account_Status_Gate;
use Hubu\Authentication\Application\Validation_Service;
use Hubu\Authentication\Application\Response_Service;
use Hubu\Authentication\Application\Login_Handler;
use Hubu\Authentication\Application\Method_Selector;
use Hubu\Authentication\Application\Password_Verifier;
use Hubu\Authentication\Application\Rate_Limiter;
use Hubu\Authentication\Application\Register_Handler;
use Hubu\Authentication\Application\Reset_Handler;
use Hubu\Authentication\Application\User_Lookup_Service;
use Hubu\Authentication\Auth_Form;
use Hubu\Authentication\Domain\Session_Issuer_Interface;
use Hubu\Authentication\Domain\User_Repository_Interface;
use Hubu\Authentication\Frontend\Auth_Page_Guard;
use Hubu\Authentication\Frontend\Signed_In_Redirect;
use Hubu\Authentication\Infrastructure\Wp_Session_Issuer;
use Hubu\Core\Container;
use Hubu\Core\User_Cache;
use Hubu\Authentication\Infrastructure\User_Repository;
use Hubu\Authentication\Rest\Auth_Rest_Controller;
use Hubu\Notification\Domain\Value_Objects\Template_Definition;
use Hubu\Notification\Domain\Value_Objects\Template_Variable;
use Hubu\Notification\Infrastructure\Template_Registry;
use Hubu\Traits\Hooker;
use Hubu\Helper;
use Hubu\Helpers\Phone_Config;

defined( 'ABSPATH' ) || exit;

/**
 * Authentication Module - Main orchestrator class.
 *
 * This class follows the Single Responsibility Principle by acting as a coordinator
 * for the authentication module, delegating specific tasks to specialized services.
 */
class Authentication {

	use Hooker;

	/**
	 * The module's object graph.
	 *
	 * R3.11a: a module that instantiates more than three collaborators wires
	 * them through the container. Five hand-held properties became one, and
	 * the edge stopped being handed objects it then discarded -- see N-17 in
	 * `Auth_Rest_Controller::__construct()`.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * Template routing. Not a collaborator of the auth graph: it is created on
	 * a WordPress hook, long after the graph is wired.
	 *
	 * @var Template
	 */
	private Template $template;

	/**
	 * Module configuration.
	 */
	private string $directory;
	private string $uri;
	private string $id;

	/**
	 * The Constructor - Initialize services and setup module.
	 */
	public function __construct() {
		$this->directory = __DIR__;
		$this->uri       = untrailingslashit( plugin_dir_url( __FILE__ ) );
		$this->id        = 'authentication';

		$this->config(
			[
				'id'        => 'authentication',
				'directory' => $this->directory,
				'uri'       => $this->uri,
			]
		);

		// The pre-Phase-4 class names keep resolving for one minor version.
		// Registered first, so a third-party listener on `auth/module_loaded`
		// that names an old class still works.
		Compat\Deprecated_Classes::register();

		$this->initialize_services();
		$this->setup_hooks();
		$this->initialize_components();

		/**
		 * Fires after authentication module is fully loaded.
		 *
		 * @since 1.0.0
		 */
		$this->do_action( 'auth/module_loaded' );
	}

	/**
	 * Initialize all required services using dependency injection.
	 */
	private function initialize_services(): void {
		$this->container = new Container();

		// Application services. Stateless apart from `User_Lookup_Service`'s
		// cache, which is exactly why there must be one of it.
		$this->container->set( Validation_Service::class, static fn (): Validation_Service => new Validation_Service() );
		$this->container->set( Response_Service::class, static fn (): Response_Service => new Response_Service() );
		$this->container->set( User_Lookup_Service::class, static fn (): User_Lookup_Service => new User_Lookup_Service() );
		$this->container->set( Rate_Limiter::class, static fn (): Rate_Limiter => new Rate_Limiter() );
		$this->container->set( Auth_Form::class, static fn (): Auth_Form => new Auth_Form() );

		// Infrastructure, behind its Domain contracts. Bound by CONTRACT, not
		// by class, so a test or a later tier can substitute an
		// implementation without touching a single handler (R3.10).
		$this->container->set( User_Repository_Interface::class, static fn (): User_Repository_Interface => new User_Repository() );
		$this->container->set( Session_Issuer_Interface::class, static fn (): Session_Issuer_Interface => new Wp_Session_Issuer() );

		/*
		 * Credential verifiers, and the registry that holds them.
		 *
		 * Free contributes exactly one: a password. It is seeded through the
		 * container rather than through the `hubu/auth/credential_verifiers`
		 * filter so the graph does not depend on hook ordering -- the filter
		 * stays the seam for everyone else, Pro included, and runs on top of
		 * this. Registering our own method by filtering our own filter would
		 * make the composition root's contents depend on when it was called.
		 */
		$this->container->set(
			Password_Verifier::class,
			static fn ( Container $c ): Password_Verifier => new Password_Verifier(
				$c->get( User_Lookup_Service::class )
			)
		);

		$this->container->set(
			Method_Selector::class,
			static fn ( Container $c ): Method_Selector => new Method_Selector(
				array( $c->get( Password_Verifier::class ) )
			)
		);

		// Handlers.
		$this->container->set(
			Login_Handler::class,
			static fn ( Container $c ): Login_Handler => new Login_Handler(
				$c->get( Response_Service::class ),
				$c->get( User_Lookup_Service::class ),
				$c->get( User_Repository_Interface::class ),
				$c->get( Validation_Service::class ),
				$c->get( Method_Selector::class ),
				$c->get( Session_Issuer_Interface::class )
			)
		);

		$this->container->set(
			Register_Handler::class,
			static fn ( Container $c ): Register_Handler => new Register_Handler(
				$c->get( Response_Service::class ),
				$c->get( User_Lookup_Service::class ),
				$c->get( User_Repository_Interface::class ),
				$c->get( Validation_Service::class ),
				$c->get( Auth_Form::class ),
				$c->get( Session_Issuer_Interface::class )
			)
		);

		$this->container->set(
			Reset_Handler::class,
			static fn ( Container $c ): Reset_Handler => new Reset_Handler(
				$c->get( Response_Service::class ),
				$c->get( User_Lookup_Service::class ),
				$c->get( User_Repository_Interface::class ),
				$c->get( Validation_Service::class )
			)
		);

		// The wp-admin user screens. Shares the ONE validator rather than
		// building a second one, which is the point of ADR-0004 decision 8:
		// an admin edit that disagreed with the front end about what a valid
		// phone number is would be the `up_phone`/`hubu_phone` divergence
		// again, this time with an admin screen behind it.
		$this->container->set(
			User_Profile_Fields::class,
			static fn ( Container $c ): User_Profile_Fields => new User_Profile_Fields(
				$c->get( Validation_Service::class )
			)
		);

		// Verification badges and controls beside it, over the kernel's one
		// verification service rather than a module-local copy: Pro's codes
		// write through that same instance.
		$this->container->set(
			User_Verification_Admin::class,
			static fn (): User_Verification_Admin => new User_Verification_Admin( hubu()->identity_verification )
		);

		// The auth page's front-end edge. Takes the login handler because
		// "where does a signed-in visitor go" must be the answer a completed
		// sign-in gives, not a second opinion.
		$this->container->set(
			Signed_In_Redirect::class,
			static fn ( Container $c ): Signed_In_Redirect => new Signed_In_Redirect(
				$c->get( Login_Handler::class )
			)
		);

		// The edge.
		$this->container->set(
			Auth_Rest_Controller::class,
			static fn ( Container $c ): Auth_Rest_Controller => new Auth_Rest_Controller(
				$c->get( Login_Handler::class ),
				$c->get( Register_Handler::class ),
				$c->get( Reset_Handler::class ),
				$c->get( Response_Service::class ),
				$c->get( Rate_Limiter::class )
			)
		);
	}

	/**
	 * The module's container.
	 *
	 * Published so Pro can resolve Free's collaborators rather than building a
	 * parallel set of them.
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Setup WordPress hooks and actions.
	 */
	private function setup_hooks(): void {
		$this->action( 'rest_api_init', 'init_rest_api' );
		$this->action( 'hubu/auth/user_register', 'handle_user_registration' );

		// Declare the auth page as a hubu endpoint-base page so WooCommerce does not
		// 404 endpoint slugs that collide with its account endpoints (see the
		// WooCommerce module's allow_endpoints_on_hubu_pages()).
		$this->filter( 'hubu/is_endpoint_base_page', 'mark_endpoint_base_page' );

		// Guests turned away anywhere in Hubu sign in on this module's page.
		// Real tag: hubu/auth/sign_in_page_url — Hooker::filter() does not prefix.
		$this->filter( 'hubu/auth/sign_in_page_url', 'sign_in_page_url' );

		// This module's notification templates. Real tag:
		// hubu/notification/templates — Hooker::filter() does not prefix.
		// The notification module collects this filter lazily (on first read,
		// not at boot), so nothing here runs during module construction.
		$this->filter( 'hubu/notification/templates', 'declare_notification_templates' );

		// Which of this module's settings are texts, per language or shared
		// (multilingual layer, hubu/i18n/settings). Read lazily.
		Auth_Translatables::register();

		// Decide, once and before the upgrade routine moves `hubu_version`
		// forward on `admin_init`, whether this site predates the FA-06
		// registration rule (Registration_Default).
		Registration_Default::resolve();

		// The account status applies at wp-login.php, XML-RPC and
		// application passwords too, not only at Hubu's own sign-in (FA-02).
		( new Account_Status_Gate() )->register();

		// The account cache forgets an account whenever WordPress changes it,
		// not only when Hubu does (FA-08).
		User_Cache::listen();

		if ( ! is_admin() ) {
			add_action( 'parse_query', [ $this, 'maybe_enqueue_frontend_assets' ] );

			// Frame, cache and referrer headers for the auth page, and the
			// reset key kept out of its address (FA-07, FA-09).
			( new Auth_Page_Guard() )->register();
		}
	}

	/**
	 * Flag the current request as being on the authentication endpoint-base page.
	 *
	 * @param bool $is_base Current value from prior contributors.
	 * @return bool
	 */
	public function mark_endpoint_base_page( $is_base ) {
		return $is_base || Auth_Common::is_auth_page();
	}

	/**
	 * Offer the auth page as the place guests sign in.
	 *
	 * Left alone when no auth page is configured, so the guest still reaches
	 * a working form — WordPress's own.
	 *
	 * @param mixed $url The sign-in page so far.
	 * @return mixed
	 */
	public function sign_in_page_url( $url ) {
		$auth_url = Auth_Common::get_auth_url();

		return '' === $auth_url ? $url : $auth_url;
	}

	/**
	 * Declare this module's notification templates.
	 *
	 * The password-reset email body used to be a literal string read from
	 * `general.email_reset_pass_content` and passed to the builder's
	 * `content()`. It is now a registered template, which makes it editable
	 * from the notification settings panel alongside every other template and
	 * lets the renderer enforce its declared variables.
	 *
	 * Placeholder syntax changed with it: the renderer expands `{{link}}`,
	 * not the legacy single-brace `{link}`, so a legacy customised BODY is
	 * deliberately not carried over — it would render its placeholder
	 * literally. The legacy SUBJECT has no placeholders, so it is carried
	 * over as this template's default subject and a site that customised it
	 * keeps exactly the subject line it had, until an admin saves the new
	 * template-subject field, which then takes precedence.
	 *
	 * @param array $templates Definitions contributed so far.
	 * @return array
	 */
	public function declare_notification_templates( $templates ): array {
		$templates = is_array( $templates ) ? $templates : [];

		$templates[] = Template_Definition::create(
			'auth_password_reset_email',
			'email',
			esc_html__( 'Password Reset Email', 'hubu-panel' ),
			'auth',
			// The email view turns {{link}} into a button with a copy-paste
			// fallback under it (Email_Channel::email_components()), so the
			// default body no longer prints the raw URL. An admin may still
			// place {{link}} in the body; it then simply appears there too.
			__( 'We received a request to reset the password for your account. Use the button below to choose a new password.', 'hubu-panel' ),
			[
				Template_Variable::required( 'link', esc_html__( 'Reset link', 'hubu-panel' ), Template_Variable::KIND_URL ),
				Template_Variable::optional( 'subject', esc_html__( 'Subject line', 'hubu-panel' ) ),
			],
			(string) Helper::get_settings( 'general.email_reset_pass_title', __( 'Password Reset', 'hubu-panel' ) ),
			Template_Definition::FORMAT_HTML,
			[
				'email'                               => [
					'action_url'   => 'link',
					'action_label' => __( 'Reset password', 'hubu-panel' ),
					'note'         => __( 'If you did not ask to reset your password, you can ignore this email. Your password will not change.', 'hubu-panel' ),
				],
				// The pre-1.0.4 default, which the settings screen saved
				// verbatim on most sites (see Template_Registry::body()).
				Template_Registry::META_LEGACY_BODIES => [
					'Click the link to reset your password: {{link}}',
					// phpcs:ignore WordPress.WP.I18n.MissingTranslatorsComment -- {{link}} is a template placeholder, not a printf one.
					__( 'Click the link to reset your password: {{link}}', 'hubu-panel' ),
				],
			]
		);

		return $templates;
	}

	/**
	 * Initialize module components based on context.
	 */
	private function initialize_components(): void {
		$this->template = new Template();

		if ( is_admin() ) {
			new Auth_Form();
			new Admin();
			new Page();

			// Resolved rather than constructed: it needs the module's one
			// validator, and `new User_Profile_Fields( new Validation_Service() )`
			// here would give the admin screens their own copy of the rules a
			// site may have filtered.
			$this->container->get( User_Profile_Fields::class );
			$this->container->get( User_Verification_Admin::class );
		} else {
			$this->action( 'template_redirect', 'redirect_signed_in_visitor' );
		}
	}

	/**
	 * Send a signed-in visitor of the auth page on to their destination.
	 *
	 * Resolved here, on the hook, rather than at boot: the guard pulls in the
	 * login handler's whole graph, which every other page view never needs.
	 *
	 * @return void
	 */
	public function redirect_signed_in_visitor(): void {
		$this->container->get( Signed_In_Redirect::class )->maybe_redirect();
	}
	/**
	 * Maybe enqueue frontend assets on authentication pages.
	 */
	public function maybe_enqueue_frontend_assets(): void {
		if ( Auth_Common::is_auth_page() ) {
			$this->action( 'wp_enqueue_scripts', 'enqueue_frontend_assets' );
		}
	}

	/**
	 * Get validation service instance.
	 *
	 * @return Validation_Service
	 */
	public function get_validation_service(): Validation_Service {
		return $this->container->get( Validation_Service::class );
	}

	/**
	 * Get response service instance.
	 *
	 * @return Response_Service
	 */
	public function get_response_service(): Response_Service {
		return $this->container->get( Response_Service::class );
	}

	/**
	 * Get user lookup service instance.
	 *
	 * @return User_Lookup_Service
	 */
	public function get_user_lookup_service(): User_Lookup_Service {
		return $this->container->get( User_Lookup_Service::class );
	}

	/**
	 * Get user repository instance.
	 *
	 * Widened to the CONTRACT rather than the class: the container binds
	 * `User_Repository_Interface`, and a caller that insisted on the concrete
	 * type would defeat the substitution the binding exists for.
	 *
	 * @return User_Repository_Interface
	 */
	public function get_user_repository(): User_Repository_Interface {
		return $this->container->get( User_Repository_Interface::class );
	}
	/**
	 * Enqueue frontend assets for authentication pages.
	 *
	 * Optimized asset loading with conditional enqueueing based on page context.
	 */
	public function enqueue_frontend_assets(): void {
		wp_enqueue_style( 'hubu-iconify-icons' );
		wp_enqueue_style( 'hubu-node-waves' );
		wp_enqueue_style( 'hubu-pickr-themes' );
		wp_enqueue_style( 'hubu-core' );
		wp_enqueue_style( 'hubu-demo' );
		wp_enqueue_style( 'hubu-perfect-scrollbar' );
		wp_enqueue_style( 'hubu-toastr' );
		wp_enqueue_style( 'hubu-page-auth' );
		wp_enqueue_style( 'hubu-intl-tel-input' );

		wp_enqueue_script( 'hubu-helpers' );
		wp_enqueue_script( 'hubu-template-customizer' );
		wp_enqueue_script( 'hubu-config' );
		wp_enqueue_script( 'hubu-popper' );
		wp_enqueue_script( 'hubu-bootstrap' );
		wp_enqueue_script( 'hubu-node-waves' );
		wp_enqueue_script( 'hubu-autocomplete' );
		wp_enqueue_script( 'hubu-pickr' );
		wp_enqueue_script( 'hubu-perfect-scrollbar' );
		wp_enqueue_script( 'hubu-hammer' );
		wp_enqueue_script( 'hubu-menu' );
		wp_enqueue_script( 'hubu-main' );

		wp_enqueue_script( 'hubu-block-ui' );
		wp_enqueue_script( 'hubu-toastr' );
		wp_enqueue_script( 'hubu-intl-tel-input' );

		wp_enqueue_script( 'hubu-hubu' );
		Phone_Config::localize( 'hubu-hubu', Phone_Config::CONTEXT_AUTH );
		wp_enqueue_script( 'hubu-auth', $this->uri . '/assets/js/auth.js', [ 'jquery', 'lodash', 'wp-i18n' ], hubu()->version, true );
		\Hubu\Core\Script_Translations::attach( 'hubu-auth', __DIR__ . '/assets/js/auth.i18n.php' );
		wp_enqueue_script( 'hubu-auth-two-steps' );
	}

	/**
	 * Initialize REST API endpoints using the new Auth_Rest_Controller.
	 */
	public function init_rest_api(): void {
		$this->container->get( Auth_Rest_Controller::class )->register_routes();

		/**
		 * Fires after REST API routes are registered.
		 *
		 * @since 1.0.0
		 * @param Auth_Rest_Controller $rest_controller The REST controller instance.
		 */
		do_action( 'hubu_auth_rest_api_init', $this->container->get( Auth_Rest_Controller::class ) );
	}

	/**
	 * Handle user registration notifications.
	 *
	 * @param int $user_id The registered user ID.
	 */
	public function handle_user_registration( int $user_id ): void {
		$notification_enabled = Helper::get_settings( 'general.auth_registration_admin_notice_enabled', true );

		if ( $notification_enabled ) {
			wp_new_user_notification( $user_id );
		}

		/**
		 * Fires after user registration is processed.
		 *
		 * @since 1.0.0
		 * @param int $user_id The registered user ID.
		 * @param bool $notification_enabled Whether notification was sent.
		 */
		do_action( 'hubu_auth_after_user_registration', $user_id, $notification_enabled );
	}
}

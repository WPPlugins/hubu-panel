<?php
/**
 * The Panel module — composition root.
 *
 * Wires the module's collaborators into a container and registers its hooks.
 * It holds no business rules of its own: every question is answered by an
 * Application service, every screen by an Admin class, and every wire format by
 * the Rest edge.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

use Hubu\Core\Container;
use Hubu\Helpers\Phone_Config;
use Hubu\Panel\Admin\Account_Form_Page;
use Hubu\Panel\Admin\Admin;
use Hubu\Panel\Admin\Endpoints_Page;
use Hubu\Panel\Admin\Panel_Page_Installer;
use Hubu\Panel\Application\Account_Form_Service;
use Hubu\Panel\Application\Endpoint_Lifecycle;
use Hubu\Panel\Application\Endpoint_Service;
use Hubu\Panel\Application\Frontend;
use Hubu\Panel\Application\Panel_Helper;
use Hubu\Panel\Application\Password_Service;
use Hubu\Panel\Application\Profile_Service;
use Hubu\Panel\Application\Query;
use Hubu\Panel\Application\Template_Router;
use Hubu\Panel\Infrastructure\Endpoint_Repository;
use Hubu\Panel\Rest\Panel_Rest_Controller;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Panel class.
 */
class Panel {

	use Hooker;

	/**
	 * Module id.
	 *
	 * @var string
	 */
	public $id = 'panel';

	/**
	 * Module directory path.
	 *
	 * @var string
	 */
	public $directory;

	/**
	 * Module base URI.
	 *
	 * @var string
	 */
	public $uri;

	/**
	 * The panel template router.
	 *
	 * Public because `Helper::get_module( 'panel' )->template` is published API
	 * that Hubu Pro reads.
	 *
	 * @var Template_Router
	 */
	public $template;

	/**
	 * Composition container.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$this->directory = __DIR__;
		$this->uri       = untrailingslashit( plugin_dir_url( __FILE__ ) );

		$this->container = new Container();
		$this->register_services();
		$this->register_hooks();

		$this->do_action( 'panel/loaded', $this );
	}

	/**
	 * The module container, so extensions can resolve a collaborator instead of
	 * rebuilding one.
	 *
	 * @since 1.0.0
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * The panel template router.
	 *
	 * Kept as a read accessor because `Helper::get_module( 'panel' )->template`
	 * is how the rest of the codebase reaches the router.
	 *
	 * @return Template_Router
	 */
	public function template(): Template_Router {
		return $this->container->get( Template_Router::class );
	}

	/**
	 * Wire the object graph.
	 *
	 * Everything is registered as a factory closure, so nothing is constructed
	 * until something actually asks for it — an admin request never builds the
	 * frontend renderer, and a frontend request never builds the settings pages.
	 *
	 * @return void
	 */
	private function register_services(): void {
		$this->container->set(
			Endpoint_Repository::class,
			static fn(): Endpoint_Repository => new Endpoint_Repository()
		);

		$this->container->set(
			Endpoint_Service::class,
			static fn( Container $c ): Endpoint_Service => new Endpoint_Service( $c->get( Endpoint_Repository::class ) )
		);

		$this->container->set(
			Endpoint_Lifecycle::class,
			static fn( Container $c ): Endpoint_Lifecycle => new Endpoint_Lifecycle(
				null,
				$c->get( Endpoint_Repository::class ),
				null,
				static function ( callable $build ) {
					$i18n = function_exists( 'hubu' ) ? hubu()->i18n : null;

					// Provider mode only: dark and native sites keep today's path (D9).
					return $i18n instanceof \Hubu\Core\I18n\Language_Context && $i18n->is_active()
						? $i18n->with_default( $build )
						: $build();
				}
			)
		);

		$this->container->set( Query::class, static fn(): Query => new Query() );

		$this->container->set(
			Account_Form_Service::class,
			static fn(): Account_Form_Service => new Account_Form_Service()
		);

		$this->container->set(
			Frontend::class,
			static fn( Container $c ): Frontend => new Frontend(
				$c->get( Endpoint_Service::class ),
				$c->get( Account_Form_Service::class )
			)
		);

		$this->container->set(
			Template_Router::class,
			// Deliberately the deprecated `Hubu\Panel\Template` subclass: Hubu Pro
			// type-checks `$panel->template` against that name and ships on its own
			// release cadence, so the binding has to satisfy `instanceof` there.
			static fn( Container $c ): Template_Router => new Template(
				$c->get( Endpoint_Service::class ),
				$c->get( Query::class ),
				$c->get( Frontend::class )
			)
		);

		$this->container->set( Profile_Service::class, static fn(): Profile_Service => new Profile_Service() );
		$this->container->set( Password_Service::class, static fn(): Password_Service => new Password_Service() );

		$this->container->set(
			Panel_Rest_Controller::class,
			static fn( Container $c ): Panel_Rest_Controller => new Panel_Rest_Controller(
				$c->get( Profile_Service::class ),
				$c->get( Password_Service::class ),
				Avatar::get()
			)
		);

		/**
		 * Fires once the panel container is wired, before any hook is registered.
		 *
		 * The place to override a panel collaborator: re-`set()` a binding here
		 * and every consumer resolves the replacement.
		 *
		 * @since 1.0.0
		 *
		 * @param Container $container The panel container.
		 * @param Panel     $panel     The module.
		 */
		$this->do_action( 'panel/container', $this->container, $this );
	}

	/**
	 * Register the module's WordPress hooks.
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		// Endpoint query vars and rewrite endpoints, in both contexts: the
		// admin needs the var map to build endpoint URLs.
		$this->container->get( Query::class )->hooks();

		// Endpoint slugs feed the query-var map. This filter is the single
		// source of truth for endpoint-based query vars.
		add_filter(
			'hubu/panel/get_query_vars',
			fn( array $vars ): array => $this->container->get( Endpoint_Service::class )->add_query_vars( $vars )
		);

		// Own the endpoint register/deregister/reconcile lifecycle. Wired here
		// (not gated on admin) so module toggles, the reconcile sweep and override
		// capture all run wherever the panel module is loaded.
		$this->container->get( Endpoint_Lifecycle::class )->hooks();

		// Endpoint labels, content and menu visibility per language
		// (multilingual layer; inert without it).
		( new \Hubu\Panel\Infrastructure\Endpoint_Translations() )->register();

		// Declare the panel page as a hubu endpoint-base page so WooCommerce (and
		// any other consumer) knows our endpoint slugs are legitimate here.
		$this->filter( 'hubu/is_endpoint_base_page', 'mark_endpoint_base_page' );

		// Avatars hook into WordPress's own pipeline, so they register on init
		// rather than only on panel pages: comments, the admin user list and
		// themes all resolve avatars outside the panel. Priority 8 leaves room
		// for Pro to attach its policy filter first.
		$this->action( 'init', 'init_avatar', 8 );

		$this->action( 'rest_api_init', 'register_rest_routes' );

		// Registered in both contexts on purpose: the router owns the frontend
		// `template_include` *and* the `theme_page_templates` filter that offers
		// "UP Panel page" in the page editor.
		$this->template = $this->container->get( Template_Router::class );
		$this->template->hooks();

		// Tools ▸ Export / Erase Personal Data (security audit FP-11).
		( new \Hubu\Panel\Application\Personal_Data() )->register();

		// A password set from Hubu's reset form is one the member chose, so
		// a change of email or phone asks for it from then on (FP-02).
		add_action( 'hubu_auth_user_password_set', [ \Hubu\Panel\Application\Password_Service::class, 'chose_password' ] );

		if ( is_admin() ) {
			$this->action( 'init', 'init_admin', 7 );
			return;
		}

		$this->action( 'parse_query', 'maybe_enqueue_on_panel_page' );
	}

	/**
	 * Flag the current request as being on the panel endpoint-base page.
	 *
	 * @param bool $is_base Current value from prior contributors.
	 *
	 * @return bool
	 */
	public function mark_endpoint_base_page( $is_base ) {
		return $is_base || Panel_Helper::is_panel_page();
	}

	/**
	 * Register the avatar feature.
	 *
	 * Deferred to init so the policy filter is built after Pro has had a chance
	 * to attach, and after translations are available.
	 *
	 * @return void
	 */
	public function init_avatar(): void {
		Avatar::get()->register();
	}

	/**
	 * Build the admin screens.
	 *
	 * Deferred to init so no translation is requested before the text domain is
	 * loaded, and so UPF option pages are declared where UPF expects them.
	 *
	 * @return void
	 */
	public function init_admin(): void {
		new Admin();
		new Endpoints_Page();
		new Account_Form_Page();
		new Panel_Page_Installer();

		/**
		 * Fires after the panel's admin screens are registered.
		 *
		 * @since 1.0.0
		 *
		 * @param Panel $panel The module.
		 */
		$this->do_action( 'panel/admin/loaded', $this );
	}

	/**
	 * Register the panel REST routes.
	 *
	 * @return void
	 */
	public function register_rest_routes(): void {
		$this->container->get( Panel_Rest_Controller::class )->register_routes();

		/**
		 * Fires after the panel's own REST routes are registered.
		 *
		 * Extensions add routes under `hubu/v1/panel` here.
		 *
		 * @since 1.0.0
		 *
		 * @param Container $container The panel container.
		 */
		$this->do_action( 'panel/rest/routes_registered', $this->container );
	}

	/**
	 * Enqueue the panel assets, but only on the panel page.
	 *
	 * @return void
	 */
	public function maybe_enqueue_on_panel_page(): void {
		// Any translation of the panel page counts (W-01). Before this, a
		// translated panel loaded no CSS or JS at all (Phase 0, F1).
		$page_id = (int) get_option( Admin::PAGE_OPTION );
		if ( ! $page_id || ! \Hubu\Core\I18n\Pages::is_current( $page_id ) ) {
			return;
		}

		$this->action( 'wp_enqueue_scripts', 'enqueue' );
	}

	/**
	 * Enqueue Styles and Scripts.
	 *
	 * @return void
	 */
	public function enqueue(): void {
		$styles = [
			'hubu-iconify-icons',
			'hubu-node-waves',
			'hubu-pickr-themes',
			'hubu-core',
			'hubu-demo',
			'hubu-perfect-scrollbar',
			'hubu-toastr',
			'hubu-intl-tel-input',
		];

		$scripts = [
			'hubu-helpers',
			'hubu-template-customizer',
			'hubu-config',
			'hubu-popper',
			'hubu-bootstrap',
			'hubu-node-waves',
			'hubu-autocomplete',
			'hubu-pickr',
			'hubu-perfect-scrollbar',
			'hubu-hammer',
			'hubu-menu',
			'hubu-main',
			'hubu-block-ui',
			'hubu-toastr',
			'hubu-intl-tel-input',
			'hubu-hubu',
		];

		/**
		 * Filter the registered style handles the panel page enqueues.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $styles Style handles.
		 */
		foreach ( (array) $this->do_filter( 'panel/enqueue/styles', $styles ) as $handle ) {
			wp_enqueue_style( $handle );
		}

		/**
		 * Filter the registered script handles the panel page enqueues.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $scripts Script handles.
		 */
		foreach ( (array) $this->do_filter( 'panel/enqueue/scripts', $scripts ) as $handle ) {
			wp_enqueue_script( $handle );
		}

		Phone_Config::localize( 'hubu-hubu', Phone_Config::CONTEXT_ACCOUNT );

		wp_enqueue_script(
			'hubu-panel-main',
			$this->uri . '/assets/js/panel.js',
			[
				'jquery',
				'hubu-hubu',
				'hubu-block-ui',
				'hubu-toastr',
				'wp-i18n',
			],
			hubu()->version,
			true
		);
		\Hubu\Core\Script_Translations::attach( 'hubu-panel-main', __DIR__ . '/assets/js/panel.i18n.php' );

		/**
		 * Fires after the panel's frontend assets are enqueued.
		 *
		 * @since 1.0.0
		 */
		$this->do_action( 'panel/enqueue/after' );
	}
}

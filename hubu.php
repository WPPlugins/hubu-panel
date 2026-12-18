<?php // @codingStandardsIgnoreLine
/**
 * Hubu Plugin.
 *
 * @package      HUBU
 * @copyright    Copyright (C) 2021-2022, Hubu - support@hubu.pro
 * @link         https://hubu.pro
 * @since        1.0.0
 *
 * @wordpress-plugin
 * Plugin Name:       Hubu Panel
 * Version:           1.3.1
 * Description:       Hubu is a special product that creates a beautiful user dashboard for your WordPress site.
 * Author:            HUBU Team
 * Author URI:        https://hubu.pro
 * Requires at least: 6.5
 * Requires PHP:      8.0
 * License:           GPLv3 or later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       hubu-panel
 * Domain Path:       /languages
 */
defined( 'ABSPATH' ) || exit;

/**
 * Hubu class.
 *
 * @class Main class of the plugin.
 */
final class Hubu {


	/**
	 * Plugin version.
	 *
	 * @var string
	 */
	public $version = '1.3.1';

	/**
	 * Hubu database version.
	 *
	 * @var string
	 */
	public $db_version = '1';

	/**
	 * Minimum version of WordPress required to run Hubu.
	 *
	 * @var string
	 */
	private $wordpress_version = '6.5';

	/**
	 * Minimum version of PHP required to run Hubu.
	 *
	 * @var string
	 */
	private $php_version = '8.0';

	/**
	 * Holds various class instances.
	 *
	 * @var array
	 */
	private $container = [];

	/**
	 * Hold install error messages.
	 *
	 * @var bool
	 */
	private $messages = [];

	/**
	 * The single instance of the class.
	 *
	 * @var Hubu
	 */
	protected static $instance = null;

	/**
	 * Magic isset to bypass referencing plugin.
	 *
	 * @param  string $prop Property to check.
	 * @return bool
	 */
	public function __isset( $prop ) {
		return isset( $this->{$prop} ) || isset( $this->container[ $prop ] );
	}

	/**
	 * Magic getter method.
	 *
	 * @param  string $prop Property to get.
	 * @return mixed Property value or NULL if it does not exists.
	 */
	public function __get( $prop ) {
		if ( array_key_exists( $prop, $this->container ) ) {
			return $this->container[ $prop ];
		}

		if ( isset( $this->{$prop} ) ) {
			return $this->{$prop};
		}

		return null;
	}

	/**
	 * Magic setter method.
	 *
	 * @param mixed $prop  Property to set.
	 * @param mixed $value Value to set.
	 */
	public function __set( $prop, $value ) {
		if ( property_exists( $this, $prop ) ) {
			$this->$prop = $value;
			return;
		}

		$this->container[ $prop ] = $value;
	}

	/**
	 * Magic call method: the plugin's path and URL accessors.
	 *
	 * Only the names below answer. This used to fall through to
	 * `call_user_func_array( $name, $arguments )`, so `hubu()->anything()`
	 * ran any global PHP function of that name; nothing in either plugin
	 * relies on that, and it is not a door worth leaving open.
	 *
	 * @param  string $name      Method to call.
	 * @param  array  $arguments Arguments to pass when calling (unused).
	 * @return string|null The path or URL, or null for an unknown name.
	 */
	public function __call( $name, $arguments ) {
		$hash = [
			'plugin_dir'   => HUBU_PATH,
			'plugin_url'   => HUBU_URL,
			'includes_dir' => HUBU_PATH . 'includes/',
			'assets'       => HUBU_URL . 'assets/front/',
			'admin_dir'    => HUBU_PATH . 'includes/admin/',
		];

		if ( isset( $hash[ $name ] ) ) {
			return $hash[ $name ];
		}

		_doing_it_wrong( __METHOD__, esc_html( sprintf( 'Hubu::%s() does not exist.', (string) $name ) ), '1.3.1' );

		return null;
	}

	/**
	 * Initialize.
	 */
	public function init() {}

	/**
	 * Retrieve main Hubu instance.
	 *
	 * Ensure only one instance is loaded or can be loaded.
	 *
	 * @see hubu()
	 * @return Hubu
	 */
	public static function get() {
		if ( is_null( self::$instance ) && ! ( self::$instance instanceof Hubu ) ) {
			self::$instance = new Hubu();
			self::$instance->setup();
		}

		return self::$instance;
	}

	/**
	 * Instantiate the plugin.
	 */
	private function setup() {
		// Define plugin constants.
		$this->define_constants();

		if ( ! $this->is_requirements_meet() ) {
			return;
		}

		// Include required files. Bails when the Composer autoloader is
		// missing — instantiate() would fatal on the first class it touches.
		if ( ! $this->includes() ) {
			return;
		}

		// Instantiate classes.
		$this->instantiate();

		// Loaded action.
		do_action( 'hubu/loaded' );
	}

	/**
	 * Check that the WordPress and PHP setup meets the plugin requirements.
	 *
	 * @return bool
	 */
	private function is_requirements_meet() {

		// Check WordPress version.
		if ( version_compare( get_bloginfo( 'version' ), $this->wordpress_version, '<' ) ) {
			/* translators: %s: minimum WordPress version, e.g. "6.5". */
			$this->messages[] = sprintf( __( 'Hubu Panel requires WordPress %s or higher. Please update WordPress to run this plugin.', 'hubu-panel' ), $this->wordpress_version );
		}

		// Check PHP version.
		if ( version_compare( phpversion(), $this->php_version, '<' ) ) {
			/* translators: %s: minimum PHP version, e.g. "8.0". */
			$this->messages[] = sprintf( __( 'Hubu Panel requires PHP %s or higher. Please update PHP to run this plugin.', 'hubu-panel' ), $this->php_version );
		}

		if ( empty( $this->messages ) ) {
			return true;
		}

		// Auto-deactivate plugin.
		add_action( 'admin_init', [ $this, 'auto_deactivate' ] );
		add_action( 'admin_notices', [ $this, 'activation_error' ] );

		return false;
	}

	/**
	 * Auto-deactivate plugin if requirements are not met, and display a notice.
	 */
	public function auto_deactivate() {
		deactivate_plugins( plugin_basename( HUBU_FILE ) );

		// Only hides core's "Plugin activated." message, which would contradict
		// the error below; the value is never read. Core sets it without a nonce.
		unset( $_GET['activate'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Error notice on plugin activation.
	 */
	public function activation_error() {
		?>
		<div class="notice hubu-notice notice-error">
			<?php foreach ( $this->messages as $message ) : ?>
				<p><?php echo esc_html( $message ); ?></p>
			<?php endforeach; ?>
		</div>
		<?php
	}

	/**
	 * Define the plugin constants.
	 */
	private function define_constants() {
		define( 'HUBU_VERSION', $this->version );
		define( 'HUBU_FILE', __FILE__ );
		define( 'HUBU_PATH', dirname( HUBU_FILE ) . '/' );
		define( 'HUBU_URL', plugins_url( '', HUBU_FILE ) . '/' );
	}

	/**
	 * Include the required files.
	 */
	private function includes() {
		/*
		 * Composer's autoloader is not optional — every class in this plugin is
		 * resolved through it. When it is missing, `include` emits two warnings
		 * and then the very next line fatals on a class that cannot be found,
		 * which is a white screen with nothing useful on it.
		 *
		 * vendor/ is not tracked in Git, so it goes missing in ordinary
		 * situations: a fresh clone, a branch switch across the commit that
		 * untracked it, or a `composer install` that failed halfway. Say so
		 * plainly instead.
		 */
		if ( ! is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
			add_action(
				'admin_notices',
				static function () {
					printf(
						'<div class="notice notice-error"><p><strong>%1$s</strong><br>%2$s<br><code>cd %3$s &amp;&amp; composer install</code></p></div>',
						esc_html__( 'Hubu cannot start: its dependencies are not installed.', 'hubu-panel' ),
						esc_html__( 'vendor/autoload.php is missing. It is not tracked in Git, so it has to be installed:', 'hubu-panel' ),
						esc_html( __DIR__ )
					);
				}
			);

			return false;
		}

		// Always include Composer autoload for PSR-4/classmap classes.
		require_once __DIR__ . '/vendor/autoload.php';

		// Load UPF Framework only on admin or REST/admin-ajax requests.
		// Frontend panel pages read saved options directly via get_option().
		if ( $this->should_load_upf() ) {
			require_once __DIR__ . '/vendor/hubu/upf-framework/upf-framework.php';
			require_once __DIR__ . '/vendor/hubu/upf-framework-extended/upf-framework-extended.php';
		}

		return true;
	}

	/**
	 * Determine whether the UPF framework should be loaded.
	 *
	 * UPF is only needed for rendering and saving admin settings pages.
	 * Frontend requests read saved options directly from the database.
	 *
	 * @return bool
	 */
	private function should_load_upf() {
		// Always load on admin screens (including AJAX).
		if ( is_admin() ) {
			return true;
		}

		// Load during REST API requests that may need UPF.
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return true;
		}

		// Load during wp-admin AJAX requests (wp_ajax_* handlers).
		if ( wp_doing_ajax() && is_admin() ) {
			return true;
		}

		// Load on wp-login.php and wp-register.php (authentication forms may use UPF in admin context).
		// $pagenow is set by WordPress before plugins load; no need to parse $_SERVER.
		if ( in_array( $GLOBALS['pagenow'] ?? '', array( 'wp-login.php', 'wp-register.php' ), true ) ) {
			return true;
		}

		// Not needed on regular frontend requests.
		return false;
	}

	/**
	 * Instantiate classes.
	 */
	private function instantiate() {
		new \Hubu\Installer();

		// Bridge the hubu/log action to the Logger (guide §5.3).
		\Hubu\Logger::register();

		// Setting Manager.
		$this->container['settings'] = new \Hubu\Settings();

		// The JavaScript objects Hubu's scripts read (window.hubu).
		$this->container['json'] = new \Hubu\Core\Script_Data( $this->version );

		// Notification Manager. It would print its dismiss script inline on
		// every admin page; assets/admin/js/notices.js does the same job on the
		// screens Hubu's notices appear on (see Helper::NOTICE_SCREEN).
		$this->container['notification'] = new \MyThemeShop\Notification_Center( 'hubu_notifications' );
		remove_action( 'admin_footer', [ $this->container['notification'], 'print_javascript' ] );

		$this->container['notice'] = new \Hubu\Notice();
		// Account connection. License checks live in Hubu Pro, not here.
		$this->container['registration'] = new \Hubu\Admin\Registration();

		// Linking the site to a hubu.pro account. Silent until an administrator connects.
		$this->container['connection'] = new \Hubu\Core\Connection\Connection();

		// Which language the request is in (multilingual layer). Detects its
		// provider lazily, after every plugin has loaded; dark on a site
		// without a multilingual plugin.
		$this->container['i18n'] = new \Hubu\Core\I18n\Language_Context( new \Hubu\Core\I18n\Wp_Locale_Environment() );

		// Hubu's REST and AJAX requests run in the page's language (W-05).
		( new \Hubu\Core\I18n\Request_Language( $this->container['i18n'] ) )->register();

		// A member's own language: written at registration and from the
		// account form, never on login (spec §5.3).
		( new \Hubu\Core\I18n\Member_Language( $this->container['i18n'] ) )->register();

		// The panel and sign-in pages in the member's language, and the
		// pickers members and visitors change it with.
		( new \Hubu\Core\I18n\Language_Switch( $this->container['i18n'] ) )->register();

		// Settings, forms, endpoints and records per language: the store, the
		// read overlay on Settings, the editing-language switcher in the Hubu
		// header and its Overview checks. Inert while Hubu has one language.
		$this->container['i18n_translations'] = new \Hubu\Core\I18n\Translation_Layer( $this->container['i18n'], $this->container['settings'] );
		$this->container['i18n_translations']->register();

		// Whether each account's email and phone were proved. Kernel, not a
		// module: Free's user screens show it and Pro's codes write it, and
		// its cleanup listeners must run whichever modules are switched on.
		// One phone number, one account: the rule every screen asks, and the
		// guard on the phone meta key that no write path can go around.
		$this->container['phone_uniqueness'] = new \Hubu\Core\Identity\Phone_Uniqueness();
		$this->container['phone_uniqueness']->register();

		$this->container['identity_verification'] = new \Hubu\Core\Identity\Identity_Verification( new \Hubu\Core\System_Clock(), $this->container['phone_uniqueness'] );
		$this->container['identity_verification']->register();

		$this->container['manager'] = new \Hubu\Module\Manager();

		// Just init without storing it in the container.
		new \Hubu\Common();

		// Initialize the action and filter hooks.
		$this->init_actions();
	}

	/**
	 * Initialize WordPress action and filter hooks.
	 */
	private function init_actions() {
		add_filter( 'cron_schedules', [ $this, 'cron_schedules' ] );

		// The icon picker offers only icons the panel stylesheet can draw.
		add_filter( 'upf_field_icon_add_icons', [ \Hubu\Core\Icon::class, 'filter_picker' ] );

		// Add plugin action links.
		add_filter( 'plugin_row_meta', [ $this, 'plugin_row_meta' ], 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( HUBU_FILE ), [ $this, 'plugin_action_links' ] );
		add_action( 'after_plugin_row_' . plugin_basename( HUBU_FILE ), [ $this, 'plugin_row_deactivate_notice' ], 10, 2 );

		// Load translations at init (after after_setup_theme) to avoid JIT notice.
		add_action( 'init', [ $this, 'localization_setup' ], 1 );

		// Language_Context asks for a reload when core's switch_to_locale()
		// did nothing because a multilingual plugin already claims the locale.
		add_action( \Hubu\Core\I18n\I18n_Hooks::INTERNAL_RELOAD_TEXTDOMAINS, [ $this, 'localization_setup' ] );

		// A regional locale (es_MX, de_AT, ...) reads its language's bundled file.
		add_filter( 'load_textdomain_mofile', [ $this, 'bundled_mofile' ], 10, 2 );

		// Booting.
		add_action( 'plugins_loaded', [ $this, 'init' ], 14 );
		add_action( 'rest_api_init', [ $this, 'init_rest_api' ] );

		// Load admin-related functionality.
		if ( is_admin() ) {
			add_action( 'plugins_loaded', [ $this, 'init_admin' ], 15 );
		}

		// Frontend-only functionality.
		if ( ! is_admin() || in_array( \MyThemeShop\Helpers\Param::request( 'action' ), [ 'elementor', 'elementor_ajax' ], true ) ) {
			add_action( 'plugins_loaded', [ $this, 'init_frontend' ], 15 );
		}
	}

	/**
	 * Load the REST API endpoints.
	 */
	public function init_rest_api() {
		$controllers = [
			new \Hubu\Rest\Admin(),
		];

		foreach ( $controllers as $controller ) {
			$controller->register_routes();
		}
	}

	/**
	 * Initialize the admin-related functionality.
	 * Runs on 'plugins_loaded'.
	 */
	public function init_admin() {
		new \Hubu\Admin\Admin_Init();
	}

	/**
	 * Initialize the frontend functionality.
	 * Runs on 'plugins_loaded'.
	 */
	public function init_frontend() {
		$this->container['frontend'] = new \Hubu\Frontend\Frontend();
	}

	/**
	 * Show action links on the plugin screen.
	 *
	 * @param  mixed $links Plugin Action links.
	 * @return array
	 */
	public function plugin_action_links( $links ) {
		$plugin_links = [
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( \Hubu\Helper::get_admin_url( 'options' ) ),
				esc_html__( 'Settings', 'hubu-panel' )
			),
			sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( 'https://hubu.pro/pricing/?utm_source=plugin&utm_medium=plugins-list&utm_campaign=hubu-panel' ),
				esc_html__( 'Go Pro', 'hubu-panel' )
			),
		];

		return array_merge( (array) $links, $plugin_links );
	}

	/**
	 * Add a notice when hubu_clear_data_on_uninstall filter is present in the theme.
	 *
	 * @param string $file        Plugin file.
	 * @param array  $plugin_data Plugin info.
	 *
	 * @return void
	 */
	public function plugin_row_deactivate_notice( $file, $plugin_data ) {
		if ( false === apply_filters( 'hubu_clear_data_on_uninstall', false ) ) {
			return;
		}

		if ( is_multisite() && ! is_network_admin() && is_plugin_active_for_network( $file ) ) {
			return;
		}

		$wp_list_table = _get_list_table( 'WP_Plugins_List_Table' );
		echo '<tr class="plugin-update-tr active hubu-deactivate-notice-row" data-slug="" data-plugin="' . esc_attr( $file ) . '" style="position: relative; top: -1px;"><td colspan="' . esc_attr( $wp_list_table->get_column_count() ) . '" class="plugin-update colspanchange"><div class="notice inline notice-error notice-alt"><p>';
		printf(
			/* translators: 1. Bold text 2. Bold text */
			esc_html__( '%1$s A filter to remove the Hubu data from the database is present. Deactivating & Deleting this plugin will remove everything related to the Hubu plugin. %2$s', 'hubu-panel' ),
			'<strong>' . esc_html__( 'CAUTION:', 'hubu-panel' ) . '</strong>',
			'<br /><strong>' . esc_html__( 'This action is IRREVERSIBLE.', 'hubu-panel' ) . '</strong>'
		);
		echo '</p></div></td></tr>';
	}

	/**
	 * Add extra links as row meta on the plugin screen.
	 *
	 * @param  mixed $links Plugin Row Meta.
	 * @param  mixed $file  Plugin Base file.
	 * @return array
	 */
	public function plugin_row_meta( $links, $file ) {

		if ( plugin_basename( HUBU_FILE ) !== $file ) {
			return $links;
		}

		$more = [
			sprintf(
				'<a href="%1$s">%2$s</a>',
				esc_url( \Hubu\Helper::get_admin_url() ),
				esc_html__( 'Getting Started', 'hubu-panel' )
			),
			sprintf(
				'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
				esc_url( 'https://hubu.pro/reference/?utm_source=plugin&utm_medium=plugins-list&utm_campaign=hubu-panel' ),
				esc_html__( 'Documentation', 'hubu-panel' )
			),
		];

		return array_merge( (array) $links, $more );
	}

	/**
	 * Initialize plugin for localization.
	 *
	 * Translations are looked for in this order, and the first file to load
	 * wins for every string it contains:
	 *     - WP_LANG_DIR/plugins/hubu-panel-LOCALE.mo   WordPress.org language pack
	 *     - WP_LANG_DIR/hubu/hubu-panel-LOCALE.mo      site-provided override
	 *     - languages/hubu-panel-LOCALE.mo             bundled with the plugin
	 *
	 * The bundled file is one per language (es_ES, de_DE, fr_FR, ar, tr_TR,
	 * fa_IR, it_IT, nl_NL, pt_BR). A regional locale such as es_MX or de_AT has none of its own and
	 * reads its language's: see bundled_mofile().
	 *
	 * The text domain is the WordPress.org slug, `hubu-panel`: language packs
	 * are built and named for the slug, so any other domain would never find
	 * them. The plugin's folder may still be `hubu/` on a ZIP install.
	 *
	 * The locale is the *user's* on the front end as well as in wp-admin,
	 * because every surface this plugin renders belongs to one logged-in
	 * member. That is why the bundled file is loaded with `load_textdomain()`
	 * and an explicit locale rather than with `load_plugin_textdomain()`:
	 * that function resolves the locale itself through `determine_locale()`,
	 * which outside wp-admin is the *site* locale — so it used to load the
	 * bundled file for a different language than the two paths above it.
	 * It is also redundant for a plugin hosted on WordPress.org, which is
	 * what plugin-check flags it for.
	 *
	 * `unload_textdomain()` stays: since WordPress 6.7 a `__()` call that runs
	 * before this point loads the domain just-in-time under the site locale,
	 * and without the unload that copy would win over everything here.
	 *
	 * With a multilingual plugin active the locale comes from the language
	 * layer instead, so code strings follow the page's language rather than
	 * the member's profile (spec 2026-11-06, D4); without one it is exactly
	 * `get_user_locale()`, as before. Called with a locale, it loads that one:
	 * the language layer does so when a switch needs Hubu's strings reloaded.
	 *
	 * @param string|null $locale Locale to load, or null for the request's.
	 */
	public function localization_setup( $locale = null ) {
		if ( ! is_string( $locale ) || '' === $locale ) {
			$locale = isset( $this->container['i18n'] )
				? $this->container['i18n']->textdomain_locale( get_user_locale() )
				: get_user_locale();
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's own filter, applied here exactly as load_plugin_textdomain() applies it internally.
		$locale = apply_filters( 'plugin_locale', $locale, 'hubu-panel' );

		// Reloadable: a plain unload marks the domain as unloaded for good, and
		// WordPress then never loads it again after a locale switch.
		unload_textdomain( 'hubu-panel', true );

		// After any locale switch WordPress unloads the domain and loads it
		// again "just in time" from the paths its registry knows. Without the
		// plugin's own folder registered, that reload found nothing and Hubu's
		// strings fell back to English for the rest of the request.
		global $wp_textdomain_registry;
		if ( isset( $wp_textdomain_registry ) && method_exists( $wp_textdomain_registry, 'set_custom_path' ) ) {
			$wp_textdomain_registry->set_custom_path( 'hubu-panel', hubu()->plugin_dir() . 'languages' );
		}

		if ( false === load_textdomain( 'hubu-panel', WP_LANG_DIR . '/plugins/hubu-panel-' . $locale . '.mo', $locale ) ) {
			load_textdomain( 'hubu-panel', WP_LANG_DIR . '/hubu/hubu-panel-' . $locale . '.mo', $locale );
		}

		load_textdomain( 'hubu-panel', hubu()->plugin_dir() . 'languages/hubu-panel-' . $locale . '.mo', $locale );
	}

	/**
	 * Point a regional locale at its language's bundled translation.
	 *
	 * WordPress asks for `languages/hubu-panel-es_MX.mo` and the plugin ships
	 * `hubu-panel-es_ES.mo`. Hooked on the file path, this covers every load of
	 * the domain: the ones in localization_setup(), and WordPress's own when it
	 * switches locale, as for a notice in its recipient's language. The file is
	 * still loaded under the locale that was asked for, which is the only one
	 * WordPress reads.
	 *
	 * @param string $mofile Path of the file WordPress is about to load.
	 * @param string $domain Text domain that load is for.
	 * @return string
	 */
	public function bundled_mofile( $mofile, $domain ) {
		if ( 'hubu-panel' !== $domain ) {
			return $mofile;
		}

		return \Hubu\Core\Locale_Fallback::mofile( (string) $mofile, 'hubu-panel', hubu()->plugin_dir() . 'languages' );
	}

	/**
	 * Add cron schedules.
	 *
	 * @param  array $schedules List of schedules for cron jobs.
	 * @return array
	 */
	public function cron_schedules( $schedules ) {

		$schedules['weekly'] = [
			'interval' => DAY_IN_SECONDS * 7,
			'display'  => esc_html__( 'Once Weekly', 'hubu-panel' ),
		];

		return $schedules;
	}
}

/**
 * Returns the main instance of Hubu to prevent the need to use globals.
 *
 * @return Hubu
 */
function hubu() {
	return Hubu::get();
}

// Start it.
hubu();

<?php
/**
 * Register all the necessary CSS and JS.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;
use Hubu\Runner;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Assets class.
 *
 * @codeCoverageIgnore
 */
class Assets implements Runner {

	use Hooker;

	/**
	 *  Prefix for the enqueue handles.
	 */
	const PREFIX = 'hubu-';

	/**
	 * Register hooks.
	 */
	public function hooks() {
		$this->action( 'admin_enqueue_scripts', 'register' );
		$this->action( 'admin_enqueue_scripts', 'enqueue' );

		if ( 'elementor' === \MyThemeShop\Helpers\Param::get( 'action' ) ) {
			$this->action( 'elementor/editor/before_enqueue_scripts', 'register' );
			$this->action( 'elementor/editor/before_enqueue_scripts', 'enqueue' );
		}
	}

	/**
	 * Register styles and scripts.
	 */
	public function register() {
		$js     = hubu()->plugin_url() . 'assets/admin/js/';
		$css    = hubu()->plugin_url() . 'assets/admin/css/';
		$vendor = hubu()->plugin_url() . 'assets/vendor/';

		// Styles.
		wp_register_style( self::PREFIX . 'common', $css . 'common.css', null, hubu()->version );

		/*
		 * Font Awesome, for UPF's icon picker on the settings screens.
		 *
		 * Served from this plugin, not from cdn.jsdelivr.net as it used to be.
		 * A third-party CDN is not allowed for plugins in the WordPress
		 * directory, and it also handed every admin's IP address to another
		 * company on every page load.
		 *
		 * The bundled build is 6.7.2, which is why the version argument and the
		 * handle no longer claim "5": the old handle named a version the file
		 * had already moved past. FA6 still ships the .fas/.far/.fab selectors,
		 * so the markup this plugin emits needs no changes — every one of the
		 * icons it uses was checked against this build.
		 *
		 * The stylesheet references its webfonts relatively
		 * (url("fontawesome/fa-solid-900.woff2")), so it has to stay next to
		 * the assets/vendor/fonts/fontawesome/ directory.
		 *
		 * Registered here, enqueued only on Hubu's own screens (see enqueue()):
		 * its :root/:host rules would otherwise restyle the rest of wp-admin.
		 */
		wp_register_style( self::PREFIX . 'fontawesome', $vendor . 'fonts/fontawesome.css', [], '6.7.2' );
		wp_register_style( self::PREFIX . 'dashboard', $css . 'dashboard.css', [ 'hubu-common', 'dashicons' ], hubu()->version );

		/*
		 * Scripts. dashboard.js is a webpack bundle whose imports resolve to the
		 * jQuery and wp.i18n globals, so those are its only dependencies.
		 */
		wp_register_script( self::PREFIX . 'dashboard', $js . 'dashboard.js', [ 'jquery', 'wp-i18n' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'notices', $js . 'notices.js', [ 'jquery' ], hubu()->version, true );

		Helper::add_json(
			'api',
			[
				'root'  => esc_url_raw( get_rest_url() ),
				'nonce' => ( wp_installing() && ! is_multisite() ) ? '' : wp_create_nonce( 'wp_rest' ),
			]
		);

		/**
		 * Allow other plugins to register/deregister admin styles or scripts after plugin assets.
		 */
		$this->do_action( 'admin/register_scripts' );
	}

	/**
	 * Enqueue styles and scripts.
	 */
	public function enqueue() {
		$screen = get_current_screen();

		// The script that remembers a dismissed notice goes wherever Hubu's
		// notices can appear (Helper::NOTICE_SCREEN). That is a little wider
		// than is_hubu_screen(): Hubu Pro's post-type screens count too.
		if ( $screen && false !== strpos( (string) $screen->id, Helper::NOTICE_SCREEN ) ) {
			wp_enqueue_script( self::PREFIX . 'notices' );
		}

		/*
		 * Every Hubu stylesheet stays on Hubu's own screens. Loaded anywhere else
		 * they restyle the WordPress dashboard for everybody (Font Awesome's
		 * :root rules, 46 KB of dashboard.css), which WordPress.org does not
		 * accept from a plugin that is not an admin theme.
		 */
		if ( ! self::is_hubu_screen( $screen ) ) {
			return;
		}

		wp_enqueue_style( self::PREFIX . 'fontawesome' );
		wp_enqueue_style( self::PREFIX . 'dashboard' );

		// Add thank you.
		$this->filter( 'admin_footer_text', 'admin_footer_text' );
		// Add Hubu Version.
		$this->filter( 'update_footer', 'admin_footer_version' );
		// Add Hubu page class.
		$this->filter( 'admin_body_class', 'admin_body_class', 10, 1 );

		/**
		 * Allow other plugins to enqueue/dequeue admin styles or scripts after plugin assets.
		 */
		$this->do_action( 'admin/enqueue_scripts' );
	}

	/**
	 * Whether a screen is one of Hubu's own admin pages.
	 *
	 * WordPress builds a submenu's screen id from the parent's *translated*
	 * menu title, so "hubu_page_…" stops matching on a site where "Hubu" is
	 * translated: «هوبو» gives "%d9%87%d9%88%d8%a8%d9%88_page_hubu-options"
	 * (sanitize_key()'d only when a screen is built from a hook name). The
	 * screen's parent_base would say "hubu", but WordPress fills it in
	 * admin-header.php only after admin_enqueue_scripts has run, so it is
	 * still empty here. Instead, ask WordPress for the hook name it builds for
	 * the current page under the Hubu menu, and compare that.
	 *
	 * @param \WP_Screen|null $screen Screen to test; null before the screen is set up.
	 * @return bool
	 */
	public static function is_hubu_screen( $screen ): bool {
		if ( ! $screen instanceof \WP_Screen ) {
			return false;
		}

		if ( 'toplevel_page_hubu' === $screen->id
			|| 'hubu' === $screen->parent_base
			|| 0 === strpos( (string) $screen->id, 'hubu_page_' ) ) {
			return true;
		}

		global $plugin_page;

		if ( ! is_string( $plugin_page ) || '' === $plugin_page || ! function_exists( 'get_plugin_page_hookname' ) ) {
			return false;
		}

		$hook = get_plugin_page_hookname( $plugin_page, 'hubu' );

		return in_array( $screen->id, [ $hook, sanitize_key( $hook ) ], true );
	}

	/**
	 * Add footer credit on admin pages.
	 *
	 * @param string $text Default text for admin footer.
	 * @return string
	 */
	public function admin_footer_text( $text ) {
		if ( Helper::is_whitelabel() ) {
			return $text;
		}

		$link = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( 'https://hubu.pro/' ),
			esc_html__( 'Hubu', 'hubu-panel' )
		);

		return sprintf(
			'<span class="hubu-admin-footer__credit">%s</span>',
			/* translators: %s: link to the Hubu website, with "Hubu" as the anchor text. */
			sprintf( esc_html__( 'Thank you for using %s', 'hubu-panel' ), $link )
		);
	}


	/**
	 * Displays the version number in the admin footer.
	 *
	 * This method is responsible for displaying the version number of the plugin in the admin footer.
	 * It is typically called in the WordPress admin area.
	 *
	 * @return string The version number of the plugin.
	 */
	public function admin_footer_version() {
		/* translators: %s: plugin version number, e.g. "1.4.2". */
		$hubu_version = sprintf( __( 'Hubu Version %s', 'hubu-panel' ), hubu()->version );
		return '<span class="hubu-admin-footer__version">' . esc_html( $hubu_version ) . '</span>';
	}

	/**
	 * Enqueues styles.
	 *
	 * @param string $style Name of the style.
	 */
	public function enqueue_style( $style ) {
		wp_enqueue_style( self::PREFIX . $style );
	}

	/**
	 * Enqueues scripts.
	 *
	 * @param string $script Name of the script.
	 */
	public function enqueue_script( $script ) {
		wp_enqueue_script( self::PREFIX . $script );
	}

	/**
	 * Adds custom classes to the body tag in the WordPress admin area.
	 *
	 * @param array $classes An array of existing body classes.
	 * @return array The modified array of body classes.
	 */
	public function admin_body_class( $classes ) {
		$classes .= ' ' . self::PREFIX . 'page';

		return $classes;
	}
}

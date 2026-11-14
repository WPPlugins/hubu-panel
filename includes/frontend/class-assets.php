<?php

/**
 * Register all the necessary CSS and JS.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Frontend
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Frontend;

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
		$this->action( 'wp_enqueue_scripts', 'register' );
	}

	/**
	 * Register styles and scripts.
	 */
	public function register() {
		$js     = hubu()->plugin_url() . 'assets/front/js/';
		$css    = hubu()->plugin_url() . 'assets/front/css/';
		$vendor = hubu()->plugin_url() . 'assets/vendor/';

		// Fonts
		wp_register_style( self::PREFIX . 'iconify-icons', $vendor . 'fonts/iconify-icons.css', null, hubu()->version );

		// Core
		wp_register_style( self::PREFIX . 'node-waves', $vendor . 'libs/node-waves/node-waves.css', null, hubu()->version );
		wp_register_style( self::PREFIX . 'pickr-themes', $vendor . 'libs/pickr/pickr-themes.css', null, hubu()->version );
		wp_register_style( self::PREFIX . 'core', $vendor . 'css/core.css', null, hubu()->version );
		wp_register_style( self::PREFIX . 'demo', $css . 'demo.css', null, hubu()->version );

		// Vendor
		wp_register_style( self::PREFIX . 'perfect-scrollbar', $vendor . 'libs/perfect-scrollbar/perfect-scrollbar.css', null, hubu()->version );
		wp_register_style( self::PREFIX . 'toastr', $vendor . 'libs/toastr/toastr.css', null, hubu()->version );
		// No charting library. Nothing here draws a chart, and ApexCharts has
		// used a revenue-based license since June 2025, which is not
		// GPL-compatible. Hubu Panel Pro registers its own `hubu-apex-charts`.

		// Pages
		wp_register_style( self::PREFIX . 'page-auth', $vendor . 'css/pages/page-auth.css', null, hubu()->version );

		// JavaScripts

		// Helpers
		wp_register_script( self::PREFIX . 'helpers', $vendor . 'js/helpers.js', [ self::PREFIX . 'template-customizer' ], hubu()->version, false );
		wp_register_script( self::PREFIX . 'template-customizer', $vendor . 'js/template-customizer.js', null, hubu()->version, false );
		wp_register_script( self::PREFIX . 'config', $js . 'config.js', [ self::PREFIX . 'helpers', self::PREFIX . 'template-customizer' ], hubu()->version, false );

		// Core
		wp_register_script( self::PREFIX . 'popper', $vendor . 'libs/popper/popper.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'bootstrap', $vendor . 'js/bootstrap.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'node-waves', $vendor . 'libs/node-waves/node-waves.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'autocomplete', $vendor . 'libs/@algolia/autocomplete-js.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'pickr', $vendor . 'libs/pickr/pickr.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'perfect-scrollbar', $vendor . 'libs/perfect-scrollbar/perfect-scrollbar.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'hammer', $vendor . 'libs/hammer/hammer.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'menu', $vendor . 'js/menu.js', [ 'jquery' ], hubu()->version, true );
		// No form-validation library: FormValidation is commercial and not
		// GPL-compatible, so the few forms that need checks validate in their
		// own script (see the panel's password form).

		// Vendor
		wp_register_script( self::PREFIX . 'toastr', $vendor . 'libs/toastr/toastr.js', [ 'jquery' ], hubu()->version, true );
		wp_register_script( self::PREFIX . 'block-ui', $vendor . 'libs/block-ui/block-ui.js', [ 'jquery' ], '4.0.1', true );

		// Main
		wp_register_script( self::PREFIX . 'main', $js . 'main.js', [ 'jquery', self::PREFIX . 'menu' ], hubu()->version, true );
		self::register_phone_input();

		// Pages
		wp_register_script( self::PREFIX . 'auth-two-steps', $js . 'pages-auth-two-steps.js', [ 'jquery' ], hubu()->version, true );

		Helper::add_json(
			'api',
			[
				'root'  => esc_url_raw( get_rest_url() ),
				'nonce' => ( wp_installing() && ! is_multisite() ) ? '' : wp_create_nonce( 'wp_rest' ),
			]
		);

		Helper::add_json(
			'validationl10n',
			[
				'regexErrorDefault'    => __( 'Please use the correct format.', 'hubu-panel' ),
				'requiredErrorDefault' => __( 'This field is required.', 'hubu-panel' ),
				'emailErrorDefault'    => __( 'Please enter a valid email address.', 'hubu-panel' ),
				'urlErrorDefault'      => __( 'Please enter a valid URL.', 'hubu-panel' ),
			]
		);

		/**
		 * Allow other plugins to register/deregister admin styles or scripts after plugin assets.
		 */
		$this->do_action( 'admin/register_scripts' );
	}

	/**
	 * Register the international phone input: intl-tel-input and the Hubu
	 * handler that upgrades every phone field with it.
	 *
	 * Public and static because the wp-admin user screens use the same three
	 * handles, and `register()` only runs on the front end. One definition
	 * keeps the library version and paths from forking between the two.
	 *
	 * @return void
	 */
	public static function register_phone_input(): void {
		$vendor = hubu()->plugin_url() . 'assets/vendor/';

		wp_register_style( self::PREFIX . 'intl-tel-input', $vendor . 'libs/intl-tel-input/css/intlTelInput.min.css', null, '29.5.4' );
		wp_register_script( self::PREFIX . 'intl-tel-input', $vendor . 'libs/intl-tel-input/js/intlTelInputWithUtils.min.js', [ 'jquery' ], '29.5.4', true );
		wp_register_script( self::PREFIX . 'hubu', hubu()->plugin_url() . 'assets/front/js/hubu.js', [ 'jquery' ], hubu()->version, true );
	}
}

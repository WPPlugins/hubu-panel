<?php

/**
 * The Module
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Module
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Module;

use MyThemeShop\Helpers\Conditional;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Manager class.
 */
class Manager {


	use Hooker;

	/**
	 * Holds modules.
	 *
	 * @var array
	 */
	public $modules = [];

	/**
	 * Holds module objects.
	 *
	 * @var array
	 */
	private $controls = [];

	/**
	 * The Constructor.
	 */
	public function __construct() {
		if ( Conditional::is_heartbeat() ) {
			return;
		}

		/*
		 * Module definitions carry translated titles and descriptions, so they
		 * cannot be built before the 'hubu' textdomain is loaded on init:1 —
		 * doing so makes WordPress load translations just-in-time and emit the
		 * _load_textdomain_just_in_time notice (WP 6.7+). init:2 keeps the
		 * registry ready for Pro's module bootstrap (init:3) and for
		 * load_modules() (init:5).
		 */
		$this->action( 'init', 'setup_modules', 2 );
		$this->filter( 'hubu/modules', 'setup_core', 1 );
		$this->filter( 'hubu/modules', 'setup_admin_only', 1 );
		$this->filter( 'hubu/modules', 'setup_internals', 1 );
		$this->filter( 'hubu/modules', 'setup_3rd_party', 1 );

		$this->action( 'init', 'load_modules', 5 );
	}


	/**
	 * Include default modules support.
	 */
	public function setup_modules() {
		/**
		 * Filters the array of modules available to be activated.
		 *
		 * @param array $modules Array of available modules.
		 */
		$modules = $this->do_filter( 'modules', [] );

		foreach ( $modules as $id => $module ) {
			$this->add_module( $id, $module );
		}
	}

	/**
	 * Add module.
	 *
	 * @param string $id Module unique id.
	 * @param array  $args Module configuration.
	 */
	public function add_module( $id, $args = [] ) {
		$this->modules[ $id ] = new Module( $id, $args );
	}

	/**
	 * Setup core modules.
	 *
	 * @param array $modules Array of modules.
	 *
	 * @return array
	 */
	public function setup_core( $modules ) {
		$modules['panel'] = [
			'title'            => __( 'User Panel', 'hubu-panel' ),
			'desc'             => __( 'A complete front-end dashboard for your members: profile editing, custom endpoints, activity and security widgets, all styled to match your brand.', 'hubu-panel' ),
			'class'            => 'Hubu\Panel\Panel',
			'icon'             => 'panel',
			'upgradeable'      => true,
			'settings_section' => 'panel',
		];

		$modules['authentication'] = [
			'title'            => __( 'Authentication', 'hubu-panel' ),
			'desc'             => __( 'Branded login, registration and password-recovery flows with OTP verification, strong-password rules and a form builder for every field you need.', 'hubu-panel' ),
			'class'            => 'Hubu\Authentication\Authentication',
			'icon'             => 'authentication',
			'upgradeable'      => true,
			'settings_section' => 'auth',
		];

		$modules['asset-cleanup'] = [
			'title'            => __( 'Asset Cleanup', 'hubu-panel' ),
			'desc'             => __( 'Blocks theme and plugin CSS/JS from the panel and login pages, so your layout stays pixel-perfect on any theme and loads noticeably faster.', 'hubu-panel' ),
			'class'            => 'Hubu\AssetCleanup\Asset_Cleanup',
			'icon'             => 'asset-cleanup',
			'upgradeable'      => true,
			'settings_section' => 'asset_cleanup',
		];

		$modules['woocommerce'] = [
			'title'            => __( 'WooCommerce', 'hubu-panel' ),
			'desc'             => __( 'Merges the WooCommerce My Account area into the user panel: orders, downloads and addresses become native endpoints with matching icons and styling.', 'hubu-panel' ),
			'class'            => 'Hubu\WooCommerce\WooCommerce',
			'icon'             => 'woocommerce',
			'upgradeable'      => true,
			'settings_section' => 'woocommerce',
			'disabled'         => ( ! Conditional::is_woocommerce_active() ),
			'disabled_text'    => __( 'Activate the WooCommerce plugin to unlock this module.', 'hubu-panel' ),
		];
		$modules['sms']         = [
			'title'         => __( 'SMS Gateway', 'hubu-panel' ),
			'desc'          => __( 'Connect any SMS provider and send pattern-based messages for OTP login, registration and panel events from one central gateway configuration.', 'hubu-panel' ),
			'icon'          => 'sms',
			'probadge'      => true,
			'disabled'      => true,
			'disabled_text' => __( 'This module is available in the PRO version.', 'hubu-panel' ),
		];

		$modules['announcement'] = [
			'title'         => __( 'Announcements', 'hubu-panel' ),
			'desc'          => __( 'Broadcast scheduled, role-targeted announcements straight to the user panel, with read tracking so you know exactly who has seen each message.', 'hubu-panel' ),
			'icon'          => 'announcement',
			'probadge'      => true,
			'disabled'      => true,
			'disabled_text' => __( 'This module is available in the PRO version.', 'hubu-panel' ),
		];

		$modules['private-message'] = [
			'title'         => __( 'Private Messages', 'hubu-panel' ),
			'desc'          => __( 'Send a message to specific users and have it appear in their panel, with per-recipient read tracking and optional email and SMS notification.', 'hubu-panel' ),
			'icon'          => 'private-message',
			'probadge'      => true,
			'disabled'      => true,
			'disabled_text' => __( 'This module is available in the PRO version.', 'hubu-panel' ),
		];

		$modules['ticket'] = [
			'title'         => __( 'Tickets', 'hubu-panel' ),
			'desc'          => __( 'A complete support desk inside the user panel: departments, file and voice replies, WooCommerce order and product support with support periods, and email and SMS notifications.', 'hubu-panel' ),
			'icon'          => 'ticket',
			'probadge'      => true,
			'disabled'      => true,
			'disabled_text' => __( 'This module is available in the PRO version.', 'hubu-panel' ),
		];

		return $modules;
	}

	/**
	 * Setup admin only modules.
	 *
	 * @param array $modules Array of modules.
	 *
	 * @return array
	 */
	public function setup_admin_only( $modules ) {
		return $modules;
	}

	/**
	 * Setup internal modules.
	 *
	 * @param array $modules Array of modules.
	 *
	 * @return array
	 */
	public function setup_internals( $modules ) {
		// Slug, directory (includes/modules/notification/) and namespace
		// (Hubu\Notification) now agree (guide R1.1). The class named here is
		// the module's composition root — the only class this manager
		// instantiates for it.
		$modules['notification'] = [
			'title' => __( 'Notification', 'hubu-panel' ),
			'only'  => 'internal',
			'class' => 'Hubu\Notification\Notification',
		];

		return $modules;
	}

	/**
	 * Setup 3rd party modules.
	 *
	 * @param array $modules Array of modules.
	 *
	 * @return array
	 */
	public function setup_3rd_party( $modules ) {
		return $modules;
	}

	/**
	 * Display module form to enable/disable them.
	 *
	 * @codeCoverageIgnore
	 */
	public function display_form() {
		if ( ! current_user_can( 'manage_options' ) ) {
			echo esc_html__( 'You cant access this page.', 'hubu-panel' );
			return;
		}
		?>
		<div class="hubu-ui module-listing dashboard-wrapper">
			<div class="grid">
				<?php $this->cta(); ?>
				<?php
				foreach ( $this->modules as $module ) :
					if ( ! $module->can_display() ) {
						continue;
					}
					$is_active      = $module->is_active();
					$is_disabled    = $module->is_disabled();
					$is_hidden      = $module->is_hidden();
					$is_betabadge   = $module->is_betabadge();
					$is_probadge    = $module->is_probadge();
					$is_upgradeable = $module->is_upgradeable();
					$is_pro         = $module->is_pro_module();
					// Module labels are already translated by whoever registered
					// the module (see setup_core()), so they are only escaped
					// here — never passed back through __() with a variable,
					// which would make them unextractable for translators.
					$module_title          = $module->get( 'title' );
					$module_icon           = sanitize_html_class( $module->get_icon() );
					$has_disabled_text     = $is_disabled && $module->has( 'disabled_text' );
					$toggle_description_id = 'module-' . $module->get_id() . '-notice';
					?>
					<div class="hubu-box hubu-module-card <?php echo $is_active ? 'active' : ''; ?> <?php echo $is_hidden ? 'hidden' : ''; ?> <?php echo $is_pro ? 'is-pro' : ''; ?> <?php echo $is_disabled ? 'is-disabled' : ''; ?>">
						<div class="hubu-module-card__body">
							<header class="hubu-module-card__header">
								<div class="title hubu-module-card__title-group">
									<span class="hubu-module-card__icon hubu-module-card__icon--<?php echo esc_attr( $module_icon ); ?>" aria-hidden="true">
										<i class="up hubu-icon-<?php echo esc_attr( $module_icon ); ?>"></i>
									</span>
									<div class="hubu-module-card__heading">
										<h3 class="hubu-module-card__title">
											<?php echo esc_html( $module_title ); ?>
										</h3>
										<?php if ( $is_upgradeable && ! defined( 'HUBU_PRO_FILE' ) ) { ?>
											<span class="is-upgradeable hubu-module-card__upgrade-slot">
												<a class="hubu-upgrade-badge hubu-module-card__tooltip-trigger" href="https://hubu.pro/pricing/?utm_source=Plugin&utm_medium=<?php echo esc_attr( $module_title ); ?> Module%20Upgradable%20Icon&utm_campaign=WP" target="_blank" rel="noopener noreferrer">
													<span class="dashicons dashicons-star-filled" aria-hidden="true"></span>
													<?php echo esc_html__( 'Upgraded in Pro', 'hubu-panel' ); ?>
													<span class="hubu-module-card__tooltip" role="tooltip"><?php echo esc_html__( 'More powerful options are available in the PRO version.', 'hubu-panel' ); ?></span>
												</a>
											</span>
										<?php } elseif ( $is_upgradeable ) { ?>
											<span class="is-upgradeable hubu-module-card__upgrade-slot">
												<span class="hubu-upgrade-badge is-enabled hubu-module-card__tooltip-trigger" tabindex="0">
													<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
													<?php echo esc_html__( 'Upgrades Enabled', 'hubu-panel' ); ?>
													<span class="hubu-module-card__tooltip" role="tooltip"><?php echo esc_html__( 'PRO options are enabled.', 'hubu-panel' ); ?></span>
												</span>
											</span>
										<?php } ?>
										<?php if ( $is_betabadge || $is_probadge ) { ?>
											<div class="hubu-module-card__badges">
												<?php if ( $is_betabadge ) { ?>
													<span class="hubu-pro-badge beta"><?php echo esc_html__( 'NEW!', 'hubu-panel' ); ?></span>
												<?php } elseif ( $is_probadge ) { ?>
													<span class="hubu-pro-badge <?php echo defined( 'HUBU_PRO_FILE' ) ? 'is-enabled' : 'is-locked'; ?>">
														<span class="dashicons <?php echo defined( 'HUBU_PRO_FILE' ) ? 'dashicons-yes-alt' : 'dashicons-lock'; ?>" aria-hidden="true"></span>
														<?php echo esc_html__( 'PRO', 'hubu-panel' ); ?>
													</span>
												<?php } ?>
											</div>
										<?php } ?>
									</div>
								</div>
							</header>

							<p class="hubu-module-card__description"><?php echo esc_html( $module->get( 'desc' ) ); ?></p>
						</div>

						<div class="status hubu-module-card__footer wp-clearfix">

							<?php $module->the_link(); ?>

							<span class="up-toggle">
								<input
									type="checkbox"
									class="hubu-modules"
									id="module-<?php echo esc_attr( $module->get_id() ); ?>"
									name="modules[]"
									value="<?php echo esc_attr( $module->get_id() ); ?>"
									<?php /* translators: %s: module name, e.g. "User Panel". */ ?>
									aria-label="<?php echo esc_attr( sprintf( __( 'Toggle %s module', 'hubu-panel' ), $module_title ) ); ?>"
									<?php if ( $has_disabled_text ) { ?>
										aria-describedby="<?php echo esc_attr( $toggle_description_id ); ?>"
									<?php } ?>
									<?php checked( $is_active ); ?>
									<?php disabled( $is_disabled, true ); ?>
								>
								<label for="module-<?php echo esc_attr( $module->get_id() ); ?>" class="cmb2-slider">
									<svg width="3" height="8" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 2 6" class="toggle_on" role="img" aria-hidden="true" focusable="false">
										<path d="M0 0h2v6H0z"></path>
									</svg>
									<svg width="8" height="8" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 6 6" class="toggle_off" role="img" aria-hidden="true" focusable="false">
										<path d="M3 1.5c.8 0 1.5.7 1.5 1.5S3.8 4.5 3 4.5 1.5 3.8 1.5 3 2.2 1.5 3 1.5M3 0C1.3 0 0 1.3 0 3s1.3 3 3 3 3-1.3 3-3-1.3-3-3-3z"></path>
									</svg>
								</label>
								<?php if ( $has_disabled_text ) { ?>
									<span class="hubu-module-card__tooltip hubu-module-card__toggle-tooltip" id="<?php echo esc_attr( $toggle_description_id ); ?>" role="tooltip"><?php echo esc_html( $module->get( 'disabled_text' ) ); ?></span>
								<?php } ?>
								<span class="input-loading"></span>
							</span>

						</div>

					</div>
				<?php endforeach; ?>
			</div>

		</div>
		<?php
	}

	/**
	 * Show CTA if Hubu Pro is not active.
	 *
	 * @return void
	 */
	private function cta() {
		if ( defined( 'HUBU_PRO_FILE' ) ) {
			return;
		}

		?>
		<div class="hubu-box hubu-module-card hubu-unlock-pro-box">
			<a href="https://hubu.pro/pricing/?utm_source=Plugin&utm_medium=Unlock%20PRO%20Module%20Box&utm_campaign=WP" target="_blank" rel="noopener noreferrer" class="pro-link">
				<div class="hubu-module-card__body">
					<header class="hubu-module-card__header">
						<div class="title hubu-module-card__title-group">
							<span class="hubu-module-card__icon hubu-module-card__icon--pro" aria-hidden="true">
								<span class="dashicons dashicons-star-filled"></span>
							</span>
							<div class="hubu-module-card__heading">
								<h3 class="hubu-module-card__title"><?php esc_html_e( 'Your panel, fully loaded', 'hubu-panel' ); ?></h3>
								<span class="hubu-pro-badge is-locked">
									<span class="dashicons dashicons-lock" aria-hidden="true"></span>
									<?php esc_html_e( 'PRO', 'hubu-panel' ); ?>
								</span>
							</div>
						</div>
					</header>
					<ul class="hubu-module-card__features">
						<li><?php esc_html_e( 'A built-in support desk with tickets', 'hubu-panel' ); ?></li>
						<li><?php esc_html_e( 'Instant sign-in by SMS or email code', 'hubu-panel' ); ?></li>
						<li><?php esc_html_e( 'Announcements and private messages', 'hubu-panel' ); ?></li>
						<li><?php esc_html_e( 'Your brand: colours, fonts, dark mode', 'hubu-panel' ); ?></li>
					</ul>
				</div>
				<div class="status hubu-module-card__footer wp-clearfix">
					<span class="button button-secondary"><?php esc_html_e( 'Upgrade to Pro', 'hubu-panel' ); ?></span>
				</div>
			</a>
		</div>
		<?php
	}

	/**
	 * Load active modules.
	 */
	public function load_modules() {
		foreach ( $this->modules as $id => $module ) {
			if ( false === $module->can_load_module() ) {
				continue;
			}

			$this->load_module( $id, $module );
		}
	}

	/**
	 * Load single module.
	 *
	 * @param string $id ID of module.
	 * @param Module $module Module instance.
	 */
	private function load_module( $id, $module ) {
		$object_class = $module->get( 'class' );
		if ( $module->is_admin() ) {
			$this->load_module_common( $module );
			if ( ! is_admin() ) {
				return;
			}
		}

		if ( class_exists( $object_class ) ) {
			$this->controls[ $id ] = new $object_class();
		}
	}

	/**
	 * Load module common file.
	 *
	 * @param Module $module Module instance.
	 */
	public function load_module_common( $module ) {
		$object_class = $module->get( 'class' );
		if ( class_exists( $object_class . '_Common' ) ) {
			$module_common_class                             = $object_class . '_Common';
			$this->controls[ $module->get_id() . '_common' ] = new $module_common_class();
		}
	}

	/**
	 * Get module by ID.
	 *
	 * @param string $id ID to get module.
	 *
	 * @return object Module class object.
	 */
	public function get_module( $id ) {
		return isset( $this->controls[ $id ] ) ? $this->controls[ $id ] : false;
	}
}

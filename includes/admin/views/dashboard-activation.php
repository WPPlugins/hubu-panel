<?php
/**
 * Dashboard help tab template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

use Hubu\Helper;
use Hubu\Admin\Admin_Settings;

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * included by MyThemeShop\Admin\Page::display() via `include_once $this->render`,
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound


if ( ! current_user_can( 'manage_options' ) ) {
	return;
}

$feature_cards = [
	[
		'title' => __( 'User Panel Features', 'hubu-panel' ),
		'items' => [
			[
				'icon'        => 'dashicons-dashboard',
				'url'         => Admin_Settings::section_url( 'panel' ),
				'title'       => __( 'Personal dashboard', 'hubu-panel' ),
				'description' => __( 'Give every member a polished account area for profile details, activity, and quick actions.', 'hubu-panel' ),
			],
			[
				'icon'        => 'dashicons-admin-page',
				'url'         => Admin_Settings::section_url( 'panel' ),
				'title'       => __( 'Custom panel pages', 'hubu-panel' ),
				'description' => __( 'Add pages for orders, downloads, tickets, forms, files, or any custom user-panel content.', 'hubu-panel' ),
			],
			[
				'icon'        => 'dashicons-groups',
				'url'         => Helper::get_admin_url( '', [ 'view' => 'modules' ] ),
				'title'       => __( 'Role-based navigation', 'hubu-panel' ),
				'description' => __( 'Show the right menus and sections for each role, membership level, or permission group.', 'hubu-panel' ),
			],
			[
				'icon'        => 'dashicons-admin-users',
				'url'         => Admin_Settings::section_url( 'panel' ),
				'title'       => __( 'Profile management', 'hubu-panel' ),
				'description' => __( 'Let users update avatars, contact details, passwords, and account information from one place.', 'hubu-panel' ),
			],
		],
	],
	[
		'title' => __( 'Membership & Login', 'hubu-panel' ),
		'items' => [
			[
				'icon'        => 'dashicons-lock',
				'url'         => Admin_Settings::section_url( 'auth' ),
				'title'       => __( 'Login and registration', 'hubu-panel' ),
				'description' => __( 'Create modern sign-in, sign-up, password reset, and member access flows.', 'hubu-panel' ),
			],
			[
				'icon'        => 'dashicons-shield-alt',
				'url'         => Admin_Settings::section_url( 'auth' ),
				'title'       => __( 'Verification controls', 'hubu-panel' ),
				'description' => __( 'Support safer membership access with one-time codes, email checks, and account rules.', 'hubu-panel' ),
			],
			[
				'icon'        => 'dashicons-smartphone',
				'url'         => Helper::get_admin_url( '', [ 'view' => 'modules' ] ),
				'title'       => __( 'SMS-ready workflows', 'hubu-panel' ),
				'description' => __( 'Connect login, registration, announcements, and panel alerts with SMS-powered actions.', 'hubu-panel' ),
			],
			[
				'icon'        => 'dashicons-cart',
				'url'         => Admin_Settings::section_url( 'woocommerce' ),
				'title'       => __( 'WooCommerce account hub', 'hubu-panel' ),
				'description' => __( 'Bring orders, downloads, subscriptions, billing, and customer actions into the panel.', 'hubu-panel' ),
			],
		],
	],
];

?>
<div class="hubu-ui dashboard-wrapper container help">

<?php require __DIR__ . '/plugin-activation.php'; ?>

<div class="two-col hubu-box-help">

	<?php foreach ( $feature_cards as $feature_card ) : ?>
		<div class="col hubu-box">

			<header>
				<h3><?php echo esc_html( $feature_card['title'] ); ?></h3>
			</header>

			<div class="hubu-box-content">

				<ul class="hubu-list-icon">
					<?php foreach ( $feature_card['items'] as $feature_item ) : ?>
						<li>
							<a href="<?php echo esc_url( $feature_item['url'] ); ?>">
								<span class="dashicons <?php echo esc_attr( $feature_item['icon'] ); ?>" aria-hidden="true"></span>
								<div>
									<strong><?php echo esc_html( $feature_item['title'] ); ?></strong>
									<p><?php echo esc_html( $feature_item['description'] ); ?></p>
								</div>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>

			</div>

		</div>
	<?php endforeach; ?>

</div>

</div><!--.dashboard-wrapper-->

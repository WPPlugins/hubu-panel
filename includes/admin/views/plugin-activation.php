<?php

/**
 * Plugin activation template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

use Hubu\Admin\Admin_Helper;
use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * included by MyThemeShop\Admin\Page::display() via `include_once $this->render`,
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound


$registration_data = Admin_Helper::get_registration_data();
$is_registered     = Helper::is_site_actived() || ( is_array( $registration_data ) && ! empty( $registration_data['connected'] ) && ! empty( $registration_data['api_key'] ) );
$activation_url    = Admin_Helper::get_activate_url( Helper::get_admin_url( '', [ 'view' => 'activation' ] ) );
$account_url       = 'https://hubu.pro/my-account/';
$site_url          = home_url();
$plan              = ( ! empty( $registration_data['plan'] ) ) ? $registration_data['plan'] : __( 'Free', 'hubu-panel' );
$account_email     = ( ! empty( $registration_data['email'] ) ) ? $registration_data['email'] : '';
$status_class      = $is_registered ? 'status-green' : 'status-red';
?>
<section class="hubu-box hubu-license-card hubu-connect-card <?php echo esc_attr( $status_class ); ?>">

	<div class="hubu-connect-card__hero">
		<div class="hubu-connect-card__content">
			<span class="hubu-connect-card__eyebrow">
				<?php esc_html_e( 'Hubu Account Connection', 'hubu-panel' ); ?>
			</span>

			<h3>
				<?php echo $is_registered ? esc_html__( 'Your website is connected', 'hubu-panel' ) : esc_html__( 'Connect Hubu to unlock your account benefits', 'hubu-panel' ); ?>
			</h3>

			<p>
				<?php
				echo $is_registered
					? esc_html__( 'This site is linked to your Hubu account. You can manage your plan, billing, and connected websites from your Hubu dashboard.', 'hubu-panel' )
					: esc_html__( 'Sign in or create a Hubu account on our secure website. After you approve this website, you will return here and see the connected status automatically.', 'hubu-panel' );
				?>
			</p>

			<div class="hubu-connect-card__actions">
				<?php if ( $is_registered ) : ?>
					<a class="button button-primary button-xlarge" href="<?php echo esc_url( $account_url ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
						<?php esc_html_e( 'Manage Hubu Account', 'hubu-panel' ); ?>
					</a>
					<a class="button button-secondary" href="<?php echo esc_url( $activation_url ); ?>">
						<span class="dashicons dashicons-update" aria-hidden="true"></span>
						<?php esc_html_e( 'Reconnect Site', 'hubu-panel' ); ?>
					</a>
				<?php else : ?>
					<a class="button button-primary button-xlarge" href="<?php echo esc_url( $activation_url ); ?>">
						<span class="dashicons dashicons-migrate" aria-hidden="true"></span>
						<?php esc_html_e( 'Connect Hubu Account', 'hubu-panel' ); ?>
					</a>
					<a class="button button-secondary" href="https://hubu.pro/pricing/" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-star-filled" aria-hidden="true"></span>
						<?php esc_html_e( 'Compare Plans', 'hubu-panel' ); ?>
					</a>
				<?php endif; ?>
			</div>
		</div>

		<aside class="hubu-connect-card__status" aria-label="<?php esc_attr_e( 'Connection status', 'hubu-panel' ); ?>">
			<span class="hubu-status-badge <?php echo esc_attr( $status_class ); ?>">
				<span class="dashicons <?php echo $is_registered ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
				<?php echo $is_registered ? esc_html__( 'Connected', 'hubu-panel' ) : esc_html__( 'Not Connected', 'hubu-panel' ); ?>
			</span>

			<dl>
				<div>
					<dt><?php esc_html_e( 'Website', 'hubu-panel' ); ?></dt>
					<dd><?php echo esc_html( wp_parse_url( $site_url, PHP_URL_HOST ) ?: $site_url ); ?></dd>
				</div>
				<div>
					<dt><?php esc_html_e( 'Plan', 'hubu-panel' ); ?></dt>
					<dd><?php echo esc_html( ucfirst( $plan ) ); ?></dd>
				</div>
				<?php if ( $account_email ) : ?>
					<div>
						<dt><?php esc_html_e( 'Account', 'hubu-panel' ); ?></dt>
						<dd><?php echo esc_html( $account_email ); ?></dd>
					</div>
				<?php endif; ?>
			</dl>
		</aside>
	</div>

	<?php if ( ! $is_registered ) : ?>
		<div class="hubu-connect-steps" aria-label="<?php esc_attr_e( 'Connection steps', 'hubu-panel' ); ?>">
			<div class="hubu-connect-step">
				<span class="hubu-connect-step__icon">
					<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
				</span>
				<div>
					<strong><?php esc_html_e( 'Sign in securely', 'hubu-panel' ); ?></strong>
					<p><?php esc_html_e( 'Use Google, Facebook, or your email on the Hubu website.', 'hubu-panel' ); ?></p>
				</div>
			</div>
			<div class="hubu-connect-step">
				<span class="hubu-connect-step__icon">
					<span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
				</span>
				<div>
					<strong><?php esc_html_e( 'Approve this website', 'hubu-panel' ); ?></strong>
					<p><?php esc_html_e( 'Hubu links this WordPress site to your account.', 'hubu-panel' ); ?></p>
				</div>
			</div>
			<div class="hubu-connect-step">
				<span class="hubu-connect-step__icon">
					<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
				</span>
				<div>
					<strong><?php esc_html_e( 'Return connected', 'hubu-panel' ); ?></strong>
					<p><?php esc_html_e( 'After authorization, this page updates with the connected status.', 'hubu-panel' ); ?></p>
				</div>
			</div>
		</div>
	<?php else : ?>
		<div class="hubu-connect-success">
			<span class="dashicons dashicons-shield-alt" aria-hidden="true"></span>
			<p><?php esc_html_e( 'Your connection is active. Pro features and account services will stay in sync with your Hubu account.', 'hubu-panel' ); ?></p>
		</div>
	<?php endif; ?>

</section>

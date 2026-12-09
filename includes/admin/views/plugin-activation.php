<?php

/**
 * Plugin activation template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

use Hubu\Core\Connection\Connection;
use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$connection      = hubu()->connection->get();
$is_registered   = null !== $connection;
$needs_reconnect = $is_registered && ! empty( $connection['reconnect'] );
$activation_url  = hubu()->connection->start_url();
$account_url     = Connection::store_url() . '/panel/';
$site_url        = home_url();
$plan            = Helper::is_site_actived() && '' !== hubu()->connection->plan() ? hubu()->connection->plan() : __( 'Free', 'hubu-panel' );
$account_email   = $is_registered ? $connection['email'] : '';
$last_sync       = $is_registered ? (int) $connection['last_sync'] : 0;
$status_class    = $is_registered && ! $needs_reconnect ? 'status-green' : 'status-red';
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
					: esc_html__( 'Sign in or create a Hubu account on our secure website and approve this site. You return here connected. Only the site address, name, language and the WordPress, PHP and Hubu versions are shared, and only while connected.', 'hubu-panel' );
				?>
			</p>

			<div class="hubu-connect-card__actions">
				<?php if ( $is_registered ) : ?>
					<a class="button button-primary button-xlarge" href="<?php echo esc_url( $account_url ); ?>" target="_blank" rel="noopener noreferrer">
						<span class="dashicons dashicons-admin-users" aria-hidden="true"></span>
						<?php esc_html_e( 'Manage Hubu Account', 'hubu-panel' ); ?>
					</a>
					<?php
					// Hubu Pro installed but not licensed, e.g. the site was connected before Pro was:
					// connecting again offers the account's licences in the same confirmation.
					if ( ! $needs_reconnect && ! Helper::is_site_actived() && apply_filters( 'hubu/connection/accepts_license', false ) ) :
						?>
						<a class="button button-primary" href="<?php echo esc_url( $activation_url ); ?>" target="_blank" rel="noopener noreferrer">
							<span class="dashicons dashicons-unlock" aria-hidden="true"></span>
							<?php esc_html_e( 'Activate Hubu Pro', 'hubu-panel' ); ?>
						</a>
					<?php endif; ?>
					<?php // Reconnecting leaves for the Hubu site, so it opens in a new tab; "Sync now" stays on this page. ?>
					<a class="button button-secondary" href="<?php echo esc_url( $needs_reconnect ? $activation_url : hubu()->connection->sync_url() ); ?>"<?php echo $needs_reconnect ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
						<span class="dashicons dashicons-update" aria-hidden="true"></span>
						<?php echo $needs_reconnect ? esc_html__( 'Reconnect Site', 'hubu-panel' ) : esc_html__( 'Sync now', 'hubu-panel' ); ?>
					</a>
					<a class="button button-link-delete" href="<?php echo esc_url( hubu()->connection->disconnect_url() ); ?>">
						<?php esc_html_e( 'Disconnect', 'hubu-panel' ); ?>
					</a>
				<?php else : ?>
					<a class="button button-primary button-xlarge" href="<?php echo esc_url( $activation_url ); ?>" target="_blank" rel="noopener noreferrer">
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
				<?php if ( $last_sync ) : ?>
					<div>
						<dt><?php esc_html_e( 'Last sync', 'hubu-panel' ); ?></dt>
						<dd>
							<?php
							/* translators: %s: how long ago, for example "2 hours". */
							echo esc_html( sprintf( __( '%s ago', 'hubu-panel' ), human_time_diff( $last_sync ) ) );
							?>
						</dd>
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

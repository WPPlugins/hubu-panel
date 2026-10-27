<?php

/**
 * Dashboard security box
 *
 * Shows the active session count and links to the security settings tab.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/dashboard/security.php.
 *
 * @package Hubu\Templates
 * @version 0.9.0
 */
defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * loaded through Hubu\Template_Loader (Gamajo) which ends at WordPress' load_template(),
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound


$security = $dashboard->security;
?>

<div class="col-12 col-md-6 col-xl-4">
	<div class="card h-100">
		<div class="card-header d-flex justify-content-between">
			<div class="card-title mb-0">
				<h5 class="mb-1"><?php esc_html_e( 'Account security', 'hubu-panel' ); ?></h5>
				<p class="card-subtitle"><?php esc_html_e( 'Keep your account safe', 'hubu-panel' ); ?></p>
			</div>
			<div class="avatar flex-shrink-0">
				<span class="avatar-initial rounded bg-label-danger">
					<i class="icon-base ti tabler-shield-lock icon-28px"></i>
				</span>
			</div>
		</div>
		<div class="card-body d-flex flex-column">
			<div class="d-flex align-items-center mb-4">
				<div class="badge bg-label-warning rounded p-2 me-4">
					<i class="icon-base ti tabler-devices icon-md"></i>
				</div>
				<div>
					<h6 class="mb-0"><?php echo esc_html( number_format_i18n( $security['sessions'] ) ); ?></h6>
					<small class="text-body-secondary"><?php esc_html_e( 'Active sessions on your account', 'hubu-panel' ); ?></small>
				</div>
			</div>
			<p class="small mb-6"><?php esc_html_e( 'Use a strong, unique password and review your profile information regularly to keep your account protected.', 'hubu-panel' ); ?></p>
			<a class="btn btn-label-primary w-100 mt-auto" href="<?php echo esc_url( $security['url'] ); ?>">
				<?php esc_html_e( 'Manage security', 'hubu-panel' ); ?>
			</a>
		</div>
	</div>
</div>

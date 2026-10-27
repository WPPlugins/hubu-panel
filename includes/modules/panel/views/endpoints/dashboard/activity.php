<?php

/**
 * Dashboard recent activity box
 *
 * Timeline of the user's latest comments on the site.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/dashboard/activity.php.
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


$colors = [ 'primary', 'success', 'info', 'warning' ];
?>

<div class="col-12 col-xl-8">
	<div class="card h-100">
		<div class="card-header">
			<h5 class="card-title mb-0 d-flex align-items-center">
				<i class="icon-base ti tabler-list-details me-3"></i><?php esc_html_e( 'Recent activity', 'hubu-panel' ); ?>
			</h5>
		</div>
		<div class="card-body">
			<?php if ( empty( $dashboard->activity ) ) : ?>
				<div class="text-center py-6">
					<div class="avatar avatar-lg mx-auto mb-4">
						<span class="avatar-initial rounded-circle bg-label-secondary">
							<i class="icon-base ti tabler-message-dots icon-28px"></i>
						</span>
					</div>
					<h6 class="mb-1"><?php esc_html_e( 'No activity yet', 'hubu-panel' ); ?></h6>
					<p class="mb-0 text-body-secondary"><?php esc_html_e( 'Your comments and interactions on the site will show up here.', 'hubu-panel' ); ?></p>
				</div>
			<?php else : ?>
				<ul class="timeline mb-0">
					<?php foreach ( (array) $dashboard->activity as $index => $item ) : ?>
						<li class="timeline-item timeline-item-transparent">
							<span class="timeline-point timeline-point-<?php echo esc_attr( $colors[ $index % count( $colors ) ] ); ?>"></span>
							<div class="timeline-event">
								<div class="timeline-header mb-3">
									<h6 class="mb-0"><?php echo esc_html( $item['title'] ); ?></h6>
									<small class="text-body-secondary"><?php echo esc_html( $item['time'] ); ?></small>
								</div>
								<?php if ( ! empty( $item['excerpt'] ) ) : ?>
									<p class="mb-2"><?php echo esc_html( $item['excerpt'] ); ?></p>
								<?php endif; ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
	</div>
</div>

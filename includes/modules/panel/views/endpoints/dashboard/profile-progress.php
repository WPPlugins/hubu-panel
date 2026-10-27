<?php

/**
 * Dashboard profile completeness box
 *
 * Progress card showing how complete the user profile is, with an
 * actionable checklist linking to the account endpoint.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/dashboard/profile-progress.php.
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


$profile = $dashboard->profile;
?>

<div class="col-12 col-md-6 col-xl-4">
	<div class="card h-100">
		<div class="card-header d-flex justify-content-between">
			<div class="card-title mb-0">
				<h5 class="mb-1"><?php esc_html_e( 'Profile completeness', 'hubu-panel' ); ?></h5>
				<p class="card-subtitle">
					<?php
					/* translators: %s: completed percentage */
					printf( esc_html__( '%s%% completed', 'hubu-panel' ), esc_html( number_format_i18n( $profile['percent'] ) ) );
					?>
				</p>
			</div>
			<div class="avatar flex-shrink-0">
				<span class="avatar-initial rounded bg-label-primary">
					<i class="icon-base ti tabler-user-check icon-28px"></i>
				</span>
			</div>
		</div>
		<div class="card-body">
			<div class="progress bg-label-primary mb-6" style="height: 6px">
				<div class="progress-bar" role="progressbar" style="width: <?php echo esc_attr( $profile['percent'] ); ?>%" aria-valuenow="<?php echo esc_attr( $profile['percent'] ); ?>" aria-valuemin="0" aria-valuemax="100"></div>
			</div>
			<ul class="list-unstyled mb-0">
				<?php foreach ( (array) $profile['items'] as $item ) : ?>
					<li class="d-flex align-items-center justify-content-between mb-4">
						<span class="d-flex align-items-center">
							<?php if ( $item['done'] ) : ?>
								<i class="icon-base ti tabler-circle-check icon-md text-success me-2"></i>
							<?php else : ?>
								<i class="icon-base ti tabler-circle icon-md text-body-secondary me-2"></i>
							<?php endif; ?>
							<span><?php echo esc_html( $item['label'] ); ?></span>
						</span>
						<?php if ( $item['done'] ) : ?>
							<span class="badge bg-label-success"><?php esc_html_e( 'Done', 'hubu-panel' ); ?></span>
						<?php else : ?>
							<a class="badge bg-label-secondary" href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'Complete', 'hubu-panel' ); ?></a>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
</div>

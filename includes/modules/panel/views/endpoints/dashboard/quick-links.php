<?php

/**
 * Dashboard quick access box
 *
 * List of shortcut links to the most useful panel destinations.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/dashboard/quick-links.php.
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
?>


<div class="col-12 col-md-6 col-xl-4">
	<div class="card h-100">
		<div class="card-header">
			<h5 class="card-title mb-0"><?php esc_html_e( 'Quick access', 'hubu-panel' ); ?></h5>
		</div>
		<div class="card-body">
			<ul class="list-unstyled mb-0">
				<?php $count = count( (array) $dashboard->links ); ?>
				<?php foreach ( (array) $dashboard->links as $index => $link ) : ?>
					<li class="<?php echo $index + 1 < $count ? 'mb-6' : ''; ?>">
						<a class="d-flex align-items-center" href="<?php echo esc_url( $link['url'] ); ?>">
							<div class="badge bg-label-<?php echo esc_attr( $link['color'] ); ?> rounded p-2 me-4">
								<i class="icon-base ti <?php echo esc_attr( $link['icon'] ); ?> icon-md"></i>
							</div>
							<div class="me-2">
								<h6 class="mb-0"><?php echo esc_html( $link['label'] ); ?></h6>
								<small class="text-body"><?php echo esc_html( $link['desc'] ); ?></small>
							</div>
							<i class="icon-base ti tabler-chevron-right icon-sm text-body-secondary ms-auto scaleX-n1-rtl"></i>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
</div>

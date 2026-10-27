<?php

/**
 * Dashboard account overview box
 *
 * Icon list of the key account details.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/dashboard/overview.php.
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
		<div class="card-header d-flex align-items-center">
			<h5 class="card-title mb-0"><?php esc_html_e( 'Account overview', 'hubu-panel' ); ?></h5>
			<div class="card-header-elements ms-auto">
				<a class="btn btn-icon btn-text-secondary rounded-pill" href="<?php echo esc_url( $dashboard->profile['url'] ); ?>" aria-label="<?php esc_attr_e( 'Edit profile', 'hubu-panel' ); ?>">
					<i class="icon-base ti tabler-edit icon-md"></i>
				</a>
			</div>
		</div>
		<div class="card-body">
			<ul class="list-unstyled mb-0">
				<?php $count = count( (array) $dashboard->overview ); ?>
				<?php foreach ( (array) $dashboard->overview as $index => $item ) : ?>
					<li class="d-flex align-items-center <?php echo $index + 1 < $count ? 'mb-4' : ''; ?>">
						<i class="icon-base ti <?php echo esc_attr( $item['icon'] ); ?> icon-lg"></i>
						<span class="fw-medium mx-2"><?php echo esc_html( $item['label'] ); ?>:</span>
						<span class="text-truncate"><?php echo esc_html( $item['value'] ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		</div>
	</div>
</div>

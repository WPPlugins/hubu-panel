<?php

/**
 * Dashboard welcome box
 *
 * Compact greeting bar with the user avatar and account mini statistics.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/dashboard/welcome.php.
 *
 * @package Hubu\Templates
 * @version 3.4.0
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


<div class="col-12">
	<div class="card">
		<div class="card-body d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-6">
			<div class="d-flex align-items-center">
				<div class="avatar avatar-lg me-4 flex-shrink-0">
					<?php if ( '' !== (string) $dashboard->avatar ) : ?>
						<img src="<?php echo esc_url( $dashboard->avatar ); ?>" alt="<?php echo esc_attr( $dashboard->user->display_name ); ?>" class="rounded-circle">
					<?php else : ?>
						<?php
						/*
						 * No URL the template may escape — the generated fallback is an
						 * inline SVG data URI and esc_url() strips the `data:` scheme.
						 * Draw the theme's own initials badge rather than an <img> with
						 * an empty src.
						 */
						?>
						<span
							class="avatar-initial rounded-circle"
							style="background-color: hsl(<?php echo esc_attr( (string) ( $dashboard->avatar_badge['hue'] ?? 0 ) ); ?> 62% 46%)"
							role="img"
							aria-label="<?php echo esc_attr( $dashboard->user->display_name ); ?>">
							<?php echo esc_html( $dashboard->avatar_badge['initials'] ?? '' ); ?>
						</span>
					<?php endif; ?>
				</div>
				<div>
					<h5 class="mb-1"><?php esc_html_e( 'Welcome back,', 'hubu-panel' ); ?><span class="h4"> <?php echo esc_html( $dashboard->user->display_name ); ?> 👋🏻</span></h5>
					<p class="mb-0 text-body-secondary"><?php echo esc_html( $dashboard->welcome_text ); ?></p>
				</div>
			</div>
			<?php if ( $dashboard->show_stats && ! empty( $dashboard->stats ) ) : ?>
				<div class="d-flex align-items-center flex-wrap gap-6">
					<?php foreach ( (array) $dashboard->stats as $stat ) : ?>
						<div class="d-flex align-items-center">
							<div class="avatar flex-shrink-0 me-3">
								<span class="avatar-initial rounded bg-label-<?php echo esc_attr( $stat['color'] ); ?>">
									<i class="icon-base ti <?php echo esc_attr( $stat['icon'] ); ?> icon-28px"></i>
								</span>
							</div>
							<div>
								<h6 class="mb-0"><?php echo esc_html( $stat['value'] ); ?></h6>
								<small class="text-body-secondary"><?php echo esc_html( $stat['label'] ); ?></small>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>

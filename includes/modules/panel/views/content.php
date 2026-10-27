<?php
/**
 * Content
 *
 * Show content on the panel page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/content.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 0.9.0
 */

defined( 'ABSPATH' ) || exit; ?>
<?php do_action( 'hubu/panel/before_content_view' ); ?>
	<!-- Content wrapper -->
	<div class="content-wrapper">
		<!-- Content -->
		<div class="<?php echo esc_attr( apply_filters( 'hubu/panel/container_class', 'container-fluid' ) ); ?> flex-grow-1 container-p-y">
			<?php do_action( 'hubu/panel/before_content' ); ?>
			<?php do_action( 'hubu/panel/content' ); ?>
			<?php do_action( 'hubu/panel/after_content' ); ?>
		</div>
		<!-- / Content -->
	</div>
	<!-- Content wrapper -->
<?php do_action( 'hubu/panel/after_content_view' ); ?>

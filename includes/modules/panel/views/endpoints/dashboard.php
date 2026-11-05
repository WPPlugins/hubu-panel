<?php

/**
 * Dashboard endpoint content
 *
 * Show content of dashboard endpoint on the page page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/dashboard.php.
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


<?php do_action( 'hubu/panel/dashboard/before_boxes' ); ?>
<div class="row g-6">
	<?php foreach ( (array) $dashboard->boxes as $box ) : ?>
		<?php
		/**
		 * Render a dashboard box from outside this plugin.
		 *
		 * A box shipped by an extension has its partial in that extension, not
		 * here, so this gives it the chance to render the slug through its own
		 * template loader. Echo the box and return true to claim the slug;
		 * return false (the default) to let the loader below handle it.
		 *
		 * Keeping the claim inside this one loop is what lets extension boxes
		 * be ordered among the built-in ones instead of only before or after
		 * them.
		 *
		 * @since 1.0.0
		 *
		 * @param bool   $handled   Whether something already rendered this box.
		 * @param string $box       The box slug.
		 * @param object $dashboard The dashboard template data.
		 */
		if ( apply_filters( 'hubu/panel/dashboard/render_box', false, $box, $dashboard ) ) {
			continue;
		}

		$dashboard->loader->get_template_part( 'dashboard/' . sanitize_file_name( $box ) );
		?>
	<?php endforeach; ?>
</div>
<?php do_action( 'hubu/panel/dashboard/after_boxes' ); ?>

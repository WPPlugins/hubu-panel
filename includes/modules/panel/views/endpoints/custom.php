<?php
/**
 * Custom endpoint content
 *
 * Show content of custom endpoint on the page page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/custom.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * `$endpoint->content` arrives already rendered (autop, oEmbed, shortcodes) by
 * Frontend::render_endpoint_content(); this template only prints it.
 *
 * @package Hubu\Templates
 * @version 1.0.0
 */

use Hubu\Helpers\Kses;

defined( 'ABSPATH' ) || exit; ?>
<!-- custom page -->
<div class="card">
	<div class="card-body">
		<?php echo wp_kses( $endpoint->content, Kses::endpoint_content() ); ?>
	</div>
</div>
<!--/ custom page -->

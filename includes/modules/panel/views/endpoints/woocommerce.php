<?php
/**
 * Woocommerce endpoint content
 *
 * Show content of woocommerce endpoints on the panel page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/woocommerce.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 3.5.0
 */
defined( 'ABSPATH' ) || exit;

/**
 * Above the content of a WooCommerce endpoint rendered inside the panel.
 *
 * An extension that wants to introduce a WooCommerce endpoint — a statistics
 * row over the orders table, a banner over downloads — hangs it here rather
 * than filtering WooCommerce's own per-endpoint action, which would put it
 * inside this card instead of above it.
 *
 * `$woo->endpoint` is the endpoint key ('orders', 'downloads', …), so a
 * listener can answer for one endpoint and ignore the rest.
 *
 * @since 3.5.0
 *
 * @param object $woo The endpoint template data: endpoint, value, notices.
 */
do_action( 'hubu/panel/woocommerce/before_endpoint', $woo );
?>
<!-- custom page -->
<div class="card woocommerce">
	<div class="card-body woocommerce-MyAccount-content">
		<?php
		wc_set_notices( $woo->notices );
		wc_print_notices();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own per-endpoint action. The endpoint slug is WooCommerce's, and gateways/extensions render their My Account content on exactly this name.
		do_action( 'woocommerce_account_' . $woo->endpoint . '_endpoint', $woo->value );
		?>
	</div>
</div>
<!--/ custom page -->
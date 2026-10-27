<?php
/**
 * Footer
 *
 * Footer section of the panel page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/footer.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 1.0.0
 */

use Hubu\Helper;

defined( 'ABSPATH' ) || exit; ?>

<?php do_action( 'hubu/panel/before_footer' ); ?>
<!-- Footer -->
<footer class="content-footer footer bg-footer-theme">
	<div class="<?php echo esc_attr( apply_filters( 'hubu/panel/container_class', 'container-fluid' ) ); ?>">
		<div
				class="footer-container d-flex align-items-center justify-content-between py-2 flex-md-row flex-column">
			<div class="text-muted">
				&copy; <?php echo esc_html( wp_date( 'Y' ) ); ?>
					<?php // Admins routinely put a link in the copyright line, so kses rather than esc_html. ?>
					<?php echo wp_kses_post( Helper::get_settings( 'general.panel_footer_copyright', get_bloginfo( 'name' ) ) ); ?>
			</div>
			<?php // Opt-in only (Panel › Footer): a credit link on the public site needs the owner's consent. ?>
			<?php if ( Helper::get_settings( 'general.panel_footer_credit_enabled', false ) ) : ?>
				<div class="d-none d-lg-inline-block text-muted">
					<?php
					printf(
						/* translators: %s: link to the Hubu website, with "Hubu" as the anchor text. */
						esc_html__( 'Powered by %s', 'hubu-panel' ),
						'<a href="' . esc_url( 'https://hubu.pro/' ) . '" target="_blank" rel="noopener" class="footer-link text-primary">' . esc_html__( 'Hubu', 'hubu-panel' ) . '</a>'
					);
					?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</footer>
<!-- / Footer -->
<div class="content-backdrop fade"></div>
<?php do_action( 'hubu/panel/after_footer' ); ?>

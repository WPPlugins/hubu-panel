<?php
/**
 * Forgot password
 *
 * Forgot password section of the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/forgot-password.php.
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

use MyThemeShop\Helpers\Param;
use Hubu\Authentication\Auth_Common;
use Hubu\Helper;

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

<!-- Forgot Password basic -->
<?php
if ( ! empty( Param::get( 'step' ) ) && Param::get( 'step' ) == 'check-email' ) {
	$auth->template->get_template_part( 'forgot-check-email' );
	return;
}
?>
<!-- Logo -->
<?php $logo = Helper::get_settings( 'general.auth_basic_logo', [] ); ?>
<?php if ( ! empty( $logo ) ) : ?>
	<div class="app-brand justify-content-center mb-6 mt-2">
		<a href="<?php echo esc_url( $logo['link']['url'] ); ?>" class="app-brand-link gap-2">
					<span class="app-brand-logo">
				<img src="<?php echo esc_url( $logo['logo']['url'] ); ?>"
					alt="<?php echo esc_attr( $logo['logo']['alt'] ); ?>"
					width="<?php echo esc_attr( $logo['logo']['width'] ); ?>"
					height="<?php echo esc_attr( $logo['logo']['height'] ); ?>">
					</span>
			<span class="app-brand-text demo text-body fw-bold"><?php echo esc_html( $logo['text'] ); ?></span>
		</a>
	</div>
<?php endif; ?>
<!-- /Logo -->

<?php $tab = Helper::get_settings( 'general.auth_basic_tabs', [] ); ?>
<?php if ( ! empty( $tab ) ) : ?>
	<h4 class="mb-1 pt-2"><?php echo esc_html( $tab['forgot_title'] ); ?></h4>
	<p class="mb-4"><?php echo esc_html( $tab['forgot_subtitle'] ); ?></p>
<?php endif; ?>
<div class="alert d-none" role="alert">
	<div class="alert-body"></div>
</div>
<form class="auth-forgot-password-form mb-6" action="" method="POST" id="hubu-forgot-form">
	<?php
	foreach ( $auth->forgot['fields'] as $field ) {
		$auth->template->set_template_data( Auth_Common::field_view( $field ), 'field' )->get_template_part( 'fields/' . $field['type'] );
	}
	?>
	<button class="btn btn-primary d-grid w-100"
			tabindex="2"><?php esc_html_e( 'Reset password', 'hubu-panel' ); ?></button>
</form>
<div class="text-center">
	<a href="<?php echo esc_url( $auth->url ); ?>" class="d-flex align-items-center justify-content-center">
		<i class="ti tabler-chevron-left scaleX-n1-rtl"></i>
		<?php esc_html_e( 'Back to login', 'hubu-panel' ); ?>
	</a>
</div>
<!-- /Forgot Password basic -->
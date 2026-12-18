<?php
/**
 * Reset password
 *
 * Reset password section of the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/reset-password.php.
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

use Hubu\Authentication\Auth_Common;
use Hubu\Authentication\Frontend\Auth_Page_Guard;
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

<!-- Reset Password basic -->
<!-- Logo -->
<?php $logo = Helper::get_settings( 'general.auth_basic_logo', [] ); ?>
<?php if ( ! empty( $logo ) ) : ?>
	<div class="app-brand justify-content-center mb-6 mt-2">
		<a href="<?php echo esc_url( $logo['link']['url'] ); ?>" class="app-brand-link gap-2">
				<span class="app-brand-logo">
					<img src="<?php echo esc_url( $logo['logo']['url'] ); ?>"
						alt="<?php echo esc_attr( $logo['logo']['alt'] ); ?>"
						style="<?php echo esc_attr( \Hubu\Authentication\Auth_Common::logo_style( $logo ) ); ?>">
				</span>
			<span class="app-brand-text demo text-body fw-bold ms-1"><?php echo esc_html( $logo['text'] ); ?></span>
		</a>
	</div>
<?php endif; ?>
<!-- /Logo -->
<?php $tab = Helper::get_settings( 'general.auth_basic_tabs', [] ); ?>
<?php if ( ! empty( $tab ) ) : ?>
	<h4 class="mb-1 pt-2"><?php echo esc_html( $tab['reset_title'] ); ?></h4>
	<p class="mb-4"><?php echo esc_html( $tab['reset_subtitle'] ); ?></p>
<?php endif; ?>
<div class="alert d-none" role="alert">
	<div class="alert-body"></div>
</div>
<form class="auth-reset-password-form mt-2 mb-6" action="" method="POST" id="hubu-reset-form">
	<div class="mb-3 form-password-toggle">
		<?php
		foreach ( Auth_Common::get_reset_form_fields() as $field ) {
			$auth->template->set_template_data( Auth_Common::field_view( $field ), 'field' )->get_template_part( 'fields/' . $field['type'] );
		}
		?>
	</div>
	<?php
	// Carried from the reset link to the REST request, which validates both.
	// The link's key is moved out of the address into a cookie before this
	// page renders (audit FA-07), so it is read back through the guard.
	$reset = Auth_Page_Guard::reset_credentials();
	?>
	<input type="hidden" name="token" value="<?php echo esc_attr( $reset['key'] ); ?>">
	<input type="hidden" name="user" value="<?php echo esc_attr( $reset['user'] ); ?>">
	<button type="submit"
			class="btn btn-primary d-grid w-100 mb-3"
			tabindex="3"><?php esc_html_e( 'Set new Password', 'hubu-panel' ); ?></button>
</form>
<p class="text-center">
	<a href="<?php echo esc_url( $auth->url ); ?>"> <i
				class="ti tabler-chevron-left scaleX-n1-rtl"></i><?php esc_html_e( 'Back to login', 'hubu-panel' ); ?></a>
</p>
<!-- /Reset Password basic -->
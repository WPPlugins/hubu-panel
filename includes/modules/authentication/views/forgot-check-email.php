<?php
/**
 * Cech email for reset password link
 *
 * Check email message for reset password with email.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/forgot-check-email.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 3.2.0
 */

use Hubu\Helper;

use Hubu\Authentication\Auth_Common;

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

<!-- check email basic -->
<!-- Logo -->
<?php $logo = Helper::get_settings( 'general.auth_basic_logo', [] ); ?>
<?php if ( ! empty( $logo ) ) : ?>
	<div class="app-brand justify-content-center mb-4 mt-2">
		<a href="<?php echo esc_url( $logo['link']['url'] ); ?>" class="app-brand-link gap-2">
				<span class="app-brand-logo">
					<img src="<?php echo esc_url( $logo['logo']['url'] ); ?>"
						alt="<?php echo esc_attr( $logo['logo']['alt'] ); ?>"
						width="<?php echo esc_attr( $logo['logo']['width'] ); ?>"
						height="<?php echo esc_attr( $logo['logo']['height'] ); ?>">
				</span>
			<span class="app-brand-text demo text-body fw-bold ms-1"><?php echo esc_html( $logo['text'] ); ?></span>
		</a>
	</div>
<?php endif; ?>
<!-- /Logo -->
<?php $tab = Helper::get_settings( 'general.auth_basic_tabs', [] ); ?>
<?php if ( ! empty( $tab ) ) : ?>
	<h4 class="mb-1 pt-2"><?php echo esc_html( $tab['forgot_check_email_title'] ); ?></h4>
	<p class="text-start mb-4">
		<?php echo nl2br( esc_html( $tab['forgot_check_email_subtitle'] ) ); ?>
	</p>
<?php endif; ?>
<a class="btn btn-primary w-100 mb-3"
	href="<?php echo esc_url( $auth->url ); ?>"> <?php esc_html_e( 'Take me to login', 'hubu-panel' ); ?> </a>
<p class="text-center mb-0">
	<?php esc_html_e( 'Didn\'t get the mail?', 'hubu-panel' ); ?>
	<a href="<?php echo esc_url( Auth_Common::get_endpoint_url( 'forgot-password' ) ); ?>"> <?php esc_html_e( 'Request again', 'hubu-panel' ); ?> </a>
</p>
<!-- / check email basic -->
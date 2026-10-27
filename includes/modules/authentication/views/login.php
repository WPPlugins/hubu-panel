<?php

/**
 * Login
 *
 * Login as default section of the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/login.php.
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

<!-- Login basic -->
<?php do_action( 'hubu/auth/before_login_form' ); ?>
<!-- Logo -->
<div class="app-brand justify-content-center mb-6">
	<?php $logo = Helper::get_settings( 'general.auth_basic_logo', [] ); ?>
	<?php if ( ! empty( $logo ) ) : ?>
		<a href="<?php echo esc_url( $logo['link']['url'] ); ?>"
			class="app-brand-link">
			<span class="app-brand-logo demo">
				<img src="<?php echo esc_url( $logo['logo']['url'] ); ?>"
					alt="<?php echo esc_attr( $logo['logo']['alt'] ); ?>"
					width="<?php echo esc_attr( $logo['logo']['width'] ); ?>"
					height="<?php echo esc_attr( $logo['logo']['height'] ); ?>">
			</span>
			<span class="app-brand-text demo text-heading fw-bold"><?php echo esc_html( $logo['text'] ); ?></span>
		</a>
	<?php endif; ?>
</div>
<!-- /Logo -->
<?php $tab = Helper::get_settings( 'general.auth_basic_tabs', [] ); ?>
<?php if ( ! empty( $tab ) ) : ?>
	<h4 class="mb-1 text-center"><?php echo esc_html( $tab['login_title'] ); ?></h4>
	<p class="mb-6"><?php echo esc_html( $tab['login_subtitle'] ); ?></p>
<?php endif; ?>
<div class="alert d-none" role="alert"></div>
<form class="hubu-form auth-login-form mb-6" action="" method="POST" id="hubu-login-form" novalidate="novalidate">
	<?php do_action( 'hubu/auth/login_form_start' ); ?>
	<?php
	foreach ( $auth->login['fields'] as $field ) {
		$auth->template->set_template_data( Auth_Common::field_view( $field ), 'field' )->get_template_part( 'fields/' . $field['type'] );
	}
	?>
	<?php foreach ( $auth->login['buttons'] as $button ) : ?>
		<button type="<?php echo esc_attr( $button['type'] ); ?>"
			class="btn btn-<?php echo esc_attr( $button['color'] ); ?> mb-3 d-grid w-100 <?php echo esc_attr( $button['class'] ); ?>"
			id="<?php echo esc_attr( $button['id'] ); ?>"><?php echo esc_html( $button['text'] ); ?></button>
	<?php endforeach; ?>
	<?php do_action( 'hubu/auth/login_form_end' ); ?>
</form>
<?php // No invitation to sign up on a site that has closed signups. ?>
<?php if ( Auth_Common::registration_is_open() ) : ?>
<p class="text-center">
	<span><?php esc_html_e( 'New on our site?', 'hubu-panel' ); ?></span>
	<a href="<?php echo esc_url( Auth_Common::get_endpoint_url( 'register' ) ); ?>">
		<span><?php esc_html_e( 'Create an account', 'hubu-panel' ); ?></span>
	</a>
</p>
<?php endif; ?>

<?php do_action( 'hubu/auth/after_login_form' ); ?>
<!-- /Login basic -->
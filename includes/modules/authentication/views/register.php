<?php
/**
 * Register
 *
 * Register section of the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/register.php.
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

<!-- Register basic -->
<?php do_action( 'hubu/auth/before_register_form' ); ?>
<!-- Logo -->
<div class="app-brand justify-content-center mb-4 mt-2">
	<?php $logo = Helper::get_settings( 'general.auth_basic_logo', [] ); ?>
	<?php if ( ! empty( $logo ) ) : ?>
		<a href="<?php echo esc_url( $logo['link']['url'] ); ?>" class="app-brand-link gap-2">
			<span class="app-brand-logo">
			<img src="<?php echo esc_url( $logo['logo']['url'] ); ?>" alt="<?php echo esc_attr( $logo['logo']['alt'] ); ?>"
				width="<?php echo esc_attr( $logo['logo']['width'] ); ?>"
				height="<?php echo esc_attr( $logo['logo']['height'] ); ?>">
				</span>
			<span class="app-brand-text demo text-body fw-bold ms-1"><?php echo esc_html( $logo['text'] ); ?></span>
		</a>
	<?php endif; ?>
</div>
<!-- /Logo -->
<?php $tab = Helper::get_settings( 'general.auth_basic_tabs', [] ); ?>
<?php if ( ! empty( $tab ) ) : ?>
	<h4 class="mb-1 pt-2 text-center"><?php echo esc_html( $tab['register_title'] ); ?></h4>
	<p class="mb-4"><?php echo esc_html( $tab['register_subtitle'] ); ?></p>
<?php endif; ?>
<?php
/*
 * Registration closed: say so instead of rendering a form that the handler
 * will refuse. This is COURTESY, not the gate -- `Register_Handler::handle()`
 * and `Pro_Register_Handler::handle()` are what actually stop an account being
 * created, and they stop it whatever this file (or a theme's copy of it) does.
 *
 * The endpoint itself stays registered. Removing `register` from
 * `Query::default_query_vars()` when the switch is off would change the
 * rewrite rules every time an admin toggles it, and hand the self-heal in
 * `wp_loaded` a moving target -- a 404 on /register is a worse answer than
 * this one anyway.
 */
if ( ! Auth_Common::registration_is_open() ) :
	?>
	<div class="alert alert-warning" role="alert">
		<?php esc_html_e( 'This site is not accepting new accounts at the moment.', 'hubu-panel' ); ?>
	</div>
	<p class="text-center">
		<a href="<?php echo esc_url( $auth->url ); ?>">
			<span><?php esc_html_e( 'Sign in instead', 'hubu-panel' ); ?></span>
		</a>
	</p>
	<?php
	do_action( 'hubu/auth/after_register_form' );
	return;
endif;
?>
<div class="alert d-none" role="alert">
</div>
<form class="auth-register-form mb-6" action="" method="POST" id="hubu-register-form" novalidate="novalidate">
	<?php do_action( 'hubu/auth/register_form_start' ); ?>
	<?php
	$preData = $auth->posts;
	foreach ( $auth->register['fields'] as $field ) {
		if ( ! empty( $preData ) && isset( $preData[ $field['name'] ] ) ) {
			$field['value'] = $preData[ $field['name'] ];
			unset( $preData[ $field['name'] ] );
		}
		$auth->template->set_template_data( Auth_Common::field_view( $field ), 'field' )->get_template_part( 'fields/' . $field['type'] );
	}
	?>
	<?php if ( ! empty( $preData ) ) : ?>
		<?php foreach ( $preData as $name => $value ) : ?>
			<?php if ( is_array( $value ) ) : ?>
				<?php foreach ( $value as $key => $val ) : ?>
					<input type="hidden" name="<?php echo esc_attr( $name . '[' . $key . ']' ); ?>"
							value="<?php echo esc_attr( $val ); ?>">
				<?php endforeach; ?>
			<?php else : ?>
				<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
			<?php endif; ?>
		<?php endforeach; ?>
	<?php endif; ?>
	<button class="btn btn-primary d-grid w-100" tabindex="5"><?php esc_html_e( 'Sign up', 'hubu-panel' ); ?></button>
	<?php do_action( 'hubu/auth/register_form_end' ); ?>
</form>

<p class="text-center">
	<span><?php esc_html_e( 'Already have an account?', 'hubu-panel' ); ?></span>
	<a href="<?php echo esc_url( $auth->url ); ?>">
		<span><?php esc_html_e( 'Sign in instead', 'hubu-panel' ); ?></span>
	</a>
</p>
<?php do_action( 'hubu/auth/after_register_form' ); ?>
<!-- /Register basic -->

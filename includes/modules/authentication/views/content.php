<?php
/**
 * Content
 *
 * Content section of the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/content.php.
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
<div class="container-xxl">
	<div class="authentication-wrapper authentication-basic container-p-y">
		<div class="authentication-inner py-4">
			<div class="card">
				<div class="card-body">
					<?php
					switch ( $auth->current_tab ) {
						case $auth->tabs['register']:
							$auth->template->get_template_part( 'register' );
							break;
						case $auth->tabs['forgot-password']:
							$auth->template->get_template_part( 'forgot-password' );
							break;
						case $auth->tabs['reset-password']:
							$auth->template->get_template_part( 'reset-password' );
							break;
						case $auth->tabs['two-steps']:
							$auth->template->get_template_part( 'two-steps' );
							break;
						case $auth->tabs['verify-email']:
							$auth->template->get_template_part( 'verify-email' );
							break;
						case $auth->tabs['login']:
						default:
							$auth->template->get_template_part( 'login' );
					}
					?>
				</div>
			</div>
			<?php
			/**
			 * Under the sign-in card (the language picker for visitors).
			 *
			 * @since 1.1.0
			 */
			do_action( 'hubu/auth/after_card' );
			?>
		</div>
	</div>
</div>

<?php

/**
 * Password field
 *
 * Password field template for using on the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/fields/password.php.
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
use Hubu\Authentication\Auth_Common;

defined( 'ABSPATH' ) || exit; ?>
<div class="hubu-input mb-6 form-password-toggle <?php echo esc_attr( $field->class ); ?>">
	<div class="d-flex justify-content-between">
		<label for="<?php echo esc_html( $field->name ); ?>"
			class="form-label"><?php echo esc_html( $field->label ); ?>
		</label>
		<?php if ( $field->forgot ?? false ) : ?>
			<a href="<?php echo esc_url( Auth_Common::get_endpoint_url( 'forgot-password' ) ); ?>" id="forgot-password-btn">
				<small><?php esc_html_e( 'Forgot Password?', 'hubu-panel' ); ?></small>
			</a>
		<?php endif; ?>
	</div>
	<div class="input-group input-group-merge">
		<input type="password"
			class="form-control"
			id="<?php echo esc_attr( $field->name ); ?>"
			name="<?php echo esc_attr( $field->name ); ?>"
			placeholder="<?php echo esc_attr( $field->placeholder ); ?>"
			<?php if ( ! empty( $field->maxlength ) && $field->maxlength >= 1 ) : ?>
			maxlength="<?php echo esc_attr( $field->maxlength ); ?>"
			<?php endif; ?>
			<?php if ( ! empty( $field->minlength ) && $field->minlength >= 1 ) : ?>
			minlength="<?php echo esc_attr( $field->minlength ); ?>"
			<?php endif; ?>
			<?php echo esc_attr( $field->required ); ?>
			aria-label="<?php echo esc_html( $field->label ); ?>"
			<?php if ( ! empty( $field->tabindex ) ) : ?>
			tabindex="<?php echo esc_attr( $field->tabindex ); ?>"
			<?php endif; ?>
			<?php if ( isset( $field->equalTo ) ) : ?>
			equalTo="#<?php echo esc_attr( $field->equalTo ); ?>"
			<?php endif; ?>
			<?php if ( isset( $field->disable ) ) : ?>
			disabled
			<?php endif; ?>
			<?php if ( isset( $field->autofocus ) ) : ?>
			autofocus
			<?php endif; ?>
			autocomplete />
		<span class="input-group-text cursor-pointer"><i class="icon-base ti tabler-eye-off"></i></span>
	</div>
	<div class="invalid-feedback"></div>
</div>
<?php if ( isset( $field->confirm ) && $field->confirm ) : ?>
	<div class="hubu-input mb-6 form-password-toggle <?php echo esc_attr( $field->class ); ?>">
		<div class="d-flex justify-content-between">
			<label for="confirm-<?php echo esc_html( $field->name ); ?>"
				class="form-label"><?php echo esc_html( $field->confirm_label ); ?>
			</label>
		</div>
		<div class="input-group input-group-merge">
			<input type="password"
				class="form-control"
				id="confirm-<?php echo esc_attr( $field->name ); ?>"
				name="confirm-<?php echo esc_attr( $field->name ); ?>"
				placeholder="<?php echo esc_attr( $field->confirm_placeholder ); ?>"
				<?php echo esc_attr( $field->required ); ?>
				aria-label="<?php echo esc_html( $field->confirm_label ); ?>"
				<?php if ( ! empty( $field->tabindex ) ) : ?>
				tabindex="<?php echo esc_attr( $field->tabindex + 1 ); ?>"
				<?php endif; ?>
				<?php echo esc_attr( $field->required ); ?>
				equalTo="#<?php echo esc_attr( $field->name ); ?>"
				<?php if ( isset( $field->disable ) ) : ?>
				disabled
				<?php endif; ?>
				<?php if ( isset( $field->autofocus ) ) : ?>
				autofocus
				<?php endif; ?> />
			<span class="input-group-text cursor-pointer"><i class="icon-base ti tabler-eye-off"></i></span>
		</div>
		<div class="invalid-feedback"></div>
	</div>
<?php endif; ?>
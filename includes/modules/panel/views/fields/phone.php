<?php
/**
 * Phone field
 *
 * Text field template for using on the panel page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/fields/phone.php.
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
<div class="<?php echo esc_attr( $field->class ); ?>">
	<label for="phone"
			class="form-label"><?php echo esc_html( $field->label ); ?>
	</label>
	<input type="tel"
			class="form-control"
			id="phone-number"
			name="phone"
			value="<?php echo esc_attr( $field->value ); ?>"
			<?php if ( ! empty( $field->placeholder ) ) : ?>
			placeholder="<?php echo esc_attr( $field->placeholder ); ?>"
		<?php endif; ?>
		<?php echo esc_attr( $field->required ); ?>
			aria-label="<?php echo esc_html( $field->label ); ?>"
		<?php if ( ! empty( $field->tabindex ) ) : ?>
			tabindex="<?php echo esc_attr( $field->tabindex ); ?>"
		<?php endif; ?>
		<?php if ( isset( $field->autofocus ) ) : ?>
			autofocus
		<?php endif; ?>
	/>
</div>

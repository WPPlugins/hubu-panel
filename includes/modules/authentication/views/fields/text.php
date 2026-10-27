<?php
/**
 * Text field
 *
 * Text field template for using on the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/fields/text.php.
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
<div class="hubu-input mb-6 <?php echo esc_attr( $field->class ?? '' ); ?>">
	<label for="<?php echo esc_html( $field->name ); ?>"
			class="form-label"><?php echo esc_html( $field->label ); ?>
	</label>
		<input type="text"
				class="form-control"
				id="<?php echo esc_attr( $field->name ); ?>"
				name="<?php echo esc_attr( $field->name ); ?>"
			<?php if ( ! empty( $field->value ) ) : ?>
				value="<?php echo esc_attr( $field->value ); ?>"
			<?php endif; ?>
			<?php if ( ! empty( $field->placeholder ) ) : ?>
				placeholder="<?php echo esc_attr( $field->placeholder ); ?>"
			<?php endif; ?>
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
			<?php if ( ! empty( $field->autofocus ) ) : ?>
				autofocus
			<?php endif; ?>
		/>
</div>

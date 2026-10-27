<?php
/**
 * Radio field
 *
 * radio field template for using on the auth page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/fields/radio.php.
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

	<label for="<?php echo esc_html( $field->name ); ?>"
			class="form-label d-block"><?php echo esc_html( $field->label ); ?>
	</label>
<?php foreach ( $field->options as $option ) : ?>
<div class="hubu-input mb-6 form-check form-check-inline <?php echo esc_attr( $field->class ); ?>">
		<label for="<?php echo esc_html( $option['value'] ); ?>"
				class="form-check-label"><?php echo esc_html( $option['text'] ); ?>
		</label>
		<input
				class="form-check-input"
				id="<?php echo esc_attr( $option['value'] ); ?>"
				name="<?php echo esc_attr( $field->name ); ?>"
				type="radio"
				value="<?php echo esc_attr( $option['value'] ); ?>"
			<?php echo esc_attr( $field->required ); ?>
			<?php if ( isset( $field->disable ) ) : ?>
				disabled
			<?php endif; ?>
				aria-label="<?php echo esc_html( $field->label ); ?>"
			<?php if ( ! empty( $field->tabindex ) ) : ?>
				tabindex="<?php echo esc_attr( $field->tabindex ); ?>"
			<?php endif; ?>
			<?php if ( isset( $field->autofocus ) ) : ?>
				autofocus
			<?php endif; ?>
		>

</div>
<?php endforeach; ?>
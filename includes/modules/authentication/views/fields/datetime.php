<?php
/**
 * Datetime field
 *
 * Date, date-and-time or time field template for using on the auth page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/fields/datetime.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;

/*
 * The browser's own pickers, so the field needs no script at all. A stored
 * "Y-m-d H:i" value is shown as datetime-local expects it ("Y-m-d\TH:i").
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template scope, see Hubu\Template_Loader.
$format     = $field->format ?? 'date';
$input_type = [
	'datetime' => 'datetime-local',
	'time'     => 'time',
][ $format ] ?? 'date';
$value      = (string) ( $field->value ?? '' );
if ( 'datetime-local' === $input_type ) {
	$value = str_replace( ' ', 'T', $value );
}
// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<div class="hubu-input mb-6 <?php echo esc_attr( $field->class ?? '' ); ?>">
	<label for="<?php echo esc_attr( $field->name ); ?>"
			class="form-label"><?php echo esc_html( $field->label ?? '' ); ?>
	</label>
	<input type="<?php echo esc_attr( $input_type ); ?>"
			class="form-control"
			id="<?php echo esc_attr( $field->name ); ?>"
			name="<?php echo esc_attr( $field->name ); ?>"
			value="<?php echo esc_attr( $value ); ?>"
		<?php if ( ! empty( $field->placeholder ) ) : ?>
			placeholder="<?php echo esc_attr( $field->placeholder ); ?>"
		<?php endif; ?>
		<?php echo esc_attr( $field->required ?? '' ); ?>
		<?php if ( ! empty( $field->disable ) ) : ?>
			disabled
		<?php endif; ?>
			aria-label="<?php echo esc_attr( $field->label ?? '' ); ?>"
		<?php if ( ! empty( $field->tabindex ) ) : ?>
			tabindex="<?php echo esc_attr( $field->tabindex ); ?>"
		<?php endif; ?>
		<?php if ( ! empty( $field->autofocus ) ) : ?>
			autofocus
		<?php endif; ?>
			/>
</div>

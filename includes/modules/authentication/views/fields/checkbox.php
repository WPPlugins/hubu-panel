<?php
/**
 * Checkbox field
 *
 * Checkbox field template for using on the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/fields/checkbox.php.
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

<?php if ( isset( $field->label ) ) : ?>
<label for="<?php echo esc_html( $field->name ); ?>"
		class="form-label d-block"><?php echo esc_html( $field->label ); ?>
</label>
<?php endif; ?>
<?php foreach ( $field->options as $option ) : ?>
	<div class="hubu-input mb-6 form-check form-check-inline <?php echo esc_attr( $field->class ); ?>">
		<label for="<?php echo esc_attr( $option['value'] ); ?>"
				<?php // Option labels legitimately carry links ("I agree to <a>terms</a>"), so kses rather than esc_html. ?>
				class="form-check-label"><?php echo wp_kses_post( $option['text'] ); ?>
		</label>
		<input
				class="form-check-input"
				id="<?php echo esc_attr( $option['value'] ); ?>"
				name="<?php echo esc_attr( $field->name ); ?>"
				type="checkbox"
				value="<?php echo esc_attr( $option['value'] ); ?>"
			<?php echo esc_attr( $field->required ); ?>
			<?php if ( isset( $field->disable ) ) : ?>
				disabled
			<?php endif; ?>
			<?php
			/*
			 * FINDING N-43. This read `$field->label` unguarded while the
			 * VISIBLE label eighteen lines up guards the same property with
			 * `isset()` -- so a field that legitimately has no group label
			 * printed "Undefined property: stdClass::$label" into the middle of
			 * this input's own attributes, on every render.
			 *
			 * `Auth_Common::get_login_form_fields()` builds the remember-me
			 * checkbox with no `label`, which is correct: a lone checkbox needs
			 * no group heading. The privacy-policy checkbox has none either.
			 *
			 * Worse than the warning: the checkbox had NO accessible name. An
			 * `aria-label` overrides the associated `<label>`, so a screen
			 * reader announced the warning text -- a PHP file path -- instead
			 * of "Remember Me". Guarded, the `<label for>` above provides the
			 * name, which is the more specific and correct one anyway.
			 */
			?>
			<?php if ( isset( $field->label ) ) : ?>
				aria-label="<?php echo esc_html( $field->label ); ?>"
			<?php endif; ?>
			<?php if ( ! empty( $field->tabindex ) ) : ?>
				tabindex="<?php echo esc_attr( $field->tabindex ); ?>"
			<?php endif; ?>
			<?php if ( isset( $field->autofocus ) ) : ?>
				autofocus
			<?php endif; ?>
		>
	</div>
<?php endforeach; ?>

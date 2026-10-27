<?php
/**
 * Tab field
 *
 * Tab field template for using on the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/fields/tab.php.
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

<ul class="nav nav-pills mb-6 nav-fill <?php echo esc_attr( $field->class ); ?>" role="tablist">
	<?php foreach ( $field->tabs as $tab ) : ?>
		<?php
		/*
		 * The `class` attribute closes here and nothing follows it.
		 *
		 * This line used to read `mb-sm-0"<?php echo esc_attr( $tab['active'] ); ?>">`,
		 * and `$tab['active']` is the BOOLEAN `$index == 0` that the `<button>`
		 * below already uses to pick `active`. So the active tab rendered
		 * `<li class="nav-item mb-1 mb-sm-0"1">` -- a stray `1` and a stray
		 * quote injected into the tag -- and the inactive ones rendered a bare
		 * `">`. Nothing read the value; it was an editing accident that made
		 * the markup invalid.
		 */
		?>
		<li class="nav-item mb-1 mb-sm-0">
			<button
					type="button"
					class="nav-link <?php echo $tab['active'] ? 'active' : ''; ?>"
					role="tab"
					data-bs-toggle="tab"
					data-bs-target="#<?php echo esc_attr( $tab['id'] ); ?>"
					aria-controls="<?php echo esc_attr( $tab['id'] ); ?>"
					aria-selected="true">
				<span class="d-none d-sm-inline-flex align-items-center">
					<i class="icon-base ti tabler-<?php echo esc_attr( $tab['icon'] ); ?> icon-sm me-1_5"></i><?php echo esc_html( $tab['name'] ); ?>
				</span>
				<i class="icon-base ti tabler-<?php echo esc_attr( $tab['icon'] ); ?> icon-sm d-sm-none"></i>
			</button>
		</li>
	<?php endforeach; ?>
</ul>
<div class="tab-content p-0 shadow-none">
	<?php foreach ( $field->tabs as $tab ) : ?>
		<div class="tab-pane fade <?php echo $tab['active'] ? 'show active' : ''; ?>" id="<?php echo esc_attr( $tab['id'] ); ?>"
			aria-labelledby="<?php echo esc_attr( $tab['id'] ); ?>" role="tabpanel">
			<?php
			foreach ( $tab['fields'] as $field ) {
				$auth->template->set_template_data( \Hubu\Authentication\Auth_Common::field_view( $field ), 'field' )->get_template_part( 'fields/' . $field['type'] );
			}
			?>
		</div>
	<?php endforeach; ?>
</div>

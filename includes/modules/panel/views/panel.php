<?php
/*
 * Template Name: UP Panel page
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


/**
 * Filter the layout marker classes on the panel <html> element.
 *
 * @param string[] $classes Layout classes (layout-wide, layout-navbar-fixed, …).
 */
$html_classes = apply_filters( 'hubu/panel/html_classes', [ 'layout-navbar-fixed', 'layout-menu-fixed', 'layout-wide' ] );

/**
 * Filter the attributes rendered on the panel <html> element.
 *
 * @param array $attributes Attribute name => value map (data-skin, data-bs-theme, …).
 */
$html_attributes = apply_filters(
	'hubu/panel/html_attributes',
	[
		'data-skin'          => 'default',
		'data-bs-theme'      => 'light',
		'data-assets-path'   => hubu()->plugin_url() . 'assets/',
		'data-template'      => 'vertical-menu-template-starter',
		// `dir` and `lang` come from language_attributes() above.
		'data-textdirection' => \Hubu\Core\I18n\Language_Switch::is_rtl() ? 'rtl' : 'ltr',
	]
); ?>
<!DOCTYPE html>
<html class="<?php echo esc_attr( implode( ' ', $html_classes ) ); ?>"
	<?php language_attributes(); ?>
	<?php
	foreach ( $html_attributes as $attribute => $value ) {
		printf( '%s="%s" ', esc_attr( $attribute ), esc_attr( $value ) );
	}
	?>
	>
<!-- BEGIN: Head-->

<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
	<meta http-equiv="X-UA-Compatible" content="IE=edge">
	<meta name="viewport"
		content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />
	<?php wp_head(); ?>

</head>
<!-- END: Head-->

<!-- BEGIN: Body-->

<body <?php body_class(); ?>>
	<?php wp_body_open(); // Must fire right after <body>: content printed here (e.g. the admin bar) must not become a flex item inside the layout containers. ?>
	<!-- Layout wrapper -->
	<div class="layout-wrapper layout-content-navbar">
		<div class="layout-container">
			<!-- BEGIN: Main Menu-->
			<?php $panel->template->get_template_part( 'side-menu' ); ?>
			<!-- END: Main Menu-->
			<div class="layout-page">
				<!-- BEGIN: Header-->
				<?php $panel->template->get_template_part( 'header' ); ?>
				<!-- END: Header-->

				<!-- BEGIN: Content-->
				<?php $panel->template->get_template_part( 'content' ); ?>
				<!-- END: Content-->

				<!-- BEGIN: Footer-->
				<?php $panel->template->get_template_part( 'footer' ); ?>
				<!-- END: Footer-->
			</div>
		</div>
		<!-- Overlay -->
		<div class="layout-overlay layout-menu-toggle"></div>
		<!-- Drag Target Area To SlideIn Menu On Small Screens -->
		<div class="drag-target"></div>
	</div>
	<!-- BEGIN: Page JS-->
	<!-- END: Page JS-->
	<?php wp_footer(); ?>

</body>
<!-- END: Body-->

</html>
<?php exit; ?>
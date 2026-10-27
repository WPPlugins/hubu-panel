<?php
/*
 * Template Name: UP Authentication page
 */
defined( 'ABSPATH' ) || exit; ?>
<!DOCTYPE html>
<html
	class="layout-wide customizer-hide"
	<?php language_attributes(); ?>
	data-textdirection="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>"
	dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>"
	data-skin="default"
	data-bs-theme="light"
	data-theme="theme-default"
	data-assets-path="<?php echo esc_url( hubu()->plugin_url() . 'assets/' ); ?>"
	data-template="vertical-menu-template">
<!-- BEGIN: Head-->

<head>
	<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
	<meta charset="utf-8" />
	<meta
		name="viewport"
		content="width=device-width, initial-scale=1.0, user-scalable=no, minimum-scale=1.0, maximum-scale=1.0" />

	<?php wp_head(); ?>
</head>
<!-- END: Head-->

<!-- BEGIN: Body-->

<body <?php body_class(); ?>>
	<?php wp_body_open(); ?>
	<!-- BEGIN: Content-->
	<?php $auth->template->get_template_part( 'content' ); ?>
	<!-- END: Content-->
	<div class="sidenav-overlay"></div>
	<div class="drag-target"></div>
	<?php wp_footer(); ?>

</body>
<!-- END: Body-->

</html>
<?php exit; ?>

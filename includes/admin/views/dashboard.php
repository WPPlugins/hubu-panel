<?php
/**
 * Dashboard page template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

use MyThemeShop\Helpers\Param;
use Hubu\Admin\Admin_Helper;

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * included by MyThemeShop\Admin\Page::display() via `include_once $this->render`,
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$is_network_admin  = is_network_admin();
$is_network_active = Hubu\Helper::is_plugin_active_for_network();
// The tab names a view file below, so it is reduced to a slug before use.
$current_tab = $is_network_active && $is_network_admin ? 'help' : sanitize_key( (string) Param::get( 'view', 'modules' ) );

// Header.
hubu()->admin->display_admin_header();
?>
<div class="wrap hubu-wrap dashboard">

	<span class="wp-header-end"></span>

	<?php hubu()->admin->display_dashboard_nav(); ?>

	<?php
	if ( $is_network_active && ! $is_network_admin && 'help' === $current_tab ) {
		return;
	}
	if ( 'modules' === $current_tab ) {
		// Display modules activation and deactivation form.
		hubu()->manager->display_form();
	} else {
		$file = apply_filters( 'hubu/admin/dashboard_view', Admin_Helper::get_view( "dashboard-{$current_tab}" ), $current_tab );
		if ( file_exists( $file ) ) {
			include_once $file;
		}
	}
	?>
</div>

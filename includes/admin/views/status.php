<?php
/**
 * Status page template.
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
$current_tab       = sanitize_key( (string) Param::get( 'tab', 'system' ) ); // Names a view file below.

// Header.
hubu()->admin->display_admin_header();
?>
<div class="wrap hubu-wrap status">

	<span class="wp-header-end"></span>

	<?php
	// Get tabs.
	$tabs = apply_filters(
		'hubu/admin/status_tabs',
		[
			'system' => [
				'label' => esc_html__( 'System Info', 'hubu-panel' ),
				'icon'  => 'dashicons-info',
			],
		]
	);

	// Display tabs.
	if ( ! empty( $tabs ) && count( $tabs ) > 1 ) {
		echo '<div class="hubu-tabs-navigation">';
		echo '<div class="nav-tab-wrapper">';

		foreach ( $tabs as $id => $tab ) {
			$active = $current_tab === $id ? ' nav-tab-active' : '';
			$icon   = ! empty( $tab['icon'] ) ? '<span class="dashicons ' . esc_attr( $tab['icon'] ) . '"></span>' : '';
			$url    = add_query_arg( 'tab', $id, admin_url( 'admin.php?page=hubu-status' ) );

			echo '<a href="' . esc_url( $url ) . '" class="nav-tab' . esc_attr( $active ) . '">' . wp_kses_post( $icon ) . esc_html( $tab['label'] ) . '</a>';
		}

		echo '</div>';
		echo '</div>';
	}
	?>

	<div class="hubu-status-content">
		<?php
		/**
		 * Display tab content.
		 */
		$file = apply_filters( 'hubu/admin/status_view', Admin_Helper::get_view( "status-{$current_tab}" ), $current_tab );
		if ( file_exists( $file ) ) {
			include_once $file;
			// Default tab content for system info if no view file exists.
		} elseif ( 'system' === $current_tab ) {
			include_once Admin_Helper::get_view( 'status-system' );
		}
		?>
	</div>
</div>

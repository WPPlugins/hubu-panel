<?php
/**
 * Status system tab template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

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
$plan              = method_exists( 'Hubu\Admin\Admin_Helper', 'get_user_plan' ) ? Hubu\Admin\Admin_Helper::get_user_plan() : '';

// Get active plugins.
$active_plugins = get_option( 'active_plugins', [] );
$plugin_count   = count( $active_plugins );

// Get active theme.
$theme = wp_get_theme();

// Get server info.
$server_software = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
$memory_limit    = ini_get( 'memory_limit' );
$upload_max      = ini_get( 'upload_max_filesize' );
$post_max        = ini_get( 'post_max_size' );
$max_input_vars  = ini_get( 'max_input_vars' );
$max_exec_time   = ini_get( 'max_execution_time' );
?>

<h2><?php esc_html_e( 'System Information', 'hubu-panel' ); ?></h2>

<div class="hubu-status-section">
	<h3><?php esc_html_e( 'WordPress Environment', 'hubu-panel' ); ?></h3>
	<table class="widefat striped">
		<tbody>
			<tr>
				<th><?php esc_html_e( 'Site URL', 'hubu-panel' ); ?></th>
				<td><?php echo esc_url( home_url() ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'WordPress Version', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( get_bloginfo( 'version' ) ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'WordPress Multisite', 'hubu-panel' ); ?></th>
				<td><?php echo is_multisite() ? esc_html__( 'Yes', 'hubu-panel' ) : esc_html__( 'No', 'hubu-panel' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'WordPress Debug Mode', 'hubu-panel' ); ?></th>
				<td><?php echo defined( 'WP_DEBUG' ) && WP_DEBUG ? esc_html__( 'Enabled', 'hubu-panel' ) : esc_html__( 'Disabled', 'hubu-panel' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Active Theme', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $theme->get( 'Name' ) . ' (' . $theme->get( 'Version' ) . ')' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Active Plugins', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $plugin_count ); ?></td>
			</tr>
		</tbody>
	</table>
</div>

<div class="hubu-status-section">
	<h3><?php esc_html_e( 'Server Environment', 'hubu-panel' ); ?></h3>
	<table class="widefat striped">
		<tbody>
			<tr>
				<th><?php esc_html_e( 'Server Info', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $server_software ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'PHP Version', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( PHP_VERSION ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'PHP Memory Limit', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $memory_limit ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'PHP Upload Max Size', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $upload_max ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'PHP Post Max Size', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $post_max ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'PHP Max Input Vars', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $max_input_vars ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'PHP Max Execution Time', 'hubu-panel' ); ?></th>
				<td><?php echo esc_html( $max_exec_time ); ?> <?php esc_html_e( 'seconds', 'hubu-panel' ); ?></td>
			</tr>
		</tbody>
	</table>
</div>

<div class="hubu-status-section">
	<h3><?php esc_html_e( 'Hubu Information', 'hubu-panel' ); ?></h3>
	<table class="widefat striped">
		<tbody>
			<tr>
				<th><?php esc_html_e( 'Hubu Version', 'hubu-panel' ); ?></th>
				<td><?php echo defined( 'HUBU_VERSION' ) ? esc_html( HUBU_VERSION ) : esc_html__( 'Unknown', 'hubu-panel' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Hubu Plan', 'hubu-panel' ); ?></th>
				<td><?php echo ! empty( $plan ) ? esc_html( $plan ) : esc_html__( 'Free', 'hubu-panel' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Network Active', 'hubu-panel' ); ?></th>
				<td><?php echo $is_network_active ? esc_html__( 'Yes', 'hubu-panel' ) : esc_html__( 'No', 'hubu-panel' ); ?></td>
			</tr>
			<tr>
				<th><?php esc_html_e( 'Active Modules', 'hubu-panel' ); ?></th>
				<td>
					<?php
					if ( function_exists( 'hubu' ) && method_exists( hubu()->manager, 'get_active_modules' ) ) {
						$active_modules = hubu()->manager->get_active_modules();
						echo esc_html( count( $active_modules ) );
					} else {
						echo esc_html__( 'Unknown', 'hubu-panel' );
					}
					?>
				</td>
			</tr>
		</tbody>
	</table>
</div>

<?php
/**
 * Hook for adding additional system information sections.
 */
do_action( 'hubu/admin/status/after_system_info' );
?>

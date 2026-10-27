<?php
/**
 * Status example tab template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

defined( 'ABSPATH' ) || exit;

?>

<h2><?php esc_html_e( 'Example Tab', 'hubu-panel' ); ?></h2>

<div class="hubu-status-section">
	<p><?php esc_html_e( 'This is an example tab added to the Status page to demonstrate how other modules can add their own tabs.', 'hubu-panel' ); ?></p>
	
	<div class="notice notice-info inline">
		<p>
			<?php esc_html_e( 'You can add your own tabs to this page using the "hubu/admin/status_tabs" filter and provide a view file for the content.', 'hubu-panel' ); ?>
		</p>
	</div>
	
	<h3><?php esc_html_e( 'Code Example', 'hubu-panel' ); ?></h3>
	
	<pre style="background: #f8f8f8; padding: 15px; border: 1px solid #ddd; overflow: auto;">
/**
 * Add a custom tab to the Status page.
 *
 * @param array $tabs Current tabs.
 * @return array Modified tabs.
 */
function my_module_add_status_tab( $tabs ) {
	$tabs['my-custom-tab'] = [
		'label' => esc_html__( 'My Tab', 'my-text-domain' ),
		'icon'  => 'dashicons-admin-tools', // Optional dashicon.
	];
	
	return $tabs;
}
add_filter( 'hubu/admin/status_tabs', 'my_module_add_status_tab' );

/**
 * Provide a view file for the custom tab.
 *
 * @param string $file Current view file path.
 * @param string $tab Current tab.
 * @return string Modified view file path.
 */
function my_module_status_view( $file, $tab ) {
	if ( 'my-custom-tab' === $tab ) {
		$file = plugin_dir_path( __FILE__ ) . 'views/my-custom-tab.php';
	}
	
	return $file;
}
add_filter( 'hubu/admin/status_view', 'my_module_status_view', 10, 2 );
	</pre>
</div>

<?php
/**
 * Hook for adding additional content to the example tab.
 */
do_action( 'hubu/admin/status/after_example_content' );
?>

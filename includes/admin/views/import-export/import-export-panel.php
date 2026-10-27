<?php
/**
 * Import-Export Settings panel template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

defined( 'ABSPATH' ) || exit;

?>
<h2><?php esc_html_e( 'Plugin Settings', 'hubu-panel' ); ?></h2>

<p class="description">
	<?php
	printf(
		/* translators: %s: link to the Import/Export knowledge-base article. */
		esc_html__( 'Import or export your Hubu settings, This option is useful for replicating Hubu settings across multiple websites. %s', 'hubu-panel' ),
		wp_kses_post(
			'<a href="' . esc_url( \Hubu\KB::get( 'import-export-settings' ) ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html__( 'Learn more about the Import/Export options.', 'hubu-panel' )
			. '</a>'
		)
	);
	?>
</p>

<div class="hubu-box no-padding">
	<div class="hubu-box-tabs wp-clearfix">
		<a href="#hubu-import-form" class="active-tab">
			<i class="hubu-icon hubu-icon-import"></i>
			<span class="hubu-tab-text"><?php esc_html_e( 'Import Settings', 'hubu-panel' ); ?></span>
		</a>
		<a href="#hubu-export-form" class="">
			<i class="hubu-icon hubu-icon-export"></i>
			<span class="hubu-tab-text"><?php esc_html_e( 'Export Settings', 'hubu-panel' ); ?></span>
		</a>
	</div>

	<div class="hubu-box-content">

		<div class="hubu-box-inner">

			<form id="hubu-import-form" class="hubu-export-form cmb2-form active-tab" action="" method="post"
					enctype="multipart/form-data" accept-charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
				<!--				<p><label for="import-me"><strong>-->
				<?php // esc_html_e( 'Settings File', 'hubu' ); ?><!--</label></strong><p>-->
				<input type="file" name="import-me" id="import-me" value="">
				<br>
				<span class="validation-message"><?php esc_html_e( 'Please select a file to import.', 'hubu-panel' ); ?></span>
				<p class="description"><?php esc_html_e( 'Import settings by locating settings file and clicking "Import settings".', 'hubu-panel' ); ?></p>

				<footer>
					<?php wp_nonce_field( 'hubu-import-settings' ); ?>
					<input type="hidden" name="object_id" value="import-plz">
					<input type="hidden" name="action" value="wp_handle_upload">
					<button type="submit"
							class="button button-primary"><?php esc_html_e( 'Import', 'hubu-panel' ); ?></button>
				</footer>
			</form>

			<form class="hubu-export-form cmb2-form" id="hubu-export-form" action="" method="post">

				<ul class="cmb2-checkbox-list no-select-all cmb2-list">
					<li><input type="checkbox" class="cmb2-option" name="panels[]" id="status1" value="general"
								checked="checked"> <label
								for="status1"><?php esc_html_e( 'General Settings', 'hubu-panel' ); ?></label></li>
					<li><input type="checkbox" class="cmb2-option" name="panels[]" id="status2" value="titles"
								checked="checked"> <label
								for="status2"><?php esc_html_e( 'Titles &amp; Metas', 'hubu-panel' ); ?></label></li>
					<li><input type="checkbox" class="cmb2-option" name="panels[]" id="status3" value="sitemap"
								checked="checked"> <label
								for="status3"><?php esc_html_e( 'Sitemap Settings', 'hubu-panel' ); ?></label></li>
					<li><input type="checkbox" class="cmb2-option" name="panels[]" id="status4" value="role-manager"
								checked="checked"> <label
								for="status4"><?php esc_html_e( 'Role Manager Settings', 'hubu-panel' ); ?></label></li>
					<li><input type="checkbox" class="cmb2-option" name="panels[]" id="status5" value="redirections"
								checked="checked"> <label
								for="status5"><?php esc_html_e( 'Redirections', 'hubu-panel' ); ?></label></li>
				</ul>
				<p class="description"><?php esc_html_e( 'Choose the panels to export.', 'hubu-panel' ); ?></p>

				<footer>
					<?php wp_nonce_field( 'hubu-export-settings' ); ?>
					<input type="hidden" name="object_id" value="export-plz">
					<button type="submit"
							class="button button-primary"><?php esc_html_e( 'Export', 'hubu-panel' ); ?></button>
				</footer>

			</form>
		</div>
	</div>
</div>

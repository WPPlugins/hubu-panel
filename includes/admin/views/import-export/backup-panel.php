<?php
/**
 * Backup panel template.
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


$backups = get_option( 'hubu_backups', [] );
?>
<button type="button" class="button button-primary alignright hubu-action" data-action="createBackup"><?php esc_html_e( 'Create Backup', 'hubu-panel' ); ?></button>

<h3><?php esc_html_e( 'Settings Backup', 'hubu-panel' ); ?></h3>

<p class="description"><?php esc_html_e( 'Take a backup of your plugin settings in case you wish to restore them in future. Use it as backup before making substantial changes to Hubu settings. For taking a backup of the SEO data of your content, use the XML Export option.', 'hubu-panel' ); ?></p>

<div class="hubu-settings-backup-form cmb2-form">
	<div class="list-table with-action">
		<table class="form-table">
			<tbody>
				<?php foreach ( $backups as $key => $backup ) : ?>
					<tr>
						<th>
							<?php
							/* translators: Snapshot formatted date */
							printf( esc_html__( 'Backup: %s', 'hubu-panel' ), esc_html( date_i18n( 'M jS Y, H:i a', $key ) ) );
							?>
						</th>
						<td style="width:195px;padding-left:0;">
							<button type="button" class="button button-secondary button-small hubu-action" data-action="restoreBackup" data-key="<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Restore', 'hubu-panel' ); ?></button>
							<button type="button" class="button button-link-delete button-small hubu-action" data-action="deleteBackup" data-key="<?php echo esc_attr( $key ); ?>"><?php esc_html_e( 'Delete', 'hubu-panel' ); ?></button>
						</td>
					</tr>
				<?php endforeach; ?>
				<?php if ( empty( $backups ) ) : ?>
					<tr class="hidden">
						<th>
						</th>
						<td style="width:195px;padding-left:0;">
							<button type="button" class="button button-primary hubu-action" data-action="restoreBackup" data-key=""><?php esc_html_e( 'Restore', 'hubu-panel' ); ?></button>
							<button type="button" class="button button-link-delete hubu-action" data-action="deleteBackup" data-key=""><?php esc_html_e( 'Delete', 'hubu-panel' ); ?></button>
						</td>
					</tr>
				<?php endif; ?>
			</tbody>
		</table>
	</div>

	<p id="hubu-no-backup-message"<?php echo ! empty( $backups ) ? ' class="hidden"' : ''; ?>><?php esc_html_e( 'There is no backup.', 'hubu-panel' ); ?></p>

</div>
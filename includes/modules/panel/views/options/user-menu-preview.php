<?php
/**
 * Read-only preview of the header user menu, shown on the free settings tab.
 *
 * Data comes from Hubu\Panel\Application\User_Menu::preview_rows().
 *
 * @package Hubu\Templates
 * @version 3.3.0
 */

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * loaded through Hubu\Template_Loader (Gamajo) which ends at WordPress'
 * load_template(), so every name here lives in that function's scope and is
 * discarded with it.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$rows = isset( $preview->rows ) ? (array) $preview->rows : [];
?>
<div class="hubu-user-menu-preview">
	<p class="description">
		<?php esc_html_e( 'The profile dropdown in the panel header ships with these items. They are fixed in the free version.', 'hubu-panel' ); ?>
	</p>
	<ul>
		<?php foreach ( $rows as $row ) : ?>
			<?php if ( 'divider' === ( $row['type'] ?? '' ) ) : ?>
				<li class="hubu-user-menu-preview__divider"></li>
				<?php continue; ?>
			<?php endif; ?>
			<li>
				<i class="<?php echo esc_attr( $row['icon'] ?? '' ); ?>"></i>
				<strong><?php echo esc_html( $row['label'] ?? '' ); ?></strong>
				<span><?php echo esc_html( $row['target'] ?? '' ); ?></span>
			</li>
		<?php endforeach; ?>
	</ul>
	<p class="description">
		<?php esc_html_e( 'Hubu Panel Pro turns this list into an editor: reorder items, rename them, pick their icon, restrict them by user role, and add panel pages, site pages or custom links of your own.', 'hubu-panel' ); ?>
	</p>
</div>
<?php // Styled by assets/admin/css/dashboard.css, which every Hubu settings screen loads. ?>

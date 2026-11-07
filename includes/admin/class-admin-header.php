<?php
/**
 * Header for the Hubu pages
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Admin Header class.
 *
 * @codeCoverageIgnore
 */
class Admin_Header {

	/**
	 * Where the help button leads: the Hubu documentation.
	 */
	private const HELP_URL = 'https://hubu.pro/reference/?utm_source=plugin&utm_medium=admin-header&utm_campaign=hubu-panel';

	/**
	 * Display Header.
	 */
	public function display() {
		?>
		<div class="hubu-header">
			<div class="hubu-header__brand">
				<div class="hubu-logo">
					<a href="<?php echo esc_url( Helper::get_admin_url() ); ?>" aria-label="<?php esc_attr_e( 'Hubu Dashboard', 'hubu-panel' ); ?>">
						<?php $this->brand_mark(); ?>
					</a>
				</div>
				<h1 class="hubu-logo-text">
					<?php echo esc_html_x( 'Hubu', 'for admin header', 'hubu-panel' ); ?>
					<?php do_action( 'hubu/pro_badge' ); ?>
				</h1>
			</div>
			<div class="hubu-header__actions">
				<?php
				/**
				 * Print controls in the Hubu admin header, before the help button
				 * (the editing-language switcher).
				 *
				 * @since 1.1.0
				 */
				do_action( 'hubu/admin/header_actions' );
				?>
				<a href="<?php echo esc_url( self::HELP_URL ); ?>"
					title="<?php esc_attr_e( 'Hubu documentation', 'hubu-panel' ); ?>" target="_blank" rel="noopener noreferrer"
					class="button hubu-help" aria-label="<?php esc_attr_e( 'Hubu documentation', 'hubu-panel' ); ?>">
					<span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
				</a>
			</div>
		</div>
		<?php

		// Breadcrumbs.
		hubu()->admin->display_admin_breadcrumbs();

		// Tab strip, when this page is one of several presented as a section.
		( new Page_Tabs() )->display();
	}

	/**
	 * Print the Hubu brand mark used inside the header logo tile.
	 *
	 * Inlined rather than loaded as an <img> so the mark stays crisp at any
	 * scale and inherits the tile colour. Kept in sync with
	 * assets/admin/img/hubu-mark-white.svg.
	 */
	private function brand_mark() {
		?>
		<svg class="hubu-logo__mark" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 18 18" width="22" height="22" aria-hidden="true" focusable="false"><g fill="#fff"><rect x="0" y="0" width="8" height="8" rx="2"/><rect x="10" y="0" width="8" height="8" rx="2"/><rect x="0" y="10" width="8" height="8" rx="2"/><circle cx="14" cy="14" r="4"/></g></svg>
		<?php
	}
}

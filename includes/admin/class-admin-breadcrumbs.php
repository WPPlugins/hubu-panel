<?php
/**
 * Breadcrumbs for the Hubu pages
 *
 * @since      1.0.44
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;
use MyThemeShop\Helpers\Param;

defined( 'ABSPATH' ) || exit;

/**
 * Admin Header class.
 *
 * @codeCoverageIgnore
 */
class Admin_Breadcrumbs {


	/**
	 * Display Header.
	 */
	public function display() {
		?>
		<div class="hubu-breadcrumbs-wrap">
			<div class="hubu-breadcrumbs">
				<span><?php echo esc_html__( 'HUBU', 'hubu-panel' ); ?></span>
				<span class="divider">/</span>
				<span class="active"><?php echo esc_html( $this->get_page_title() ); ?></span>
			</div>
		</div>
		<?php
	}

	/**
	 * Get Current Admin Page Title.
	 */
	private function get_page_title() {
		$view = (string) Param::get( 'view', '', FILTER_SANITIZE_SPECIAL_CHARS, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_BACKTICK );

		if ( 'hubu' !== Param::get( 'page' ) ) {
			return '' !== $view ? str_replace( '_', ' ', $view ) : get_admin_page_title();
		}

		if ( '' === $view ) {
			return is_network_admin() ? __( 'Help', 'hubu-panel' ) : __( 'Modules', 'hubu-panel' );
		}

		// `view` is a slug. Printed as it came, it showed "modules" in every
		// language; the dashboard's tabs carry the translated title for it.
		$links = ( new Admin_Dashboard_Nav() )->get_nav_links();
		if ( isset( $links[ $view ]['title'] ) ) {
			return wp_specialchars_decode( (string) $links[ $view ]['title'] );
		}

		return str_replace( '_', ' ', $view );
	}
}

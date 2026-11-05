<?php
/**
 * The Login Page handel.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Login
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication;

use MyThemeShop\Helpers\conditional;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Page class.
 */
class Page {

	use Hooker;

	public function __construct() {
		// Run directly: this object is built during `init` (priority 5), so
		// hooking an earlier `init` priority here would never fire.
		if ( is_admin() ) {
			$this->handel_create_pages();
		}
	}

	public function handel_create_pages() {
		$page_id = get_option( 'hubu_auth_page_id', 0 );
		if ( (int) $page_id === 0 || empty( $page_id ) ) {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			$page_id = $this->create_page();
			update_option( 'hubu_auth_page_id', $page_id );
			$options              = get_option( 'hubu_options' );
			$options['auth_page'] = $page_id;
			update_post_meta( $page_id, '_wp_page_template', 'auth-template.php' );
			update_option( 'hubu_options', $options );
		}
	}

	private function create_page() {
		$post_details = [
			'post_title'   => esc_html__( 'Authentication', 'hubu-panel' ),
			'post_name'    => 'auth',
			'post_content' => '[hubu_auth]',
			'post_status'  => 'publish',
			'post_author'  => get_current_user_id(),
			'post_type'    => 'page',
		];
		return wp_insert_post( $post_details );
	}
}

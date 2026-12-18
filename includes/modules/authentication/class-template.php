<?php
/**
 * The Template of panel
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication;

use Hubu\Authentication\Application\Request_Origin;
use Hubu\Core\Redirect_Target;
use Hubu\Template_Loader;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Template class.
 */
class Template {

	use Hooker;

	/**
	 * @var Template_Loader
	 */
	private $loader;

	/**
	 * Query instance
	 *
	 * @var Query
	 */
	public $query;

	/**
	 * The Constructor.
	 */
	public function __construct() {
		$this->query  = new Query();
		$this->loader = new Template_Loader( 'auth', 'authentication/views' );
		$this->hooks();
	}

	private function hooks() {
		// Load login page as a wp custom template.
		$this->filter( 'theme_page_templates', 'add_template', 10, 4 );
		$this->filter( 'template_include', 'load_template' );
	}

	public function add_template( $post_templates, $wp_theme, $post, $post_type ) {
		$post_templates['auth-template.php'] = esc_html__( 'UP Authentication page', 'hubu-panel' );
		return $post_templates;
	}

	public function load_template( $template ) {
		if ( get_page_template_slug() === 'auth-template.php' ) {
			$theme_file = locate_template( [ 'auth-template.php' ] );

			if ( $theme_file ) {
				$template = $theme_file;
			} else {
				$base = array(
					'url'         => Auth_Common::carried_url(),
					'tabs'        => $this->query->get_query_vars(),
					'current_tab' => $this->query->get_current_endpoint(),
					'user'        => get_user_by( 'id', get_current_user_id() ),
					'template'    => $this->loader,
					// Values a previous auth step handed to this page, for
					// re-display only; see handed_off_values().
					'posts'       => [],
				);
				if ( $this->query->get_current_endpoint() === 'login' ) {
					$base['login'] = [
						'fields'  => Auth_Common::get_login_form_fields(),
						'buttons' => Auth_Common::get_login_form_buttons(),
					];
				}
				if ( $this->query->get_current_endpoint() === 'register' ) {
					$fields           = ( new Auth_Form() )->get_register_form();
					$base['register'] = [
						'fields' => $fields,
					];
					$base['posts']    = $this->handed_off_values( $fields );
				}
				if ( $this->query->get_current_endpoint() === 'forgot-password' ) {
					$base['forgot'] = [
						'fields' => Auth_Common::get_forgot_form_fields(),
					];
				}
				$template = $this->loader->set_template_data( $base, 'auth' )->get_template_part( 'authentication' );
			}
		}
		return $template;
	}

	/**
	 * Values a previous auth step handed to the register form.
	 *
	 * The auth scripts move the visitor between steps by POSTing a hidden form
	 * (handOff() in auth.js). One such hand-off lands here: an OTP sign-in for
	 * an identifier with no account, which carries that identifier so the
	 * visitor does not type it twice.
	 *
	 * Only that shape is accepted: the request must carry the REST nonce the
	 * scripts send, only the register form's own fields and `redirect_to` are
	 * kept, and each value is sanitised. The values are only re-displayed; the
	 * REST controller validates the real submission.
	 *
	 * @param array[] $fields Register form fields, each with a `name`.
	 * @return array<string, string> Field name => value.
	 */
	private function handed_off_values( array $fields ): array {
		$nonce = isset( $_POST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return [];
		}

		// A signed-out visitor's REST nonce is the same for every signed-out
		// visitor, so it does not show the POST came from this site; where the
		// browser says it came from does (audit FA-18).
		if ( Request_Origin::current_is_cross_site() ) {
			return [];
		}

		$values = [];
		foreach ( array_filter( array_column( $fields, 'name' ), 'is_string' ) as $name ) {
			if ( isset( $_POST[ $name ] ) && is_scalar( $_POST[ $name ] ) ) {
				$values[ $name ] = sanitize_text_field( wp_unslash( $_POST[ $name ] ) );
			}
		}

		if ( isset( $_POST[ Redirect_Target::KEY ] ) && is_string( $_POST[ Redirect_Target::KEY ] ) ) {
			$values[ Redirect_Target::KEY ] = esc_url_raw( wp_unslash( $_POST[ Redirect_Target::KEY ] ) );
		}

		return $values;
	}
}

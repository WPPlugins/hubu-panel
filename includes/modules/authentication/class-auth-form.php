<?php
/**
 * Manage user register form fields.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication;

use MyThemeShop\Helpers\Param;
use UPF;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint Class.
 */
class Auth_Form {
	use Hooker;

	private string $prefix;


	public function __construct() {
		$this->initialize();
		if ( is_admin() ) {
			$this->register_admin_page();
			// $this->action( 'upf_' . $this->prefix . '_saved', 'saved' );
		}
	}

	private function initialize() {
		$this->prefix = 'hubu_auth_form';
	}

	/**
	 * The registration form's rows, read when they are needed.
	 *
	 * Read at call time, not at construction: the multilingual layer adapts
	 * the rows to the request's language (`hubu/auth/form_rows`), and a REST
	 * registration only switches to the page's language just before its
	 * handler runs — after this object was built. Reading late keeps the form
	 * that is validated the same as the one that was shown.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		/**
		 * The option the registration form is read from.
		 *
		 * @since 1.1.0
		 *
		 * @param string $option Option name; `hubu_auth_form` by default.
		 */
		$option = (string) apply_filters( 'hubu/auth/form_option', $this->prefix );
		$stored = get_option( '' !== $option ? $option : $this->prefix );

		if ( ! is_array( $stored ) || ! isset( $stored['auth_form'] ) || ! is_array( $stored['auth_form'] ) ) {
			return array();
		}

		/**
		 * The registration form's stored rows, before rendering and
		 * validation read them: both read this one list, so a row hidden in
		 * a language is neither shown nor required there. The multilingual
		 * layer translates labels and drops hidden rows here.
		 *
		 * @since 1.1.0
		 *
		 * @param array<int, array<string, mixed>> $rows Rows as stored.
		 */
		$rows = $this->do_filter( 'auth/form_rows', $stored['auth_form'] );

		return is_array( $rows ) ? array_values( $rows ) : array();
	}

	public function register_admin_page() {
		UPF::createOptions(
			$this->prefix,
			array(
				'framework_title'    => esc_html__( 'Authentication Form', 'hubu-panel' ),
				'framework_class'    => 'hubu-auth-form',
				// "Forms", not "Auth Form": this page is the first tab of the
				// Forms section, and the Account Form page is the second. See
				// Hubu\Admin\Page_Tabs for the strip that joins them, and
				// Panel\Admin\Account_Form_Page for why the other row is gone.
				'menu_title'         => __( 'Forms', 'hubu-panel' ),
				'menu_slug'          => 'hubu-auth-form',
				'menu_parent'        => 'hubu',
				'menu_type'          => 'submenu',
				'footer_text'        => esc_html__( 'Management of hubu Sign-up and Profile Form', 'hubu-panel' ),
				'menu_position'      => 20,
				'menu_hidden'        => false,
				'show_bar_menu'      => false,
				'show_sub_menu'      => false,
				'show_in_network'    => false,
				'show_in_customizer' => false,
				'show_all_options'   => true,
				'ajax_save'          => false,
			)
		);
		require_once __DIR__ . '/views/options/auth-form.php';
	}

	public function get_register_form(): array {
		$fields     = $this->rows();
		$default    = $this->default_elements_structure();
		$normalized = [];
		foreach ( $fields as $filed ) {
			if ( in_array( $filed['_type'], array_keys( $default ), true ) ) {
				foreach ( $default[ $filed['_type'] ] as $key => $value ) {
					$filed[ $key ] = $value;
				}
				$normalized[] = $filed;
				continue;
			}
			if ( ! empty( $filed['meta_key'] ) ) {
				$filed['name'] = $filed['meta_key'];
				$filed['type'] = $filed['_type'];
				unset( $filed['meta_key'], $filed['_type'] );
			}
			$normalized[] = $filed;

		}
		// Values handed over from a previous step are filled in by the register
		// template, from Template::handed_off_values(); nothing here reads $_POST.
		$normalized = $this->add_privacy_policy_field( $normalized );
		return $this->do_filter( 'auth/register_form_fields', $normalized );
	}

	private function default_elements_structure() {
		$structure = [
			'firstname' => [
				'key'  => 'first_name',
				'name' => 'firstname',
				'type' => 'text',
			],
			'lastname'  => [
				'key'  => 'last_name',
				'name' => 'lastname',
				'type' => 'text',
			],
			'username'  => [
				'key'  => 'user_login',
				'name' => 'username',
				'type' => 'text',
			],
			'email'     => [
				'key'  => 'user_email',
				'name' => 'email',
				'type' => 'email',
			],
			'phone'     => [
				'key'  => 'phone',
				'name' => 'phone',
				'type' => 'phone',
			],
			'password'  => [
				'key'  => 'user_pass',
				'name' => 'password',
				'type' => 'password',
			],
		];

		return $this->do_filter( 'auth/form_default_elements_structure', $structure );
	}

	/**
	 * Retrieves the data for the register form fields.
	 *
	 * @return array The register form fields data.
	 */
	public function get_register_form_fields_data(): array {
		$fields           = $this->rows();
		$default_elements = $this->default_elements_structure();
		$data             = [];
		foreach ( $fields as $field ) {
			if ( ! empty( $default_elements[ $field['_type'] ] ) ) {
				$data[ $default_elements[ $field['_type'] ]['name'] ] = [
					'key'      => $default_elements[ $field['_type'] ]['key'],
					'label'    => $field['label'],
					'type'     => $default_elements[ $field['_type'] ]['type'],
					'required' => $field['required'],
				];

				// A role picker's offered roles travel with it: the server only
				// accepts a posted role from this list (`Register_Request`).
				if ( isset( $field['roles'] ) ) {
					$data[ $default_elements[ $field['_type'] ]['name'] ]['roles'] = (array) $field['roles'];
				}
				continue;
			}
			$data[ $field['name'] ] = [
				'key'      => $field['key'],
				'label'    => $field['label'],
				'type'     => $field['_type'],
				'required' => $field['required'],
			];
		}

		return $data;
	}

	/**
	 * Adds a privacy policy checkbox to the authentication form.
	 *
	 * @param array $fields The array of form fields.
	 * @return array The updated array of form fields.
	 */
	private function add_privacy_policy_field( array $fields ): array {
		$privacy_status = Helper::get_settings( 'general.auth_registration_privacy_policy_enabled', true );
		$privacy_page   = Helper::get_settings( 'general.auth_privacy_policy_page', '#' );
		if ( $privacy_status ) {
			$privacy_checkbox[] = [
				'name'         => 'privacy-policy',
				'type'         => 'checkbox',
				'registration' => 1,
				'required'     => 'required',
				'options'      => [
					[
						'value' => 'privacy-policy',
						/* translators: %s: link to the privacy policy page. */
						'text'  => sprintf( __( 'I agree to %s', 'hubu-panel' ), '<a href="' . esc_url( \Hubu\Core\I18n\Pages::url( (int) $privacy_page ) ) . '" target="_blank">' . __( 'privacy policy & terms', 'hubu-panel' ) . '</a>' ),
					],
				],
			];
			$fields             = array_merge( $fields, $privacy_checkbox );
		}
		return $fields;
	}

	public function enqueue() {
		if ( Param::get( 'page' ) === 'hubu-endpoints' && is_admin() ) {
			wp_enqueue_script(
				'hubu-endpoints-admin',
				untrailingslashit( plugin_dir_url( __FILE__ ) ) . '/assets/admin/js/endpoints.js',
				[ 'jquery' ],
				hubu()->version,
				true
			);
		}
	}

	/**
	 * Normalizes the given parameters based on standard naming conventions.
	 * Only includes fields that are defined in the registration form.
	 *
	 * @param array $params The parameters to normalize.
	 * @return array The normalized parameters.
	 */
	public function normalize( array $params ): array {
		$standard    = $this->forms_standard_naming();
		$form_fields = $this->get_register_form_fields_data();
		$info        = [];

		foreach ( $params as $name => $value ) {
			// Skip confirmation fields and privacy policy
			if ( 0 === strpos( $name, 'confirm-' ) || $name == 'privacy-policy' ) {
				continue;
			}

			// Handle array values with standard mapping
			if ( is_array( $value ) && ! empty( $standard[ $name ] ) && is_array( $standard[ $name ] ) ) {
				foreach ( $value as $key => $val ) {
					$info['meta_input'][ $standard[ $name ][ $key ] ] = $val;
				}
				continue;
			}

			// Special handling for phone field. The three-key decomposition and
			// the answer to "what if the input is incomplete" both live in
			// Phone_Number; this used to read $value['full'] unguarded, which
			// emitted a PHP notice and then wrote a null to user meta.
			// Lenient on purpose: the value comes straight off a public form.
			if ( $name === 'phone' ) {
				$phone = Phone_Number::try_from( $value );

				if ( $phone !== null ) {
					$info['meta_input'] = array_merge( $info['meta_input'] ?? [], $phone->to_meta() );
				}

				continue;
			}

			// Check if field exists in form_fields
			$field_exists = isset( $form_fields[ $name ] );

			// Handle standard fields
			if ( ! empty( $standard[ $name ] ) && $field_exists ) {
				$info[ $standard[ $name ] ] = $value;
				continue;
			}

			// Handle custom meta fields only if they exist in form_fields
			if ( isset( $form_fields[ $name ] ) ) {
				$info['meta_input'][ $name ] = $value;
			}
			// Fields not in form_fields are dropped
		}

		return $info;
	}

	/**
	 * Returns an array of standard form field names and their corresponding keys.
	 *
	 * @return array The array of standard form field names and keys.
	 */
	private function forms_standard_naming(): array {
		return [
			'firstname' => 'first_name',
			'lastname'  => 'last_name',
			'username'  => 'user_login',
			'email'     => 'user_email',
			'password'  => 'user_pass',
			'role'      => 'user_role',
		];
	}
}

<?php
/**
 * The Module
 *
 * @since      1.0.32
 * @package    Hubu
 * @subpackage Hubu\Module
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Module;

use Hubu\Helper;
use Hubu\Admin\Admin_Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Module class.
 */
class Module {

	/**
	 * Module id.
	 *
	 * @var string
	 */
	private $id = '';

	/**
	 * Module arguments.
	 *
	 * @var string
	 */
	private $args = '';

	/**
	 * The Constructor.
	 *
	 * @param string $id   Module unique id.
	 * @param array  $args Module configuration.
	 */
	public function __construct( $id, $args ) {
		$this->id   = $id;
		$this->args = $args;
	}

	/**
	 * Getter.
	 *
	 * @param string $key     Key to get data for.
	 * @param mixed  $default Defaul value if not found.
	 *
	 * @return mixed
	 */
	public function get( $key, $default = '' ) {
		return isset( $this->args[ $key ] ) ? $this->args[ $key ] : $default;
	}

	/**
	 * Has.
	 *
	 * @param string $key Key to check data.
	 *
	 * @return bool
	 */
	public function has( $key ) {
		return isset( $this->args[ $key ] );
	}

	/**
	 * Get module id.
	 *
	 * @return string
	 */
	public function get_id() {
		return $this->id;
	}

	/**
	 * Get module icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return isset( $this->args['icon'] ) ? $this->args['icon'] : 'dashicons-category';
	}

	/**
	 * Where the module's Settings button leads.
	 *
	 * A module names its settings section by id (`settings_section`) instead
	 * of writing out a `#tab=` address: UPF names its tabs after the translated
	 * section titles, and those are all registered only by `init` 9, well after
	 * this registry is built on `init` 2. So the address is looked up here,
	 * when the card is drawn. `settings_section` wins over a plain `settings`
	 * URL, so a module can carry both for Free versions that predate it.
	 *
	 * @return string Empty when the module has no settings.
	 */
	public function get_settings_url() {
		if ( ! empty( $this->args['settings_section'] ) ) {
			return Admin_Settings::section_url( (string) $this->args['settings_section'] );
		}

		return empty( $this->args['settings'] ) ? '' : (string) $this->args['settings'];
	}

	/**
	 * Echo the setting link.
	 */
	public function the_link() {
		$url = $this->get_settings_url();
		if ( '' === $url ) {
			return;
		}
		?>
		<a
			href="<?php echo esc_url( $url ); ?>"
			class="module-settings button button-secondary hubu-module-card__tooltip-trigger"
			aria-label="<?php esc_attr_e( 'Open module settings', 'hubu-panel' ); ?>"
		>
			<span class="dashicons dashicons-admin-generic" aria-hidden="true"></span>
			<span class="module-settings__label"><?php esc_html_e( 'Settings', 'hubu-panel' ); ?></span>
			<span class="hubu-module-card__tooltip" role="tooltip"><?php esc_html_e( 'Open module settings', 'hubu-panel' ); ?></span>
		</a>
		<?php
	}

	/**
	 * Is module disabled.
	 *
	 * @return bool
	 */
	public function is_disabled() {
		return isset( $this->args['disabled'] ) && $this->args['disabled'];
	}

	/**
	 * Does module has BETA version?
	 *
	 * @return bool
	 */
	public function is_betabadge() {
		return isset( $this->args['betabadge'] ) && $this->args['betabadge'];
	}

	/**
	 * Does module has PRO version?
	 *
	 * @return bool
	 */
	public function is_probadge() {
		return isset( $this->args['probadge'] ) && $this->args['probadge'];
	}

	/**
	 * Is module upgradeable?
	 *
	 * @return bool
	 */
	public function is_upgradeable() {
		return isset( $this->args['upgradeable'] ) && $this->args['upgradeable'];
	}

	/**
	 * Is PRO module.
	 *
	 * @return bool
	 */
	public function is_pro_module() {
		return isset( $this->args['probadge'] ) && $this->args['probadge'] && ! defined( 'HUBU_PRO_FILE' );
	}

	/**
	 * Get the module dependencies.
	 *
	 * @return array
	 */
	public function get_dependencies() {
		return isset( $this->args['dep_modules'] ) ? $this->args['dep_modules'] : [];
	}


	/**
	 * Is module disabled.
	 *
	 * @return bool
	 */
	public function is_hidden() {
		return false;
	}

	/**
	 * Is module admin only.
	 *
	 * @return bool
	 */
	public function is_admin() {
		return $this->only( 'admin' );
	}

	/**
	 * Is module internal.
	 *
	 * @return bool
	 */
	public function is_internal() {
		return $this->only( 'internal' );
	}

	/**
	 * Is module skip.
	 *
	 * @return bool
	 */
	public function is_skip() {
		return $this->only( 'skip' );
	}

	/**
	 * Is module active.
	 *
	 * @return bool
	 */
	public function is_active() {
		if ( $this->is_disabled() ) {
			return false;
		}

		$active_modules = get_option( 'hubu_modules', [] );
		return is_array( $active_modules ) && in_array( $this->get_id(), $active_modules, true );
	}

	/**
	 * Can display module on form.
	 *
	 * @return bool
	 */
	public function can_display() {
		return ! $this->is_internal();
	}

	/**
	 * Check if we can load the module.
	 *
	 * @return bool
	 */
	public function can_load_module() {
		// If its an internal module should be loaded all the time.
		if ( $this->is_internal() ) {
			return true;
		}

		if ( ! $this->is_active() || $this->is_skip() ) {
			return false;
		}

		return true;
	}

	/**
	 * Check module only for.
	 *
	 * @param string $check Check against.
	 *
	 * @return bool
	 */
	private function only( $check ) {
		return isset( $this->args['only'] ) && $check === $this->args['only'];
	}
}

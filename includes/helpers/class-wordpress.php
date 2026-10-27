<?php
/**
 * The WordPress helpers.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

use Hubu\Post;
use Hubu\Term;
use Hubu\User;
use Hubu\Helper;
use MyThemeShop\Helpers\Str;
use Hubu\Helpers\Security;
use MyThemeShop\Helpers\WordPress as WP_Helper;
use Hubu\Role_Manager\Capability_Manager;
use stdClass;
use WP_Screen;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress class.
 */
trait WordPress {

	/**
	 * Wraps wp_safe_redirect to add header.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param string $location The path to redirect to.
	 * @param int    $status   Status code to use.
	 */
	public static function redirect( $location, $status = 302 ) {
		wp_safe_redirect( $location, $status, 'Hubu' );
		exit;
	}

	/**
	 * Whether the current user has a specific capability.
	 *
	 * @codeCoverageIgnore
	 * @see current_user_can()
	 *
	 * @param  string $capability Capability name.
	 * @return boolean Whether the current user has the given capability.
	 */
	public static function has_cap( $capability ) {
		return current_user_can( 'hubu_' . str_replace( '-', '_', $capability ) );
	}

	/**
	 * Get post meta value.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param  string  $key     Internal key of the value to get (without prefix).
	 * @param  integer $post_id Post ID of the post to get the value for.
	 * @param  string  $default  Default value to use.
	 * @return mixed
	 */
	public static function get_post_meta( $key, $post_id = 0, $default = '' ) {
		return Post::get_meta( $key, $post_id, $default );
	}

	/**
	 * Get term meta value.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param  string $key      Internal key of the value to get (without prefix).
	 * @param  mixed  $term     Term to get the meta value for either (string) term name, (int) term ID or (object) term.
	 * @param  string $taxonomy Name of the taxonomy to which the term is attached.
	 * @return mixed
	 */
	public static function get_term_meta( $key, $term = 0, $taxonomy = '' ) {
		return Term::get_meta( $key, $term, $taxonomy );
	}

	/**
	 * Get user meta value.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param  string $key  Internal key of the value to get (without prefix).
	 * @param  mixed  $user User to get the meta value for either (int) user ID or (object) user.
	 * @return mixed
	 */
	public static function get_user_meta( $key, $user = 0 ) {
		return User::get_meta( $key, $user );
	}

	/**
	 * Get admin url.
	 *
	 * @param  string $page Page id.
	 * @param  array  $args Pass arguments to query string.
	 * @return string
	 */
	public static function get_admin_url( $page = '', $args = [] ) {
		$page = $page ? 'hubu-' . $page : 'hubu';
		$args = wp_parse_args( $args, [ 'page' => $page ] );

		return Security::add_query_arg_raw( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Get Hubu Connect URL.
	 *
	 * @since 1.0.19
	 * @return string
	 */
	public static function get_connect_url() {
		$args = [
			'page' => 'hubu',
			'view' => 'help',
		];
		if ( ! is_multisite() ) {
			return Security::add_query_arg_raw( $args, admin_url( 'admin.php' ) );
		}

		// Makes sure the plugin functions are defined before trying to use them.
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active_for_network( plugin_basename( HUBU_FILE ) ) ?
			Security::add_query_arg_raw( $args, network_admin_url( 'admin.php' ) ) :
			Security::add_query_arg_raw( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * Get Hubu Dashboard url.
	 *
	 * @codeCoverageIgnore
	 *
	 * @return string
	 */
	public static function get_dashboard_url() {
		return admin_url( 'admin.php?page=hubu' );
	}

	/**
	 * Get active capabilities.
	 *
	 * @codeCoverageIgnore
	 *
	 * @return array
	 */
	public static function get_roles_capabilities() {
		$data = [];
		$caps = Capability_Manager::get()->get_capabilities( true );

		foreach ( WP_Helper::get_roles() as $slug => $role ) {
			self::get_role_capabilities( $slug, $caps, $data );
		}

		return $data;
	}

	/**
	 * Get active capabilities for role.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param string $slug Role slug.
	 * @param array  $caps Array of capabilities.
	 * @param array  $data Data instance.
	 */
	private static function get_role_capabilities( $slug, $caps, &$data ) {
		$role = get_role( $slug );
		if ( ! $role ) {
			return;
		}

		$slug = esc_attr( $slug );
		foreach ( $caps as $cap ) {
			if ( $role->has_cap( $cap ) ) {
				$data[ $slug ][] = $cap;
			}
		}
	}

	/**
	 * Set capabilities for role.
	 *
	 * @codeCoverageIgnore
	 *
	 * @param string $slug  Role slug.
	 * @param array  $caps  Array of capabilities.
	 * @param array  $roles Data.
	 */
	private static function set_role_capabilities( $slug, $caps, $roles ) {
		$role = get_role( $slug );
		if ( ! $role ) {
			return;
		}

		$roles[ $slug ] = isset( $roles[ $slug ] ) && is_array( $roles[ $slug ] ) ? array_flip( $roles[ $slug ] ) : [];
		foreach ( $caps as $cap ) {
			$func = isset( $roles[ $slug ], $roles[ $slug ][ $cap ] ) ? 'add_cap' : 'remove_cap';
			$role->$func( $cap );
		}
	}

	/**
	 * Schedules a rewrite flush to happen.
	 *
	 * @codeCoverageIgnore
	 */
	public static function schedule_flush_rewrite() {
		update_option( 'hubu_flush_rewrite', 1 );
	}

	/**
	 * Flush the rewrite rules once if a flush was scheduled, then clear the flag.
	 *
	 * Single consumer for the scheduled-flush flag so the admin and frontend
	 * runners share identical behaviour instead of duplicating it. Runs late on
	 * `init`, after the panel endpoints have been registered, so the regenerated
	 * rules always include them.
	 *
	 * @codeCoverageIgnore
	 */
	public static function maybe_flush_rewrite() {
		if ( get_option( 'hubu_flush_rewrite' ) ) {
			flush_rewrite_rules();
			delete_option( 'hubu_flush_rewrite' );
			return;
		}

		// Verify on wp_loaded: a flush executed there runs immediately
		// (before this hook, WP_Rewrite defers flushes), so the heal can
		// confirm its own result — and routing still happens afterwards.
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_heal_rewrite_rules' ), 20 );
	}

	/**
	 * Re-flush when the persisted rewrite rules are missing endpoint rules.
	 *
	 * The rewrite_rules option is a snapshot of whatever happened to be
	 * registered when some code last flushed. A flush executed in a degraded
	 * context — a module gated off, another plugin flushing before our
	 * endpoints register, a REST/cron request — persists rules WITHOUT the
	 * panel/auth endpoints, and every endpoint URL 404s until someone
	 * re-saves permalinks by hand.
	 *
	 * Instead of trusting every flusher, verify the outcome: if any page
	 * endpoint registered in THIS request has no matching rule in the saved
	 * option, flush once. This request is a healthy context by definition
	 * (the endpoints are registered), so the regenerated rules are complete;
	 * flushing here also repairs the in-memory rules, so even the current
	 * request routes correctly. A fingerprinted lock prevents flush loops in
	 * case a checked rule can legitimately never exist.
	 *
	 * @codeCoverageIgnore
	 */
	public static function maybe_heal_rewrite_rules() {
		global $wp_rewrite;

		if ( ! get_option( 'permalink_structure' ) || empty( $wp_rewrite->endpoints ) ) {
			return;
		}

		$saved = get_option( 'rewrite_rules' );
		if ( empty( $saved ) || ! is_array( $saved ) ) {
			return; // Core regenerates lazily on the next parse; nothing to heal.
		}

		$missing = array();
		foreach ( (array) $wp_rewrite->endpoints as $endpoint ) {
			// Only the page-endpoint shapes we and WooCommerce register; the
			// rule key below is exactly what WP_Rewrite generates for them.
			if ( EP_PAGES !== $endpoint[0] && ( EP_ROOT | EP_PAGES ) !== $endpoint[0] ) {
				continue;
			}
			if ( ! isset( $saved[ '(.?.+?)/' . $endpoint[1] . '(/(.*))?/?$' ] ) ) {
				$missing[] = $endpoint[1];
			}
		}

		if ( ! $missing ) {
			return;
		}

		$fingerprint = md5( implode( ',', array_unique( $missing ) ) );
		if ( get_transient( 'hubu_rewrite_heal_lock' ) === $fingerprint ) {
			return;
		}

		set_transient( 'hubu_rewrite_heal_lock', $fingerprint, HOUR_IN_SECONDS );
		flush_rewrite_rules();

		// If the flush produced the rules we were missing, release the lock so
		// a future regression can heal again immediately; the lock only needs
		// to survive when a checked rule can never be generated.
		$healed = get_option( 'rewrite_rules' );
		if ( is_array( $healed ) && isset( $healed[ '(.?.+?)/' . $missing[0] . '(/(.*))?/?$' ] ) ) {
			delete_transient( 'hubu_rewrite_heal_lock' );
		}
	}


	/**
	 * Check if plugin is network active
	 *
	 * @codeCoverageIgnore
	 *
	 * @return boolean
	 */
	public static function is_plugin_active_for_network() {
		if ( ! is_multisite() ) {
			return false;
		}

		// Makes sure the plugin is defined before trying to use it.
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( ! is_plugin_active_for_network( plugin_basename( HUBU_FILE ) ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Helper function to validate & format ISO 8601 duration.
	 *
	 * @param  string $iso8601 Duration which need to be converted to seconds.
	 * @return string
	 *
	 * @since 1.0.21
	 */
	public static function get_formatted_duration( $iso8601 ) {
		$end = substr( $iso8601, -1 );
		if ( ! in_array( $end, [ 'D', 'H', 'M', 'S' ], true ) ) {
			return '';
		}

		// The format starts with the letter P, for "period".
		return ( ! Str::starts_with( 'P', $iso8601 ) ) ? 'PT' . $iso8601 : $iso8601;
	}

	/**
	 * Convert timestamp and ISO to date.
	 *
	 * @param string  $value            Value to convert.
	 * @param boolean $include_timezone Whether to include timezone.
	 *
	 * @return string
	 */
	public static function convert_date( $value, $include_timezone = false ) {
		if ( Str::contains( 'T', $value ) ) {
			$value = \strtotime( $value );
		}

		return $include_timezone ? date_i18n( 'Y-m-d H:i-T', $value ) : date_i18n( 'Y-m-d H:i', $value );
	}

	/**
	 * Helper function to convert ISO 8601 duration to seconds.
	 * For example "PT1H12M24S" becomes 5064.
	 *
	 * @param string $iso8601 Duration which need to be converted to seconds.
	 * @return int
	 */
	public static function duration_to_seconds( $iso8601 ) {
		$end = substr( $iso8601, -1 );
		if ( ! in_array( $end, [ 'D', 'H', 'M', 'S' ], true ) ) {
			$iso8601 = $iso8601 . 'S';
		}
		$iso8601 = ! Str::starts_with( 'P', $iso8601 ) ? 'PT' . $iso8601 : $iso8601;

		preg_match( '/^P([0-9]+D|)?T?([0-9]+H|)?([0-9]+M|)?([0-9]+S|)?$/', $iso8601, $matches );
		if ( empty( $matches ) ) {
			return false;
		}

		return array_sum(
			[
				absint( $matches[1] ) * DAY_IN_SECONDS,
				absint( $matches[2] ) * HOUR_IN_SECONDS,
				absint( $matches[3] ) * MINUTE_IN_SECONDS,
				absint( $matches[4] ),
			]
		);
	}


	/**
	 * Generate classes.
	 *
	 * @return string
	 */
	public static function classnames() {
		$args = func_get_args();

		$data = array_reduce(
			$args,
			function ( $carry, $arg ) {
				if ( is_array( $arg ) ) {
					return array_merge( $carry, $arg );
				}

				$carry[] = $arg;
				return $carry;
			},
			[]
		);

		$classes = array_map(
			function ( $key, $value ) {
				$condition = $value;
				$return    = $key;

				if ( is_int( $key ) ) {
					$condition = null;
					$return    = $value;
				}

				$is_array             = is_array( $return );
				$is_object            = is_object( $return );
				$is_stringable_type   = ! $is_array && ! $is_object;
				$is_stringable_object = $is_object && method_exists( $return, '__toString' );

				if ( ! $is_stringable_type && ! $is_stringable_object ) {
					return null;
				}

				if ( is_null( $condition ) ) {
					return $return;
				}

				return $condition ? $return : null;
			},
			array_keys( $data ),
			array_values( $data )
		);

		$classes = array_filter( $classes );

		return implode( ' ', $classes );
	}
}

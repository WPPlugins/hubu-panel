<?php
/**
 * Which roles a visitor may be given without an administrator's hand on it.
 *
 * A registration form can offer a role picker (Pro's "User Role" field) and the
 * site has a default role for new accounts. Both used to accept any role slug
 * that existed: the picker trusted the posted value, so `role=administrator`
 * made the visitor an administrator. This class is the one answer to "may this
 * role be handed out here", so every path that assigns a role on someone's own
 * request asks the same question.
 *
 * Two questions, because the two callers carry different risk:
 *
 * - `is_self_assignable()` — may a VISITOR pick this role? Strict: any role
 *   that can manage users, plugins, themes, options, other people's content or
 *   post unfiltered HTML is refused.
 * - `grants_site_control()` — would this role hand over the site? Used for the
 *   administrator-configured default role, where editor or shop manager can be
 *   a deliberate choice, but a role that can manage users or code never is.
 *
 * Capabilities are read from the role object rather than matched by slug, so a
 * custom role that carries `manage_options` under another name is caught too.
 *
 * @since      1.3.1
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Core;

use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Role_Policy class.
 */
final class Role_Policy {

	use Hooker;

	/**
	 * Capabilities that hand over the site: whoever holds one can make
	 * themselves (or someone else) an administrator, or run code.
	 *
	 * @var string[]
	 */
	public const SITE_CONTROL_CAPABILITIES = array(
		'manage_options',
		'promote_users',
		'edit_users',
		'create_users',
		'delete_users',
		'remove_users',
		'activate_plugins',
		'install_plugins',
		'edit_plugins',
		'update_plugins',
		'delete_plugins',
		'install_themes',
		'edit_themes',
		'update_themes',
		'delete_themes',
		'switch_themes',
		'update_core',
		'manage_network',
		'manage_network_options',
		'manage_network_users',
		'manage_network_plugins',
		'manage_network_themes',
		'manage_sites',
		'import',
	);

	/**
	 * Further capabilities a visitor must never pick for themselves: other
	 * people's data and content, raw HTML (stored XSS by design) and shop
	 * management.
	 *
	 * @var string[]
	 */
	public const ELEVATED_CAPABILITIES = array(
		'unfiltered_html',
		'unfiltered_upload',
		'edit_theme_options',
		'list_users',
		'export',
		'edit_others_posts',
		'edit_others_pages',
		'delete_others_posts',
		'delete_others_pages',
		'manage_categories',
		'moderate_comments',
		'manage_woocommerce',
		'view_woocommerce_reports',
	);

	/**
	 * The filter Pro (or a site) uses to add its own privileged capabilities,
	 * such as the support desk's.
	 *
	 * @var string
	 */
	private const ELEVATED_FILTER = 'roles/elevated_capabilities';

	/**
	 * Not constructible from outside: a set of rules, not a collaborator.
	 */
	private function __construct() {
	}

	/**
	 * Whether a visitor may be given this role because they asked for it.
	 *
	 * @param string $role Role slug.
	 * @return bool False for an unknown role and for any elevated role.
	 */
	public static function is_self_assignable( string $role ): bool {
		$capabilities = self::capabilities_of( $role );

		if ( null === $capabilities ) {
			return false;
		}

		$refused = array_merge( self::SITE_CONTROL_CAPABILITIES, self::elevated_capabilities() );

		return ! self::holds_any( $capabilities, $refused );
	}

	/**
	 * Whether this role would hand over the site to whoever holds it.
	 *
	 * @param string $role Role slug.
	 * @return bool True for administrator-level roles; false for unknown ones.
	 */
	public static function grants_site_control( string $role ): bool {
		$capabilities = self::capabilities_of( $role );

		if ( null === $capabilities ) {
			return false;
		}

		return 'administrator' === $role || self::holds_any( $capabilities, self::SITE_CONTROL_CAPABILITIES );
	}

	/**
	 * Keep only the roles a visitor may pick, in their original order.
	 *
	 * @param mixed $roles Role slugs (anything else yields an empty list).
	 * @return string[]
	 */
	public static function filter_self_assignable( $roles ): array {
		if ( ! is_array( $roles ) ) {
			return array();
		}

		$kept = array();

		foreach ( $roles as $role ) {
			if ( is_string( $role ) && self::is_self_assignable( $role ) ) {
				$kept[] = $role;
			}
		}

		return array_values( array_unique( $kept ) );
	}

	/**
	 * The elevated capabilities, with additions from `hubu/roles/elevated_capabilities`.
	 *
	 * Additions only: a filter cannot remove a built-in capability from the list.
	 *
	 * @return string[]
	 */
	private static function elevated_capabilities(): array {
		$extra = ( new self() )->do_filter( self::ELEVATED_FILTER, array() );

		if ( ! is_array( $extra ) ) {
			$extra = array();
		}

		return array_merge( self::ELEVATED_CAPABILITIES, array_filter( $extra, 'is_string' ) );
	}

	/**
	 * A role's granted capabilities, or null if the role does not exist.
	 *
	 * @param string $role Role slug.
	 * @return array<string, bool>|null
	 */
	private static function capabilities_of( string $role ): ?array {
		if ( '' === $role || ! function_exists( 'get_role' ) ) {
			return null;
		}

		$object = get_role( $role );

		if ( ! is_object( $object ) ) {
			return null;
		}

		$capabilities = isset( $object->capabilities ) && is_array( $object->capabilities ) ? $object->capabilities : array();

		return $capabilities;
	}

	/**
	 * Whether any of the named capabilities is granted.
	 *
	 * @param array<string, mixed> $granted     Capability => granted.
	 * @param string[]             $capabilities Names to look for.
	 * @return bool
	 */
	private static function holds_any( array $granted, array $capabilities ): bool {
		foreach ( $capabilities as $capability ) {
			if ( ! empty( $granted[ $capability ] ) ) {
				return true;
			}
		}

		return false;
	}
}

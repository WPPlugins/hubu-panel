<?php
/**
 * Read side of the panel endpoints.
 *
 * Everything that *asks* about endpoints goes through here: the side menu, the
 * query-var registration, the header user menu and the settings screens. Writes
 * belong to {@see Endpoint_Lifecycle}; storage belongs to
 * {@see \Hubu\Panel\Infrastructure\Endpoint_Repository}.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Panel\Domain\Dto\Endpoint;
use Hubu\Panel\Domain\Endpoint_Repository_Interface;
use Hubu\Panel\Infrastructure\Endpoint_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Service class.
 */
class Endpoint_Service {

	/**
	 * Endpoint storage.
	 *
	 * @var Endpoint_Repository_Interface
	 */
	private Endpoint_Repository_Interface $repository;

	/**
	 * @param Endpoint_Repository_Interface|null $repository Endpoint storage.
	 */
	public function __construct( ?Endpoint_Repository_Interface $repository = null ) {
		$this->repository = $repository ?? new Endpoint_Repository();
	}

	/**
	 * The endpoints every install starts with (dashboard + account settings).
	 *
	 * Single source of truth: the Endpoints admin page uses this same list as
	 * its UPF field default (see views/options/endpoint.php), and
	 * {@see Core_Endpoint_Provider} registers it through the lifecycle.
	 *
	 * Each row carries `_plugin`, so a copy persisted by either path is owned by
	 * the panel and cannot be lost to another provider's first write. `_remove`
	 * is `no`: they can be switched off (`_enable`) but not deleted.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function default_rows(): array {
		return [
			[
				'_id'              => 'endpoint',
				'_group'           => 'no',
				'_depend'          => 'no',
				'_remove'          => 'no',
				'_enable'          => 'yes',
				'_key'             => 'dashboard',
				'_plugin'          => Core_Endpoint_Provider::OWNER,
				'_show'            => 'content_position',
				'label'            => esc_html__( 'Dashboard', 'hubu-panel' ),
				'id'               => 'dashboard',
				'slug'             => 'dashboard',
				'icon'             => 'default',
				'choose_icon'      => 'ti ti-layout-dashboard',
				'upload_icon'      => '',
				'visibility'       => 'all',
				'content_for'      => 'all',
				'roles'            => array(),
				'content'          => '',
				'content_position' => 'before',
				'classes'          => '',
			],
			[
				'_id'              => 'endpoint',
				'_group'           => 'no',
				'_depend'          => 'no',
				'_remove'          => 'no',
				'_enable'          => 'yes',
				'_key'             => 'account',
				'_plugin'          => Core_Endpoint_Provider::OWNER,
				'_show'            => 'content_position',
				'label'            => esc_html__( 'Account settings', 'hubu-panel' ),
				'slug'             => 'account',
				'icon'             => 'default',
				'choose_icon'      => 'ti ti-user-cog',
				'upload_icon'      => '',
				'visibility'       => 'all',
				'content_for'      => 'all',
				'roles'            => array(),
				'content'          => '',
				'content_position' => 'before',
				'classes'          => '',
			],
		];
	}

	/**
	 * The saved endpoints, readable without wiring the module.
	 *
	 * Always reads fresh instead of caching: the module is built on `init`
	 * priority 5, but the endpoints admin page is saved on `init` priority 7, so
	 * a cached copy would be one save behind when the rewrite endpoints are
	 * registered on `init` priority 10.
	 *
	 * On a fresh install UPF has not persisted anything yet — it only writes the
	 * defaults once an admin visits the Endpoints page — so the defaults stand in.
	 * The menu, query vars and rewrite endpoints must not depend on that visit
	 * ever having happened.
	 *
	 * @return array<int, Endpoint>
	 */
	public function all(): array {
		$stored = $this->repository->all();

		return [] === $stored ? Endpoint::from_rows( self::default_rows() ) : $stored;
	}

	/**
	 * The endpoints as the side menu wants them: nested rows folded into their
	 * parent's `_subitems`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function tree(): array {
		$items = [];
		$num   = 0;

		foreach ( $this->all() as $endpoint ) {
			$row = $endpoint->to_array();

			if ( $endpoint->is_nested() ) {
				$items[ max( 0, $num - 1 ) ]['_subitems'][] = $row;
				continue;
			}

			$items[ $num ] = $row;
			++$num;
		}

		/**
		 * Filter the endpoint tree rendered in the panel side menu.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, array<string, mixed>> $items Endpoint rows, nested rows
		 *                                                folded into `_subitems`.
		 */
		return apply_filters( 'hubu/panel/endpoints/tree', $items );
	}

	/**
	 * Find an endpoint by its slug, falling back to its key.
	 *
	 * Slug wins, so the lookup is unambiguous when one endpoint's key happens to
	 * equal another's slug. The key fallback exists because callers routinely
	 * hold a query-var *key* — `Panel_Helper::current_endpoint_slug()` returns
	 * one — and key and slug only coincide until an administrator renames the
	 * slug in the Endpoints screen. Matching on slug alone silently found
	 * nothing for every renamed endpoint.
	 *
	 * @param string $identifier Endpoint slug or key.
	 *
	 * @return Endpoint|null
	 */
	public function find( string $identifier ): ?Endpoint {
		if ( '' === $identifier ) {
			return null;
		}

		$endpoints = $this->all();

		foreach ( $endpoints as $endpoint ) {
			if ( $endpoint->slug() === $identifier ) {
				return $endpoint;
			}
		}

		foreach ( $endpoints as $endpoint ) {
			if ( $endpoint->key() === $identifier ) {
				return $endpoint;
			}
		}

		return null;
	}

	/**
	 * Whether a user may open an endpoint.
	 *
	 * The same rules the side menu applies when it decides what to show: the
	 * row is switched on, the user holds one of its roles when it is
	 * role-restricted, and — for a nested row — its parent passes both too.
	 * Routing asks this so an endpoint hidden from the menu cannot still be
	 * reached by typing its URL.
	 *
	 * @since 1.0.4
	 *
	 * @param Endpoint $endpoint Endpoint the request addresses.
	 * @param int      $user_id  User asking.
	 *
	 * @return bool
	 */
	public function is_accessible( Endpoint $endpoint, int $user_id ): bool {
		$parent     = $endpoint->is_nested() ? $this->parent_of( $endpoint ) : null;
		$accessible = $this->passes_own_rules( $endpoint, $user_id )
			&& ( null === $parent || $this->passes_own_rules( $parent, $user_id ) );

		/**
		 * Filter whether a user may open a panel endpoint.
		 *
		 * @since 1.0.4
		 *
		 * @param bool     $accessible Whether the endpoint is reachable.
		 * @param Endpoint $endpoint   Endpoint the request addresses.
		 * @param int      $user_id    User asking.
		 */
		return (bool) apply_filters( 'hubu/panel/endpoints/is_accessible', $accessible, $endpoint, $user_id );
	}

	/**
	 * Whether one row, on its own, is switched on and visible to the user.
	 *
	 * @param Endpoint $endpoint Endpoint row.
	 * @param int      $user_id  User asking.
	 *
	 * @return bool
	 */
	private function passes_own_rules( Endpoint $endpoint, int $user_id ): bool {
		if ( ! $endpoint->is_enabled() ) {
			return false;
		}

		return ! $endpoint->is_role_restricted() || Panel_Helper::user_can( $user_id, $endpoint->roles() );
	}

	/**
	 * The row a nested endpoint folds under: the nearest top-level row before it.
	 *
	 * Mirrors how {@see tree()} builds `_subitems`.
	 *
	 * @param Endpoint $endpoint Nested endpoint.
	 *
	 * @return Endpoint|null
	 */
	private function parent_of( Endpoint $endpoint ): ?Endpoint {
		$parent = null;

		foreach ( $this->all() as $candidate ) {
			if ( $candidate->equals( $endpoint ) ) {
				return $parent;
			}

			if ( ! $candidate->is_nested() ) {
				$parent = $candidate;
			}
		}

		return null;
	}

	/**
	 * Map of endpoint query vars as `key => slug`.
	 *
	 * @param array<string, string> $query_vars Vars contributed so far.
	 *
	 * @return array<string, string>
	 */
	public function add_query_vars( array $query_vars ): array {
		foreach ( $this->all() as $endpoint ) {
			if ( 'endpoint' !== $endpoint->type() || '' === $endpoint->slug() ) {
				continue;
			}

			$key                = '' !== $endpoint->key() ? $endpoint->key() : $endpoint->slug();
			$query_vars[ $key ] = $endpoint->slug();
		}

		return $query_vars;
	}

	/**
	 * The admin-authored body for an endpoint, resolved for the current user.
	 *
	 * Only picks *which* string applies; turning it into markup is the
	 * presentation layer's job ({@see Frontend::endpoint_content()}).
	 *
	 * @param Endpoint $endpoint Endpoint.
	 *
	 * @return string
	 */
	public function content_for_current_user( Endpoint $endpoint ): string {
		if ( 'specific' !== $endpoint->content_for() ) {
			return $endpoint->content();
		}

		$user_roles = (array) wp_get_current_user()->roles;

		foreach ( $endpoint->content_for_roles() as $variant ) {
			$roles = isset( $variant['roles'] ) ? (array) $variant['roles'] : [];

			if ( array_intersect( $roles, $user_roles ) ) {
				return (string) ( $variant['content'] ?? '' );
			}
		}

		// The endpoint is role-gated and this user matched no variant.
		return esc_html__( 'You are not allowed to view this content', 'hubu-panel' );
	}
}

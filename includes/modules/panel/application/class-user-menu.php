<?php
/**
 * The header user menu (profile dropdown).
 *
 * Single source of truth for the dropdown that opens from the avatar in the
 * panel header. The free plugin ships a fixed list (see `defaults()`); Hubu Pro
 * replaces that list through the `hubu/panel/header/user_menu` filter with an
 * admin-managed one.
 *
 * Rows are stored in the same shape in both versions, so a site that later
 * installs Pro starts from exactly what it was already rendering.
 *
 * @since      3.2.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Template_Loader;

defined( 'ABSPATH' ) || exit;

/**
 * User_Menu class.
 *
 * A container of stateless static helpers (mirrors Panel_Helper): nothing keeps
 * state between calls, and the template needs it before any panel object graph
 * is reachable.
 */
class User_Menu {

	/**
	 * Filters the stored menu rows before they are resolved into links.
	 *
	 * This is the seam Pro uses to swap the fixed list for the saved one.
	 */
	public const FILTER_ITEMS = 'hubu/panel/header/user_menu';

	/**
	 * Filters the pool of panel destinations offered in the admin picker.
	 */
	public const FILTER_SOURCES = 'hubu/panel/header/user_menu_sources';

	/**
	 * The menu every install starts with.
	 *
	 * Icons are stored in the UPF icon picker's own format (`ti ti-*`) so the
	 * saved value round-trips through the Pro editor untouched; the render step
	 * converts them to the panel stylesheet's `ti tabler-*` names.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function defaults(): array {
		return [
			self::row(
				[
					'_id'      => 'endpoint',
					'label'    => esc_html__( 'Dashboard', 'hubu-panel' ),
					'icon'     => 'ti ti-layout-dashboard',
					'endpoint' => 'dashboard',
				]
			),
			self::row(
				[
					'_id'      => 'endpoint',
					'label'    => esc_html__( 'Account settings', 'hubu-panel' ),
					'icon'     => 'ti ti-user-cog',
					'endpoint' => 'account',
				]
			),
			self::row(
				[
					'_id'    => 'action',
					'label'  => esc_html__( 'Security', 'hubu-panel' ),
					'icon'   => 'ti ti-lock',
					'action' => 'security',
				]
			),
			self::row(
				[
					'_id'   => 'divider',
					'label' => esc_html__( 'Divider', 'hubu-panel' ),
				]
			),
			self::row(
				[
					'_id'    => 'action',
					'label'  => esc_html__( 'Visit site', 'hubu-panel' ),
					'icon'   => 'ti ti-home',
					'action' => 'home',
				]
			),
		];
	}

	/**
	 * Stamp a row with the control keys the UPF `group_extend` editor needs.
	 *
	 * Without them the editor misreads the row: an empty `_depend` nests it
	 * under the row above, and an empty `_remove` hides its delete button. The
	 * free plugin never reads these keys, but its list doubles as the Pro
	 * editor's default value, so they belong on the shipped rows too.
	 *
	 * @param array $row Row without control keys.
	 *
	 * @return array<string, mixed>
	 */
	private static function row( array $row ): array {
		return array_merge(
			[
				'_group'  => 'no',
				'_depend' => 'no',
				'_remove' => 'yes',
				'_enable' => 'yes',
			],
			$row
		);
	}

	/**
	 * Built-in destinations that are not panel endpoints.
	 *
	 * `cap` gates the entry on a capability — without it a subscriber would be
	 * offered a wp-admin link they cannot use.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function actions(): array {
		$actions = [
			'security'   => [
				'label' => esc_html__( 'Security', 'hubu-panel' ),
				'icon'  => 'ti ti-lock',
				'url'   => Panel_Helper::get_endpoint_url( 'account', 'security' ),
			],
			'home'       => [
				'label' => esc_html__( 'Visit site', 'hubu-panel' ),
				'icon'  => 'ti ti-home',
				'url'   => home_url( '/' ),
			],
			'wp-profile' => [
				'label' => esc_html__( 'WordPress profile', 'hubu-panel' ),
				'icon'  => 'ti ti-user-circle',
				'url'   => admin_url( 'profile.php' ),
				'cap'   => 'read',
			],
			'wp-admin'   => [
				'label' => esc_html__( 'WordPress dashboard', 'hubu-panel' ),
				'icon'  => 'ti ti-dashboard',
				'url'   => admin_url(),
				'cap'   => 'edit_posts',
			],
			'logout'     => [
				'label' => esc_html__( 'Log out', 'hubu-panel' ),
				'icon'  => 'ti ti-logout',
				'url'   => wp_logout_url( home_url( '/' ) ),
			],
		];

		return apply_filters( 'hubu/panel/header/user_menu_actions', $actions );
	}

	/**
	 * Panel endpoints offered in the admin picker, as `slug => label`.
	 *
	 * Reads the endpoints fresh so a newly added one shows up in the picker
	 * without a second save. Only `endpoint` rows are listed: they carry a
	 * validated, stable slug. Sidebar `link` rows are arbitrary URLs with no
	 * stable key, so the editor's own "Custom link" type covers those.
	 *
	 * @return array<string, string>
	 */
	public static function sources(): array {
		$sources = [];
		foreach ( ( new Endpoint_Service() )->all() as $endpoint ) {
			if ( 'endpoint' !== $endpoint->type() || '' === $endpoint->slug() || ! $endpoint->is_enabled() ) {
				continue;
			}
			$sources[ $endpoint->slug() ] = $endpoint->label() ?: $endpoint->slug();
		}

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER_SOURCES is 'hubu/panel/header/user_menu_sources' — prefixed at its declaration; phpcs cannot resolve a class constant.
		return apply_filters( self::FILTER_SOURCES, $sources );
	}

	/**
	 * The menu ready for rendering: resolved URLs, hidden rows dropped.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function items(): array {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER_ITEMS is 'hubu/panel/header/user_menu' — prefixed at its declaration; phpcs cannot resolve a class constant.
		$rows  = apply_filters( self::FILTER_ITEMS, self::defaults() );
		$items = [];

		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) || ( $row['_enable'] ?? 'yes' ) !== 'yes' ) {
				continue;
			}
			$item = self::resolve( $row );
			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return self::tidy_dividers( $items );
	}

	/**
	 * Turn one stored row into a renderable item, or null when it should not show.
	 *
	 * @param array $row Stored row.
	 *
	 * @return array<string, mixed>|null
	 */
	private static function resolve( array $row ): ?array {
		$type = $row['_id'] ?? '';

		if ( 'divider' === $type ) {
			return [ 'type' => 'divider' ];
		}

		// Role visibility mirrors the sidebar: `all` shows to everyone, and an
		// empty role list never hides the row (Panel_Helper::user_can).
		if ( ( $row['visibility'] ?? 'all' ) === 'specific'
			&& ! Panel_Helper::user_can( get_current_user_id(), $row['roles'] ?? [] ) ) {
			return null;
		}

		$label = isset( $row['label'] ) ? trim( (string) $row['label'] ) : '';
		$icon  = (string) ( $row['icon'] ?? '' );
		$url   = '';

		switch ( $type ) {
			case 'endpoint':
				$slug = (string) ( $row['endpoint'] ?? '' );
				if ( '' === $slug ) {
					return null;
				}
				$url = Panel_Helper::get_endpoint_url( $slug );
				if ( '' === $label ) {
					$label = self::endpoint_label( $slug );
				}
				break;

			case 'page':
				$page_id = (int) ( $row['page'] ?? 0 );
				$link    = $page_id ? get_permalink( $page_id ) : '';
				if ( ! $link ) {
					return null;
				}
				$url = $link;
				if ( '' === $label ) {
					$label = get_the_title( $page_id );
				}
				break;

			case 'link':
				$url = (string) ( $row['url'] ?? '' );
				if ( '' === $url ) {
					return null;
				}
				break;

			case 'action':
				$key     = (string) ( $row['action'] ?? '' );
				$actions = self::actions();
				if ( ! isset( $actions[ $key ] ) ) {
					return null;
				}
				$action = $actions[ $key ];
				if ( ! empty( $action['cap'] ) && ! current_user_can( $action['cap'] ) ) {
					return null;
				}
				$url   = $action['url'];
				$label = '' !== $label ? $label : $action['label'];
				$icon  = '' !== $icon ? $icon : $action['icon'];
				break;

			default:
				return null;
		}

		return [
			'type'        => 'link',
			'key'         => $type,
			'label'       => $label,
			'icon'        => self::normalize_icon( $icon ),
			'url'         => $url,
			'new_tab'     => ! empty( $row['new_tab'] ) && 'no' !== $row['new_tab'],
			'badge'       => isset( $row['badge'] ) ? trim( (string) $row['badge'] ) : '',
			'badge_color' => $row['badge_color'] ?? 'danger',
			'classes'     => (string) ( $row['classes'] ?? '' ),
		];
	}

	/**
	 * Drop dividers that ended up leading, trailing or doubled.
	 *
	 * Rows can disappear per-user (roles, capabilities, deleted pages), so a
	 * separator that made sense in the editor can end up dangling at render.
	 *
	 * @param array<int, array<string, mixed>> $items Resolved items.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function tidy_dividers( array $items ): array {
		$tidy = [];
		foreach ( $items as $item ) {
			$is_divider = 'divider' === $item['type'];
			$prev       = end( $tidy );
			if ( $is_divider && ( false === $prev || 'divider' === $prev['type'] ) ) {
				continue;
			}
			$tidy[] = $item;
		}

		while ( ! empty( $tidy ) && 'divider' === $tidy[ array_key_last( $tidy ) ]['type'] ) {
			array_pop( $tidy );
		}

		return $tidy;
	}

	/**
	 * Rows for the read-only preview on the free settings tab.
	 *
	 * Built from `defaults()` rather than hand-written markup so the preview
	 * cannot drift from what the header actually renders.
	 *
	 * @since 3.3.0
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function preview_rows(): array {
		$actions = self::actions();
		$sources = self::sources();
		$rows    = [];

		foreach ( self::defaults() as $row ) {
			if ( 'divider' === ( $row['_id'] ?? '' ) ) {
				$rows[] = [ 'type' => 'divider' ];
				continue;
			}

			if ( 'endpoint' === $row['_id'] ) {
				$target = sprintf(
					/* translators: %s: panel endpoint slug. */
					esc_html__( 'Panel page: %s', 'hubu-panel' ),
					$sources[ $row['endpoint'] ] ?? $row['endpoint']
				);
			} else {
				$target = $actions[ $row['action'] ]['url'] ?? '';
			}

			$rows[] = [
				'type'   => 'link',
				'label'  => (string) ( $row['label'] ?? '' ),
				'icon'   => self::normalize_icon( (string) ( $row['icon'] ?? '' ) ),
				'target' => (string) $target,
			];
		}

		return $rows;
	}

	/**
	 * Read-only rendering of the shipped menu, for the free settings tab.
	 *
	 * @return string
	 */
	public static function render_preview(): string {
		$loader = new Template_Loader( 'panel', 'panel/views' );

		ob_start();
		$loader->set_template_data( [ 'rows' => self::preview_rows() ], 'preview' )
			->get_template_part( 'options/user-menu-preview' );

		return (string) ob_get_clean();
	}

	/**
	 * Translate a stored icon into the class the panel stylesheet ships.
	 *
	 * The UPF picker stores Tabler icons as `ti ti-name` while the panel's
	 * theme build names them `ti tabler-name` — the same conversion the sidebar
	 * does inline (see views/side-menu.php). Any other icon set is left alone.
	 *
	 * @param string $icon Stored icon class.
	 *
	 * @return string
	 */
	public static function normalize_icon( string $icon ): string {
		$icon = trim( $icon );
		if ( '' === $icon || 0 !== strpos( $icon, 'ti ti-' ) ) {
			return $icon;
		}

		return 'ti tabler-' . substr( $icon, 6 );
	}

	/**
	 * Label configured for an endpoint, falling back to its slug.
	 *
	 * @param string $slug Endpoint slug.
	 *
	 * @return string
	 */
	private static function endpoint_label( string $slug ): string {
		$sources = self::sources();

		return $sources[ $slug ] ?? $slug;
	}
}

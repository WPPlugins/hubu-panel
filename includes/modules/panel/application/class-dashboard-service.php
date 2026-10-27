<?php
/**
 * Assembles the data behind the panel dashboard boxes.
 *
 * Pure data assembly: every method answers "what should this box show?" and
 * nothing here echoes markup. The view layer receives the finished arrays.
 *
 * Every box is filterable so Pro — and any third party — can add, replace or
 * reorder what the dashboard reports without touching this class.
 *
 * @since      3.3.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Helper;
use Hubu\Panel\Avatar;
use Hubu\Traits\Hooker;
use WP_Session_Tokens;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard_Service class.
 */
class Dashboard_Service {

	use Hooker;

	/**
	 * Boxes shipped by Free, in render order.
	 */
	private const BOXES = [ 'welcome', 'profile_progress', 'security', 'overview', 'activity', 'quick_links' ];

	/**
	 * The user the dashboard is being built for.
	 *
	 * @var WP_User
	 */
	private object $user;

	/**
	 * @param object|null $user User to build for; defaults to the current user.
	 */
	public function __construct( ?object $user = null ) {
		$this->user = $user ?? wp_get_current_user();
	}

	/**
	 * Everything the dashboard template needs.
	 *
	 * Per-box data is assembled only for the boxes `boxes()` actually returned,
	 * so a box the administrator switched off costs nothing: no
	 * `WP_Session_Tokens` lookup behind the security box, and no `get_comments()`
	 * query behind either the activity box or the welcome strip's comment count.
	 * Pro's own box renderer defers its providers the same way.
	 *
	 * Every key is still present whatever the configuration, because the partials
	 * read each other's data — `overview.php` links to `profile['url']` — and theme
	 * overrides in the wild go further. A box that is off therefore gets an empty
	 * value of the same shape rather than a missing property, and the two `url`
	 * members are filled either way since they are only this method's arguments.
	 * Keep those two literals in step with `profile_completeness()` and
	 * `security()` if either return shape ever changes.
	 *
	 * One consequence worth knowing: a per-box filter now only fires when its box
	 * is being rendered. Anything that needs a box's data regardless can call the
	 * matching public method directly — they are all public for that reason.
	 *
	 * @param string $account_url  URL of the account endpoint.
	 * @param string $security_url URL of the account endpoint's security tab.
	 *
	 * @return array<string, mixed>
	 */
	public function present( string $account_url, string $security_url ): array {
		$welcome_text = Helper::get_settings( 'general.panel_dashboard_welcome_text', '' );
		$boxes        = $this->boxes();

		// `boxes()` ends at a filter, so an extension decides what this holds. The
		// lookup set is sanitised for that reason; `boxes` itself is handed to the
		// template exactly as the filter left it, the way it always was.
		$rendered = array_flip( array_filter( (array) $boxes, 'is_string' ) );

		/*
		 * The last step of the fallback chain is an inline SVG data URI, and
		 * `esc_url()` strips the `data:` scheme, so escaping one into an
		 * `<img src>` yields an empty string. `avatar` therefore stays what it
		 * has always been — a plain URL string — but holds one only when the
		 * template may actually escape it; `avatar_badge` carries what the
		 * template needs to draw the initials itself otherwise.
		 */
		$avatar = Avatar::get()->resolver()->resolve( (int) $this->user->ID, 192 );

		$data = [
			'boxes'        => $boxes,
			'user'         => $this->user,
			'welcome_text' => $welcome_text ?: __( 'Here is a quick overview of your account.', 'hubu-panel' ),
			'show_stats'   => (bool) Helper::get_settings( 'general.panel_dashboard_welcome_stats_enabled', true ),
			'avatar'       => $avatar->is_renderable_url() ? $avatar->url() : '',
			'avatar_badge' => [
				'initials' => $avatar->initials(),
				'hue'      => $avatar->hue(),
			],
			// Keyed off the welcome box rather than `show_stats`: an extension can
			// switch the strip back on from the `panel/dashboard/data` filter below,
			// and would find the stats already empty if this had skipped them.
			'stats'        => isset( $rendered['welcome'] ) ? $this->stats() : [],
			'profile'      => isset( $rendered['profile-progress'] )
				? $this->profile_completeness( $account_url )
				: [
					'percent' => 0,
					'items'   => [],
					'url'     => $account_url,
				],
			'overview'     => isset( $rendered['overview'] ) ? $this->overview() : [],
			'security'     => isset( $rendered['security'] )
				? $this->security( $security_url )
				: [
					'sessions' => 0,
					'url'      => $security_url,
				],
			'activity'     => isset( $rendered['activity'] ) ? $this->recent_activity() : [],
			'links'        => isset( $rendered['quick-links'] )
				? $this->quick_links( $account_url, $security_url )
				: [],
			'account_url'  => $account_url,
			'security_url' => $security_url,
		];

		/**
		 * Everything the dashboard template receives.
		 *
		 * The per-box filters above shape what Free's own boxes report; this one
		 * is how an extension adds data for a box Free does not ship. Add keys,
		 * do not replace the ones above — the Free partials read them by name.
		 *
		 * Every key above is always present. The ones belonging to a box that is
		 * not being rendered hold an empty value of the right shape, so reading
		 * one here is safe whatever the administrator switched off.
		 *
		 * @since 3.4.0
		 *
		 * @param array<string, mixed> $data The assembled template data.
		 * @param WP_User              $user The user the dashboard is built for.
		 */
		return $this->do_filter( 'panel/dashboard/data', $data, $this->user );
	}

	/**
	 * Boxes the administrator left switched on, in render order.
	 *
	 * @return array<int, string>
	 */
	public function boxes(): array {
		$boxes = [];
		foreach ( self::BOXES as $box ) {
			// `_enabled` is part of the key, not decoration: R3.6d. Built
			// here rather than listed, so BOXES stays the render order and
			// nothing else. The Pro side builds the same key in
			// `Box_Layout::disabled_slugs()` and the two must agree.
			if ( Helper::get_settings( 'general.panel_dashboard_' . $box . '_enabled', true ) ) {
				$boxes[] = str_replace( '_', '-', $box );
			}
		}

		return $this->do_filter( 'panel/dashboard/boxes', $boxes );
	}

	/**
	 * Mini statistics shown inside the dashboard welcome box.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function stats(): array {
		$registered = strtotime( $this->user->user_registered );

		$stats = [
			[
				'icon'  => 'tabler-calendar-event',
				'color' => 'primary',
				'value' => $registered ? human_time_diff( $registered ) : '—',
				'label' => __( 'Membership age', 'hubu-panel' ),
			],
			[
				'icon'  => 'tabler-message-dots',
				'color' => 'info',
				'value' => number_format_i18n( $this->comment_count() ),
				'label' => __( 'Comments', 'hubu-panel' ),
			],
			[
				'icon'  => 'tabler-user-check',
				'color' => 'success',
				'value' => $this->role_name(),
				'label' => __( 'Account role', 'hubu-panel' ),
			],
		];

		return $this->do_filter( 'panel/dashboard/stats', $stats );
	}

	/**
	 * Profile completeness percentage and its actionable checklist.
	 *
	 * @param string $account_url URL every checklist row links to.
	 *
	 * @return array<string, mixed>
	 */
	public function profile_completeness( string $account_url ): array {
		$items = [
			[
				'label' => __( 'Account created', 'hubu-panel' ),
				'done'  => true,
			],
			[
				'label' => __( 'Full name', 'hubu-panel' ),
				'done'  => (bool) ( get_user_meta( $this->user->ID, 'first_name', true ) && get_user_meta( $this->user->ID, 'last_name', true ) ),
			],
			[
				'label' => __( 'Profile picture', 'hubu-panel' ),
				'done'  => Avatar::get()->resolver()->resolve( $this->user->ID )->is_upload(),
			],
			[
				'label' => __( 'About you (bio)', 'hubu-panel' ),
				'done'  => (bool) get_user_meta( $this->user->ID, 'description', true ),
			],
			[
				'label' => __( 'Website', 'hubu-panel' ),
				'done'  => (bool) $this->user->user_url,
			],
		];

		foreach ( $items as &$item ) {
			$item['url'] = $account_url;
		}
		unset( $item );

		$items = $this->do_filter( 'panel/dashboard/profile_checklist', $items );

		$done    = count( array_filter( array_column( $items, 'done' ) ) );
		$percent = $items ? (int) round( $done / count( $items ) * 100 ) : 0;

		return [
			'percent' => $percent,
			'items'   => $items,
			'url'     => $account_url,
		];
	}

	/**
	 * Key account details for the overview box.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function overview(): array {
		$overview = [
			[
				'icon'  => 'tabler-user',
				'label' => __( 'Username', 'hubu-panel' ),
				'value' => $this->user->user_login,
			],
			[
				'icon'  => 'tabler-mail',
				'label' => __( 'Email', 'hubu-panel' ),
				'value' => $this->user->user_email,
			],
			[
				'icon'  => 'tabler-shield-check',
				'label' => __( 'Role', 'hubu-panel' ),
				'value' => $this->role_name(),
			],
			[
				'icon'  => 'tabler-calendar',
				'label' => __( 'Member since', 'hubu-panel' ),
				'value' => date_i18n( get_option( 'date_format' ), strtotime( $this->user->user_registered ) ),
			],
		];

		return $this->do_filter( 'panel/dashboard/overview', $overview );
	}

	/**
	 * Session summary for the security box.
	 *
	 * @param string $security_url URL of the security tab.
	 *
	 * @return array<string, mixed>
	 */
	public function security( string $security_url ): array {
		$security = [
			'sessions' => count( WP_Session_Tokens::get_instance( $this->user->ID )->get_all() ),
			'url'      => $security_url,
		];

		/**
		 * Filter the security box summary.
		 *
		 * @since 3.3.0
		 *
		 * @param array<string, mixed> $security Session count and the security tab URL.
		 * @param WP_User              $user     The user the dashboard is built for.
		 */
		return $this->do_filter( 'panel/dashboard/security', $security, $this->user );
	}

	/**
	 * The user's latest comments for the activity timeline.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function recent_activity(): array {
		// user_id => 0 would match every guest comment, so only query for real users.
		if ( ! $this->user->ID ) {
			return $this->do_filter( 'panel/dashboard/activity', [] );
		}

		$comments = get_comments(
			$this->do_filter(
				'panel/dashboard/activity_args',
				[
					'user_id' => $this->user->ID,
					'number'  => 4,
					'orderby' => 'comment_date_gmt',
					'order'   => 'DESC',
				]
			)
		);

		$activity = [];
		foreach ( (array) $comments as $comment ) {
			$activity[] = [
				/* translators: %s: post title */
				'title'   => sprintf( __( 'Commented on “%s”', 'hubu-panel' ), get_the_title( $comment->comment_post_ID ) ),
				/* translators: %s: human readable time difference */
				'time'    => sprintf( __( '%s ago', 'hubu-panel' ), human_time_diff( strtotime( $comment->comment_date_gmt ) ) ),
				'excerpt' => wp_trim_words( $comment->comment_content, 18 ),
			];
		}

		return $this->do_filter( 'panel/dashboard/activity', $activity );
	}

	/**
	 * Shortcut links for the quick access box.
	 *
	 * @param string $account_url  Account endpoint URL.
	 * @param string $security_url Security tab URL.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function quick_links( string $account_url, string $security_url ): array {
		$links = [
			[
				'icon'  => 'tabler-user-cog',
				'color' => 'primary',
				'label' => __( 'Edit profile', 'hubu-panel' ),
				'desc'  => __( 'Update your personal information', 'hubu-panel' ),
				'url'   => $account_url,
			],
			[
				'icon'  => 'tabler-lock',
				'color' => 'warning',
				'label' => __( 'Security', 'hubu-panel' ),
				'desc'  => __( 'Change your password', 'hubu-panel' ),
				'url'   => $security_url,
			],
			[
				'icon'  => 'tabler-home',
				'color' => 'info',
				'label' => __( 'Visit site', 'hubu-panel' ),
				'desc'  => __( 'Back to the homepage', 'hubu-panel' ),
				'url'   => home_url( '/' ),
			],
			[
				'icon'  => 'tabler-logout',
				'color' => 'danger',
				'label' => __( 'Log out', 'hubu-panel' ),
				'desc'  => __( 'End your session safely', 'hubu-panel' ),
				'url'   => wp_logout_url( home_url( '/' ) ),
			],
		];

		return $this->do_filter( 'panel/dashboard/quick_links', $links );
	}

	/**
	 * Comments the user has authored.
	 *
	 * @return int
	 */
	private function comment_count(): int {
		// user_id => 0 would match every guest comment, so only count for real users.
		if ( ! $this->user->ID ) {
			return 0;
		}

		return (int) get_comments(
			[
				'user_id' => $this->user->ID,
				'count'   => true,
			]
		);
	}

	/**
	 * Translated display name of the user's primary role.
	 *
	 * @return string
	 */
	private function role_name(): string {
		$role       = $this->user->roles[0] ?? '';
		$role_names = wp_roles()->role_names;

		return $role && isset( $role_names[ $role ] )
			? translate_user_role( $role_names[ $role ] )
			: __( 'Member', 'hubu-panel' );
	}
}

<?php

use Hubu\Admin\Admin_Settings;
use Hubu\Panel\Application\User_Menu;

defined( 'ABSPATH' ) || exit;
// Main panel section
Admin_Settings::add_section(
	[
		'id'    => 'panel',
		'title' => esc_html__( 'Panel', 'hubu-panel' ),
		'icon'  => 'fas fa-id-card',
	]
);
// The panel base page. It lives in Setup › Pages next to the authentication
// page rather than in a tab of its own: both are the same kind of decision,
// both are made once during installation, and both flush the rewrite rules.
// Contributed as a field so the tab can stay owned by one place.
add_filter(
	'hubu/settings/section/setup_pages',
	function ( $fields ) {
		$fields[] = [
			'id'          => 'panel_page',
			'type'        => 'select',
			'title'       => esc_html__( 'User panel page', 'hubu-panel' ),
			'desc'        => esc_html__( 'select the user panel page', 'hubu-panel' ),
			'placeholder' => esc_html__( 'select page', 'hubu-panel' ),
			'chosen'      => true,
			'ajax'        => true,
			'options'     => 'pages',
			'default'     => get_option( 'hubu_panel_page_id' ),
			'help'        => sprintf(
				'<strong>%1$s</strong> %2$s<br><strong>%3$s</strong> %4$s',
				esc_html__( 'Used by:', 'hubu-panel' ),
				esc_html__( 'The selected page is copied into hubu_panel_page_id after settings save, then Panel::parse_query uses that page ID to load the panel hooks only on the account panel page.', 'hubu-panel' ),
				esc_html__( 'How:', 'hubu-panel' ),
				esc_html__( 'Panel_Helper::is_panel_page() and Panel_Helper::get_panel_url() use the saved page ID for panel detection, links, redirects, and the frontend panel URL.', 'hubu-panel' )
			),
		];

		return $fields;
	},
	5
);

// Dashboard. Named for what it holds — the dashboard boxes — instead of
// "Graphic", which is what the panel's real styling tab is called. Two tabs
// with the same name meant everybody looking for colours opened this one first.
Admin_Settings::add_section(
	[
		'id'     => 'panel_graphic',
		'parent' => 'panel',
		'title'  => esc_html__( 'Dashboard', 'hubu-panel' ),
		'icon'   => 'fas fa-th-large',
		'fields' => [
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Dashboard boxes', 'hubu-panel' ),
			],
			[
				'id'      => 'panel_dashboard_welcome_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Welcome box', 'hubu-panel' ),
				'desc'    => esc_html__( 'Greeting card with the user avatar at the top of the dashboard.', 'hubu-panel' ),
				'default' => true,
			],
			[
				'id'         => 'panel_dashboard_welcome_text',
				'type'       => 'text',
				'title'      => esc_html__( 'Welcome message', 'hubu-panel' ),
				'desc'       => esc_html__( 'Short message shown under the greeting. Leave empty for the default text.', 'hubu-panel' ),
				'default'    => esc_html__( 'Here is a quick overview of your account.', 'hubu-panel' ),
				'dependency' => [ 'panel_dashboard_welcome_enabled', '==', 'true' ],
			],
			[
				'id'         => 'panel_dashboard_welcome_stats_enabled',
				'type'       => 'switcher',
				'title'      => esc_html__( 'Welcome box statistics', 'hubu-panel' ),
				'desc'       => esc_html__( 'Show membership age, comments count and account role inside the welcome box.', 'hubu-panel' ),
				'default'    => true,
				'dependency' => [ 'panel_dashboard_welcome_enabled', '==', 'true' ],
			],
			[
				'id'      => 'panel_dashboard_profile_progress_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Profile completeness box', 'hubu-panel' ),
				'desc'    => esc_html__( 'Progress bar with a checklist that guides users to complete their profile.', 'hubu-panel' ),
				'default' => true,
			],
			[
				'id'      => 'panel_dashboard_security_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Account security box', 'hubu-panel' ),
				'desc'    => esc_html__( 'Active sessions count and a shortcut to the security settings.', 'hubu-panel' ),
				'default' => true,
			],
			[
				'id'      => 'panel_dashboard_overview_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Account overview box', 'hubu-panel' ),
				'desc'    => esc_html__( 'Username, email, role and registration date at a glance.', 'hubu-panel' ),
				'default' => true,
			],
			[
				'id'      => 'panel_dashboard_activity_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Recent activity box', 'hubu-panel' ),
				'desc'    => esc_html__( 'Timeline of the user\'s latest comments on the site.', 'hubu-panel' ),
				'default' => true,
			],
			[
				'id'      => 'panel_dashboard_quick_links_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Quick access box', 'hubu-panel' ),
				'desc'    => esc_html__( 'Shortcut links to profile, security, homepage and logout.', 'hubu-panel' ),
				'default' => true,
			],
		],
	]
);

// Header.
Admin_Settings::add_section(
	[
		'id'     => 'panel_header',
		'parent' => 'panel',
		'title'  => esc_html__( 'Header', 'hubu-panel' ),
		'icon'   => 'fas fa-window-maximize',
		'fields' => [
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'User menu', 'hubu-panel' ),
			],
			[
				// Read-only in the free plugin: Hubu Pro swaps this preview for
				// the real editor via the hubu/settings/section/panel_header
				// filter, so the tab lives in one place in both versions.
				//
				// `hubu_seam` is how Pro finds this row. It deliberately is not
				// an `id`: a `content` field renders and stores nothing, so an
				// id would make UPF persist a dead row in hubu_options (R3.6).
				// UPF passes array keys it does not recognise straight through.
				'type'      => 'content',
				'hubu_seam' => 'panel_header_user_menu_preview',
				'content'   => User_Menu::render_preview(),
			],
		],
	]
);

// Footer.
Admin_Settings::add_section(
	[
		'id'     => 'panel_footer',
		'parent' => 'panel',
		'title'  => esc_html__( 'Footer', 'hubu-panel' ),
		'icon'   => 'fas fa-window-minimize',
		'fields' => [
			[
				// Off until an administrator turns it on: WordPress.org
				// guideline 10 allows a credit link on the public site only
				// with the site owner's explicit consent.
				'id'      => 'panel_footer_credit_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Show "Powered by Hubu"', 'hubu-panel' ),
				'desc'    => esc_html__( 'Adds a small "Powered by Hubu" link to the panel footer. Off by default.', 'hubu-panel' ),
				'default' => false,
			],
		],
	]
);

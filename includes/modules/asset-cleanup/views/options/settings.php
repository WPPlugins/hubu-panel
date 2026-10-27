<?php

use Hubu\Admin\Admin_Settings;

defined( 'ABSPATH' ) || exit;

// Main asset cleanup section.
//
// Its place in the menu comes from Section_Map: late, because cleanup is a
// troubleshooting tool that belongs after the feature tabs, but still ahead of
// Backup, which stays the final entry.
Admin_Settings::add_section(
	[
		'id'     => 'asset_cleanup',
		'title'  => esc_html__( 'Asset Cleanup', 'hubu-panel' ),
		'icon'   => 'fas fa-broom',
		'fields' => [
			[
				'id'      => 'asset_cleanup_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Enable asset cleanup', 'hubu-panel' ),
				'desc'    => esc_html__( 'Remove third-party styles and scripts from hubu panel and login pages so other themes/plugins cannot break their layout.', 'hubu-panel' ),
				'default' => true,
			],
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Theme assets', 'hubu-panel' ),
			],
			[
				'id'         => 'asset_cleanup_theme_panel_enabled',
				'type'       => 'switcher',
				'title'      => esc_html__( 'Remove theme assets on panel pages', 'hubu-panel' ),
				'desc'       => esc_html__( 'Strips the active theme (and child theme) CSS/JS from the user panel and all its endpoints.', 'hubu-panel' ),
				'default'    => true,
				'dependency' => [ 'asset_cleanup_enabled', '==', 'true' ],
			],
			[
				'id'         => 'asset_cleanup_theme_auth_enabled',
				'type'       => 'switcher',
				'title'      => esc_html__( 'Remove theme assets on auth pages', 'hubu-panel' ),
				'desc'       => esc_html__( 'Strips the active theme (and child theme) CSS/JS from login, register and password pages.', 'hubu-panel' ),
				'default'    => true,
				'dependency' => [ 'asset_cleanup_enabled', '==', 'true' ],
			],
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Manual rules', 'hubu-panel' ),
			],
			[
				'id'         => 'asset_cleanup_custom_rules',
				'type'       => 'textarea',
				'title'      => esc_html__( 'Custom removals', 'hubu-panel' ),
				'desc'       => sprintf(
					'%1$s<br><code>my-plugin-style</code><br><code>style:wp-content/plugins/some-plugin</code><br><code>script:conflicting-script</code><br>%2$s',
					esc_html__( 'One rule per line — a handle or a URL fragment. Prefix with style: or script: to limit the type. Lines starting with # are ignored. Examples:', 'hubu-panel' ),
					esc_html__( 'Rules apply to both panel and auth pages. Hubu assets and their dependencies are always protected.', 'hubu-panel' )
				),
				'dependency' => [ 'asset_cleanup_enabled', '==', 'true' ],
			],
		],
	]
);

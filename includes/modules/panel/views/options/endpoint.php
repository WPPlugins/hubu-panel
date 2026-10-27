<?php
/**
 * Endpoints admin page default options.
 *
 * The option name comes from the page class constant rather than from
 * `$this->prefix`. This file is `require`d from inside a class, so `$this` used
 * to resolve to whichever object did the including — an invisible dependency
 * that silently became `null` when the include moved, leaving UPF to register
 * this section against no option at all.
 */

use Hubu\Panel\Admin\Endpoints_Page;

defined( 'ABSPATH' ) || exit;

/*
 * Guarded because this file is a view, not a library: it is `require`d, and a
 * bare function declaration in a `require`d file is a fatal error the second
 * time anything includes it. Nothing in production includes it twice today —
 * the guard is what keeps that true.
 */
if ( ! function_exists( 'hubu_validate_endpoints' ) ) {
	/**
	 * Validate the endpoints repeater before UPF saves it.
	 *
	 * @param array $vales Submitted endpoint rows.
	 * @return string|void Error message, or nothing when the rows are valid.
	 */
	function hubu_validate_endpoints( $vales ) {
		foreach ( $vales as $value ) {
			if ( $value['_id'] === 'endpoint' ) {
				if ( empty( $value['slug'] ) ) {
					/* translators: %s: endpoint label. */
					return sprintf( esc_html__( 'Error: the slug of endpoint %s is not entered', 'hubu-panel' ), $value['label'] );
				}
				if ( ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $value['slug'] ) ) {
					/* translators: %s: endpoint label. */
					return sprintf( esc_html__( 'Error: the slug of endpoint %s is not valid.(Read the slug writing guide)', 'hubu-panel' ), $value['label'] );
				}
			}
			if ( $value['_id'] === 'link' ) {
				if ( ! filter_var( $value['url'], FILTER_VALIDATE_URL ) ) {
					/* translators: %s: link label. */
					return sprintf( esc_html__( 'Error: the url of link %s is not valid', 'hubu-panel' ), $value['label'] );
				}
			}
		}
	}
}
UPF::createSection(
	Endpoints_Page::PREFIX,
	array(
		'title'  => esc_html__( 'Endpoints', 'hubu-panel' ),
		'icon'   => 'fas fa-star',
		'fields' => array(
			array(
				'id'         => 'endpoints',
				'type'       => 'group_extend',
				'validate'   => 'hubu_validate_endpoints',
				// Row types only Pro adds, as links to its page. Empty once Pro is installed.
				'pro_upsell' => \Hubu\Admin\Pro_Teasers::upsell( 'endpoint_tabs', 'Endpoints' ),
				/**
				 * Filter the row types the endpoints editor describes.
				 *
				 * Each tab is a UPF `group_extend` tab: `id`, `title`,
				 * `title_by`, `fields`, and `addable` (default true) for
				 * whether the editor offers an Add button for it.
				 *
				 * @since 1.0.0
				 *
				 * @param array[] $tabs Row types, keyed by position.
				 */
				'tabs'       => apply_filters(
					'hubu/panel/endpoint_tabs',
					array(
						array(
							'id'       => 'endpoint',
							'title'    => esc_html__( 'Add Endpoint', 'hubu-panel' ),
							'title_by' => 'label',
							// The built-in rows (dashboard, account, …) are edited
							// here; adding new endpoints, links and groups is not
							// part of this plugin.
							'addable'  => false,
							'fields'   => array(

								array(
									'id'    => 'label',
									'type'  => 'text',
									'title' => esc_html__( 'Endpoint label', 'hubu-panel' ),
									'desc'  => esc_html__( 'Enter a name to identify this endpoint', 'hubu-panel' ),
								),
								array(
									'id'    => 'slug',
									'type'  => 'text',
									'title' => esc_html__( 'Endpoint slug', 'hubu-panel' ),
									'desc'  => esc_html__( 'The slug must be unique, without spaces and special characters and can only contain letters and numbers', 'hubu-panel' ),
								),

								array(
									'id'      => 'icon',
									'type'    => 'radio',
									'title'   => esc_html__( 'Endpoint icon', 'hubu-panel' ),
									'desc'    => esc_html__( 'Choose if show or not an icon to identify this endpoint', 'hubu-panel' ),
									'options' => array(
										'none'    => esc_html__( 'Don\'t show an icon', 'hubu-panel' ),
										'default' => esc_html__( 'Show a default icon', 'hubu-panel' ),
										'upload'  => esc_html__( 'Upload a custom icon', 'hubu-panel' ),
									),
									'default' => 'default',
								),

								array(
									'id'         => 'choose_icon',
									'type'       => 'icon',
									'title'      => esc_html__( 'Choose icon', 'hubu-panel' ),
									'desc'       => esc_html__( 'Choose an icon to identify this endpoint', 'hubu-panel' ),
									'dependency' => array( 'icon', '==', 'default' ),
									'default'    => 'fas fa-check',
								),

								array(
									'id'         => 'upload_icon',
									'type'       => 'upload',
									'title'      => esc_html__( 'Upload icon', 'hubu-panel' ),
									'desc'       => esc_html__( 'Upload your custom icon to identify this endpoint', 'hubu-panel' ),
									'dependency' => array( 'icon', '==', 'upload' ),
								),

								array(
									'id'      => 'visibility',
									'type'    => 'radio',
									'title'   => esc_html__( 'Show endpoint to', 'hubu-panel' ),
									'desc'    => esc_html__( 'Choose whether to show this endpoint to all users or only to specific users', 'hubu-panel' ),
									'options' => array(
										'all'      => esc_html__( 'All users', 'hubu-panel' ),
										'specific' => esc_html__( 'Only users with a specific role', 'hubu-panel' ),
									),
									'default' => 'all',
								),

								array(
									'id'          => 'roles',
									'type'        => 'select',
									'title'       => esc_html__( 'User roles', 'hubu-panel' ),
									'desc'        => esc_html__( 'Restrict visibility to the following user role(s)', 'hubu-panel' ),
									'chosen'      => true,
									'multiple'    => true,
									'options'     => 'roles',
									'placeholder' => esc_html__( 'Select any role(s)', 'hubu-panel' ),
									'dependency'  => array( 'visibility', '==', 'specific' ),
								),

								array(
									'id'      => 'content_for',
									'type'    => 'radio',
									'title'   => esc_html__( 'Show content to', 'hubu-panel' ),
									'desc'    => esc_html__( 'Choose whether to show this content to all users or only to specific users', 'hubu-panel' ),
									'options' => array(
										'all'      => esc_html__( 'All users', 'hubu-panel' ),
										'specific' => esc_html__( 'Only users with a specific role', 'hubu-panel' ),
									),
									'default' => 'all',
								),
								array(
									'id'         => 'content',
									'type'       => 'wp_editor',
									'title'      => esc_html__( 'Content', 'hubu-panel' ),
									'desc'       => esc_html__( 'Set the endpoint content.', 'hubu-panel' ),
									'default'    => esc_html__( 'Some content here...', 'hubu-panel' ),
									'dependency' => array( 'content_for', '==', 'all' ),
								),
								array(
									'id'           => 'content_for_roles',
									'type'         => 'group',
									'title'        => esc_html__( 'Content for', 'hubu-panel' ),
									'button_title' => esc_html__( 'Add new content group', 'hubu-panel' ),
									'dependency'   => array( 'content_for', '==', 'specific' ),
									'fields'       => array(
										array(
											'id'          => 'roles',
											'type'        => 'select',
											'title'       => esc_html__( 'User roles', 'hubu-panel' ),
											'desc'        => esc_html__( 'Restrict content to the following user role(s)', 'hubu-panel' ),
											'chosen'      => true,
											'multiple'    => true,
											'options'     => 'roles',
											'placeholder' => esc_html__( 'Select any role(s)', 'hubu-panel' ),
										),
										array(
											'id'      => 'content',
											'type'    => 'wp_editor',
											'title'   => esc_html__( 'Content', 'hubu-panel' ),
											'desc'    => esc_html__( 'Set the endpoint content.', 'hubu-panel' ),
											'default' => esc_html__( 'Some content here...', 'hubu-panel' ),
										),
									),
								),

								array(
									'id'      => 'content_position',
									'type'    => 'radio',
									'title'   => esc_html__( 'Content position', 'hubu-panel' ),
									'desc'    => esc_html__( 'Choose to overwrite the default content or add before/after the default content', 'hubu-panel' ),
									'options' => array(
										'before'   => esc_html__( 'Before the default content', 'hubu-panel' ),
										'after'    => esc_html__( 'After the default content', 'hubu-panel' ),
										'override' => esc_html__( 'Overriding the default content', 'hubu-panel' ),
									),
									'default' => 'override',
									'class'   => 'hidden',
								),
								array(
									'id'    => 'classes',
									'type'  => 'text',
									'title' => esc_html__( 'CSS class', 'hubu-panel' ),
									'desc'  => esc_html__( 'Add additional CSS classes to this endpoint container', 'hubu-panel' ),
								),

							),
						),

					)
				),
				// Single source of truth for the default rows lives on the
				// Endpoint class so the frontend can fall back to the same
				// list before this page has ever been saved.
				'default'    => \Hubu\Panel\Application\Endpoint_Service::default_rows(),
			),
		),
	)
);

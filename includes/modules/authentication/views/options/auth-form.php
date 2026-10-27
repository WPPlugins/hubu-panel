<?php
/**
 * Auth form admin page default options.
 */

use Hubu\Helpers\Phone_Config;

defined( 'ABSPATH' ) || exit;

UPF::createSection(
	$this->prefix,
	[
		'title'  => esc_html__( 'Authentication Form', 'hubu-panel' ),
		'icon'   => 'fas fa-star',
		'fields' => [
			[
				'id'         => 'auth_form',
				'type'       => 'form_builder',
				// Elements only Pro offers, as links to its page. Empty once Pro is installed.
				'pro_upsell' => \Hubu\Admin\Pro_Teasers::upsell( 'hubu_auth_form/auth_form', 'Registration Form' ),
				'elements'   => [
					// First Name
					[
						'type'     => 'firstname',
						'icon'     => 'fas fa-id-card-alt',
						'title'    => esc_html__( 'First Name', 'hubu-panel' ),
						'title_by' => 'label',
						'fields'   => [
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Basic Settings', 'hubu-panel' ),
							],
							[
								'id'      => 'label',
								'type'    => 'text',
								'title'   => esc_html__( 'First name label', 'hubu-panel' ),
								'default' => esc_html__( 'First Name', 'hubu-panel' ),
							],
							[
								'id'    => 'placeholder',
								'type'  => 'text',
								'title' => esc_html__( 'Placeholder', 'hubu-panel' ),
							],
							[
								'id'      => 'required',
								'type'    => 'button_set',
								'title'   => esc_html__( 'Required', 'hubu-panel' ),
								'options' => [
									'required' => esc_html__( 'Required', 'hubu-panel' ),
									'optional' => esc_html__( 'Optional', 'hubu-panel' ),
								],
								'default' => 'required',
							],
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Advanced Settings', 'hubu-panel' ),
							],
							[
								'id'    => 'minlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field min length', 'hubu-panel' ),
							],
							[
								'id'    => 'maxlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field max length', 'hubu-panel' ),
							],
							[
								'id'    => 'class',
								'type'  => 'text',
								'title' => esc_html__( 'CSS class', 'hubu-panel' ),
							],
						],
					],
					// Last Name
					[
						'type'     => 'lastname',
						'icon'     => 'fas fa-id-card-alt',
						'title'    => esc_html__( 'Last Name', 'hubu-panel' ),
						'title_by' => 'label',
						'fields'   => [
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Basic Settings', 'hubu-panel' ),
							],
							[
								'id'      => 'label',
								'type'    => 'text',
								'title'   => esc_html__( 'Last name label', 'hubu-panel' ),
								'default' => esc_html__( 'Last Name', 'hubu-panel' ),
							],
							[
								'id'    => 'placeholder',
								'type'  => 'text',
								'title' => esc_html__( 'Placeholder', 'hubu-panel' ),
							],
							[
								'id'      => 'required',
								'type'    => 'button_set',
								'title'   => esc_html__( 'Required', 'hubu-panel' ),
								'options' => [
									'required' => esc_html__( 'Required', 'hubu-panel' ),
									'optional' => esc_html__( 'Optional', 'hubu-panel' ),
								],
								'default' => 'required',
							],
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Advanced Settings', 'hubu-panel' ),
							],
							[
								'id'    => 'minlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field min length', 'hubu-panel' ),
							],
							[
								'id'    => 'maxlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field max length', 'hubu-panel' ),
							],
							[
								'id'    => 'class',
								'type'  => 'text',
								'title' => esc_html__( 'CSS class', 'hubu-panel' ),
							],
						],
					],
					// Username
					[
						'type'     => 'username',
						'icon'     => 'far fa-user',
						'title'    => esc_html__( 'Username', 'hubu-panel' ),
						'title_by' => 'label',
						'fields'   => [
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Basic Settings', 'hubu-panel' ),
							],
							[
								'id'      => 'label',
								'type'    => 'text',
								'title'   => esc_html__( 'Username label', 'hubu-panel' ),
								'default' => esc_html__( 'Username', 'hubu-panel' ),
							],
							[
								'id'    => 'placeholder',
								'type'  => 'text',
								'title' => esc_html__( 'Placeholder', 'hubu-panel' ),
							],
							[
								'id'      => 'required',
								'type'    => 'button_set',
								'title'   => esc_html__( 'Required', 'hubu-panel' ),
								'options' => [
									'required' => esc_html__( 'Required', 'hubu-panel' ),
									'optional' => esc_html__( 'Optional', 'hubu-panel' ),
								],
								'default' => 'required',
							],
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Advanced Settings', 'hubu-panel' ),
							],
							[
								'id'    => 'minlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field minimum length', 'hubu-panel' ),
							],
							[
								'id'    => 'maxlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field max length', 'hubu-panel' ),
							],
							[
								'id'    => 'class',
								'type'  => 'text',
								'title' => esc_html__( 'CSS class', 'hubu-panel' ),
							],
						],
					],
					// Email
					[
						'type'     => 'email',
						'icon'     => 'fas fa-envelope',
						'title'    => esc_html__( 'Email', 'hubu-panel' ),
						'title_by' => 'label',
						'fields'   => [
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Basic Settings', 'hubu-panel' ),
							],
							[
								'id'      => 'label',
								'type'    => 'text',
								'title'   => esc_html__( 'Email label', 'hubu-panel' ),
								'default' => esc_html__( 'Email', 'hubu-panel' ),
							],
							[
								'id'    => 'placeholder',
								'type'  => 'text',
								'title' => esc_html__( 'Placeholder', 'hubu-panel' ),
							],
							[
								'id'      => 'required',
								'type'    => 'button_set',
								'title'   => esc_html__( 'Required', 'hubu-panel' ),
								'options' => [
									'required' => esc_html__( 'Required', 'hubu-panel' ),
									'optional' => esc_html__( 'Optional', 'hubu-panel' ),
								],
								'default' => 'required',
							],
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Advanced Settings', 'hubu-panel' ),
							],
							[
								'id'    => 'minlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field min length', 'hubu-panel' ),
							],
							[
								'id'    => 'maxlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field max length', 'hubu-panel' ),
							],
							[
								'id'    => 'class',
								'type'  => 'text',
								'title' => esc_html__( 'CSS class', 'hubu-panel' ),
							],
						],
					],
					// Phone
					[
						'type'     => 'phone',
						'icon'     => 'fas fa-phone',
						'title'    => esc_html__( 'Phone number', 'hubu-panel' ),
						'title_by' => 'label',
						'fields'   => Phone_Config::builder_fields(),
					],
					// Password
					[
						'type'     => 'password',
						'icon'     => 'fas fa-key',
						'title'    => esc_html__( 'Password', 'hubu-panel' ),
						'title_by' => 'label',
						'fields'   => [
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Basic Settings', 'hubu-panel' ),
							],
							[
								'id'      => 'label',
								'type'    => 'text',
								'title'   => esc_html__( 'Password label', 'hubu-panel' ),
								'default' => esc_html__( 'Password', 'hubu-panel' ),
							],
							[
								'id'    => 'placeholder',
								'type'  => 'text',
								'title' => esc_html__( 'Placeholder', 'hubu-panel' ),
							],
							[
								'id'      => 'required',
								'type'    => 'button_set',
								'title'   => esc_html__( 'Required', 'hubu-panel' ),
								'options' => [
									'required' => esc_html__( 'Required', 'hubu-panel' ),
									'optional' => esc_html__( 'Optional', 'hubu-panel' ),
								],
								'default' => 'required',
							],
							[
								'id'      => 'confirm',
								'type'    => 'switcher',
								'title'   => esc_html__( 'Confirm password', 'hubu-panel' ),
								'default' => true,
							],
							[
								'id'         => 'confirm_label',
								'type'       => 'text',
								'title'      => esc_html__( 'Confirm password label', 'hubu-panel' ),
								'default'    => esc_html__( 'Confirm Password', 'hubu-panel' ),
								'dependency' => [ 'confirm', '==', 'true' ],
							],
							[
								'id'         => 'confirm_placeholder',
								'type'       => 'text',
								'title'      => esc_html__( 'Confirm password placeholder', 'hubu-panel' ),
								'dependency' => [ 'confirm', '==', 'true' ],
							],
							[
								'type'    => 'subheading',
								'content' => esc_html__( 'Advanced Settings', 'hubu-panel' ),
							],
							[
								'id'    => 'minlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field minimum length', 'hubu-panel' ),
							],
							[
								'id'    => 'maxlength',
								'type'  => 'number',
								'title' => esc_html__( 'Field maximum length', 'hubu-panel' ),
							],
							[
								'id'    => 'class',
								'type'  => 'text',
								'title' => esc_html__( 'CSS class', 'hubu-panel' ),
							],
						],
					],
				],
				'default'    => [
					[
						'_type'    => 'firstname',
						'label'    => esc_html__( 'First Name', 'hubu-panel' ),
						'required' => 'required',
					],
					[
						'_type'    => 'lastname',
						'label'    => esc_html__( 'Last Name', 'hubu-panel' ),
						'required' => 'required',
					],
					[
						'_type'    => 'username',
						'label'    => esc_html__( 'Username', 'hubu-panel' ),
						'required' => 'required',
					],
					[
						'_type'    => 'email',
						'label'    => esc_html__( 'Email', 'hubu-panel' ),
						'required' => 'required',
					],

				],

			],
		],
	]
);

<?php
/**
 * Account form admin page default options.
 *
 * The option name comes from the page class constant rather than from
 * `$this->prefix`. This file is `require`d from inside a class, so `$this` used
 * to resolve to whichever object did the including — an invisible dependency
 * that silently became `null` when the include moved, leaving UPF to register
 * this section against no option at all.
 */

use Hubu\Helpers\Phone_Config;
use Hubu\Panel\Admin\Account_Form_Page;
use Hubu\Panel\Application\Account_Form_Service;

defined( 'ABSPATH' ) || exit;

/*
 * One definition for the email and phone elements, so the two cannot drift.
 * The switch only has an effect where a code can reach the new value (Pro,
 * with a delivery channel for it); everywhere else a change is saved at once
 * and becomes unverified, which the description says.
 */
$hubu_change_verification_field = [
	'id'      => Account_Form_Service::CHANGE_VERIFICATION_KEY,
	'type'    => 'switcher',
	'title'   => esc_html__( 'Verify before saving a change', 'hubu-panel' ),
	'desc'    => esc_html__( 'A changed value is saved only after the member enters a code sent to the new value. When no code can be sent to it, the change is saved at once and shown as not verified.', 'hubu-panel' ),
	'default' => true,
];

UPF::createSection(
	Account_Form_Page::PREFIX,
	[
		'title'  => esc_html__( 'Authentication Form', 'hubu-panel' ),
		'icon'   => 'fas fa-star',
		'fields' => [
			[
				'id'         => 'account',
				'type'       => 'form_builder',
				// Elements only Pro offers, as links to its page. Empty once Pro is installed.
				'pro_upsell' => \Hubu\Admin\Pro_Teasers::upsell( Account_Form_Page::PREFIX . '/account', 'Account Form' ),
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
								'id'      => 'disable',
								'type'    => 'switcher',
								'title'   => esc_html__( 'Disable editing', 'hubu-panel' ),
								'default' => false,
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
								'id'      => 'disable',
								'type'    => 'switcher',
								'title'   => esc_html__( 'Disable editing', 'hubu-panel' ),
								'default' => false,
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
								'type'    => 'notice',
								'style'   => 'warning',
								'content' => esc_html__( 'The username cannot be edited and is only used for display', 'hubu-panel' ),
							],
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
								'type'    => 'subheading',
								'content' => esc_html__( 'Advanced Settings', 'hubu-panel' ),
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
								'id'      => 'disable',
								'type'    => 'switcher',
								'title'   => esc_html__( 'Disable editing', 'hubu-panel' ),
								'default' => true,
							],
							$hubu_change_verification_field,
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
						'fields'   => Phone_Config::builder_fields(
							[
								[
									'id'      => 'disable',
									'type'    => 'switcher',
									'title'   => esc_html__( 'Disable editing', 'hubu-panel' ),
									'default' => false,
								],
								$hubu_change_verification_field,
							]
						),
					],
				],
				'default'    => [
					[
						'_type'    => 'firstname',
						'label'    => esc_html__( 'First Name', 'hubu-panel' ),
						'required' => 'required',
						'disable'  => false,
					],
					[
						'_type'    => 'lastname',
						'label'    => esc_html__( 'Last Name', 'hubu-panel' ),
						'required' => 'required',
						'disable'  => false,
					],
					[
						'_type'    => 'email',
						'label'    => esc_html__( 'Email', 'hubu-panel' ),
						'required' => 'required',
						'disable'  => true,
						Account_Form_Service::CHANGE_VERIFICATION_KEY => true,
					],
					[
						'_type'           => 'phone',
						'label'           => esc_html__( 'Phone number', 'hubu-panel' ),
						'required'        => 'required',
						'country_mode'    => 'auto',
						'initial_country' => 'us',
						'disable'         => false,
						Account_Form_Service::CHANGE_VERIFICATION_KEY => true,
					],
				],

			],
		],
	]
);

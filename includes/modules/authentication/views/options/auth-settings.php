<?php

use Hubu\Admin\Admin_Settings;
use Hubu\Authentication\Application\Username_Generator;
use Hubu\Authentication\Auth_Common;
use Hubu\Authentication\Registration_Default;

defined( 'ABSPATH' ) || exit;
// Main auth section
Admin_Settings::add_section(
	[
		'id'    => 'auth',
		'title' => esc_html__( 'Authentication', 'hubu-panel' ),
		'icon'  => 'fas fa-fingerprint',
	]
);
// The sign-in/up base page. Setup › Pages, beside the panel page — see the
// note in the panel module's settings view for why they belong together.
add_filter(
	'hubu/settings/section/setup_pages',
	function ( $fields ) {
		$fields[] = [
			'id'          => 'auth_page',
			'type'        => 'select',
			'title'       => esc_html__( 'Sign in/up page', 'hubu-panel' ),
			'desc'        => esc_html__( 'select the authentication page', 'hubu-panel' ),
			'placeholder' => esc_html__( 'select page', 'hubu-panel' ),
			'chosen'      => true,
			'ajax'        => true,
			'options'     => 'pages',
			'default'     => get_option( 'hubu_auth_page_id' ),
		];

		return $fields;
	},
	10
);

// Who may get an account at all. A setup-time decision, not a per-form one,
// which is why it no longer sits inside the Register tab.
add_filter(
	'hubu/settings/section/setup_access',
	function ( $fields ) {
		/*
		 * Positive and defaulting to on, like every other switch in the plugin.
		 * It used to be `auth_disable_register`, the one negated boolean here:
		 * `true` meant the feature was OFF and the stored default for "open for
		 * registration" was `false`.
		 *
		 * WIRED. It was not, for a long time: d708431 fixed the name and left
		 * the behaviour alone on purpose, so turning this off changed nothing.
		 * The one reader is now `Auth_Common::registration_is_open()`, and it
		 * has four consumers that must agree — Free's `Register_Handler`,
		 * Pro's `Pro_Register_Handler` (whose OTP branch never reaches Free's,
		 * so it carries its own guard), Pro's login hand-off, and the views
		 * that decide whether to offer the form at all.
		 *
		 * UPF only writes defaults for a screen somebody has saved, so a site
		 * that never opened this tab has no stored value. On a fresh install
		 * that reader follows WordPress's own "Anyone can register" (audit
		 * FA-06); a site that ran Hubu before keeps registration open, as it
		 * always was (Registration_Default). The default shown here is that
		 * same value, so the switch shows what the site actually does, and
		 * saving this screen for any other reason changes nothing.
		 */
		$fields[] = [
			'id'      => 'auth_registration_enabled',
			'type'    => 'switcher',
			'title'   => esc_html__( 'Allow registration', 'hubu-panel' ),
			'desc'    => esc_html__( 'Turn this off and nobody can create a new account. Existing accounts are unaffected.', 'hubu-panel' ),
			'default' => Registration_Default::unsaved_value(),
		];

		$fields[] = [
			'id'          => 'auth_registration_default_role',
			'type'        => 'select',
			'title'       => esc_html__( 'Default user role', 'hubu-panel' ),
			'placeholder' => esc_html__( 'Select a role', 'hubu-panel' ),
			'options'     => 'roles',
			'query_args'  => [
				'exclude' => [ 'administrator' ],
			],
			'default'     => [ 'subscriber' ],
			'dependency'  => [ 'auth_registration_enabled', '==', 'true' ],
		];

		/*
		 * What a new account is called when the sign-up form did not collect a
		 * username (or left it empty). Without this, `wp_insert_user()` refused
		 * the empty login and registration failed.
		 *
		 * The one reader is `Auth_Common::registration_username_mode()`, which
		 * defaults to `email` for a site that never saved this screen. A name the
		 * visitor typed is always kept, whatever is chosen here.
		 */
		$fields[] = [
			'id'         => 'auth_registration_username_mode',
			'type'       => 'radio',
			'title'      => esc_html__( 'Create the username from', 'hubu-panel' ),
			'desc'       => esc_html__( 'Used when the sign-up form has no username field, or it was left empty. A username the visitor types is always kept.', 'hubu-panel' ),
			'options'    => [
				Username_Generator::MODE_EMAIL     => esc_html__( 'Email address: the part before the @, tidied. Uses the phone number if there is no email.', 'hubu-panel' ),
				Username_Generator::MODE_PHONE     => esc_html__( 'Phone number: its digits. Uses the email address if there is no phone number.', 'hubu-panel' ),
				Username_Generator::MODE_GENERATED => esc_html__( 'A unique ID made by the system (for example u48213907). Email and phone are ignored.', 'hubu-panel' ),
			],
			'default'    => Username_Generator::MODE_EMAIL,
			'dependency' => [ 'auth_registration_enabled', '==', 'true' ],
		];

		return $fields;
	},
	10
);

// Security. The password policy moved in from the old General tab: a rule about
// what a password has to look like is a security rule, and leaving it two tabs
// away from the lockout rules meant nobody read them together.
Admin_Settings::add_section(
	[
		'id'     => 'auth_security',
		'parent' => 'auth',
		'title'  => esc_html__( 'Security', 'hubu-panel' ),
		'icon'   => 'fas fa-shield-alt',
		'fields' => [
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Password policy', 'hubu-panel' ),
			],
			[
				'id'      => 'auth_password_policy_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Require strong passwords', 'hubu-panel' ),
				'desc'    => esc_html__( 'Enforce password strength validation globally.', 'hubu-panel' ),
				'default' => false,
			],
			[
				'id'         => 'auth_password_min_length',
				'type'       => 'number',
				'title'      => esc_html__( 'Minimum password length', 'hubu-panel' ),
				'attributes' => [
					'min'  => 4,
					'max'  => 128,
					'step' => 1,
				],
				'default'    => 6,
				'dependency' => [ 'auth_password_policy_enabled', '==', 'true' ],
			],
			[
				'id'          => 'auth_password_strength_requirements',
				'type'        => 'checkbox',
				'title'       => esc_html__( 'Strength requirements', 'hubu-panel' ),
				'placeholder' => esc_html__( 'Select requirements', 'hubu-panel' ),
				'multiple'    => true,
				'chosen'      => true,
				'options'     => [
					'require_uppercase'     => esc_html__( 'Require uppercase', 'hubu-panel' ),
					'require_lowercase'     => esc_html__( 'Require lowercase', 'hubu-panel' ),
					'require_numbers'       => esc_html__( 'Require numbers', 'hubu-panel' ),
					'require_special_chars' => esc_html__( 'Require special characters', 'hubu-panel' ),
				],
				'default'     => [],
				'dependency'  => [ 'auth_password_policy_enabled', '==', 'true' ],
			],
			[
				// No id: a subheading stores nothing, and UPF persists any field
				// that carries one (R3.6g).
				'type'    => 'subheading',
				'content' => esc_html__( 'Login, sign-up and password recovery are reachable without any credential. These limits are what stops them being used for credential stuffing, account enumeration, and making your site send mail or SMS on somebody else\'s behalf. A limit of 0 switches throttling off for that action.', 'hubu-panel' ),
			],
			[
				'id'         => 'auth_throttle_login_attempts',
				'type'       => 'number',
				'title'      => esc_html__( 'Sign-in attempts allowed', 'hubu-panel' ),
				'desc'       => esc_html__( 'Per identifier and IP address, within the window below.', 'hubu-panel' ),
				'attributes' => [
					'min'  => 0,
					'step' => 1,
				],
				'default'    => 10,
			],
			[
				'id'         => 'auth_throttle_login_window_seconds',
				'type'       => 'number',
				'title'      => esc_html__( 'Sign-in window', 'hubu-panel' ),
				'unit'       => esc_html__( 'Seconds', 'hubu-panel' ),
				'attributes' => [
					'min'  => 60,
					'step' => 60,
				],
				'default'    => 900,
			],
			[
				'id'         => 'auth_throttle_registration_attempts',
				'type'       => 'number',
				'title'      => esc_html__( 'Sign-ups allowed', 'hubu-panel' ),
				'attributes' => [
					'min'  => 0,
					'step' => 1,
				],
				'default'    => 5,
			],
			[
				'id'         => 'auth_throttle_registration_window_seconds',
				'type'       => 'number',
				'title'      => esc_html__( 'Sign-up window', 'hubu-panel' ),
				'unit'       => esc_html__( 'Seconds', 'hubu-panel' ),
				'attributes' => [
					'min'  => 60,
					'step' => 60,
				],
				'default'    => 3600,
			],
			[
				'id'         => 'auth_throttle_password_reset_attempts',
				'type'       => 'number',
				'title'      => esc_html__( 'Recovery requests allowed', 'hubu-panel' ),
				'desc'       => esc_html__( 'Each one sends an email or an SMS, so this is also a bill.', 'hubu-panel' ),
				'attributes' => [
					'min'  => 0,
					'step' => 1,
				],
				'default'    => 5,
			],
			[
				'id'         => 'auth_throttle_password_reset_window_seconds',
				'type'       => 'number',
				'title'      => esc_html__( 'Recovery window', 'hubu-panel' ),
				'unit'       => esc_html__( 'Seconds', 'hubu-panel' ),
				'attributes' => [
					'min'  => 60,
					'step' => 60,
				],
				'default'    => 3600,
			],
			[
				'id'         => 'auth_throttle_lockout_seconds',
				'type'       => 'number',
				'title'      => esc_html__( 'Lockout after the allowance runs out', 'hubu-panel' ),
				'unit'       => esc_html__( 'Seconds', 'hubu-panel' ),
				'desc'       => esc_html__( 'How long a caller waits once they have used up the attempts above. Leave it empty to lock out for the length of that action\'s own window, which is what happens today. A value shorter than the window is raised to the window, since a shorter lockout would just hand out a fresh allowance early.', 'hubu-panel' ),
				'attributes' => [
					'min'  => 60,
					'step' => 60,
				],
				'default'    => '',
			],
			[
				'id'      => 'auth_locked_account_message',
				'type'    => 'textarea',
				'title'   => esc_html__( 'Message shown to a locked account', 'hubu-panel' ),
				'desc'    => esc_html__( 'Shown when somebody signs in with correct credentials to an account you have locked. Say nothing you would not want the person holding that password to read — leave it empty for a neutral default.', 'hubu-panel' ),
				'default' => '',
			],
		],
	]
);
// Auth screens. Registered under Appearance, not under Authentication: this is
// styling, and styling now lives in one tab whatever surface it dresses.
Admin_Settings::add_section(
	[
		'id'     => 'auth_graphic',
		'parent' => 'appearance',
		'title'  => esc_html__( 'Auth screens', 'hubu-panel' ),
		'icon'   => 'fas fa-fingerprint',
		'fields' => [
			/*
			 * A plain select, as in the notification module's email view picker.
			 * This was an image_select whose three options — `basic` plus the
			 * placeholders `value-2` / `value-3` — all loaded the same placeholder
			 * image from a third-party site over plain HTTP, a request to another
			 * server on every settings screen. Only `basic` has ever been rendered.
			 */
			[
				'id'      => 'auth_template',
				'type'    => 'select',
				'title'   => esc_html__( 'Select graphic', 'hubu-panel' ),
				'options' =>
					$this->do_filter(
						'authentication/graphic_template_select',
						[
							'basic' => esc_html__( 'Basic', 'hubu-panel' ),
						]
					),
				'default' => 'basic',
			],
			[
				'id'         => 'auth_basic_logo',
				'type'       => 'fieldset',
				'title'      => esc_html__( 'Logo section', 'hubu-panel' ),
				'dependency' => [ 'auth_template', '==', 'basic' ],
				'fields'     => [
					[
						'id'      => 'logo',
						'type'    => 'media',
						'title'   => esc_html__( 'Logo', 'hubu-panel' ),
						'desc'    => esc_html__( 'SVG, PNG or JPG. The size is set by the height below, so the original dimensions of the file do not matter.', 'hubu-panel' ),
						'library' => 'image',
					],
					[
						'id'         => 'height',
						'type'       => 'number',
						'title'      => esc_html__( 'Logo height', 'hubu-panel' ),
						'desc'       => esc_html__( 'The width follows the logo proportions and never exceeds the form. Between 16 and 80.', 'hubu-panel' ),
						'unit'       => esc_html__( 'px', 'hubu-panel' ),
						'attributes' => [
							'min'  => 16,
							'max'  => 80,
							'step' => 1,
						],
						'default'    => 32,
					],
					[
						'id'    => 'link',
						'type'  => 'link',
						'title' => esc_html__( 'Link', 'hubu-panel' ),
					],
					[
						'id'    => 'text',
						'type'  => 'text',
						'title' => esc_html__( 'Text', 'hubu-panel' ),
						'desc'  => esc_html__( 'The text will be displayed next to your logo, something like your brand name', 'hubu-panel' ),
					],
				],
			],
			[
				'id'                    => 'auth_basic_background',
				'type'                  => 'background',
				'title'                 => esc_html__( 'Background', 'hubu-panel' ),
				'background_gradient'   => true,
				'background_origin'     => false,
				'background_clip'       => true,
				'background_blend_mode' => false,
				'default'               => [
					'background-color'              => '#F8F8F8',
					'background-gradient-color'     => '#F8F8F8',
					'background-gradient-direction' => 'to bottom',
					'background-size'               => 'cover',
					'background-position'           => 'center center',
					'background-repeat'             => 'repeat',

				],
				'dependency'            => [ 'auth_template', '==', 'basic' ],
			],
			[
				'id'         => 'auth_basic_tabs',
				'type'       => 'tabbed',
				'title'      => esc_html__( 'Tabs', 'hubu-panel' ),
				'dependency' => [ 'auth_template', '==', 'basic' ],
				'tabs'       => [
					[
						'title'  => esc_html__( 'Login', 'hubu-panel' ),
						'icon'   => 'fas fa-sign-in-alt',
						'fields' => [
							[
								'id'    => 'login_title',
								'type'  => 'text',
								'title' => esc_html__( 'Title', 'hubu-panel' ),
							],
							[
								'id'    => 'login_subtitle',
								'type'  => 'textarea',
								'title' => esc_html__( 'Subtitle', 'hubu-panel' ),
							],
						],
					],
					[
						'title'  => esc_html__( 'Register', 'hubu-panel' ),
						'icon'   => 'fas fa-user-plus',
						'fields' => [
							[
								'id'    => 'register_title',
								'type'  => 'text',
								'title' => esc_html__( 'Title', 'hubu-panel' ),
							],
							[
								'id'    => 'register_subtitle',
								'type'  => 'textarea',
								'title' => esc_html__( 'Subtitle', 'hubu-panel' ),
							],
						],
					],
					[
						'title'  => esc_html__( 'Forgot password', 'hubu-panel' ),
						'icon'   => 'fas fa-key',
						'fields' => [
							[
								'id'    => 'forgot_title',
								'type'  => 'text',
								'title' => esc_html__( 'Title', 'hubu-panel' ),
							],
							[
								'id'    => 'forgot_subtitle',
								'type'  => 'textarea',
								'title' => esc_html__( 'Subtitle', 'hubu-panel' ),
							],
						],
					],
					[
						'title'  => esc_html__( 'Reset password', 'hubu-panel' ),
						'icon'   => 'fas fa-undo',
						'fields' => [
							[
								'id'    => 'reset_title',
								'type'  => 'text',
								'title' => esc_html__( 'Title', 'hubu-panel' ),
							],
							[
								'id'    => 'reset_subtitle',
								'type'  => 'textarea',
								'title' => esc_html__( 'Subtitle', 'hubu-panel' ),
							],
						],
					],
					[
						'title'  => esc_html__( 'Forgot check email', 'hubu-panel' ),
						'icon'   => 'fas fa-envelope',
						'fields' => [
							[
								'id'    => 'forgot_check_email_title',
								'type'  => 'text',
								'title' => esc_html__( 'Title', 'hubu-panel' ),
							],
							[
								'id'    => 'forgot_check_email_subtitle',
								'type'  => 'textarea',
								'title' => esc_html__( 'Subtitle', 'hubu-panel' ),
							],
						],
					],
				],
				// One home for these strings: the multilingual layer compares stored
				// values with them to spot untouched defaults (spec R1).
				'default'    => \Hubu\Authentication\Auth_Translatables::screen_defaults(),
			],
		],
	]
);
// Login
Admin_Settings::add_section(
	[
		'id'     => 'auth_login',
		'parent' => 'auth',
		'title'  => esc_html__( 'Login', 'hubu-panel' ),
		'icon'   => 'fas fa-sign-in-alt',
		'fields' => [
			[
				'id'          => 'auth_login_fields',
				'type'        => 'select',
				'title'       => esc_html__( 'Login main field', 'hubu-panel' ),
				'desc'        => esc_html__( 'An ID that can be used to identify the user when entering, such as email, phone number and more', 'hubu-panel' ),
				'chosen'      => true,
				'multiple'    => true,
				'placeholder' => esc_html__( 'select some method', 'hubu-panel' ),
				'options'     => Auth_Common::get_unique_fields(),
				'default'     => [ 'username', 'email' ],
			],
		],
	]
);
// Register
Admin_Settings::add_section(
	[
		'id'     => 'auth_register',
		'parent' => 'auth',
		'title'  => esc_html__( 'Register', 'hubu-panel' ),
		'icon'   => 'fas fa-user-plus',
		'fields' => [
			[
				'id'      => 'auth_registration_privacy_policy_enabled',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Accept privacy policy', 'hubu-panel' ),
				'desc'    => esc_html__( 'The option of privacy policy in the registration form and the requirement to accept it', 'hubu-panel' ),
				'default' => true,
			],
			[
				'id'          => 'auth_privacy_policy_page',
				'type'        => 'select',
				'title'       => esc_html__( 'Privacy page', 'hubu-panel' ),
				'desc'        => esc_html__( 'select the privacy and policy page', 'hubu-panel' ),
				'placeholder' => esc_html__( 'select page', 'hubu-panel' ),
				'chosen'      => true,
				'ajax'        => true,
				'options'     => 'pages',
				'dependency'  => [ 'auth_registration_privacy_policy_enabled', '==', 'true' ],
			],
		],
	]
);
// Recovery
Admin_Settings::add_section(
	[
		'id'     => 'auth_forgot_pass',
		'parent' => 'auth',
		'title'  => esc_html__( 'Recovery', 'hubu-panel' ),
		'icon'   => 'fas fa-undo',
		'fields' => [
			[
				'id'          => 'auth_password_reset_fields',
				'type'        => 'select',
				'title'       => esc_html__( 'Recovery main field', 'hubu-panel' ),
				'desc'        => esc_html__( 'An ID that can be used to identify the user when entering, such as email, phone number and more', 'hubu-panel' ),
				'chosen'      => true,
				'multiple'    => true,
				'placeholder' => esc_html__( 'select some method', 'hubu-panel' ),
				'options'     => Auth_Common::get_unique_fields(),
				'default'     => [ 'username', 'email' ],
			],
		],
	]
);
// Redirects.
//
// Three identically-shaped switch/link pairs that used to sit one per tab, so
// nobody could see all three at once or tell they behaved the same way.
Admin_Settings::add_section(
	[
		'id'     => 'auth_redirects',
		'parent' => 'auth',
		'title'  => esc_html__( 'Redirects', 'hubu-panel' ),
		'icon'   => 'fas fa-directions',
		'fields' => [
			[
				'id'    => 'auth_login_redirect_enabled',
				'type'  => 'switcher',
				'title' => esc_html__( 'Redirect after login', 'hubu-panel' ),
			],
			[
				'id'         => 'auth_login_redirect_url',
				'type'       => 'link',
				'title'      => esc_html__( 'Login redirect link', 'hubu-panel' ),
				'dependency' => [ 'auth_login_redirect_enabled', '==', 'true' ],
			],
			[
				'id'    => 'auth_registration_redirect_enabled',
				'type'  => 'switcher',
				'title' => esc_html__( 'Redirect after register', 'hubu-panel' ),
			],
			[
				'id'         => 'auth_registration_redirect_url',
				'type'       => 'link',
				'title'      => esc_html__( 'Register redirect link', 'hubu-panel' ),
				'dependency' => [ 'auth_registration_redirect_enabled', '==', 'true' ],
			],
			[
				'id'    => 'auth_password_reset_redirect_enabled',
				'type'  => 'switcher',
				'title' => esc_html__( 'Redirect after reset password', 'hubu-panel' ),
			],
			[
				'id'         => 'auth_password_reset_redirect_url',
				'type'       => 'link',
				'title'      => esc_html__( 'Reset password redirect link', 'hubu-panel' ),
				'dependency' => [ 'auth_password_reset_redirect_enabled', '==', 'true' ],
			],
		],
	]
);
// Admin notice on new registrations. Contributed into Notifications › Email,
// because that is where somebody looks for "which emails does this site send".
add_filter(
	'hubu/settings/section/email_config',
	function ( $fields ) {
		$fields[] = [
			'id'      => 'auth_registration_admin_notice_enabled',
			'type'    => 'switcher',
			'title'   => esc_html__( 'New registration notice', 'hubu-panel' ),
			'desc'    => esc_html__( 'Sending an email to the admin when registering a new user (WordPress default email)', 'hubu-panel' ),
			'default' => true,
		];

		return $fields;
	},
	10
);
// Reset Pass email.
//
// `email_reset_pass_content` used to live here as a wp_editor field. Its only
// reader was Reset_Email_link, whose only caller was the never-instantiated
// Hubu\Authentication\Rest — both deleted, both referencing classes that no
// longer exist at all. Editing the field was therefore a complete no-op with
// nothing in the UI saying so: the same write-only-field shape this refactor
// was built to remove. The password-reset BODY is now the
// `auth_password_reset_email` notification template, editable in the
// notification settings panel, which is the one place that actually renders it.
//
// The `email_reset_pass` SECTION is gone with it, for the same reason one step
// removed: its only remaining field, `email_reset_pass_title`, duplicated the
// subject line that the `auth_password_reset_email` template already exposes,
// in a different tab, with the losing copy winning on a fresh install and the
// template's copy winning after any save. The stored value is untouched and
// still read — `Authentication::declare_notification_templates()` carries it
// over as that template's default subject — so a site that customised it keeps
// its subject line. There is now one place to edit it.

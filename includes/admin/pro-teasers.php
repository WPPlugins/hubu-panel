<?php
/**
 * Pro feature teasers — configuration.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

defined( 'ABSPATH' ) || exit;

/*
 * What Hubu Free says about Hubu Pro, beyond Pro's own settings.
 *
 * The locked tabs and fields are not written here. They are Pro's settings
 * screen itself — every Pro tab, and every field Pro adds to a tab the free
 * plugin owns — exported from Pro by `composer export-pro-teasers` into
 * pro-teasers-snapshot.php and joined in by Pro_Teaser_Assembly. They were
 * hand-written once, and a hand copy drifted within weeks: a sorter where Pro
 * has a box manager, a text box where Pro has a menu builder, reworded titles,
 * and marketing cards where Pro has real fields. `composer sync-pro-teasers --
 * --check`, part of `make lint`, fails once the snapshot is stale.
 *
 * What stays here is the selling, which Pro has no copy for:
 *
 * cta        Upgrade destination and the UTM parameters appended to it.
 * badge      Text of the pill shown beside every locked field and tab.
 * tooltip    Fallback copy for a field's accessible name.
 * cta_label  Fallback button label for a locked field's call to action.
 * showcases  The card opening a Pro tab, by section id. A parent tab has no
 *            fields to hold one, so its card opens its first sub-tab.
 * requires   Tabs shown only when an environment fact holds, by section id.
 *            A sub-tab inherits its parent's.
 * tooltips   The one-line benefit shown on a locked field, by Pro field id.
 * ignore     Pro field ids left out, each with the reason. Keep this to
 *            fields whose teaser would misstate what Free already does:
 *            anything else Pro ships, Free shows.
 *
 * This is a PHP array rather than JSON on purpose. Every visible string has to
 * pass through a real `esc_html__()` call to be extracted into the .pot file —
 * a string that lives in JSON and is translated later through a variable is
 * invisible to the scanner and could never be translated at all.
 */

return array(

	'cta'       => array(
		'url' => 'https://hubu.pro/pricing/',
		'utm' => array(
			'utm_source'   => 'Plugin',
			'utm_campaign' => 'WP',
		),
	),

	'badge'     => esc_html__( 'Pro', 'hubu-panel' ),
	'tooltip'   => esc_html__( 'This setting is part of Hubu Panel Pro.', 'hubu-panel' ),
	'cta_label' => esc_html__( 'Unlock with Pro', 'hubu-panel' ),

	'showcases' => array(
		'graphic_general'     => array(
			'heading'  => esc_html__( 'Make the panel look like it belongs to you', 'hubu-panel' ),
			'content'  => esc_html__( 'Free ships one clean default theme. Pro hands you the controls: your brand colour, light or dark, the menu and navbar styles, and how wide the content sits — applied across every panel page at once.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Your brand colour across every surface', 'hubu-panel' ),
				esc_html__( 'Light, dark and semi-dark', 'hubu-panel' ),
				esc_html__( 'Menu and navbar styles to match your site', 'hubu-panel' ),
				esc_html__( 'Boxed or full-width content', 'hubu-panel' ),
			),
		),
		'graphic_typography'  => array(
			'heading'  => esc_html__( 'Set the panel’s type, not just its colours', 'hubu-panel' ),
			'content'  => esc_html__( 'Choose the panel’s typeface, size and weight, and let Pro load only what the panel actually uses.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Family, size and weight in one control', 'hubu-panel' ),
				esc_html__( 'Google Fonts, or a font your theme registers', 'hubu-panel' ),
				esc_html__( 'Only the used weights get loaded', 'hubu-panel' ),
			),
		),
		'panel_avatar'        => array(
			'heading'  => esc_html__( 'Let people upload their own picture', 'hubu-panel' ),
			'content'  => esc_html__( 'Free falls back to Gravatar. Pro adds a real upload flow, with the picture re-encoded server-side so nothing but an image can ever be stored.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Upload and replace from the panel', 'hubu-panel' ),
				esc_html__( 'Re-encoded on upload, so no disguised files', 'hubu-panel' ),
				esc_html__( 'Size, format and rate limits you set', 'hubu-panel' ),
				esc_html__( 'Replaces WordPress avatars site-wide', 'hubu-panel' ),
			),
		),
		'otp'                 => array(
			'heading'  => esc_html__( 'Sign people in without a password', 'hubu-panel' ),
			'content'  => esc_html__( 'A one-time code by SMS or email, with the rate limits that make it safe to expose: expiry, resend interval, attempt caps and per-address request caps.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Login, registration and password reset by code', 'hubu-panel' ),
				esc_html__( 'Expiry and resend interval you control', 'hubu-panel' ),
				esc_html__( 'Attempt and request limits against brute force', 'hubu-panel' ),
				esc_html__( 'Works with the SMS gateways Pro ships', 'hubu-panel' ),
			),
		),
		'auth_verification'   => array(
			'heading'  => esc_html__( 'Know that an email address or phone number is real', 'hubu-panel' ),
			'content'  => esc_html__( 'Pro proves each address and number with its own code: before a new account first signs in, for existing users by a deadline you set, and before a changed address replaces the old one.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Required verification at registration', 'hubu-panel' ),
				esc_html__( 'A deadline for existing users, with a grace period', 'hubu-panel' ),
				esc_html__( 'Codes only to verified destinations', 'hubu-panel' ),
				esc_html__( 'Abandoned sign-ups cleaned up automatically', 'hubu-panel' ),
			),
		),
		'sms_config'          => array(
			'heading'  => esc_html__( 'Send the messages your panel already wants to send', 'hubu-panel' ),
			'content'  => esc_html__( 'Connect a gateway once and Pro routes one-time codes, announcements and notifications through it. Bring your own provider if yours is not listed.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Ready-made gateway integrations', 'hubu-panel' ),
				esc_html__( 'A custom gateway you define yourself', 'hubu-panel' ),
				esc_html__( 'Settings generated from each provider’s own fields', 'hubu-panel' ),
			),
		),
		'sms_patterns'        => array(
			'heading'  => esc_html__( 'Map Hubu’s variables onto your provider’s templates', 'hubu-panel' ),
			'content'  => esc_html__( 'Providers that require pre-approved message templates need each placeholder wired to a value. Pro does that mapping in the interface, per message type.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'One mapping per message type', 'hubu-panel' ),
				esc_html__( 'Hubu variables or fixed values', 'hubu-panel' ),
				esc_html__( 'No code for pattern-based providers', 'hubu-panel' ),
			),
		),
		'woocommerce'         => array(
			'heading'  => esc_html__( 'My Account, absorbed into the panel', 'hubu-panel' ),
			'content'  => esc_html__( 'Free turns the WooCommerce account pages into panel endpoints. Pro takes over how they look and behave, starting with the panel styling and growing from there.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Orders, downloads and addresses as native endpoints', 'hubu-panel' ),
				esc_html__( 'Panel styling applied to every My Account screen', 'hubu-panel' ),
			),
		),
		'woocommerce_graphic' => array(
			'heading'  => esc_html__( 'Make My Account look like the rest of your panel', 'hubu-panel' ),
			'content'  => esc_html__( 'WooCommerce brings its own styling to the account pages. Pro restyles orders, downloads, addresses and the account forms to match the panel around them.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Themed orders, downloads and addresses', 'hubu-panel' ),
				esc_html__( 'Account forms that match the panel', 'hubu-panel' ),
				esc_html__( 'One switch, no template overrides', 'hubu-panel' ),
			),
		),
		'custom_code'         => array(
			'heading'  => esc_html__( 'Your own CSS, without a child theme', 'hubu-panel' ),
			'content'  => esc_html__( 'When a setting does not go far enough, Pro lets you write CSS straight into the panel and the sign-in screens — loaded only on the pages it applies to.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Separate CSS for the panel and the auth screens', 'hubu-panel' ),
				esc_html__( 'Loaded only where it is needed', 'hubu-panel' ),
				esc_html__( 'No child theme, no file editing', 'hubu-panel' ),
			),
		),
		'ticket'              => array(
			'heading'  => esc_html__( 'A help desk inside the user panel', 'hubu-panel' ),
			'content'  => esc_html__( 'Customers open tickets from their panel and follow every answer there. Your team works them from one desk in wp-admin, with departments, canned responses and internal notes.', 'hubu-panel' ),
			'benefits' => array(
				esc_html__( 'Departments with their own teams and leads', 'hubu-panel' ),
				esc_html__( 'Email and SMS notices for every reply', 'hubu-panel' ),
				esc_html__( 'Files and voice notes on any message', 'hubu-panel' ),
				esc_html__( 'Support periods for WooCommerce products', 'hubu-panel' ),
			),
		),
	),

	'requires'  => array(
		'woocommerce'         => array( 'woocommerce' ),
		'woocommerce_graphic' => array( 'woocommerce' ),
	),

	'tooltips'  => array(
		'panel_primary_color'                 => esc_html__( 'Set one colour and Pro derives the whole palette from it.', 'hubu-panel' ),
		'panel_menu_navigation'               => esc_html__( 'Choose the navigation that fits how many endpoints you run.', 'hubu-panel' ),
		'appearance_typography'               => esc_html__( 'Family, size, weight and line height in one control.', 'hubu-panel' ),
		'panel_avatar_formats'                => esc_html__( 'Pro re-encodes every upload, so the format you accept is the format you get.', 'hubu-panel' ),
		'panel_avatar_gravatar_cache_enabled' => esc_html__( 'Fewer external requests on every panel page.', 'hubu-panel' ),
		'auth_otp_attempt_limit'              => esc_html__( 'Locks the code after this many wrong guesses.', 'hubu-panel' ),
		'sms_gateway'                         => esc_html__( 'Pro adds a settings panel per gateway, generated from the provider’s own fields.', 'hubu-panel' ),
		'woocommerce_panel_styles_enabled'    => esc_html__( 'One switch instead of a pile of template overrides.', 'hubu-panel' ),
		'auth_login_otp_enabled'              => esc_html__( 'Passwordless sign-in, with rate limits included.', 'hubu-panel' ),
		'asset_cleanup_rules_advanced'        => esc_html__( 'As many rules as you need, matched by handle or by URL.', 'hubu-panel' ),
		'auth_registration_otp_enabled'       => esc_html__( 'Cuts throwaway registrations without adding a CAPTCHA.', 'hubu-panel' ),
		'panel_header_user_menu'              => esc_html__( 'A full menu builder, not a single link.', 'hubu-panel' ),
		'panel_header_icons'                  => esc_html__( 'Unread counts and the cart, one click from every panel page.', 'hubu-panel' ),
		'panel_dashboard_layout'              => esc_html__( 'Free shows the default set; Pro lets you compose it.', 'hubu-panel' ),
		'asset_cleanup_plugin_%s_enabled'     => esc_html__( 'Free clears the known offenders; Pro lets you decide plugin by plugin.', 'hubu-panel' ),
	),

	/*
	 * Pro options deliberately left out, with the reason. A teaser here would
	 * claim, wrongly, that Free cannot do something it does.
	 */
	'ignore'    => array(
		'auth_login_password_enabled'   => 'Free already signs in with a password. Teasing Pro\'s toggle reads as though Free cannot.',
		'panel_avatar_gravatar_enabled' => 'Free already falls back to Gravatar, so this is not a Pro capability.',
	),
);

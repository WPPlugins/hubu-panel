<?php
/**
 * The canonical order of the settings sections.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Section_Map class.
 *
 * One table that decides where every settings tab sits, in Free and in Pro.
 *
 * Why this exists
 * ---------------
 * UPF sorts sections by `priority` and, when a section does not declare one,
 * hands it a running counter starting at 100 (see `UPF_Options::pre_tabs()`).
 * A counter means "whatever order the modules happened to load in", so the nav
 * used to be half hand-picked magic numbers and half accident.
 *
 * The accident had teeth. Free's Pro teasers declared 400/500/600 for Graphic,
 * SMS and WooCommerce, while the real Pro sections declared nothing at all —
 * so installing Pro moved those tabs from 400/500/600 up to ~130 and reshuffled
 * the whole screen. Pro is supposed to be Free plus more, not Free rearranged.
 *
 * So: every section id gets its number here, both plugins read it through
 * `Admin_Settings::add_section()`, and registration order stops mattering.
 * A section that passes its own `priority` still wins — this is a default, not
 * a lock.
 *
 * @codeCoverageIgnore
 */
final class Section_Map {

	/**
	 * Top-level tabs, in the order they appear.
	 *
	 * The gaps are deliberate: a new tab between two of these should be able to
	 * land without renumbering anything below it.
	 *
	 * @var array<string, int>
	 */
	private const TOP_LEVEL = array(
		'overview'      => 10,
		'setup'         => 100,
		'panel'         => 200,
		'auth'          => 300,
		'appearance'    => 400,
		'notifications' => 500,
		'woocommerce'   => 600,
		'messaging'     => 650,
		'ticket'        => 660,
		'asset_cleanup' => 700,
		'backup'        => 900,
	);

	/**
	 * Sub-sections, grouped under the tab they belong to.
	 *
	 * Every sub-section is listed. A single sub-section with a number while its
	 * siblings have none is how Avatar used to jump above Page, and that is the
	 * failure mode this map is here to make impossible.
	 *
	 * @var array<string, int>
	 */
	private const SUB_SECTIONS = array(
		// Setup.
		'setup_pages'                => 10,
		'setup_access'               => 20,
		'setup_languages'            => 30,

		// Panel.
		'panel_graphic'              => 10,
		'panel_header'               => 20,
		'panel_footer'               => 25,
		'panel_avatar'               => 30,

		// Authentication.
		'auth_login'                 => 10,
		'auth_register'              => 20,
		'auth_forgot_pass'           => 30,
		'auth_redirects'             => 40,
		'auth_security'              => 50,
		'otp'                        => 60,
		'auth_verification'          => 70,

		// Appearance.
		'graphic_general'            => 10,
		'graphic_typography'         => 20,
		'auth_graphic'               => 30,
		'email_graphic'              => 40,
		'woocommerce_graphic'        => 50,
		'custom_code'                => 60,

		// Notifications. The generated `notification_templates_*` sections
		// continue from TEMPLATE_BASE; see template_priority().
		'email_config'               => 10,
		'sms_config'                 => 20,
		'sms_patterns'               => 30,

		// Messaging (Pro).
		'messaging_announcements'    => 10,
		'messaging_private_messages' => 20,

		// Tickets (Pro). `ticket_woocommerce` is owned by the WooCommerce
		// module and only registered when WooCommerce is active.
		'ticket_general'             => 10,
		'ticket_numbering'           => 20,
		'ticket_woocommerce'         => 30,
		'ticket_attachments'         => 40,
		'ticket_lifecycle'           => 50,
		'ticket_notifications'       => 60,
		'ticket_rating'              => 70,
		'ticket_articles'            => 80,
		'ticket_labels'              => 90,
		'ticket_retention'           => 100,
	);

	/**
	 * Where the generated notification-template sections start, and how far
	 * apart they sit. They come last inside Notifications, after Email and SMS.
	 */
	private const TEMPLATE_BASE = 40;
	private const TEMPLATE_STEP = 10;

	/**
	 * The priority for a section id, or null when the map does not know it.
	 *
	 * Returned as a string because that is what UPF and the rest of the
	 * settings code pass around.
	 *
	 * @param string $id Section id.
	 * @return string|null
	 */
	public static function priority( string $id ): ?string {
		$map = self::all();

		return isset( $map[ $id ] ) ? (string) $map[ $id ] : null;
	}

	/**
	 * The priority for the nth generated notification-template section.
	 *
	 * @param int $index Zero-based position among the template sections.
	 * @return string
	 */
	public static function template_priority( int $index ): string {
		return (string) ( self::TEMPLATE_BASE + ( max( 0, $index ) * self::TEMPLATE_STEP ) );
	}

	/**
	 * The whole map, filterable.
	 *
	 * @return array<string, int>
	 */
	public static function all(): array {
		/**
		 * Filters the canonical settings-section order.
		 *
		 * Keys are section ids, values are UPF priorities: lower sorts first.
		 * Top-level tabs and sub-sections share this table — a sub-section's
		 * number is only ever compared with its siblings under the same parent.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, int> $map Section id => priority.
		 */
		$map = apply_filters( 'hubu/settings/section_priorities', self::TOP_LEVEL + self::SUB_SECTIONS );

		return is_array( $map ) ? $map : self::TOP_LEVEL + self::SUB_SECTIONS;
	}
}

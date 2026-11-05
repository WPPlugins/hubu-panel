<?php
/**
 * Notification module admin settings surface.
 *
 * Owns every settings section this module registers: the sender/graphic
 * config for the built-in email channel, and one generated sub-section per
 * template-registry section. Additive and dark: nothing constructs this yet,
 * so no settings section appears in wp-admin until the composition root wires
 * this class in a later task.
 *
 * Layering fix: the old (plural) module's `EmailChannel` (an Infrastructure
 * class) registered its own admin settings via `register_settings()` — an
 * infrastructure class doing an admin job. This class is the correction:
 * settings registration belongs here, not on the channel.
 *
 * @since      1.9.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Admin
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Admin;

use Hubu\Admin\Admin_Settings;
use Hubu\Admin\Section_Map;
use Hubu\Notification\Domain\Template_Registry_Interface;
use Hubu\Notification\Domain\Value_Objects\Template_Definition;
use Hubu\Notification\Infrastructure\Email_Channel;
use Hubu\Traits\Hooker;
use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Admin class.
 */
final class Admin {

	use Hooker;

	/**
	 * Constructor.
	 *
	 * @param Template_Registry_Interface $templates Source of the generated per-template settings sections.
	 */
	public function __construct(
		private Template_Registry_Interface $templates
	) {
	}

	/**
	 * Hook this class into WordPress. Called by the composition root.
	 *
	 * @return void
	 */
	public function register(): void {
		// Hooker::action() does NOT prepend 'hubu/' (unlike do_action()/
		// do_filter()) — real tag: init, WordPress's own native hook.
		//
		// This used to be `admin_init`, which was too late to render at all:
		// UPF instantiates each options screen from `UPF::setup()` on `init`
		// 10 and takes a snapshot of the sections registered by then
		// (`UPF_Options::__construct()`), so nothing added on `admin_init`
		// ever reached the screen. `init` 9 is the last slot before that
		// snapshot, and it is still late enough for the registry: every
		// contributor declares its templates from a module constructor, and
		// modules are constructed on `init` 5.
		$this->action( 'init', 'register_settings', 9 );
	}

	/**
	 * Build every settings section this module owns.
	 *
	 * Guarded end-to-end: a throwing template registry (its sections()/all()
	 * run a do_filter() this class does not control) must never white-screen
	 * wp-admin. The sender/graphic sections register unconditionally, ahead
	 * of the guarded template-section pass, so they are unaffected either way.
	 *
	 * @return void
	 */
	public function register_settings(): void {
		$this->register_sender_settings();
		$this->register_graphic_settings();

		try {
			$this->register_template_settings();
		} catch ( Throwable $e ) {
			// Real tag: hubu/notification/admin_error.
			//
			// INTERNAL SPI (ITEM 4). Fired so a broken settings panel is not
			// invisible, not as a supported extension point: the message is
			// free-form, there is exactly one call site, and both may change
			// with the admin UI. Watch `hubu/notification/registry_error`
			// instead if you care about template/channel registration failing —
			// that is the public tag, and it fires for the underlying cause.
			$this->do_action( 'notification/admin_error', $e->getMessage() );
		}
	}

	/**
	 * A1 — the sender settings. This fixes a live bug: the predecessor
	 * registered `sender_email_address`/`sender_email_name`/`reply_to_email`
	 * but every consumer read `from_email`/`from_name`/`reply_to` — two
	 * disjoint vocabularies in one file, so these admin fields were
	 * write-only and every outgoing email used `admin_email` regardless of
	 * what the user configured (C2/C3). One vocabulary now: these are the
	 * EXACT same three ids `Email_Channel::build_headers()` reads. There is
	 * no migration of the old keys — they were never read, and the product is
	 * pre-launch.
	 *
	 * @return void
	 */
	private function register_sender_settings(): void {
		// The `email` tab is gone: it held sender config, email branding and
		// nothing else, while the message bodies lived in a second top-level
		// tab and SMS in a third — three tabs for one subject. Sender config
		// is now Notifications › Email, the branding moved to Appearance, and
		// the templates are the rest of this tab. The `notifications` parent
		// is registered by Option_Center, because Pro's SMS sections land in
		// it too.
		Admin_Settings::add_section(
			array(
				'id'     => 'email_config',
				'parent' => 'notifications',
				'title'  => esc_html__( 'Email', 'hubu-panel' ),
				'icon'   => 'fas fa-envelope',
				'fields' => array(
					array(
						'id'      => 'notification_sender_email', // C2/C3 vocabulary lock.
						'type'    => 'text',
						'title'   => esc_html__( 'Sender email', 'hubu-panel' ),
						'desc'    => esc_html__( 'Something like info@yoursite.com, Use valid email to reduce email spam rates', 'hubu-panel' ),
						'default' => get_option( 'admin_email' ),
					),
					array(
						'id'      => 'notification_sender_name', // C2/C3 vocabulary lock.
						'type'    => 'text',
						'title'   => esc_html__( 'Sender name', 'hubu-panel' ),
						'default' => get_bloginfo( 'name' ),
					),
					array(
						'id'    => 'notification_reply_to', // C2/C3 vocabulary lock.
						'type'  => 'text',
						'title' => esc_html__( 'Reply-To Email', 'hubu-panel' ),
						'desc'  => esc_html__( 'Email address for replies (optional)', 'hubu-panel' ),
					),
				),
			)
		);
	}

	/**
	 * A2 — the graphic sub-section. Real branding settings the view
	 * (Deliverable C) finally consumes. Two fixes relative to the old
	 * version:
	 * - The `options` filter tag was `notifications/email_template_select`
	 *   (plural `notifications`), the only tag in this module using that
	 *   plural segment — corrected to `notification/email_view_select`
	 *   (real tag: `hubu/notification/email_view_select`).
	 * - The old defaults pointed at placeholder images on a third-party
	 *   site over plain HTTP, including a misspelled
	 *   `'secound'` option value. Dropped entirely: a plain `select` with
	 *   `simple` as the only built-in option, no external asset.
	 *
	 * @return void
	 */
	private function register_graphic_settings(): void {
		Admin_Settings::add_section(
			array(
				'id'     => 'email_graphic',
				'parent' => 'appearance',
				'title'  => esc_html__( 'Email', 'hubu-panel' ),
				'icon'   => 'fas fa-envelope-open-text',
				'fields' => array(
					array(
						'id'      => 'notification_email_template',
						'type'    => 'select',
						'title'   => esc_html__( 'Select graphic', 'hubu-panel' ),
						// Real tag: hubu/notification/email_view_select.
						'options' => $this->do_filter(
							'notification/email_view_select',
							array( 'simple' => esc_html__( 'Simple', 'hubu-panel' ) )
						),
						'default' => 'simple',
					),
					array(
						'type'       => 'content',
						'content'    => esc_html__( 'Buttons, links, the code box and the accent bar use the plugin\'s primary color, so emails always match your panel and login pages. Every color is contrast-checked automatically for light and dark mail apps.', 'hubu-panel' ),
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),

					// Brand.
					array(
						'type'       => 'subheading',
						'content'    => esc_html__( 'Brand', 'hubu-panel' ),
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'          => 'notification_email_brand_name',
						'type'        => 'text',
						'title'       => esc_html__( 'Brand name', 'hubu-panel' ),
						'desc'        => esc_html__( 'Shown in the header (when no logo is set), the copyright line and the default signature. Leave empty to use the site title.', 'hubu-panel' ),
						'placeholder' => $this->site_name(),
						'dependency'  => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_logo',
						'type'       => 'media',
						'title'      => esc_html__( 'Logo', 'hubu-panel' ),
						'desc'       => esc_html__( 'PNG or JPG, at least twice the display width for sharp screens. Many mail apps block images until the reader allows them, so the brand name is used as the alt text. Avoid SVG: most mail apps do not display it.', 'hubu-panel' ),
						'library'    => 'image',
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_logo_width_px',
						'type'       => 'number',
						'title'      => esc_html__( 'Logo width', 'hubu-panel' ),
						'unit'       => 'px',
						'min'        => Email_Channel::LOGO_WIDTH_MIN,
						'max'        => Email_Channel::LOGO_WIDTH_MAX,
						'step'       => 1,
						'default'    => Email_Channel::LOGO_WIDTH_DEFAULT,
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),

					// Layout.
					array(
						'type'       => 'subheading',
						'content'    => esc_html__( 'Layout', 'hubu-panel' ),
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_heading_enabled',
						'type'       => 'switcher',
						'title'      => esc_html__( 'Heading', 'hubu-panel' ),
						'desc'       => esc_html__( 'Repeat the email subject as a heading at the top of the message.', 'hubu-panel' ),
						'default'    => true,
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_greeting_enabled',
						'type'       => 'switcher',
						'title'      => esc_html__( 'Greeting', 'hubu-panel' ),
						'desc'       => esc_html__( 'Greet the recipient by name when the email is about a known user.', 'hubu-panel' ),
						'default'    => true,
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_dark_mode_enabled',
						'type'       => 'switcher',
						'title'      => esc_html__( 'Dark mode', 'hubu-panel' ),
						'desc'       => esc_html__( 'Use a dark version of the design in mail apps that are set to dark mode. When off, the email asks to stay light.', 'hubu-panel' ),
						'default'    => true,
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),

					// Signature & footer.
					array(
						'type'       => 'subheading',
						'content'    => esc_html__( 'Signature & footer', 'hubu-panel' ),
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_signature',
						'type'       => 'wp_editor',
						'title'      => esc_html__( 'Signature', 'hubu-panel' ),
						'desc'       => esc_html__( 'Leave empty to sign with your brand name.', 'hubu-panel' ),
						'default'    => '',
						'height'     => '100px',
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_footer',
						'type'       => 'wp_editor',
						'title'      => esc_html__( 'Footer text', 'hubu-panel' ),
						'desc'       => esc_html__( 'Optional. A good place for your business address or support contact; a real address helps mail providers trust your messages.', 'hubu-panel' ),
						'height'     => '100px',
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
					array(
						'id'         => 'notification_email_notice_enabled',
						'type'       => 'switcher',
						'title'      => esc_html__( 'Reason line', 'hubu-panel' ),
						'desc'       => esc_html__( 'Tell the recipient why they received the email, with a link to your site. Recommended: it builds trust and lowers spam complaints.', 'hubu-panel' ),
						'default'    => true,
						'dependency' => array( 'notification_email_template', '==', 'simple' ),
					),
				),
			)
		);
	}

	/**
	 * The site title, entity-decoded, for field placeholders.
	 *
	 * @return string
	 */
	private function site_name(): string {
		return html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * A3 — one generated sub-section per template-registry section, each
	 * holding a subject field (when the template declares one) and a body
	 * field per registered Template_Definition. Sections and templates are
	 * both id-ordered so the admin screen is stable across requests.
	 *
	 * @return void
	 */
	private function register_template_settings(): void {
		// Each template group is a sub-section of Notifications rather than of
		// a "Notification templates" tab of its own. It has to be flat: UPF
		// nests exactly one level (`UPF_Options::pre_tabs()` lifts every
		// parented section out of the list before it attaches children, so a
		// sub-section of a sub-section is silently dropped). The "Templates ·"
		// prefix is what keeps the group readable next to Email and SMS.
		$sections = $this->templates->sections();
		ksort( $sections );

		$all = $this->templates->all();

		$index = 0;

		foreach ( $sections as $section_id => $label ) {
			$definitions = array_filter(
				$all,
				static fn( Template_Definition $definition ): bool => $section_id === $definition->section()
			);

			ksort( $definitions );

			$fields = array();

			foreach ( $definitions as $definition ) {
				$fields = array_merge( $fields, $this->fields_for_template( $definition ) );
			}

			$title = ( is_string( $label ) && '' !== $label )
				? $label
				: ucwords( str_replace( array( '_', '-' ), ' ', $section_id ) );

			Admin_Settings::add_section(
				array(
					'id'       => 'notification_templates_' . $section_id,
					'parent'   => 'notifications',
					'priority' => Section_Map::template_priority( $index ),
					'icon'     => 'fas fa-comment-dots',
					/* translators: %s: name of a notification template group, e.g. "Auth". */
					'title'    => sprintf( esc_html__( 'Templates · %s', 'hubu-panel' ), $title ), // add_section() escapes it.
					'fields'   => $fields,
				)
			);

			++$index;
		}
	}

	/**
	 * The subject (when declared) + body fields for one template.
	 *
	 * @param Template_Definition $definition Template definition.
	 * @return array<int,array<string,mixed>>
	 */
	private function fields_for_template( Template_Definition $definition ): array {
		$fields = array();

		$subject_key = $definition->subject_setting_key();

		if ( null !== $subject_key ) {
			$fields[] = array(
				'id'      => $subject_key,
				'type'    => 'text',
				'title'   => sprintf( '%s — %s', $definition->label(), esc_html__( 'Subject', 'hubu-panel' ) ),
				'default' => $definition->default_subject(),
			);
		}

		$fields[] = array(
			'id'      => $definition->body_setting_key(),
			'type'    => Template_Definition::FORMAT_HTML === $definition->format() ? 'wp_editor' : 'textarea',
			'title'   => sprintf( '%s — %s', $definition->label(), esc_html__( 'Body', 'hubu-panel' ) ),
			'default' => $definition->default_body(),
			'desc'    => $this->variable_legend( $definition ),
		);

		return $fields;
	}

	/**
	 * A `desc` listing every declared variable as a legend: each variable's
	 * placeholder followed by its label, required ones marked, joined with
	 * `<br>` as one field-level description.
	 *
	 * @param Template_Definition $definition Template definition.
	 * @return string
	 */
	private function variable_legend( Template_Definition $definition ): string {
		$lines = array();

		foreach ( $definition->variables() as $variable ) {
			$line = esc_html( $variable->placeholder() ) . ' — ' . esc_html( $variable->label() );

			if ( $variable->is_required() ) {
				$line .= ' ' . esc_html__( '(required)', 'hubu-panel' );
			}

			$lines[] = $line;
		}

		return implode( '<br>', $lines );
	}
}

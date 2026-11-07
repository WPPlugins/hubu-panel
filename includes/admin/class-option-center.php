<?php
/**
 * The option center of the plugin.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;
use Hubu\Admin\Overview;
use Hubu\Traits\Hooker;
use UPF;

defined( 'ABSPATH' ) || exit;

/**
 * Option_Center class.
 */
class Option_Center {

	use Hooker;

	/**
	 * unique prefix for option panel.
	 *
	 * @var string
	 */
	private $prefix = '';

	/**
	 * Settings fields whose change requires a rewrite flush: the endpoint-base
	 * pages of the panel and authentication modules.
	 */
	private const FLUSH_FIELDS = array( 'panel_page', 'auth_page' );

	/**
	 * The endpoint-base page ids as they were before the current save,
	 * captured in save_before so save_after can detect an actual change.
	 *
	 * @var array<string, string>
	 */
	private $flush_fields_before = array();

	/**
	 * Register hooks.
	 */
	public function hooks() {
		// Set a unique option panel ID.
		$this->prefix = 'hubu_options';
		$this->action( 'after_setup_theme', 'register_general_settings', 125 );

		// The container tabs whose contents come from more than one module.
		// `init` 9 is the one safe slot: the panel module registers at 5, the
		// authentication module at 8, and `Admin_Settings::add_section()`
		// applies a section's field filter the moment the section is
		// registered — so anything earlier would build Setup before its
		// contributors had hooked it.
		$this->action( 'init', 'register_container_sections', 9 );

		$this->filter( 'hubu/settings/section/overview', 'set_overview_section', 1 );
		// UPF takes its copy of the sections on `init` 10, once all are in.
		$this->filter( 'upf_' . $this->prefix . '_sections', 'resolve_overview_links' );
		Overview\Core_Checks::register();
		$this->filter( 'hubu/settings/section/backup', 'set_backup_section', 1 );
		$this->action( 'upf_' . $this->prefix . '_save_before', 'save_before' );
		$this->action( 'upf_' . $this->prefix . '_save_after', 'save_after' );
	}

	/**
	 * Register hubu general settings to admin.
	 *
	 * @return void
	 */
	public function register_general_settings() {
		if ( class_exists( 'UPF' ) ) {
			UPF::createOptions(
				$this->prefix,
				array(
					'framework_title'    => esc_html__( 'General Settings', 'hubu-panel' ),
					'framework_class'    => 'hubu-framework',
					'menu_title'         => __( 'Settings', 'hubu-panel' ),
					'menu_slug'          => 'hubu-options',
					'menu_parent'        => 'hubu',
					'menu_type'          => 'submenu',
					'menu_capability'    => 'manage_options',
					'menu_icon'          => 'dashicons-dashboard',
					'menu_position'      => 6,
					'menu_hidden'        => false,
					'show_bar_menu'      => false,
					'show_sub_menu'      => false,
					'show_in_network'    => false,
					'show_in_customizer' => false,
					'show_all_options'   => true,
					'save_defaults'      => true,
				)
			);
		}
		$this->add_sections( $this->get_default_sections() );
	}

	/**
	 * Add a new tab to the settings.
	 *
	 * @param array $sections List of tabs to build sections in settings.
	 *
	 * @return void
	 */
	private function add_sections( array $sections ): void {
		$sections = $this->do_filter( 'settings/sections', $sections );
		foreach ( $sections as $id => $section ) {
			UPF::createSection(
				$this->prefix,
				array(
					'id'          => ( sanitize_key( strtolower( $id ) ) ),
					'parent'      => isset( $section['parent'] ) ? sanitize_key( strtolower( $section['parent'] ) ) : null,
					'priority'    => $this->section_priority( $id, $section ),
					// Already translated by whoever registered the section; only
					// escaped here (a variable inside esc_html__() is invisible
					// to the .pot scanner and would never get translated).
					'title'       => isset( $section['title'] ) ? esc_html( $section['title'] ) : null,
					'description' => isset( $section['description'] ) ? esc_html( $section['description'] ) : null,
					'class'       => isset( $section['class'] ) ? sanitize_html_class( $section['class'] ) : null,
					'icon'        => isset( $section['icon'] ) ? esc_html( $section['icon'] ) : null,
					// Pill for a section that belongs to a paid tier. Already
					// translated by the caller, as with `title` above.
					'badge'       => isset( $section['badge'] ) ? esc_html( $section['badge'] ) : null,
					'fields'      => $this->do_filter( 'settings/section/' . esc_html( strtolower( $id ) ), [] ),
				)
			);
		}
	}


	/**
	 * The priority to register a section with.
	 *
	 * An explicit `priority` in the definition wins; otherwise `Section_Map`
	 * decides, so the tab lands in the same place whether the section came
	 * from Free, from Pro or from a third party.
	 *
	 * @param string $id      Section id.
	 * @param array  $section Section definition.
	 *
	 * @return string|null
	 */
	private function section_priority( string $id, array $section ): ?string {
		$priority = $section['priority'] ?? Section_Map::priority( sanitize_key( strtolower( $id ) ) );

		return null !== $priority ? esc_html( $priority ) : null;
	}

	/**
	 * Include default section support.
	 *
	 * Priorities come from `Section_Map`, not from numbers written here.
	 *
	 * @return array
	 */
	private function get_default_sections(): array {
		$sections = [
			'overview' => [
				'title' => esc_html__( 'Overview', 'hubu-panel' ),
				'icon'  => 'fas fa-info-circle',
			],
			'backup'   => [
				'title' => esc_html__( 'Backup', 'hubu-panel' ),
				'icon'  => 'fas fa-shield-alt',
			],
		];

		return $sections;
	}

	/**
	 * Register the tabs whose contents are contributed by several modules.
	 *
	 * These are containers, not settings of their own: Setup collects the base
	 * pages and the access rules that the panel and authentication modules own
	 * a half of each, Appearance collects every styling surface that used to be
	 * scattered over four tabs, and Notifications collects email, SMS and the
	 * message templates that were split across two.
	 *
	 * Modules fill them through `hubu/settings/section/{id}` rather than by
	 * registering their own tab, which is what lets a field move between tabs
	 * without its owning module changing hands.
	 *
	 * @return void
	 */
	public function register_container_sections(): void {
		Admin_Settings::add_section(
			[
				'id'    => 'setup',
				'title' => esc_html__( 'Setup', 'hubu-panel' ),
				'icon'  => 'fas fa-rocket',
			]
		);

		Admin_Settings::add_section(
			[
				'id'          => 'setup_pages',
				'parent'      => 'setup',
				'title'       => esc_html__( 'Pages', 'hubu-panel' ),
				'icon'        => 'fas fa-file-alt',
				'description' => esc_html__( 'The pages Hubu renders on. Changing one of these rewrites the permalink rules, so save and then reload a front-end page before judging the result.', 'hubu-panel' ),
				'fields'      => [],
			]
		);

		Admin_Settings::add_section(
			[
				'id'     => 'setup_access',
				'parent' => 'setup',
				'title'  => esc_html__( 'Access', 'hubu-panel' ),
				'icon'   => 'fas fa-user-shield',
				'fields' => [],
			]
		);

		Admin_Settings::add_section(
			[
				'id'          => 'setup_languages',
				'parent'      => 'setup',
				'title'       => esc_html__( 'Languages', 'hubu-panel' ),
				'icon'        => 'fas fa-language',
				'description' => esc_html__( 'Show the panel, the sign-in pages, emails and SMS in more than one language. While this is off, Hubu uses only the site\'s language.', 'hubu-panel' ),
				'fields'      => [
					[
						'id'      => 'multilingual_mode',
						'type'    => 'radio',
						'title'   => esc_html__( 'Multilingual', 'hubu-panel' ),
						'options' => [
							'auto' => esc_html__( 'Automatic: on when a multilingual plugin (WPML, Polylang, TranslatePress) is active', 'hubu-panel' ),
							'on'   => esc_html__( 'On', 'hubu-panel' ),
							'off'  => esc_html__( 'Off', 'hubu-panel' ),
						],
						'default' => 'auto',
						'desc'    => self::multilingual_status(),
					],
				],
			]
		);

		Admin_Settings::add_section(
			[
				'id'    => 'appearance',
				'title' => esc_html__( 'Appearance', 'hubu-panel' ),
				'icon'  => 'fas fa-paint-brush',
			]
		);

		Admin_Settings::add_section(
			[
				'id'    => 'notifications',
				'title' => esc_html__( 'Notifications', 'hubu-panel' ),
				'icon'  => 'fas fa-bell',
			]
		);
	}

	/**
	 * The multilingual field's note: whether a multilingual plugin is active,
	 * and where languages are added once the feature is on.
	 *
	 * @return string
	 */
	private static function multilingual_status(): string {
		$context = isset( hubu()->i18n ) ? hubu()->i18n : null;
		$id      = $context && $context->has_page_signal() ? $context->provider()->id() : '';
		$names   = [
			'wpml'           => 'WPML',
			'polylang'       => 'Polylang',
			'translatepress' => 'TranslatePress',
		];
		$plugin  = '' === $id ? '' : ( $names[ $id ] ?? __( 'A multilingual plugin', 'hubu-panel' ) );
		$after   = esc_html__( 'Once it is on, add languages from "Editing language" at the top of every Hubu screen.', 'hubu-panel' );

		if ( '' === $plugin ) {
			return esc_html__( 'No multilingual plugin is active, so Automatic keeps it off.', 'hubu-panel' ) . ' ' . $after;
		}

		/* translators: %s: multilingual plugin name, e.g. WPML. */
		return sprintf( esc_html__( '%s is active, so Automatic turns it on.', 'hubu-panel' ), esc_html( $plugin ) ) . ' ' . $after;
	}

	/**
	 * Set the overview section fields.
	 *
	 * @param array $fields Section fields.
	 *
	 * @return array
	 */
	public function set_overview_section( $fields ): array {
		$checks = Overview\Registry::all();
		$counts = Overview\Registry::counts( $checks );
		$needs  = $counts['critical'] + $counts['warning'];

		$fields[] = array(
			'type'    => 'status_list',
			'summary' => $needs > 0
				? sprintf(
					/* translators: %d: number of checks that are not passing. */
					_n( '%d item needs attention', '%d items need attention', $needs, 'hubu-panel' ),
					$needs
				)
				: esc_html__( 'Everything looks good', 'hubu-panel' ),
			'items'   => array_map(
				static function ( Overview\Check $check ) {
					return $check->to_item();
				},
				$checks
			),
		);

		$fields[] = array(
			'type'  => 'stat_tiles',
			'tiles' => Overview\Tiles::all(),
		);

		$fields[] = array(
			'type'    => 'content',
			'content' => sprintf(
				'<div class="hubu-settings-overview"><ul><li>%1$s</li><li>%2$s</li><li>%3$s</li></ul></div>',
				esc_html__( 'Changes are written only after you click Save at the top or bottom of this screen.', 'hubu-panel' ),
				esc_html__( 'Clear page, object, CDN, and browser caches before judging a change on the front end.', 'hubu-panel' ),
				esc_html__( 'Use the Backup section before large configuration changes so you can restore the previous state.', 'hubu-panel' )
			),
		);

		return $fields;
	}

	/**
	 * Point the Overview's buttons at the sections they open.
	 *
	 * The checks run with the Overview, on `after_setup_theme` 125, when
	 * almost no section is registered and so no tab address can be known.
	 * This runs as UPF takes its copy of the sections, after the last
	 * registration on `init` 9.
	 *
	 * @param array $sections Every section of the settings page.
	 *
	 * @return array
	 */
	public function resolve_overview_links( $sections ) {
		foreach ( (array) $sections as $key => $section ) {
			if ( ! is_array( $section ) || 'overview' !== ( $section['id'] ?? '' ) ) {
				continue;
			}

			foreach ( (array) ( $section['fields'] ?? array() ) as $index => $field ) {
				if ( is_array( $field ) && 'status_list' === ( $field['type'] ?? '' ) ) {
					$sections[ $key ]['fields'][ $index ]['items'] = Overview\Registry::resolve_sections(
						(array) ( $field['items'] ?? array() ),
						array( Admin_Settings::class, 'section_url' )
					);
				}
			}
		}

		return $sections;
	}

	/**
	 * Set the backup section field.
	 *
	 * @param $fields
	 *
	 * @return mixed
	 */
	public function set_backup_section( $fields ) {
		$fields [] = [ 'type' => 'backup' ];

		return $fields;
	}


	/**
	 * Do something before save settings.
	 *
	 * @return void
	 */
	public function save_before( $data = array() ) {
		$this->do_action( 'settings/save_before' );

		// Capture the base pages before the new options overwrite them, so
		// save_after can tell whether an endpoint-base page actually changed.
		// Read from the DB here because this fires before the option is written.
		$existing = get_option( $this->prefix );
		foreach ( self::FLUSH_FIELDS as $field ) {
			$this->flush_fields_before[ $field ] = ( is_array( $existing ) && isset( $existing[ $field ] ) )
				? (string) $existing[ $field ]
				: '';
		}
	}

	/**
	 * Do something after save settings.
	 *
	 * @param array $data The settings data that was just saved.
	 * @return void
	 */
	public function save_after( $data = array() ) {
		$this->do_action( 'settings/save_after' );

		// Only regenerate rewrite rules when an endpoint-base page actually
		// changed: the panel and auth endpoint masks, and therefore the rewrite
		// rules, depend on those pages. Unrelated settings changes do not affect
		// rewrite rules, and endpoint additions schedule their own flush (see
		// Endpoint::schedule_flush).
		foreach ( self::FLUSH_FIELDS as $field ) {
			$after  = isset( $data[ $field ] ) ? (string) $data[ $field ] : '';
			$before = $this->flush_fields_before[ $field ] ?? '';
			if ( $after !== $before ) {
				Helper::schedule_flush_rewrite();
				break;
			}
		}
	}
}

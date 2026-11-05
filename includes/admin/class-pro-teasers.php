<?php
/**
 * Pro feature teasers — show what Hubu Pro adds, where the decision is made.
 *
 * Reads includes/admin/pro-teasers.php and turns it into locked, read-only
 * fields inside the free settings panel: whole Pro tabs, and Pro settings
 * appended to tabs the free plugin already owns.
 *
 * Nothing here ships Pro functionality. A teaser is a label, a control shape,
 * help copy and a link. Every entry from the config passes through an
 * allowlist, so the config cannot introduce an id, a default, a callback or
 * attributes — and a field without an id is invisible to every save, reset,
 * sanitize and default-seeding path in UPF. The teasers are advertising, which
 * the WordPress.org guidelines permit; they are not gated functionality, which
 * the guidelines do not.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Pro_Teasers class.
 */
class Pro_Teasers {

	use Hooker;

	/**
	 * Parsed configuration, memoized for the request.
	 *
	 * @var array|null
	 */
	private $config = null;

	/**
	 * Field keys a teaser may carry.
	 *
	 * Presentation only. `id`, `default`, `value`, `sanitize`, `validate`,
	 * `callback`, `dependency`, `settings` and `attributes` are all absent on
	 * purpose: this allowlist is what makes the config incapable of
	 * introducing behaviour. `class` is here because Pro lays some controls
	 * out with it; a CSS class changes how a row looks, never what it does.
	 *
	 * @var array
	 */
	private const ALLOWED_FIELD_KEYS = array(
		'type',
		'title',
		'subtitle',
		'desc',
		'help',
		'content',
		'style',
		'class',
		'options',
		'placeholder',
		'unit',
		'min',
		'max',
		'step',
		// Container fields need their child definitions to render as anything
		// other than an empty shell. They are recursed through this same
		// allowlist, so a nested entry is no more capable than a top-level one.
		'fields',
		'accordions',
		'tabs',
		// Presentation options belonging to specific controls: the sorter's
		// column headings, and typography's own live-preview switch and
		// sample string.
		'enabled_title',
		'disabled_title',
		'preview',
		'preview_text',
		// Labels and layout options of the other controls Pro uses: a select's
		// multiple/chosen look, a media box's preview size, the add buttons of
		// custom fonts and the menu builder, the scanner's buttons, a
		// switcher's on/off text, and the menu builder's row titles.
		'multiple',
		'chosen',
		'library',
		'preview_width',
		'preview_height',
		'button_title',
		'save_label',
		'actions',
		'title_by',
		'text_on',
		'text_off',
		'text_width',
		// Render-only sample content, so a repeater or sorter previews rows
		// instead of a blank box. Never saved: the framework reads it at
		// render time and an id-less field has nowhere to save to. Named
		// `preview_value` because `preview` is already taken, above.
		'preview_value',
		// The box manager's rows, the group names beside them and the line it
		// shows with no rows. Rows are filtered again, below, through
		// ALLOWED_ITEM_KEYS.
		'items',
		'groups',
		'empty_text',
	);

	/**
	 * Keys a box manager row may carry.
	 *
	 * Presentation only, like the field keys. A row's `fields` are its settings
	 * drawer, recursed through the field allowlist, so a drawer field can no
	 * more carry an id than the row can.
	 *
	 * @var array
	 */
	private const ALLOWED_ITEM_KEYS = array(
		'label',
		'desc',
		'icon',
		'group',
		'badge',
		'enabled',
		'width',
		'widths',
		'fields',
	);

	/**
	 * Field types a teaser may use.
	 *
	 * A teaser is a preview, so the list has to cover the controls Pro
	 * actually uses — otherwise a teaser substitutes a simpler control and
	 * previews the wrong feature. It once excluded every container type out of
	 * a worry about their buttons and drag handles staying clickable; the
	 * framework's `inert` plus `pointer-events: none` already answers that, and
	 * the exclusion was showing a text box where Pro has a drag-to-sort list.
	 *
	 * Every type here ships in `hubu/upf-framework` or
	 * `hubu/upf-framework-extended`, both of which the free plugin vendors, so
	 * they all render without any Pro code present. The list stays closed
	 * rather than open so that a type Pro adds later has to be looked at once
	 * before it appears in the panel — `composer sync-pro-teasers` reports it.
	 *
	 * @var array
	 */
	private const ALLOWED_FIELD_TYPES = array(
		'accordion',
		'box_manager',
		'button_set',
		'checkbox',
		'code_editor',
		'color',
		'content',
		'custom_fonts',
		'fieldset',
		'group',
		'group_extend',
		'icon',
		'image_select',
		'media',
		'notice',
		'number',
		'radio',
		'repeater',
		'scanner',
		'select',
		'slider',
		'sorter',
		'spinner',
		'subheading',
		'submessage',
		'switcher',
		'text',
		'textarea',
		'typography',
		'wp_editor',
	);

	/**
	 * Register hooks.
	 *
	 * Runs at `plugins_loaded` 15, via Admin_Init. That is early enough for
	 * both consumers: `hubu/settings/sections` fires at `after_setup_theme`
	 * 125, and `hubu/settings/section/{id}` at `init` 8.
	 *
	 * Nothing here may read the config, because reading it includes a file
	 * full of translated strings and `plugins_loaded` runs before
	 * `after_setup_theme`. Registration only; see
	 * register_injection_filters().
	 */
	public function hooks() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		// Wholly-Pro tabs are registered at `init` 9 — after the modules have
		// registered their own sections at 8, so a teaser tab can nest under a
		// real one and never race it.
		$this->action( 'init', 'register_sections', 9 );

		// Field injection has to be hooked before the sections are registered,
		// because `Admin_Settings::add_section()` applies its field filter the
		// moment the section is registered. See register_injection_filters()
		// for why this waits rather than doing it here.
		$this->action( 'after_setup_theme', 'register_injection_filters', 130 );

		// Hand the framework the badge text, tooltip and upgrade URL once.
		// The callback reads the config, but Pro_Lock::defaults() resolves this
		// filter lazily on the first locked field it renders, so nothing is
		// read here at registration time.
		$this->filter( 'upf_pro_lock_defaults', 'lock_defaults' );
	}

	/**
	 * Upgrade links for the row types and form elements only Pro offers.
	 *
	 * The endpoints editor and the two form builders hand this to their field
	 * as `pro_upsell`. Each entry is a title (and an icon) that the field draws
	 * as a link to the pricing page. There is nothing behind it to enable: no
	 * fields, no template, no switch. The list comes from the snapshot, so it
	 * is what Pro really adds (`composer export-pro-teasers`).
	 *
	 * @param string $key     `endpoint_tabs`, or `{option}/{field}` of a form builder.
	 * @param string $context Where the link sits, for the UTM medium.
	 * @return array Empty while Pro is installed or teasers are filtered off.
	 */
	public static function upsell( string $key, string $context ): array {
		static $teasers = null;

		$teasers = $teasers ?? new self();

		if ( ! $teasers->is_enabled() ) {
			return array();
		}

		$upsells = (array) $teasers->get( 'upsells', array() );
		$items   = isset( $upsells[ $key ] ) && is_array( $upsells[ $key ] ) ? array_values( $upsells[ $key ] ) : array();

		if ( array() === $items ) {
			return array();
		}

		return array(
			'items'   => $items,
			'url'     => $teasers->cta_url( $context ),
			'label'   => (string) $teasers->get( 'badge', '' ),
			'tooltip' => (string) $teasers->get( 'tooltip', '' ),
			'heading' => esc_html__( 'Available in Hubu Panel Pro', 'hubu-panel' ),
		);
	}

	/**
	 * Hook one field-injection filter per targeted section.
	 *
	 * Split out of hooks() because reading the config is what forces
	 * `pro-teasers.php` to be included, and that file is 165 translated
	 * strings. Running it at `plugins_loaded` — before `after_setup_theme` —
	 * made WordPress 6.7 emit `_load_textdomain_just_in_time was called
	 * incorrectly` for the `hubu` domain on every admin request.
	 *
	 * `after_setup_theme` is the earliest hook WordPress accepts translations
	 * on, and 130 puts this just after Option_Center's 125, which already
	 * translates — so the domain loads no earlier than it did before.
	 *
	 * It has to be this hook and not `init`. The targeted sections do NOT all
	 * register at `init` 8, whatever the old comment here claimed; measured,
	 * they register at `init` 5 (asset_cleanup), 7 (panel_header,
	 * panel_graphic) and 8 (the three auth sections). Anything on `init` is
	 * therefore a race — `init` 7 silently dropped every asset_cleanup teaser
	 * and kept the panel ones only by registration order. Running before
	 * `init` starts avoids the ordering question entirely.
	 */
	public function register_injection_filters() {
		foreach ( array_keys( $this->get( 'inject', array() ) ) as $section_id ) {
			add_filter(
				'hubu/settings/section/' . sanitize_key( (string) $section_id ),
				function ( $fields ) use ( $section_id ) {
					return $this->inject_fields( $fields, (string) $section_id );
				},
				20
			);
		}
	}

	/**
	 * Should teasers be shown at all?
	 *
	 * Off whenever Pro is running — Pro registers the real sections, and two
	 * of everything would be worse than none. A Pro whose licence is not active
	 * registers none of them, so its site sees the teasers, as a site without
	 * Pro does.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		$enabled = ! $this->pro_is_running();

		/**
		 * Filters whether the Pro feature teasers are shown.
		 *
		 * Returning false removes every teaser: the locked tabs, the locked
		 * fields and the showcase cards.
		 *
		 * @since 1.1.0
		 *
		 * @param bool $enabled Whether teasers are shown.
		 */
		return (bool) $this->do_filter( 'pro_teasers/enabled', $enabled );
	}

	/**
	 * Is Hubu Pro installed and licensed, so its own sections are registered?
	 *
	 * The licence answer is Pro's, read through `hubu/license/is_active`. It
	 * only decides what this screen shows: Pro gates its features itself.
	 *
	 * A method rather than an inline `defined()` so a test can answer it
	 * without defining a constant that would then leak into every other test
	 * in the process.
	 *
	 * @return bool
	 */
	protected function pro_is_running(): bool {
		return defined( 'HUBU_PRO_FILE' ) && Helper::is_site_actived();
	}

	/**
	 * The parsed configuration.
	 *
	 * A missing or malformed config file yields an empty config rather than an
	 * error: a broken teaser must never take the settings screen with it.
	 *
	 * @return array
	 */
	public function config(): array {
		if ( null !== $this->config ) {
			return $this->config;
		}

		$file   = __DIR__ . '/pro-teasers.php';
		$parsed = file_exists( $file ) ? include $file : array();

		if ( ! is_array( $parsed ) ) {
			$parsed = array();

			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				_doing_it_wrong(
					__METHOD__,
					'pro-teasers.php must return an array.',
					'1.1.0'
				);
			}
		}

		// The locked tabs and fields themselves are Pro's, exported from its
		// settings screen; the config adds the copy that sells them.
		$snapshot_file     = __DIR__ . '/pro-teasers-snapshot.php';
		$snapshot          = file_exists( $snapshot_file ) ? include $snapshot_file : array();
		$parsed            = Pro_Teaser_Assembly::assemble( $parsed, is_array( $snapshot ) ? $snapshot : array() );
		$parsed['upsells'] = ( is_array( $snapshot ) && isset( $snapshot['upsells'] ) && is_array( $snapshot['upsells'] ) ) ? $snapshot['upsells'] : array();

		/**
		 * Filters the parsed Pro teaser configuration.
		 *
		 * @since 1.1.0
		 *
		 * @param array $parsed The configuration as loaded from disk, with the
		 *                      exported Pro tabs and fields already joined in.
		 */
		$this->config = (array) $this->do_filter( 'pro_teasers/config', $parsed );

		return $this->config;
	}

	/**
	 * Read one top-level config key.
	 *
	 * @param string $key      Config key.
	 * @param mixed  $fallback Value to use when the key is absent.
	 * @return mixed
	 */
	private function get( string $key, $fallback = null ) {
		$config = $this->config();

		return array_key_exists( $key, $config ) ? $config[ $key ] : $fallback;
	}

	/**
	 * Register the wholly-Pro tabs.
	 *
	 * Ids, titles, icons, parents and priorities mirror Pro's own
	 * registrations, so upgrading moves nothing in the navigation.
	 */
	public function register_sections(): void {
		foreach ( (array) $this->get( 'sections', array() ) as $section ) {
			if ( empty( $section['id'] ) || ! $this->requirements_met( $section ) ) {
				continue;
			}

			$definition = array(
				'id'    => $section['id'],
				'title' => isset( $section['title'] ) ? $section['title'] : '',
				'badge' => $this->get( 'badge', '' ),
			);

			foreach ( array( 'parent', 'priority', 'icon', 'description' ) as $key ) {
				if ( isset( $section[ $key ] ) ) {
					$definition[ $key ] = $section[ $key ];
				}
			}

			$definition['fields'] = $this->build_section_fields( $section );

			Admin_Settings::add_section( $definition );
		}
	}

	/**
	 * Append locked fields to a section the free plugin owns.
	 *
	 * @param array  $fields     Fields the section already has.
	 * @param string $section_id Section id.
	 * @return array
	 */
	public function inject_fields( $fields, string $section_id ): array {
		$fields  = is_array( $fields ) ? $fields : array();
		$teasers = (array) $this->get( 'inject', array() );

		if ( empty( $teasers[ $section_id ] ) ) {
			return $fields;
		}

		$locked = $this->build_fields( (array) $teasers[ $section_id ], $section_id );

		if ( empty( $locked ) ) {
			return $fields;
		}

		// A subheading keeps the locked block from reading as part of the
		// free settings above it.
		$fields[] = array(
			'type'    => 'subheading',
			'content' => esc_html__( 'Available in Hubu Panel Pro', 'hubu-panel' ),
			'class'   => 'upf-pro-lock-divider',
		);

		return array_merge( $fields, $locked );
	}

	/**
	 * Build the field list for a wholly-Pro tab: the showcase card, then the
	 * locked controls.
	 *
	 * @param array $section Section config.
	 * @return array
	 */
	private function build_section_fields( array $section ): array {
		$fields = array();

		if ( ! empty( $section['showcase'] ) && is_array( $section['showcase'] ) ) {
			$fields[] = $this->build_showcase( $section['showcase'], (string) $section['id'] );
		}

		if ( ! empty( $section['fields'] ) && is_array( $section['fields'] ) ) {
			$fields = array_merge( $fields, $this->build_fields( $section['fields'], (string) $section['id'] ) );
		}

		return $fields;
	}

	/**
	 * Build the showcase card for a section.
	 *
	 * One call to action per section, never one per row: a button repeated on
	 * every field produces banner blindness, so the rows carry only a badge.
	 *
	 * @param array  $showcase Showcase config.
	 * @param string $context  Section id, used as the UTM medium.
	 * @return array
	 */
	private function build_showcase( array $showcase, string $context ): array {
		return array(
			'type'     => 'pro_teaser',
			'eyebrow'  => esc_html__( 'Hubu Panel Pro', 'hubu-panel' ),
			'heading'  => isset( $showcase['heading'] ) ? $showcase['heading'] : '',
			'content'  => isset( $showcase['content'] ) ? $showcase['content'] : '',
			'benefits' => isset( $showcase['benefits'] ) ? array_values( (array) $showcase['benefits'] ) : array(),
			'cta'      => isset( $showcase['cta'] ) ? $showcase['cta'] : esc_html__( 'See what Pro adds', 'hubu-panel' ),
			'url'      => $this->cta_url( $context ),
			'note'     => isset( $showcase['note'] ) ? $showcase['note'] : '',
		);
	}

	/**
	 * Turn config entries into locked UPF fields.
	 *
	 * @param array  $entries Field entries from the config.
	 * @param string $context Section id, used as the UTM medium.
	 * @return array
	 */
	private function build_fields( array $entries, string $context ): array {
		$fields = array();

		foreach ( $entries as $entry ) {
			$field = $this->build_field( $entry, $context );

			if ( ! empty( $field ) ) {
				$fields[] = $field;
			}
		}

		return $fields;
	}

	/**
	 * Turn one config entry into a locked UPF field.
	 *
	 * @param mixed  $entry   Field entry from the config.
	 * @param string $context Section id, used as the UTM medium.
	 * @return array Empty when the entry is unusable.
	 */
	private function build_field( $entry, string $context ): array {
		if ( ! is_array( $entry ) || empty( $entry['type'] ) || ! is_string( $entry['type'] ) ) {
			return array();
		}

		$type = $entry['type'];

		/**
		 * Filters the field types a teaser may use.
		 *
		 * @since 1.1.0
		 *
		 * @param array $types Allowed field types.
		 */
		$allowed_types = (array) $this->do_filter( 'pro_teasers/allowed_types', self::ALLOWED_FIELD_TYPES );

		if ( ! in_array( $type, $allowed_types, true ) ) {
			if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
				_doing_it_wrong(
					__METHOD__,
					sprintf( 'Field type "%s" is not available to Pro teasers.', esc_html( $type ) ),
					'1.1.0'
				);
			}

			return array();
		}

		// Only presentation survives. Anything else the config named — an id, a
		// default, a callback — is dropped here, which is what keeps a teaser
		// incapable of behaviour.
		$field = array_intersect_key( $entry, array_flip( self::ALLOWED_FIELD_KEYS ) );

		// A container's children go through the same filter. Without this the
		// allowlist would only guard the top level, and a repeater's inner
		// definitions could carry an id or a callback the outer one cannot.
		foreach ( array( 'fields', 'accordions', 'tabs' ) as $nested ) {
			if ( empty( $field[ $nested ] ) || ! is_array( $field[ $nested ] ) ) {
				unset( $field[ $nested ] );
				continue;
			}

			$children = array();

			foreach ( $field[ $nested ] as $child ) {
				$built = $this->build_child( $child );

				if ( array() !== $built ) {
					$children[] = $built;
				}
			}

			$field[ $nested ] = $children;
		}

		$field = $this->clean_rows( $field );

		$field['pro'] = array(
			'label'   => $this->get( 'badge', '' ),
			'tooltip' => isset( $entry['tooltip'] ) ? $entry['tooltip'] : $this->get( 'tooltip', '' ),
			'cta'     => $this->get( 'cta_label', '' ),
			'url'     => $this->cta_url( $context ),
		);

		return $field;
	}

	/**
	 * Build a child definition inside a container field.
	 *
	 * Same allowlist as the parent, and deliberately no `pro` key of its own:
	 * the container is what carries the badge and the call to action, and a
	 * padlock on every row inside a locked repeater would be noise.
	 *
	 * A child keeps its `id`, unlike the container. A repeater, fieldset or
	 * menu builder shows its value by matching keys to its children's ids, so
	 * without them Pro's rows render empty. That id cannot be saved: UPF's
	 * save, reset and default paths read only a section's top-level fields
	 * (`pre_fields` does not recurse), and the child's inputs are named under
	 * the container's no-op name inside a disabled fieldset. `default`,
	 * `sanitize` and every other behaviour key are still dropped.
	 *
	 * An entry with no `type` is an accordion panel or a tab: a title, an id,
	 * an icon, the key its row title is read from, and fields of its own.
	 *
	 * @param mixed $child Child entry from the config.
	 * @return array Empty when the entry is unusable.
	 */
	private function build_child( $child ): array {
		if ( ! is_array( $child ) ) {
			return array();
		}

		if ( ! empty( $child['type'] ) && is_string( $child['type'] ) ) {
			$built = array_intersect_key( $child, array_flip( self::ALLOWED_FIELD_KEYS ) );
		} elseif ( isset( $child['fields'] ) ) {
			$built = array_intersect_key( $child, array_flip( array( 'title', 'icon', 'title_by', 'fields' ) ) );
		} else {
			return array();
		}

		if ( isset( $child['id'] ) && is_scalar( $child['id'] ) && '' !== (string) $child['id'] ) {
			$built['id'] = (string) $child['id'];
		}

		foreach ( array( 'fields', 'accordions', 'tabs' ) as $nested ) {
			if ( empty( $built[ $nested ] ) || ! is_array( $built[ $nested ] ) ) {
				unset( $built[ $nested ] );
				continue;
			}

			$grandchildren = array();

			foreach ( $built[ $nested ] as $grandchild ) {
				$one = $this->build_child( $grandchild );

				if ( array() !== $one ) {
					$grandchildren[] = $one;
				}
			}

			$built[ $nested ] = $grandchildren;
		}

		return $this->clean_rows( $built );
	}

	/**
	 * Filter a box manager's rows and group names.
	 *
	 * Each row keeps only ALLOWED_ITEM_KEYS, and its settings drawer goes
	 * through the child allowlist, so the id every drawer field has in Pro
	 * cannot survive into a teaser even if the config were edited by hand.
	 * Group names, like width names, stay only when they are strings.
	 *
	 * @param array $field A field already reduced to ALLOWED_FIELD_KEYS.
	 * @return array
	 */
	private function clean_rows( array $field ): array {
		if ( isset( $field['groups'] ) ) {
			$field['groups'] = is_array( $field['groups'] ) ? array_filter( $field['groups'], 'is_string' ) : array();
		}

		if ( ! isset( $field['items'] ) ) {
			return $field;
		}

		$items = array();

		foreach ( is_array( $field['items'] ) ? $field['items'] : array() as $slug => $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}

			$row = array_intersect_key( $item, array_flip( self::ALLOWED_ITEM_KEYS ) );

			if ( isset( $row['widths'] ) ) {
				$row['widths'] = is_array( $row['widths'] ) ? array_filter( $row['widths'], 'is_string' ) : array();
			}

			if ( isset( $row['fields'] ) ) {
				$drawer = array();

				foreach ( is_array( $row['fields'] ) ? $row['fields'] : array() as $child ) {
					$built = $this->build_child( $child );

					if ( array() !== $built ) {
						$drawer[] = $built;
					}
				}

				$row['fields'] = $drawer;
			}

			$items[ (string) $slug ] = $row;
		}

		$field['items'] = $items;

		return $field;
	}

	/**
	 * Supply the framework's lock defaults.
	 *
	 * @param array $defaults Incoming defaults.
	 * @return array
	 */
	public function lock_defaults( $defaults ): array {
		return array_merge(
			is_array( $defaults ) ? $defaults : array(),
			array(
				'label'   => $this->get( 'badge', '' ),
				'tooltip' => $this->get( 'tooltip', '' ),
				'cta'     => $this->get( 'cta_label', '' ),
				'url'     => $this->cta_url( 'settings' ),
			)
		);
	}

	/**
	 * The upgrade URL for one placement.
	 *
	 * `utm_medium` carries the section id, so the analytics show which tab
	 * the click came from.
	 *
	 * @param string $context Placement identifier, usually a section id.
	 * @return string
	 */
	public function cta_url( string $context = '' ): string {
		$cta  = (array) $this->get( 'cta', array() );
		$base = isset( $cta['url'] ) ? $cta['url'] : '';

		if ( empty( $base ) ) {
			return '';
		}

		$args = isset( $cta['utm'] ) ? (array) $cta['utm'] : array();

		if ( '' !== $context ) {
			$args['utm_medium'] = 'Settings Teaser ' . $context;
		}

		$url = empty( $args ) ? $base : add_query_arg( array_map( 'rawurlencode', $args ), $base );

		/**
		 * Filters the upgrade URL used by one teaser placement.
		 *
		 * @since 1.1.0
		 *
		 * @param string $url     The URL, with UTM parameters applied.
		 * @param string $context Placement identifier, usually a section id.
		 */
		return (string) $this->do_filter( 'pro_teasers/cta_url', $url, $context );
	}

	/**
	 * Is a section's environment requirement satisfied?
	 *
	 * An unknown token counts as unmet, so a teaser is skipped rather than
	 * shown on a site that could not support the feature.
	 *
	 * @param array $section Section config.
	 * @return bool
	 */
	private function requirements_met( array $section ): bool {
		if ( empty( $section['requires'] ) ) {
			return true;
		}

		foreach ( (array) $section['requires'] as $requirement ) {
			switch ( $requirement ) {
				case 'woocommerce':
					if ( ! class_exists( 'WooCommerce' ) ) {
						return false;
					}
					break;

				default:
					return false;
			}
		}

		return true;
	}
}

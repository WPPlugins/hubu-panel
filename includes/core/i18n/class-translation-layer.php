<?php
/**
 * The multilingual settings layer, put together (unified plan 2026-11-07).
 *
 * Owns the store, the key registry and the read overlay, hands the overlay to
 * `Hubu\Settings`, and serves the one admin experience: the editing-language
 * switcher in the Hubu header and, per screen, the list of fields with what
 * each language does with them (`screen_view()` / `save_screen()`).
 *
 * Everything is inert while Hubu has one language (D9): the overlay passes
 * options through, no route answers with data, no UI loads.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Translation_Layer class.
 */
final class Translation_Layer {

	/** Backup kept by the swap tool for 30 days. */
	public const SWAP_BACKUP_OPTION = 'hubu_i18n_swap_backup';

	/** Store shape version, in the meta option. */
	public const STORE_VERSION = 2;

	/**
	 * Translations of settings.
	 *
	 * @var Translation_Store
	 */
	private Translation_Store $store;

	/**
	 * Which keys are shared and which vary.
	 *
	 * @var Setting_Class_Registry
	 */
	private Setting_Class_Registry $registry;

	/**
	 * The read overlay.
	 *
	 * @var Settings_Overlay
	 */
	private Settings_Overlay $overlay;

	/**
	 * Translations of records in custom tables (T3).
	 *
	 * @var Content_Translations|null
	 */
	private ?Content_Translations $content = null;

	/**
	 * The forms in every language.
	 *
	 * @var Form_Translations|null
	 */
	private ?Form_Translations $forms = null;

	/**
	 * Constructor.
	 *
	 * @param Language_Context            $context  Language context.
	 * @param object|null                 $settings `Hubu\Settings` (anything with set_overlay()).
	 * @param Translation_Store|null      $store    Store.
	 * @param Setting_Class_Registry|null $registry Registry.
	 */
	public function __construct(
		private Language_Context $context,
		private ?object $settings = null,
		?Translation_Store $store = null,
		?Setting_Class_Registry $registry = null
	) {
		$this->store    = $store ?? new Translation_Store();
		$this->registry = $registry ?? new Setting_Class_Registry();
		$this->overlay  = new Settings_Overlay( $context, $this->store, $this->registry );
	}

	/**
	 * Translations of records in custom tables (T3), built on first use.
	 *
	 * @return Content_Translations
	 */
	public function content(): Content_Translations {
		if ( null === $this->content ) {
			global $wpdb;
			$this->content = new Content_Translations( new Translation_Table_Manager( $wpdb ) );
		}

		return $this->content;
	}

	/**
	 * Wire everything. Called once, from the plugin bootstrap.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( null !== $this->settings && method_exists( $this->settings, 'set_overlay' ) ) {
			$this->settings->set_overlay( array( $this->overlay, 'apply' ) );
		}

		$this->overlay->register();

		add_action( 'wp_loaded', array( $this, 'stamp_canonical' ) );
		add_action( 'admin_init', array( $this, 'maybe_migrate' ) );

		// A deleted multisite blog takes its translations table along.
		add_filter( 'wpmu_drop_tables', fn( $tables ) => $this->content()->schema()->on_delete_blog( (array) $tables ) );
		add_action( 'rest_api_init', array( new Translation_Rest( $this ), 'register_routes' ) );

		( new Translation_Admin( $this ) )->register();
		( new Language_Health( $this ) )->register();
		$this->forms()->register();
		( new Translation_Backup( $this ) )->register();
	}

	/**
	 * The forms in every language, built once.
	 *
	 * @return Form_Translations
	 */
	public function forms(): Form_Translations {
		if ( null === $this->forms ) {
			$this->forms = new Form_Translations( $this );
		}

		return $this->forms;
	}

	/**
	 * The language context.
	 *
	 * @return Language_Context
	 */
	public function context(): Language_Context {
		return $this->context;
	}

	/**
	 * The store.
	 *
	 * @return Translation_Store
	 */
	public function store(): Translation_Store {
		return $this->store;
	}

	/**
	 * The registry.
	 *
	 * @return Setting_Class_Registry
	 */
	public function registry(): Setting_Class_Registry {
		return $this->registry;
	}

	/**
	 * The overlay.
	 *
	 * @return Settings_Overlay
	 */
	public function overlay(): Settings_Overlay {
		return $this->overlay;
	}

	/**
	 * Record the canonical language the first time Hubu has several.
	 *
	 * @return void
	 */
	public function stamp_canonical(): void {
		if ( $this->context->is_active() ) {
			$this->store->stamp_canonical( $this->context->default() );
		}
	}

	/**
	 * Bring stored translations to the current shape, once.
	 *
	 * @return void
	 */
	public function maybe_migrate(): void {
		$meta = $this->store->meta();

		if ( (int) ( $meta['store_version'] ?? 1 ) >= self::STORE_VERSION ) {
			return;
		}

		$this->store->migrate();
		$this->forms()->migrate();

		$meta['store_version'] = self::STORE_VERSION;
		$this->store->put_meta( $meta );
	}

	/**
	 * Every declared field of one screen, as the editing language sees it.
	 *
	 * Each field: `id` (`option:path`), `name` (the form input name it
	 * belongs to), `class` (`shared` or `varies`), `kind` (`text` or
	 * `value`), `type`, `control`, `options`, `label`, `default` (what the
	 * default language shows), `value` (this language's own, or null when it
	 * inherits) and `stale` (the default changed after this language wrote
	 * its own).
	 *
	 * @param string   $screen   Section id.
	 * @param Language $language Editing language.
	 * @return array{fields: array<int, array>, progress: array{done: int, total: int}}
	 */
	public function screen_view( string $screen, Language $language ): array {
		$fields = array();

		foreach ( $this->registry->for_section( $screen ) as $option => $paths ) {
			$canonical = $this->canonical( $option );
			$values    = $language->is_default() ? array() : $this->store->values( $language->code(), $option );
			$hashes    = $language->is_default() ? array() : $this->store->hashes( $language->code(), $option );

			foreach ( $paths as $path => $entry ) {
				$is_text = Setting_Class_Registry::is_text( $entry );
				$default = $is_text ? $this->original( $option, $path, $entry, $canonical ) : Settings_Overlay::get_path( $canonical, $path );
				$own     = null;

				if ( Setting_Class_Registry::VARIES === $entry['class'] && ! $language->is_default() ) {
					if ( 'table' === $entry['storage'] ) {
						$stored = (string) ( $this->content()->get( $entry['object_type'], $entry['object_id'], $language->code() )[ $entry['field'] ] ?? '' );
						$own    = '' !== trim( $stored ) ? $stored : null;
					} elseif ( array_key_exists( $path, $values ) && ( ! $is_text || '' !== trim( (string) $values[ $path ] ) ) ) {
						$own = $values[ $path ];
					}
				}

				$fields[] = array(
					'id'      => $option . ':' . $path,
					'name'    => self::input_name( $option, $path ),
					'dom'     => $entry['dom'],
					'class'   => $entry['class'],
					'kind'    => $is_text ? 'text' : 'value',
					'type'    => $entry['type'],
					'control' => $entry['control'],
					'options' => self::choices( $entry ),
					'label'   => $entry['label'],
					'default' => is_scalar( $default ) ? $default : '',
					'value'   => $own,
					'stale'   => $is_text && null !== $own && isset( $hashes[ $path ] ) && md5( (string) $default ) !== $hashes[ $path ],
				);
			}
		}

		$texts = array_filter( $fields, static fn( array $f ): bool => Setting_Class_Registry::VARIES === $f['class'] );

		return array(
			'fields'   => $fields,
			'progress' => array(
				'done'  => $language->is_default() ? count( $texts ) : count( array_filter( $texts, static fn( array $f ): bool => null !== $f['value'] ) ),
				'total' => count( $texts ),
			),
		);
	}

	/**
	 * Save what one language sets differently on a screen.
	 *
	 * `$values` is `field id => value`; a null or empty value goes back to
	 * the default language's. Only the screen's `varies` fields are accepted:
	 * a shared field, an unknown id or the default language writes nothing.
	 *
	 * @param string   $screen   Section id.
	 * @param Language $language Target language (not the default).
	 * @param array    $values   Submitted values.
	 * @return int How many fields were written.
	 */
	public function save_screen( string $screen, Language $language, array $values ): int {
		if ( $language->is_default() ) {
			return 0;
		}

		$written = 0;

		foreach ( $this->registry->for_section( $screen ) as $option => $paths ) {
			$canonical = $this->canonical( $option );
			$texts     = array();
			$originals = array();
			$set       = array();
			$clear     = array();

			foreach ( $paths as $path => $entry ) {
				$id = $option . ':' . $path;

				if ( Setting_Class_Registry::VARIES !== $entry['class'] || ! array_key_exists( $id, $values ) ) {
					continue;
				}

				$raw     = $values[ $id ];
				$inherit = null === $raw || ( is_string( $raw ) && '' === trim( $raw ) );

				if ( Setting_Class_Registry::is_text( $entry ) ) {
					$text = $inherit ? '' : self::sanitize( $entry['type'], is_scalar( $raw ) ? (string) $raw : '' );

					// T3: a record's text goes to the content translations table.
					if ( 'table' === $entry['storage'] && '' !== $entry['object_type'] && $entry['object_id'] > 0 && '' !== $entry['field'] ) {
						$written += $this->content()->save( $entry['object_type'], $entry['object_id'], $language->code(), array( $entry['field'] => $text ) ) > 0 ? 1 : 0;
						continue;
					}

					$texts[ $path ]     = $text;
					$originals[ $path ] = $this->original( $option, $path, $entry, $canonical );
					continue;
				}

				if ( $inherit ) {
					$clear[] = $path;
					continue;
				}

				$value = self::sanitize_override( $entry, $raw );
				if ( null !== $value ) {
					$set[ $path ] = $value;
				}
			}

			if ( array() !== $texts && $this->store->save_texts( $language->code(), $option, $texts, $originals ) ) {
				$written += count( $texts );
			}

			if ( ( array() !== $set || array() !== $clear ) && $this->store->save_overrides( $language->code(), $option, $set, $clear ) ) {
				$written += count( $set ) + count( $clear );
			}
		}

		$this->overlay->flush();
		$this->stamp_canonical();

		/**
		 * Fires after a language's values of one screen were saved.
		 *
		 * @since 1.1.0
		 *
		 * @param string   $screen   Section id.
		 * @param Language $language The language saved.
		 */
		do_action( 'hubu/i18n/section_saved', $screen, $language );

		return $written;
	}

	/**
	 * Per language: how much of everything that varies it sets itself, for
	 * the switcher. Records kept in a table (announcements) are not counted.
	 *
	 * @return array<string, array{done: int, total: int}> `code => progress`.
	 */
	public function progress(): array {
		$paths = array();
		$total = 0;

		foreach ( $this->registry->entries() as $option => $entries ) {
			foreach ( $entries as $path => $entry ) {
				if ( Setting_Class_Registry::is_text( $entry ) && 'table' !== $entry['storage'] ) {
					$paths[ $option ][] = $path;
					++$total;
				}
			}
		}

		$out = array();

		foreach ( $this->context->languages() as $language ) {
			$done = 0;

			if ( ! $language->is_default() ) {
				foreach ( $paths as $option => $list ) {
					$stored = $this->store->texts( $language->code(), $option );
					foreach ( $list as $path ) {
						$done += '' !== trim( (string) ( $stored[ $path ] ?? '' ) ) ? 1 : 0;
					}
				}
			}

			$out[ $language->code() ] = array(
				'done'  => $language->is_default() ? $total : $done,
				'total' => $total,
			);
		}

		return $out;
	}

	/**
	 * Swap the canonical language after the site's default changed (spec R3).
	 *
	 * The canonical texts move into the old default's store; the new
	 * default's translations become the canonical texts. Everything touched
	 * is copied to a backup option first, kept for 30 days.
	 *
	 * @return bool Whether a swap happened.
	 */
	public function swap_canonical(): bool {
		$meta = $this->store->meta();
		$old  = Translation_Store::sanitize_code( (string) ( $meta['canonical_language'] ?? '' ) );
		$new  = $this->context->default();

		if ( '' === $old || $old === $new->code() ) {
			return false;
		}

		$backup = array(
			'time'      => time(),
			'meta'      => $meta,
			'old'       => $this->store->language( $old ),
			'new'       => $this->store->language( $new->code() ),
			'canonical' => array(),
		);

		foreach ( $this->registry->entries() as $option => $paths ) {
			$canonical                      = get_option( $option, array() );
			$canonical                      = is_array( $canonical ) ? $canonical : array();
			$backup['canonical'][ $option ] = $canonical;
			$promoted                       = $this->store->texts( $new->code(), $option );
			$demoted                        = array();

			foreach ( $paths as $path => $entry ) {
				if ( ! Setting_Class_Registry::is_text( $entry ) ) {
					continue;
				}

				$current = Settings_Overlay::get_path( $canonical, $path );
				if ( is_string( $current ) && '' !== $current ) {
					$demoted[ $path ] = $current;
				}

				if ( isset( $promoted[ $path ] ) && '' !== $promoted[ $path ] ) {
					$canonical = Settings_Overlay::set_path( $canonical, $path, $promoted[ $path ] );
				}
			}

			$this->store->save_texts( $old, $option, $demoted, array() );
			update_option( $option, $canonical );

			$new_data = $this->store->language( $new->code() );
			unset( $new_data[ 'settings/' . $option ] );
			$this->store->put_language( $new->code(), $new_data );
		}

		update_option( self::SWAP_BACKUP_OPTION, $backup, false );

		$meta['canonical_language'] = $new->code();
		$meta['canonical_locale']   = $new->locale();
		$this->store->put_meta( $meta );
		$this->overlay->flush();

		return true;
	}

	/**
	 * An option's stored value, untranslated.
	 *
	 * @param string $option Option name.
	 * @return array
	 */
	public function canonical( string $option ): array {
		$value = get_option( $option, array() );
		$value = is_array( $value ) ? $value : array();

		/**
		 * The stored values of an option in the shape its declared paths use.
		 *
		 * For options that are not a plain tree, such as the endpoint list
		 * (`endpoints => [ row, … ]`), whose translatable paths are keyed by
		 * each row's `_key`.
		 *
		 * @since 1.1.0
		 *
		 * @param array $value The option's stored value.
		 */
		$filtered = apply_filters( 'hubu/i18n/canonical/' . $option, $value );

		return is_array( $filtered ) ? $filtered : $value;
	}

	/**
	 * The form input name a declared path is edited through on its screen:
	 * `hubu_options[auth_basic_tabs][login_title]`.
	 *
	 * @param string $option Option name.
	 * @param string $path   Dotted path.
	 * @return string
	 */
	public static function input_name( string $option, string $path ): string {
		return $option . '[' . implode( '][', explode( '.', $path ) ) . ']';
	}

	/**
	 * A declaration's choices as a list for JSON.
	 *
	 * @param array $entry Registry entry.
	 * @return array<int, array{value: string, label: string}>
	 */
	private static function choices( array $entry ): array {
		$out = array();

		foreach ( Setting_Class_Registry::options_of( $entry ) as $value => $label ) {
			$out[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}

		return $out;
	}

	/**
	 * The default-language text of a key, as a default-language visitor
	 * sees it (an untouched default follows gettext).
	 *
	 * @param string $option    Option name.
	 * @param string $path      Dotted path.
	 * @param array  $entry     Registry entry.
	 * @param array  $canonical The option's stored value.
	 * @return string
	 */
	private function original( string $option, string $path, array $entry, array $canonical ): string {
		$stored   = Settings_Overlay::get_path( $canonical, $path );
		$resolved = $this->overlay->resolve( $this->context->default(), $option, $path, $entry, $stored );

		return null !== $resolved ? $resolved : ( is_scalar( $stored ) ? (string) $stored : '' );
	}

	/**
	 * Sanitise a submitted text by the declared field type: HTML bodies
	 * (email templates) keep post HTML, texts keep line breaks only where the
	 * field is multi-line.
	 *
	 * @param string $type  `text`, `textarea` or `html`.
	 * @param string $value Submitted value.
	 * @return string
	 */
	public static function sanitize( string $type, string $value ): string {
		if ( 'html' === $type ) {
			return wp_kses_post( $value );
		}

		return 'textarea' === $type ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Sanitise a varying value by its control, or null to refuse it (a select
	 * value that is not one of the choices).
	 *
	 * @param array $entry Registry entry.
	 * @param mixed $value Submitted value.
	 * @return mixed
	 */
	public static function sanitize_override( array $entry, $value ) {
		switch ( $entry['control'] ) {
			case 'switch':
				return (bool) $value && 'false' !== $value && '0' !== $value;
			case 'url':
				return esc_url_raw( is_scalar( $value ) ? (string) $value : '' );
			case 'select':
				$value = is_scalar( $value ) ? (string) $value : '';
				return array_key_exists( $value, Setting_Class_Registry::options_of( $entry ) ) ? $value : null;
			default:
				return sanitize_text_field( is_scalar( $value ) ? (string) $value : '' );
		}
	}

	/**
	 * A language for JSON.
	 *
	 * @param Language $language Language.
	 * @return array
	 */
	public static function language_array( Language $language ): array {
		return array(
			'code'        => $language->code(),
			'locale'      => $language->locale(),
			'native_name' => $language->native_name(),
			'name'        => $language->name(),
			'tag'         => $language->tag(),
			'dir'         => $language->direction(),
			'is_default'  => $language->is_default(),
		);
	}
}

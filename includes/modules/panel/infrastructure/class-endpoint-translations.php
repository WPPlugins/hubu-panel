<?php
/**
 * The panel's endpoints in every language (spec 2026-11-06 §6.5, Phase 5).
 *
 * - `label` and `content` are translatable per endpoint;
 * - "show in this language's menu" is a per-language switch: it hides the
 *   menu entry only, the address keeps working (spec P5);
 * - the slug is shared: one address in every language (D3).
 *
 * Endpoint labels are stored as text when an endpoint is first registered,
 * so a site often carries a provider's default label in whatever language
 * that request spoke (Phase 0 found English labels on a Persian site). Such
 * an untouched label follows the provider's own, translated default in the
 * reader's language (spec R1).
 *
 * Applied on the published filters `hubu/panel/endpoints/tree` (the side
 * menu) and `hubu/panel/endpoint_content` (the body), so nothing else in the
 * module changes.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Panel\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Translations class.
 */
final class Endpoint_Translations {

	/** The option the endpoints live in (the store's group name). */
	public const OPTION = 'hubu_panel_endpoints';

	/** The switcher's screen id for these declarations. */
	public const SECTION = 'panel_endpoints';

	/**
	 * Provider default labels per locale, `locale => _key => label`.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $defaults = array();

	/**
	 * Hook in. Every callback returns at once without the language layer.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'hubu/i18n/settings', array( $this, 'declare_translatables' ) );
		add_filter( 'hubu/i18n/canonical/' . self::OPTION, array( $this, 'canonical' ) );
		add_filter( 'hubu/panel/endpoints/tree', array( $this, 'translate_tree' ), 20 );
		add_filter( 'hubu/panel/endpoint_content', array( $this, 'translate_content' ), 5, 2 );
	}

	/**
	 * `hubu/i18n/settings`: each stored endpoint's label, content and menu
	 * visibility.
	 *
	 * @param mixed $map Declarations so far.
	 * @return array
	 */
	public function declare_translatables( $map ): array {
		$map = is_array( $map ) ? $map : array();

		foreach ( $this->rows() as $key => $row ) {
			// The provider's own name in the admin's language reads better
			// than a stored label that may be in another language.
			$default = $this->provider_default( $key );
			$name    = '' !== $default ? $default : ( '' !== $row['label'] ? $row['label'] : $key );

			// Edited in the endpoint's own row on the Endpoints page.
			$row = static fn( string $field, string $mode = 'replace' ): array => array(
				'list'  => self::OPTION . '[endpoints]',
				'key'   => (string) $key,
				'field' => $field,
				'mode'  => $mode,
			);

			$map[ self::OPTION ][ $key . '.label' ] = array(
				'class'   => 'varies',
				'section' => self::SECTION,
				'type'    => 'text',
				/* translators: %s: endpoint name. */
				'label'   => sprintf( __( '%s · Menu label', 'hubu-panel' ), $name ),
				'default' => function () use ( $key ): string {
					return $this->provider_default( $key );
				},
				'dom'     => $row( 'label' ),
			);

			$map[ self::OPTION ][ $key . '.show' ] = array(
				'class'   => 'varies',
				'section' => self::SECTION,
				'control' => 'switch',
				'label'   => __( 'Show in this language\'s menu', 'hubu-panel' ),
				'dom'     => $row( 'label', 'append' ),
			);

			$map[ self::OPTION ][ $key . '.content' ] = array(
				'class'   => 'varies',
				'section' => self::SECTION,
				'type'    => 'html',
				/* translators: %s: endpoint name. */
				'label'   => sprintf( __( '%s · Content', 'hubu-panel' ), $name ),
				'dom'     => $row( 'content' ),
			);
		}

		return $map;
	}

	/**
	 * `hubu/i18n/canonical/hubu_panel_endpoints`: rows keyed by `_key`.
	 *
	 * @return array<string, array{label: string, content: string, show: bool}>
	 */
	public function canonical(): array {
		$out = array();

		foreach ( $this->rows() as $key => $row ) {
			$out[ $key ] = array(
				'label'   => $row['label'],
				'content' => $row['content'],
				'show'    => true,
			);
		}

		return $out;
	}

	/**
	 * The side menu in the reader's language; entries hidden for that
	 * language are left out (with their children).
	 *
	 * @param mixed $items Menu rows, nested rows in `_subitems`.
	 * @return mixed
	 */
	public function translate_tree( $items ) {
		$layer = self::layer();

		if ( ! is_array( $items ) || null === $layer || ! $layer->overlay()->is_on() ) {
			return $items;
		}

		return $this->walk( $items, $layer );
	}

	/**
	 * An endpoint's body in the reader's language.
	 *
	 * @param mixed $content Body.
	 * @param mixed $row     Endpoint row.
	 * @return mixed
	 */
	public function translate_content( $content, $row = array() ) {
		$layer = self::layer();
		$key   = is_array( $row ) ? (string) ( $row['_key'] ?? '' ) : '';

		if ( '' === $key || null === $layer || ! $layer->overlay()->is_on() ) {
			return $content;
		}

		$value = $this->text( $layer, $key . '.content', is_string( $content ) ? $content : '' );

		return null === $value ? $content : $value;
	}

	/**
	 * Translate and filter one level of menu rows.
	 *
	 * @param array  $items Rows.
	 * @param object $layer Translation layer.
	 * @return array
	 */
	private function walk( array $items, $layer ): array {
		$language  = $layer->context()->current();
		$overrides = $language->is_default() ? array() : $layer->store()->overrides( $language->code(), self::OPTION );
		$out       = array();

		foreach ( $items as $index => $row ) {
			if ( ! is_array( $row ) ) {
				$out[ $index ] = $row;
				continue;
			}

			$key = (string) ( $row['_key'] ?? '' );

			if ( '' !== $key ) {
				if ( array_key_exists( $key . '.show', $overrides ) && ! $overrides[ $key . '.show' ] ) {
					continue;
				}

				$label = $this->text( $layer, $key . '.label', (string) ( $row['label'] ?? '' ) );
				if ( null !== $label ) {
					$row['label'] = $label;
				}
			}

			if ( isset( $row['_subitems'] ) && is_array( $row['_subitems'] ) ) {
				$row['_subitems'] = array_values( $this->walk( $row['_subitems'], $layer ) );
			}

			$out[] = $row;
		}

		return $out;
	}

	/**
	 * One translatable value through the layer's rules, or null to keep it.
	 *
	 * @param object $layer     Translation layer.
	 * @param string $path      `{_key}.label` or `{_key}.content`.
	 * @param string $canonical Stored value.
	 * @return string|null
	 */
	private function text( $layer, string $path, string $canonical ): ?string {
		$entry = $layer->registry()->entries()[ self::OPTION ][ $path ] ?? null;

		if ( null === $entry ) {
			return null;
		}

		return $layer->overlay()->resolve( $layer->context()->current(), self::OPTION, $path, $entry, $canonical );
	}

	/**
	 * A provider's own default label for an endpoint, in the current locale.
	 *
	 * @param string $key Endpoint `_key`.
	 * @return string
	 */
	private function provider_default( string $key ): string {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : '';

		// The overlay reading the source text: cache apart from the locale's.
		if ( \Hubu\Core\I18n\Settings_Overlay::reading_source() ) {
			$locale = '|source';
		}

		if ( ! isset( $this->defaults[ $locale ] ) ) {
			$labels = array();

			// The panel's own endpoints (dashboard, account): their provider is
			// seeded by the registry, not through the public filter.
			foreach ( \Hubu\Panel\Application\Endpoint_Service::default_rows() as $row ) {
				if ( ! empty( $row['_key'] ) && isset( $row['label'] ) ) {
					$labels[ (string) $row['_key'] ] = (string) $row['label'];
				}
			}

			$providers = apply_filters( 'hubu/panel/endpoint_providers', array() );

			foreach ( is_array( $providers ) ? $providers : array() as $provider ) {
				if ( ! is_object( $provider ) || ! method_exists( $provider, 'get_default_endpoints' ) ) {
					continue;
				}

				foreach ( (array) $provider->get_default_endpoints() as $row ) {
					$row = is_object( $row ) && method_exists( $row, 'to_array' ) ? $row->to_array() : (array) $row;
					if ( ! empty( $row['_key'] ) && isset( $row['label'] ) ) {
						$labels[ (string) $row['_key'] ] = (string) $row['label'];
					}
				}
			}

			$this->defaults[ $locale ] = $labels;
		}

		return $this->defaults[ $locale ][ $key ] ?? '';
	}

	/**
	 * Stored endpoint rows keyed by `_key`, read from the option itself.
	 *
	 * @return array<string, array{label: string, content: string}>
	 */
	private function rows(): array {
		$stored = get_option( self::OPTION, array() );
		$rows   = is_array( $stored ) && isset( $stored['endpoints'] ) && is_array( $stored['endpoints'] ) ? $stored['endpoints'] : array();
		$out    = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || empty( $row['_key'] ) ) {
				continue;
			}

			$out[ (string) $row['_key'] ] = array(
				'label'   => is_scalar( $row['label'] ?? '' ) ? (string) ( $row['label'] ?? '' ) : '',
				'content' => is_scalar( $row['content'] ?? '' ) ? (string) ( $row['content'] ?? '' ) : '',
			);
		}

		return $out;
	}

	/**
	 * The translation layer, when this Free has one.
	 *
	 * @return object|null
	 */
	private static function layer() {
		if ( ! function_exists( 'hubu' ) ) {
			return null;
		}

		$layer = hubu()->i18n_translations ?? null;

		return is_object( $layer ) && method_exists( $layer, 'overlay' ) ? $layer : null;
	}
}

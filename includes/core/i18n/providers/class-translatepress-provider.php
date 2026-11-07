<?php
/**
 * TranslatePress as a language provider.
 *
 * TranslatePress translates the rendered HTML and keeps ONE post ID for every
 * language, so identity works without mapping (Phase 0). Its codes are
 * WordPress locales (`en_US`). Hubu's own translated text is exempted from
 * its DOM translation with `data-no-translation` (Phase 0 test 0.5;
 * `data-no-translation-content` does not work).
 *
 * Switching sets TranslatePress's `$TRP_LANGUAGE` global only. Its own
 * `trp_switch_language()` is deliberately NOT used: `trp_restore_language()`
 * calls `restore_previous_locale()` unconditionally, even when the paired
 * switch pushed nothing, which would pop a locale someone else pushed. The
 * core locale is Language_Context's job.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n\Providers
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n\Providers;

use Hubu\Core\I18n\Language;
use Hubu\Core\I18n\Language_Provider_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Translatepress_Provider class.
 */
final class Translatepress_Provider implements Language_Provider_Interface {

	/**
	 * `$TRP_LANGUAGE` values to restore, innermost last.
	 *
	 * @var array<int, mixed>
	 */
	private array $previous = array();

	/**
	 * Languages, built once.
	 *
	 * @var Language[]|null
	 */
	private ?array $languages = null;

	/**
	 * {@inheritDoc}
	 */
	public function id(): string {
		return 'translatepress';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return class_exists( 'TRP_Translate_Press' ) && count( $this->languages() ) > 1;
	}

	/**
	 * {@inheritDoc}
	 */
	public function languages(): array {
		if ( null !== $this->languages ) {
			return $this->languages;
		}

		$settings = get_option( 'trp_settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		$default  = (string) ( $settings['default-language'] ?? '' );
		$locales  = (array) ( $settings['publish-languages'] ?? $settings['translation-languages'] ?? array() );
		$names    = function_exists( 'trp_get_languages' ) ? (array) trp_get_languages( 'nodefault' ) : array();
		$list     = array();

		foreach ( $locales as $locale ) {
			$locale = (string) $locale;
			if ( '' === $locale ) {
				continue;
			}
			$list[] = Language::create(
				array(
					'locale'        => $locale,
					'provider_code' => $locale,
					'name'          => (string) ( $names[ $locale ] ?? '' ),
					'is_default'    => $locale === $default,
				)
			);
		}

		usort( $list, static fn( Language $a, Language $b ): int => (int) $b->is_default() - (int) $a->is_default() );

		$this->languages = Language::disambiguate( $list );

		return $this->languages;
	}

	/**
	 * {@inheritDoc}
	 */
	public function current_code(): ?string {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress's own global.

		return is_string( $TRP_LANGUAGE ) && '' !== $TRP_LANGUAGE ? $TRP_LANGUAGE : null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress's own global.
	}

	/**
	 * {@inheritDoc}
	 */
	public function capabilities(): array {
		return array( self::CAP_URL_LOCALIZATION, self::CAP_SWITCH, self::CAP_OUTPUT_TRANSLATES, self::CAP_OWNS_LOCALE );
	}

	/**
	 * {@inheritDoc}
	 */
	public function translate_object_id( int $id, string $type, string $provider_code ): ?int {
		return $id;
	}

	/**
	 * {@inheritDoc}
	 */
	public function localize_url( string $url, string $provider_code ): string {
		if ( ! class_exists( 'TRP_Translate_Press' ) ) {
			return $url;
		}

		$converter = \TRP_Translate_Press::get_trp_instance()->get_component( 'url_converter' );

		return is_object( $converter ) && method_exists( $converter, 'get_url_for_language' )
			? (string) $converter->get_url_for_language( $provider_code, $url, '' )
			: $url;
	}

	/**
	 * {@inheritDoc}
	 */
	public function switch_to( string $provider_code ): bool {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress's own global.

		if ( ! class_exists( 'TRP_Translate_Press' ) ) {
			return false;
		}

		$this->previous[] = $TRP_LANGUAGE ?? null; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress's own global.
		$TRP_LANGUAGE     = $provider_code; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase, WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- TranslatePress's documented global for the current language.

		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore(): void {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase -- TranslatePress's own global.

		if ( array() === $this->previous ) {
			return;
		}

		$TRP_LANGUAGE = array_pop( $this->previous ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.VariableNotSnakeCase, WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- TranslatePress's documented global for the current language.
	}
}

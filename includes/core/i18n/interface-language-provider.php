<?php
/**
 * A source of language identity: WPML, Polylang, TranslatePress, WordPress core.
 *
 * The provider answers questions ABOUT language and never stores a
 * translation (spec 2026-11-06, D7). It is built on capabilities rather than
 * on WPML's shape, because not every plugin maps post IDs or localises URLs.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 * @api
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Language_Provider_Interface.
 */
interface Language_Provider_Interface {

	/** Each translation of a post has its own ID (WPML, Polylang). */
	public const CAP_CONTENT_MAPPING = 'content_mapping';

	/** The language is part of the URL and the provider can localise one. */
	public const CAP_URL_LOCALIZATION = 'url_localization';

	/** Code can be run in another language (`switch_to()`). */
	public const CAP_SWITCH = 'switch';

	/** The provider translates the rendered HTML (TranslatePress, Weglot). */
	public const CAP_OUTPUT_TRANSLATES = 'output_translates';

	/** The provider changes WordPress's locale per language itself. */
	public const CAP_OWNS_LOCALE = 'owns_locale';

	/**
	 * Stable id: `wpml`, `polylang`, `translatepress`, `filter`, `core`.
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Whether the provider is installed, set up and usable on this request.
	 *
	 * @return bool
	 */
	public function is_active(): bool;

	/**
	 * Active languages, the default one first and flagged.
	 *
	 * @return Language[]
	 */
	public function languages(): array;

	/**
	 * The provider's code for the request's language, or null while the
	 * provider has not decided yet.
	 *
	 * @return string|null
	 */
	public function current_code(): ?string;

	/**
	 * The CAP_* constants this provider supports.
	 *
	 * @return string[]
	 */
	public function capabilities(): array;

	/**
	 * The ID of an object's translation, or null when there is none.
	 * Only meaningful with CAP_CONTENT_MAPPING; otherwise returns `$id`.
	 *
	 * @param int    $id            Object ID.
	 * @param string $type          Post type or taxonomy (`page`, `category`, …).
	 * @param string $provider_code Target language, provider code.
	 * @return int|null
	 */
	public function translate_object_id( int $id, string $type, string $provider_code ): ?int;

	/**
	 * A URL in another language. Without CAP_URL_LOCALIZATION, `$url` unchanged.
	 *
	 * @param string $url           URL.
	 * @param string $provider_code Target language, provider code.
	 * @return string
	 */
	public function localize_url( string $url, string $provider_code ): string;

	/**
	 * Make the provider treat `$provider_code` as current. Nested calls stack.
	 * Each successful call must be paired with {@see self::restore()}.
	 *
	 * @param string $provider_code Target language, provider code.
	 * @return bool Whether the provider switched (and therefore needs a restore).
	 */
	public function switch_to( string $provider_code ): bool;

	/**
	 * Undo the most recent successful {@see self::switch_to()}.
	 *
	 * @return void
	 */
	public function restore(): void;
}

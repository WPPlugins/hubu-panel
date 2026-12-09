<?php
/**
 * The single answer to "which language is this request in?".
 *
 * Every layer that needs a language — gettext loading, script translations,
 * caches, and from Phase 3 emails — asks here instead of reading a locale
 * itself (spec 2026-11-06 §5). Today Free reads `get_user_locale()`, Pro
 * `determine_locale()` and the ticket module `switch_to_user_locale()`; this
 * is where those converge.
 *
 * The languages are Hubu's own ({@see Language_Registry}, unified plan
 * 2026-11-07). A multilingual plugin is only a signal: the page's language,
 * and languages to suggest.
 *
 * Three modes:
 * - `dark`     Hubu has one language. Nothing changes (D9).
 * - `native`   several languages, no multilingual plugin.
 * - `provider` several languages, and WPML, Polylang, TranslatePress or a
 *              filter provider says which language each page is in.
 *
 * A member's language, in order: their own choice, the page's language
 * (provider mode), the browser's, the default. Draft languages are never
 * given to members.
 *
 * Switching (`with_language()`) follows the contract Phase 0 proved
 * necessary (test 0.4): switch the provider, switch core, and when core
 * reports no change — because a provider's locale filter already claims the
 * target locale — reload Hubu's text domains directly. `is_rtl()` does not
 * follow a switch (test 0.4c); read `Language::is_rtl()` instead.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 * @api
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

use Hubu\Core\I18n\Providers\Core_Provider;

defined( 'ABSPATH' ) || exit;

/**
 * Language_Context class.
 */
final class Language_Context {

	public const MODE_DARK     = 'dark';
	public const MODE_NATIVE   = 'native';
	public const MODE_PROVIDER = 'provider';

	/**
	 * The detected provider; null until plugins have loaded.
	 *
	 * @var Language_Provider_Interface|null
	 */
	private ?Language_Provider_Interface $provider = null;

	/**
	 * Languages switched into with with_language(), innermost last.
	 *
	 * @var Language[]
	 */
	private array $stack = array();

	/**
	 * Per push(): whether the provider and core switched, innermost last.
	 *
	 * @var array<int, array{0:bool, 1:bool}>
	 */
	private array $frames = array();

	/**
	 * The page resolver.
	 *
	 * @var Page_Resolver|null
	 */
	private ?Page_Resolver $pages = null;

	/**
	 * The locale the request's own text domains were loaded in.
	 *
	 * @var string|null
	 */
	private ?string $request_textdomain_locale = null;

	/**
	 * Constructor.
	 *
	 * @param Locale_Environment_Interface $environment WordPress locale state.
	 * @param Provider_Detector|null       $detector    Provider detection; built from the environment when null.
	 */
	public function __construct(
		private Locale_Environment_Interface $environment,
		private ?Provider_Detector $detector = null,
		private ?Language_Registry $registry = null
	) {
	}

	/**
	 * Languages with the provider's codes attached, built once the provider
	 * is known.
	 *
	 * @var Language[]|null
	 */
	private ?array $languages = null;

	/**
	 * Hubu's own language list.
	 *
	 * @return Language_Registry
	 */
	public function registry(): Language_Registry {
		if ( null === $this->registry ) {
			$this->registry = new Language_Registry( $this->environment );
		}

		return $this->registry;
	}

	/**
	 * Forget the languages read so far (the list was saved).
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->registry()->flush();
		$this->languages = null;
	}

	/**
	 * The language provider.
	 *
	 * Detected once, and only after `plugins_loaded`: Hubu loads before WPML,
	 * Polylang and TranslatePress (alphabetical plugin order), so an earlier
	 * answer would always be "core" and must not be remembered.
	 *
	 * @return Language_Provider_Interface
	 */
	public function provider(): Language_Provider_Interface {
		if ( null !== $this->provider ) {
			return $this->provider;
		}

		if ( ! $this->environment->plugins_loaded() ) {
			return new Core_Provider( $this->environment );
		}

		$this->provider = ( $this->detector ?? new Provider_Detector( $this->environment ) )->detect();

		return $this->provider;
	}

	/**
	 * `dark`, `native` or `provider`.
	 *
	 * @return string
	 */
	public function mode(): string {
		if ( count( $this->languages() ) < 2 ) {
			return self::MODE_DARK;
		}

		return $this->has_page_signal() ? self::MODE_PROVIDER : self::MODE_NATIVE;
	}

	/**
	 * Whether the layer changes anything: Hubu has more than one language.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return count( $this->languages() ) > 1;
	}

	/**
	 * Whether the admin's setting turns the multilingual layer on: `on`, or
	 * `auto` with a multilingual plugin active. Off, Hubu has only its main
	 * language, whatever languages were added before.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		$mode = $this->environment->multilingual_mode();

		if ( 'auto' === $mode ) {
			return $this->environment->plugins_loaded() && $this->has_page_signal();
		}

		return 'on' === $mode;
	}

	/**
	 * Whether a multilingual plugin tells the page's language.
	 *
	 * @return bool
	 */
	public function has_page_signal(): bool {
		return 'core' !== $this->provider()->id();
	}

	/**
	 * Hubu's languages, the default first, drafts included. When a
	 * multilingual plugin knows a language too, its own code is attached, so
	 * switching and page lookups speak the plugin's language.
	 *
	 * @return Language[]
	 */
	public function languages(): array {
		if ( null !== $this->languages ) {
			return $this->languages;
		}

		if ( ! $this->environment->plugins_loaded() ) {
			$own = $this->registry()->languages();

			// `auto` is unknown until the plugins are loaded: main language only.
			return 'on' === $this->environment->multilingual_mode() ? $own : array_slice( $own, 0, 1 );
		}

		$theirs = $this->has_page_signal() ? $this->provider()->languages() : array();
		$own    = $this->registry()->languages( $this->main_locale( $theirs ) );

		if ( ! $this->is_enabled() ) {
			$own = array_slice( $own, 0, 1 );
		}

		$out = array();

		foreach ( $own as $language ) {
			$match = self::match( $language, $theirs );
			$out[] = null === $match ? $language : Language::create(
				array(
					'locale'        => $language->locale(),
					'code'          => $language->code(),
					'provider_code' => $match->provider_code(),
					'name'          => $language->name(),
					'native_name'   => $language->native_name(),
					'is_rtl'        => $language->is_rtl(),
					'is_default'    => $language->is_default(),
				)
			);
		}

		$this->languages = $out;

		return $this->languages;
	}

	/**
	 * The main language's locale: a multilingual plugin's default (what
	 * visitors get at the site's root), else the site's language.
	 *
	 * @param Language[] $theirs The plugin's languages.
	 * @return string
	 */
	private function main_locale( array $theirs ): string {
		foreach ( $theirs as $language ) {
			if ( $language->is_default() ) {
				return $language->locale();
			}
		}

		return $this->environment->site_language();
	}

	/**
	 * The languages members can get: the default and every published one.
	 *
	 * @return Language[]
	 */
	public function public_languages(): array {
		return array_values( array_filter( $this->languages(), array( $this, 'is_public' ) ) );
	}

	/**
	 * Whether members can get a language.
	 *
	 * @param Language $language Language.
	 * @return bool
	 */
	public function is_public( Language $language ): bool {
		return $this->registry()->is_public( $language );
	}

	/**
	 * Languages a multilingual plugin has and Hubu does not: offered to the
	 * admin to add, never added by themselves.
	 *
	 * @return Language[]
	 */
	public function suggested_languages(): array {
		if ( ! $this->environment->plugins_loaded() || ! $this->has_page_signal() || ! $this->is_enabled() ) {
			return array();
		}

		$theirs = $this->provider()->languages();
		$own    = $this->registry()->languages( $this->main_locale( $theirs ) );

		return array_values(
			array_filter(
				$theirs,
				static fn( Language $candidate ): bool => null === self::match( $candidate, $own )
			)
		);
	}

	/**
	 * The site's default language.
	 *
	 * @return Language
	 */
	public function default(): Language {
		foreach ( $this->languages() as $language ) {
			if ( $language->is_default() ) {
				return $language;
			}
		}

		$languages = $this->languages();

		return $languages[0] ?? Language::create(
			array(
				'locale'     => $this->environment->site_locale(),
				'is_default' => true,
			)
		);
	}

	/**
	 * A site language by Hubu code, provider code or locale.
	 *
	 * @param string $code Code or locale.
	 * @return Language|null
	 */
	public function language( string $code ): ?Language {
		$needle = strtolower( trim( $code ) );

		if ( '' === $needle ) {
			return null;
		}

		foreach ( $this->languages() as $language ) {
			if ( $needle === $language->code() || strtolower( $language->provider_code() ) === $needle || strtolower( $language->locale() ) === $needle ) {
				return $language;
			}
		}

		return null;
	}

	/**
	 * The site language for a WordPress locale: exact match first, then the
	 * same base language (`fa` for `fa_AF`).
	 *
	 * @param string $locale Locale.
	 * @return Language|null
	 */
	public function for_locale( string $locale ): ?Language {
		foreach ( $this->languages() as $language ) {
			if ( $language->locale() === $locale ) {
				return $language;
			}
		}

		$base = Language::normalise_code( $locale );

		foreach ( $this->languages() as $language ) {
			if ( Language::normalise_code( $language->locale() ) === $base ) {
				return $language;
			}
		}

		return null;
	}

	/**
	 * Whether the provider has decided the request's language yet.
	 *
	 * @return bool
	 */
	public function is_ready(): bool {
		return ! $this->is_active() || ! $this->has_page_signal() || null !== $this->provider()->current_code();
	}

	/**
	 * The request's language, or the one switched into with with_language().
	 *
	 * @return Language
	 */
	public function current(): Language {
		if ( array() !== $this->stack ) {
			return $this->stack[ count( $this->stack ) - 1 ];
		}

		if ( ! $this->is_active() ) {
			// One language: the member's own WordPress locale, the site's for visitors.
			$locale = $this->environment->is_admin_screen() || $this->environment->is_logged_in()
				? $this->environment->user_locale()
				: $this->environment->site_locale();

			// A `locale` filter can leave either answer empty, and a language
			// needs a locale: fall back to the site's, then to its configured one.
			if ( '' === $locale ) {
				$locale = $this->environment->site_locale();
			}

			if ( '' === $locale ) {
				$locale = $this->environment->site_language();
			}

			return $this->for_locale( $locale ) ?? Language::create( array( 'locale' => $locale ) );
		}

		// wp-admin speaks the admin's language; what is being edited is chosen elsewhere.
		if ( $this->environment->is_admin_screen() ) {
			return $this->for_locale( $this->environment->user_locale() ) ?? $this->default();
		}

		return $this->member_language();
	}

	/**
	 * The request's member language: their choice; the language the
	 * multilingual plugin remembers for the visitor (its cookie), else its
	 * language for this address; the browser's; the main language. Only
	 * published languages qualify.
	 *
	 * Hubu's own pages have one address in every language, so for them the
	 * address says nothing (`$address_counts` false).
	 *
	 * `hubu/i18n/language_source` set to `page` puts the plugin's language
	 * before the member's choice.
	 *
	 * @param bool $address_counts Whether the plugin's language for this address counts.
	 * @return Language
	 */
	public function member_language( bool $address_counts = true ): Language {
		$choice = $this->environment->is_logged_in()
			? $this->public_for_locale( $this->environment->member_locale() )
			: $this->public_language( $this->environment->chosen_language() );

		// The language the multilingual plugin remembers for this visitor (the
		// one they browse the site in), not the address's: Hubu's pages have
		// one address in every language.
		$page = null;
		if ( $this->has_page_signal() ) {
			$code = $this->environment->plugin_language();
			$page = '' !== $code ? $this->public_language( $code ) : null;

			if ( null === $page && $address_counts ) {
				$code = $this->provider()->current_code();
				$page = null !== $code ? $this->public_language( $code ) : null;
			}
		}

		$order = 'page' === I18n_Hooks::filter( I18n_Hooks::LANGUAGE_SOURCE, 'member' )
			? array( $page, $choice )
			: array( $choice, $page );

		foreach ( $order as $candidate ) {
			if ( null !== $candidate ) {
				return $candidate;
			}
		}

		foreach ( $this->environment->browser_languages() as $tag ) {
			$browser = $this->public_for_locale( str_replace( '-', '_', $tag ) );
			if ( null !== $browser ) {
				return $browser;
			}
		}

		return $this->default();
	}

	/**
	 * Tell the multilingual plugin the language a Hubu page was shown in, so
	 * the visitor's next site page follows it.
	 *
	 * @param Language $language Language.
	 * @return void
	 */
	public function remember_visitor_language( Language $language ): void {
		if ( $this->has_page_signal() ) {
			$this->environment->remember_plugin_language( $language->provider_code() );
		}
	}

	/**
	 * A published language by code, or null.
	 *
	 * @param string $code Code.
	 * @return Language|null
	 */
	private function public_language( string $code ): ?Language {
		$language = '' === $code ? null : $this->language( $code );

		return null !== $language && $this->is_public( $language ) ? $language : null;
	}

	/**
	 * A published language for a locale, or null.
	 *
	 * @param string $locale Locale.
	 * @return Language|null
	 */
	private function public_for_locale( string $locale ): ?Language {
		$language = '' === $locale ? null : $this->for_locale( $locale );

		return null !== $language && $this->is_public( $language ) ? $language : null;
	}

	/**
	 * The language in `$list` that is `$language`: same locale, else same base.
	 *
	 * @param Language   $language Language.
	 * @param Language[] $list     Candidates.
	 * @return Language|null
	 */
	private static function match( Language $language, array $list ): ?Language {
		foreach ( $list as $candidate ) {
			if ( $candidate->locale() === $language->locale() ) {
				return $candidate;
			}
		}

		foreach ( $list as $candidate ) {
			if ( Language::normalise_code( $candidate->locale() ) === Language::normalise_code( $language->locale() ) ) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * The locale a Hubu text domain should load in.
	 *
	 * Callers pass the locale they used before this layer existed; it is
	 * returned unchanged unless a multilingual plugin is active, so dark and
	 * native sites keep loading exactly what they loaded before (D9).
	 *
	 * @param string $fallback The caller's own locale.
	 * @return string
	 */
	public function textdomain_locale( string $fallback ): string {
		if ( array() !== $this->stack ) {
			return $this->current()->locale();
		}

		// Before the provider has decided (Polylang outside URL modes), the
		// caller's own answer is safer than guessing the default language.
		$locale = $this->is_active() && $this->is_ready() ? $this->current()->locale() : $fallback;

		$this->request_textdomain_locale = $locale;

		return $locale;
	}

	/**
	 * A cache key for something holding rendered, translatable text.
	 *
	 * @param string $base Key without language.
	 * @return string
	 */
	public function cache_key( string $base ): string {
		return Cache_Key::for_text( $base, $this->is_active() ? $this->current()->code() : '' );
	}

	/**
	 * Run `$callback` in another language, then come back.
	 *
	 * Unknown codes, and the language already current, run the callback
	 * as it is. Nested calls restore in reverse order, also when the callback
	 * throws.
	 *
	 * @param string   $code     Hubu code, provider code or locale.
	 * @param callable $callback What to run.
	 * @return mixed The callback's return value.
	 */
	public function with_language( string $code, callable $callback ) {
		$pushed = $this->push( $code );

		try {
			return $callback();
		} finally {
			if ( $pushed ) {
				$this->pop();
			}
		}
	}

	/**
	 * Enter another language until the matching pop().
	 *
	 * For callers that cannot wrap a callback, such as a REST request that
	 * switches before its handler and restores after it. Prefer
	 * with_language(), which cannot forget the pop().
	 *
	 * @param string $code  Hubu code, provider code or locale.
	 * @param bool   $force Switch even when the target is already current.
	 * @return bool Whether a switch happened. Pop only when true.
	 */
	public function push( string $code, bool $force = false ): bool {
		$target = $this->language( $code );

		// `$force`: switch even when the request's language already is the
		// target on paper, because WordPress (or the plugin) still renders
		// another one — the member's own language on a page in another.
		if ( null === $target || ( ! $force && $target->equals( $this->current() ) ) ) {
			return false;
		}

		$provider          = $this->provider();
		$provider_switched = in_array( Language_Provider_Interface::CAP_SWITCH, $provider->capabilities(), true )
			&& $provider->switch_to( $target->provider_code() );
		$core_switched     = $this->environment->switch_locale( $target->locale() );

		// Core did nothing, usually because a provider's locale filter already
		// reports the target: Hubu's own strings would stay in the old language.
		if ( ! $core_switched ) {
			$this->environment->reload_textdomains( $target->locale() );
		}

		$this->stack[]  = $target;
		$this->frames[] = array( $provider_switched, $core_switched );

		return true;
	}

	/**
	 * Leave the language entered by the most recent successful push().
	 *
	 * @return void
	 */
	public function pop(): void {
		if ( array() === $this->frames ) {
			return;
		}

		list( $provider_switched, $core_switched ) = array_pop( $this->frames );
		array_pop( $this->stack );

		if ( $core_switched ) {
			$this->environment->restore_locale();
		}

		if ( $provider_switched ) {
			$this->provider()->restore();
		}

		if ( ! $core_switched ) {
			$this->environment->reload_textdomains( $this->outer_locale() );
		}
	}

	/**
	 * The page resolver (W-01/W-02), built once.
	 *
	 * @return Page_Resolver
	 */
	public function pages(): Page_Resolver {
		if ( null === $this->pages ) {
			$this->pages = new Page_Resolver( $this );
		}

		return $this->pages;
	}

	/**
	 * Run `$callback` in the site's default language.
	 *
	 * @param callable $callback What to run.
	 * @return mixed
	 */
	public function with_default( callable $callback ) {
		return $this->with_language( $this->default()->code(), $callback );
	}

	/**
	 * The locale to reload text domains in when leaving a switch.
	 *
	 * @return string
	 */
	private function outer_locale(): string {
		if ( array() !== $this->stack ) {
			return $this->current()->locale();
		}

		return $this->request_textdomain_locale ?? $this->current()->locale();
	}
}

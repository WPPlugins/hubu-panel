<?php
/**
 * The member's language on Hubu's own pages (unified plan 2026-11-07, U4).
 *
 * - The panel and the sign-in pages are rendered in the member's language:
 *   their own choice, else the one a multilingual plugin remembers, else the
 *   browser's, else the main language ({@see Language_Context::member_language()}).
 * - One address per page, in every language (owner decision 2026-11-07):
 *   `site.com/panel/`, the selected page's own slug. No language prefix and
 *   no translated copies; any other address that reaches the page is sent
 *   to that one, and multilingual plugins do not redirect or filter it.
 * - A member changes it from the panel's top bar; a visitor from under the
 *   sign-in card. Plain links, no script needed: a logged-in member's choice
 *   is their profile language (user meta `locale`), a visitor's a cookie.
 * - With more than one language for members, these pages are sent with
 *   `Vary: Cookie` and no-cache headers, so a page cache never hands one
 *   member's language to another.
 *
 * Inert while members have one language.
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
 * Language_Switch class.
 */
final class Language_Switch {

	/** Query argument naming the chosen language. */
	public const ARG = 'hubu_lang';

	/** Nonce action and argument. */
	public const NONCE = 'hubu_lang_switch';

	/**
	 * The language this page is rendered in, once decided.
	 *
	 * @var Language|null
	 */
	private ?Language $target = null;

	/**
	 * The language the current Hubu page is rendered in, for the templates.
	 *
	 * @var Language|null
	 */
	private static ?Language $page_language = null;

	/**
	 * Constructor.
	 *
	 * @param Language_Context $context Language context.
	 */
	public function __construct( private Language_Context $context ) {
	}

	/**
	 * Wire WordPress hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'request', array( $this, 'route' ), 99 );
		add_action( 'pre_get_posts', array( $this, 'unfilter_main_query' ), PHP_INT_MAX );
		add_filter( 'woocommerce_get_myaccount_page_permalink', array( $this, 'account_address' ), PHP_INT_MAX );
		add_filter( 'redirect_canonical', array( $this, 'no_plugin_redirect' ), PHP_INT_MAX );
		add_filter( 'pll_check_canonical_url', array( $this, 'no_plugin_redirect' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( $this, 'handle' ), 1 );
		add_action( 'hubu/panel/before_header_items', array( $this, 'render_panel' ) );
		add_action( 'hubu/auth/after_card', array( $this, 'render_auth' ) );
	}

	/**
	 * Serve the panel and sign-in pages at their one address (owner decision
	 * 2026-11-07): `site.com/panel/…` is that page, whatever language a
	 * multilingual plugin thinks the address or the page is in. The request
	 * names the page by ID, so the plugin's language filter cannot hide it.
	 *
	 * @param mixed $vars Query variables.
	 * @return mixed
	 */
	public function route( $vars ) {
		if ( ! is_array( $vars ) || empty( $vars['pagename'] ) || ! $this->context->has_page_signal() ) {
			return $vars;
		}

		$requested = trim( (string) $vars['pagename'], '/' );

		foreach ( self::page_ids() as $page_id ) {
			$uris = array( (string) get_page_uri( $page_id ) );

			// A translated copy's slug reaches the same page (then redirected
			// to the one address).
			foreach ( $this->context->pages()->translations( $page_id ) as $copy ) {
				$uris[] = (string) get_page_uri( $copy );
			}

			if ( in_array( $requested, array_filter( $uris ), true ) ) {
				unset( $vars['pagename'], $vars['lang'] );
				$vars['page_id'] = $page_id;
				break;
			}
		}

		return $vars;
	}

	/**
	 * The main query of a routed panel or sign-in page skips the multilingual
	 * plugin's language filter. WPML limits the query to the address's
	 * language, which would hide the page (a 404) when the page itself is in
	 * another language.
	 *
	 * @param \WP_Query $query The query.
	 * @return void
	 */
	public function unfilter_main_query( $query ): void {
		if ( ! $query instanceof \WP_Query || ! $query->is_main_query() || ! $this->context->has_page_signal() ) {
			return;
		}

		if ( in_array( (int) $query->get( 'page_id' ), self::page_ids(), true ) ) {
			$query->set( 'suppress_filters', true );
		}
	}

	/**
	 * WooCommerce's account page is the panel: its links (orders, addresses)
	 * use the panel's one address too, not the plugin's `/fa/panel/`.
	 *
	 * @param mixed $url The account page's address.
	 * @return mixed
	 */
	public function account_address( $url ) {
		if ( ! $this->context->has_page_signal() ) {
			return $url;
		}

		$panel = (int) get_option( 'hubu_panel_page_id' );

		return $panel > 0 && (int) get_option( 'woocommerce_myaccount_page_id' ) === $panel ? $this->context->pages()->fixed_url( $panel ) : $url;
	}

	/**
	 * No canonical redirect by WordPress or the multilingual plugin on the
	 * panel and sign-in pages: they would send `/panel/` to the plugin's
	 * language address (`/fa/panel/`). {@see self::handle()} keeps the one
	 * address instead.
	 *
	 * @param mixed $redirect Where to redirect, or false.
	 * @return mixed
	 */
	public function no_plugin_redirect( $redirect ) {
		return $this->context->has_page_signal() && $this->is_hubu_page() ? false : $redirect;
	}

	/**
	 * On a panel or sign-in page: keep the one address, take a language
	 * choice, then render the page in the member's language.
	 *
	 * @return void
	 */
	public function handle(): void {
		if ( ! $this->is_hubu_page() ) {
			return;
		}

		// One address whenever a multilingual plugin is active, also while
		// Hubu's own multilingual feature is off.
		$this->redirect_to_address();
		$this->one_address_head();

		if ( ! $this->context->is_active() || ! $this->is_on() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified just below.
		if ( isset( $_GET[ self::ARG ] ) ) {
			$this->take_choice();
		}

		$target = $this->context->member_language( false );
		$this->context->remember_visitor_language( $target );

		// The page may be rendered in another language by WordPress or the
		// multilingual plugin: switch for the rest of the request (nothing to
		// restore), so every string on it follows.
		if ( $target->locale() !== determine_locale() || ( $this->context->has_page_signal() && $target->provider_code() !== (string) $this->context->provider()->current_code() ) ) {
			$this->context->push( $target->code(), true );
		}

		$this->settle_wordpress_locale( $target );

		nocache_headers();
		header( 'Vary: Cookie', false );
	}

	/**
	 * Reached at another address (`/fa/panel/`, a translated copy's slug):
	 * go to the page's one address, keeping the endpoint path and the query.
	 *
	 * @return void
	 */
	private function redirect_to_address(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( ! $this->context->has_page_signal() || 'GET' !== $method || '' === (string) get_option( 'permalink_structure' ) ) {
			return;
		}

		$page_id = $this->hubu_page_id();
		$fixed   = $page_id > 0 ? $this->context->pages()->fixed_url( $page_id ) : '';

		if ( '' === $fixed ) {
			return;
		}

		$request = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = trailingslashit( (string) wp_parse_url( $request, PHP_URL_PATH ) );
		$base    = trailingslashit( (string) wp_parse_url( $fixed, PHP_URL_PATH ) );

		if ( 0 === strpos( $path, $base ) ) {
			return; // Already at the one address.
		}

		// The endpoint below the page, from the address it was reached at:
		// the part after the page's slug (or a copy's slug).
		$rest = '';
		foreach ( array_merge( array( $page_id ), $this->context->pages()->translations( $page_id ) ) as $id ) {
			$slug = '/' . trim( (string) get_page_uri( $id ), '/' ) . '/';
			$at   = strpos( $path, $slug );
			if ( '/' !== $slug && false !== $at ) {
				$rest = ltrim( substr( $path, $at + strlen( $slug ) ), '/' );
				break;
			}
		}

		$url   = trailingslashit( $fixed ) . $rest;
		$query = (string) wp_parse_url( $request, PHP_URL_QUERY );

		wp_safe_redirect( '' !== $query ? $url . '?' . $query : $url, 301 );
		exit;
	}

	/**
	 * The page's head speaks of the one address: the canonical link is the
	 * address the page is shown at, and the multilingual plugin's hreflang
	 * alternates (`/fa/panel/` and so on) are left out, since every language
	 * shares that address.
	 *
	 * @return void
	 */
	private function one_address_head(): void {
		if ( ! $this->context->has_page_signal() ) {
			return;
		}

		$page_id = $this->hubu_page_id();
		$fixed   = $page_id > 0 ? $this->context->pages()->fixed_url( $page_id ) : '';

		if ( '' !== $fixed && '' !== (string) get_option( 'permalink_structure' ) ) {
			$request = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
			$path    = trailingslashit( (string) wp_parse_url( $request, PHP_URL_PATH ) );
			$base    = trailingslashit( (string) wp_parse_url( $fixed, PHP_URL_PATH ) );
			$url     = 0 === strpos( $path, $base ) ? trailingslashit( $fixed ) . ltrim( substr( $path, strlen( $base ) ), '/' ) : $fixed;

			add_filter( 'get_canonical_url', static fn() => $url, PHP_INT_MAX );
		}

		add_filter( 'wpml_hreflangs', '__return_empty_array', PHP_INT_MAX );
		add_filter( 'pll_rel_hreflang_attributes', '__return_empty_array', PHP_INT_MAX );
	}

	/**
	 * The stored ID of the Hubu page this request is for (panel or sign-in).
	 *
	 * @return int
	 */
	private function hubu_page_id(): int {
		foreach ( self::page_ids() as $id ) {
			if ( $this->context->pages()->is_current( $id ) ) {
				return $id;
			}
		}

		return 0;
	}

	/**
	 * The panel and sign-in pages' stored IDs.
	 *
	 * @return int[]
	 */
	private static function page_ids(): array {
		return array_values( array_filter( array( (int) get_option( 'hubu_panel_page_id' ), (int) get_option( 'hubu_auth_page_id' ) ) ) );
	}

	/**
	 * Whether this page is right to left: the language Hubu rendered it in,
	 * else WordPress's own answer. The panel and sign-in templates read this,
	 * because under some multilingual plugins `is_rtl()` does not follow the
	 * page's language.
	 *
	 * @return bool
	 */
	public static function is_rtl(): bool {
		return null !== self::$page_language ? self::$page_language->is_rtl() : is_rtl();
	}

	/**
	 * The locale this page is in: the language Hubu rendered it in, else
	 * WordPress's own answer (in the admin, the user's locale). For the same
	 * reason as {@see self::is_rtl()}.
	 *
	 * @since 1.3.0
	 * @return string WordPress locale, `fa_IR`.
	 */
	public static function locale(): string {
		return null !== self::$page_language ? self::$page_language->locale() : determine_locale();
	}

	/**
	 * Make WordPress itself render this page in the member's language.
	 *
	 * Some multilingual plugins hold the request's locale (Polylang's
	 * `locale` filter makes core's switch a no-op, Phase 0 test 0.4) and
	 * `is_rtl()` does not follow a switch (test 0.4c). On Hubu's own pages,
	 * for the rest of the request: the locale, WordPress's own strings (the
	 * `<html lang>` and the date names come from them) and the text direction
	 * the templates and the RTL stylesheets read.
	 *
	 * @param Language $target The member's language.
	 * @return void
	 */
	private function settle_wordpress_locale( Language $target ): void {
		$this->target        = $target;
		self::$page_language = $target;

		// WPML replaces WordPress's locale object again after this point:
		// set the direction once more just before anything is printed.
		add_filter(
			'template_include',
			function ( $template ) use ( $target ) {
				$this->apply_direction( $target );
				return $template;
			},
			PHP_INT_MAX
		);
		add_action( 'wp_print_styles', fn() => $this->apply_direction( $target ), 0 );

		// `<html dir lang>` of the page: from its language, not from globals
		// a multilingual plugin may have reset.
		add_filter(
			'language_attributes',
			static fn() => sprintf( 'dir="%s" lang="%s"', esc_attr( $target->direction() ), esc_attr( $target->tag() ) ),
			PHP_INT_MAX
		);
		$locale = $target->locale();

		// The request's locale is the member's from here on, also after code
		// that switches and restores (WordPress restores to the locale the
		// request started in, which a plugin's locale filter may hold).
		add_filter( 'locale', static fn( $current ) => is_locale_switched() ? $current : $locale, PHP_INT_MAX );
		add_action( 'change_locale', array( $this, 'reassert' ), PHP_INT_MAX );

		$this->apply_core( $target );
	}

	/**
	 * After WordPress restored the request's original locale, put the
	 * member's language back. A switch into another language (emails,
	 * defaults) is left alone.
	 *
	 * @param mixed $locale The locale WordPress changed to.
	 * @return void
	 */
	public function reassert( $locale ): void {
		if ( null === $this->target || is_locale_switched() || $locale === $this->target->locale() ) {
			return;
		}

		$this->apply_core( $this->target );
		I18n_Hooks::fire( I18n_Hooks::INTERNAL_RELOAD_TEXTDOMAINS, $this->target->locale() );
	}

	/**
	 * WordPress's own strings and locale object in a language.
	 *
	 * @param Language $target Language.
	 * @return void
	 */
	private function apply_core( Language $target ): void {
		unload_textdomain( 'default', true );
		load_default_textdomain( $target->locale() );

		if ( class_exists( 'WP_Locale' ) ) {
			$GLOBALS['wp_locale'] = new \WP_Locale(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The locale object of the language this page is rendered in.
		}

		$this->apply_direction( $target );
	}

	/**
	 * The text direction WordPress and its stylesheet registry use. The
	 * registry records it when it is created, often before this page's
	 * language is known, and then picks `-rtl` files.
	 *
	 * @param Language $target Language.
	 * @return void
	 */
	private function apply_direction( Language $target ): void {
		if ( isset( $GLOBALS['wp_locale'] ) && is_object( $GLOBALS['wp_locale'] ) ) {
			$GLOBALS['wp_locale']->text_direction = $target->direction();
		}

		if ( isset( $GLOBALS['wp_styles'] ) && $GLOBALS['wp_styles'] instanceof \WP_Styles ) {
			$GLOBALS['wp_styles']->text_direction = $target->direction();
		}
	}

	/**
	 * The picker in the panel's top bar, beside the theme toggle.
	 *
	 * @return void
	 */
	public function render_panel(): void {
		$languages = $this->choices();

		if ( array() === $languages ) {
			return;
		}

		$current = $this->context->current();
		?>
		<li class="nav-item dropdown me-3 me-xl-2 hubu-language-switch">
			<a class="nav-link dropdown-toggle hide-arrow btn btn-icon btn-text-secondary rounded-pill"
				href="javascript:void(0);" data-bs-toggle="dropdown" aria-expanded="false"
				aria-label="<?php echo esc_attr( sprintf( /* translators: %s: current language. */ __( 'Language: %s', 'hubu-panel' ), $current->native_name() ) ); ?>">
				<i class="icon-base ti tabler-language icon-22px text-heading" aria-hidden="true"></i>
			</a>
			<ul class="dropdown-menu dropdown-menu-end">
				<?php foreach ( $languages as $language ) : ?>
					<?php $active = $language->equals( $current ); ?>
					<li>
						<a class="dropdown-item d-flex align-items-center<?php echo $active ? ' active' : ''; ?>"
							href="<?php echo esc_url( self::url_for( $language ) ); ?>"
							lang="<?php echo esc_attr( $language->tag() ); ?>" dir="<?php echo esc_attr( $language->direction() ); ?>"
							<?php echo $active ? 'aria-current="true"' : ''; ?>>
							<span class="flex-grow-1"><?php echo esc_html( $language->native_name() ); ?></span>
							<?php if ( $active ) : ?>
								<i class="icon-base ti tabler-check icon-18px ms-2" aria-hidden="true"></i>
							<?php endif; ?>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</li>
		<?php
	}

	/**
	 * The picker under the sign-in card.
	 *
	 * @return void
	 */
	public function render_auth(): void {
		$languages = $this->choices();

		if ( array() === $languages ) {
			return;
		}

		$current = $this->context->current();
		?>
		<nav class="hubu-auth-languages d-flex flex-wrap justify-content-center gap-3 mt-4" aria-label="<?php esc_attr_e( 'Language', 'hubu-panel' ); ?>">
			<i class="icon-base ti tabler-language icon-18px text-body-secondary" aria-hidden="true"></i>
			<?php foreach ( $languages as $language ) : ?>
				<?php if ( $language->equals( $current ) ) : ?>
					<span class="fw-medium text-heading" aria-current="true" lang="<?php echo esc_attr( $language->tag() ); ?>"><?php echo esc_html( $language->native_name() ); ?></span>
				<?php else : ?>
					<a href="<?php echo esc_url( self::url_for( $language ) ); ?>" lang="<?php echo esc_attr( $language->tag() ); ?>" hreflang="<?php echo esc_attr( $language->tag() ); ?>"><?php echo esc_html( $language->native_name() ); ?></a>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Store a choice made with one of the picker's links, then reload the
	 * page without the arguments.
	 *
	 * @return void
	 */
	private function take_choice(): void {
		$nonce = isset( $_GET[ self::NONCE ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::NONCE ] ) ) : '';
		$code  = isset( $_GET[ self::ARG ] ) ? sanitize_key( wp_unslash( $_GET[ self::ARG ] ) ) : '';

		$language = '' !== $code ? $this->context->language( $code ) : null;

		if ( null !== $language && $this->context->is_public( $language ) && wp_verify_nonce( $nonce, self::NONCE ) ) {
			if ( is_user_logged_in() ) {
				update_user_meta( get_current_user_id(), 'locale', $language->locale() );
			} elseif ( ! headers_sent() ) {
				setcookie(
					Wp_Locale_Environment::COOKIE,
					$language->code(),
					array(
						'expires'  => time() + YEAR_IN_SECONDS,
						'path'     => COOKIEPATH ? COOKIEPATH : '/',
						'domain'   => COOKIE_DOMAIN,
						'secure'   => is_ssl(),
						'httponly' => true,
						'samesite' => 'Lax',
					)
				);
				$_COOKIE[ Wp_Locale_Environment::COOKIE ] = $language->code();
			}
		}

		wp_safe_redirect( remove_query_arg( array( self::ARG, self::NONCE ) ) );
		exit;
	}

	/**
	 * The languages to offer: the published ones, when there are two or more.
	 *
	 * @return Language[]
	 */
	private function choices(): array {
		if ( ! $this->is_on() ) {
			return array();
		}

		$languages = $this->context->public_languages();

		return count( $languages ) > 1 ? $languages : array();
	}

	/**
	 * The current page with a language choice.
	 *
	 * @param Language $language Language.
	 * @return string
	 */
	private static function url_for( Language $language ): string {
		return add_query_arg(
			array(
				self::ARG   => $language->code(),
				self::NONCE => wp_create_nonce( self::NONCE ),
			)
		);
	}

	/**
	 * Whether members have more than one language.
	 *
	 * @return bool
	 */
	private function is_on(): bool {
		return $this->context->is_active() && count( $this->context->public_languages() ) > 1;
	}

	/**
	 * The panel page or the sign-in page (in any language).
	 *
	 * @return bool
	 */
	private function is_hubu_page(): bool {
		$pages = $this->context->pages();

		return $pages->is_current( (int) get_option( 'hubu_panel_page_id' ) ) || $pages->is_current( (int) get_option( 'hubu_auth_page_id' ) );
	}
}

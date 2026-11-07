<?php
/**
 * Language-aware identity for Hubu's own pages: the panel, the auth page,
 * and any page a setting points at (spec 2026-11-06 §4.7, W-01/W-02).
 *
 * A stored page ID names the default-language page. With WPML or Polylang
 * every translation has its own ID, so comparing the stored ID with
 * `is_page()` was false on `/en/…` and the panel loaded no CSS and the auth
 * page no form (Phase 0, F1/F2). Building links from the stored ID sent every
 * visitor back to the default language (F3).
 *
 * This answers both questions by ID mapping only. Polylang free gives each
 * translation its own slug (F4), so slugs are never compared.
 *
 * Dark and native sites take exactly the old path: `is_page( $id )` and
 * `get_permalink( $id )`.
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
 * Page_Resolver class.
 */
final class Page_Resolver {

	/**
	 * Translation sets per post ID, for this request.
	 *
	 * @var array<string, int[]>
	 */
	private array $sets = array();

	/**
	 * Pages' addresses in their own language, `id|code => url`, for this request.
	 *
	 * @var array<string, string>
	 */
	private array $own_urls = array();

	/**
	 * WordPress calls, injectable for tests: is_page, permalink, status.
	 *
	 * @var array<string, callable>
	 */
	private array $wp;

	/**
	 * Constructor.
	 *
	 * @param Language_Context             $context Language context.
	 * @param array<string, callable>|null $wp      Overrides for `is_page`, `permalink`, `status` (tests).
	 */
	public function __construct( private Language_Context $context, ?array $wp = null ) {
		$this->wp = array_merge(
			array(
				'is_page'   => static fn( $ids ): bool => is_page( $ids ),
				'permalink' => static fn( int $id ): string => (string) get_permalink( $id ),
				'status'    => static fn( int $id ): string => (string) get_post_status( $id ),
			),
			(array) $wp
		);
	}

	/**
	 * The post and every translation of it, the original first.
	 *
	 * @param int    $post_id Default-language post ID.
	 * @param string $type    Post type.
	 * @return int[]
	 */
	public function translations( int $post_id, string $type = 'page' ): array {
		if ( $post_id <= 0 ) {
			return array();
		}

		$key = $type . ':' . $post_id;

		if ( isset( $this->sets[ $key ] ) ) {
			return $this->sets[ $key ];
		}

		$ids      = array( $post_id );
		$provider = $this->context->provider();

		if ( $this->context->is_active() && in_array( Language_Provider_Interface::CAP_CONTENT_MAPPING, $provider->capabilities(), true ) ) {
			foreach ( $this->context->languages() as $language ) {
				$translated = $provider->translate_object_id( $post_id, $type, $language->provider_code() );
				if ( null !== $translated && ! in_array( $translated, $ids, true ) ) {
					$ids[] = $translated;
				}
			}
		}

		$this->sets[ $key ] = $ids;

		return $ids;
	}

	/**
	 * Whether the request is for this page or any translation of it (W-01).
	 *
	 * @param int $page_id Default-language page ID.
	 * @return bool
	 */
	public function is_current( int $page_id ): bool {
		if ( $page_id <= 0 ) {
			return false;
		}

		$ids = $this->translations( $page_id );

		// One ID: the exact call it replaces, so dark sites are unchanged.
		return (bool) ( $this->wp['is_page'] )( 1 === count( $ids ) ? $ids[0] : $ids );
	}

	/**
	 * The page's ID in a language, the default page when it has no
	 * published translation there.
	 *
	 * @param int           $page_id  Default-language page ID.
	 * @param Language|null $language Language; the current one when null.
	 * @param string        $type     Post type.
	 * @return int
	 */
	public function localized_id( int $page_id, ?Language $language = null, string $type = 'page' ): int {
		if ( $page_id <= 0 || ! $this->context->is_active() ) {
			return $page_id;
		}

		$provider = $this->context->provider();

		if ( ! in_array( Language_Provider_Interface::CAP_CONTENT_MAPPING, $provider->capabilities(), true ) ) {
			return $page_id;
		}

		$language   = $language ?? $this->context->current();
		$translated = $provider->translate_object_id( $page_id, $type, $language->provider_code() );

		return null !== $translated && 'publish' === ( $this->wp['status'] )( $translated ) ? $translated : $page_id;
	}

	/**
	 * A Hubu page's one address (panel, sign-in): the page's own slug under
	 * the site's root, `site.com/panel/`, in every language. No language
	 * prefix and no translated copies (owner decision 2026-11-07): Hubu
	 * renders the page in the member's language itself.
	 *
	 * Built from the stored `home` option, because multilingual plugins
	 * rewrite `home_url()` and permalinks into a language.
	 *
	 * @param int $page_id Page ID.
	 * @return string Empty when the page has no address.
	 */
	public function fixed_url( int $page_id ): string {
		if ( $page_id <= 0 ) {
			return '';
		}

		if ( ! $this->context->has_page_signal() ) {
			return ( $this->wp['permalink'] )( $page_id );
		}

		$home = trailingslashit( (string) get_option( 'home' ) );

		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( 'page_id', $page_id, $home );
		}

		$uri = (string) get_page_uri( $page_id );

		return '' === $uri ? ( $this->wp['permalink'] )( $page_id ) : user_trailingslashit( $home . $uri, 'page' );
	}

	/**
	 * The page's URL in a language (W-02).
	 *
	 * With content mapping (WPML, Polylang) the translation's own permalink;
	 * with URL localisation only (TranslatePress, one ID for every language)
	 * the provider localises the default page's URL.
	 *
	 * @param int           $page_id  Default-language page ID.
	 * @param Language|null $language Language; the current one when null.
	 * @return string Empty when the page has no permalink.
	 */
	public function url( int $page_id, ?Language $language = null ): string {
		if ( $page_id <= 0 ) {
			return '';
		}

		if ( ! $this->context->is_active() ) {
			return ( $this->wp['permalink'] )( $page_id );
		}

		$language = $language ?? $this->context->current();
		$id       = $this->localized_id( $page_id, $language );
		$provider = $this->context->provider();
		$caps     = $provider->capabilities();

		// No published translation in this language: the page itself, at its
		// own language's address. WPML rewrites a permalink into the current
		// language, which here would be the unpublished translation.
		$own = $id === $page_id && method_exists( $provider, 'post_language' ) ? $provider->post_language( $id ) : null;
		$in  = null !== $own && $own !== $language->provider_code() ? $this->context->language( $own ) : null;

		if ( null !== $in ) {
			$key = $id . '|' . $in->code();
			if ( ! isset( $this->own_urls[ $key ] ) ) {
				$this->own_urls[ $key ] = (string) $this->context->with_language( $in->code(), fn() => ( $this->wp['permalink'] )( $id ) );
			}
			$url = $this->own_urls[ $key ];
		} else {
			$url = ( $this->wp['permalink'] )( $id );
		}

		if ( '' !== $url
			&& ! in_array( Language_Provider_Interface::CAP_CONTENT_MAPPING, $caps, true )
			&& in_array( Language_Provider_Interface::CAP_URL_LOCALIZATION, $caps, true )
			&& ! $language->is_default()
		) {
			$url = $this->context->provider()->localize_url( $url, $language->provider_code() );
		}

		return $url;
	}
}

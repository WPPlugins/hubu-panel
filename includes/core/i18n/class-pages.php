<?php
/**
 * Static front door to Page_Resolver for static helpers and views.
 *
 * `Panel_Helper`, `Auth_Common` and the view templates are static or
 * procedural, and some run before or without the plugin container (unit
 * tests, uninstall, an older Pro calling a newer Free's helper). Without a
 * language context this falls back to the exact WordPress calls those
 * helpers made before.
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
 * Pages class.
 */
final class Pages {

	/**
	 * Whether the request is for this page or any translation of it.
	 *
	 * @param int $page_id Default-language page ID.
	 * @return bool
	 */
	public static function is_current( int $page_id ): bool {
		$resolver = self::resolver();

		if ( null === $resolver ) {
			return $page_id > 0 && is_page( $page_id );
		}

		return $resolver->is_current( $page_id );
	}

	/**
	 * The page's URL in the current language.
	 *
	 * @param int $page_id Default-language page ID.
	 * @return string Empty when the page has no permalink.
	 */
	public static function url( int $page_id ): string {
		$resolver = self::resolver();

		if ( null === $resolver ) {
			return $page_id > 0 ? (string) get_permalink( $page_id ) : '';
		}

		return $resolver->url( $page_id );
	}

	/**
	 * A Hubu page's one address (panel, sign-in): the same in every
	 * language, never with a language prefix.
	 *
	 * @param int $page_id Page ID.
	 * @return string Empty when the page has no permalink.
	 */
	public static function hubu_url( int $page_id ): string {
		$resolver = self::resolver();

		if ( null === $resolver ) {
			return $page_id > 0 ? (string) get_permalink( $page_id ) : '';
		}

		return $resolver->fixed_url( $page_id );
	}

	/**
	 * The page's ID in the current language.
	 *
	 * @param int $page_id Default-language page ID.
	 * @return int
	 */
	public static function localized_id( int $page_id ): int {
		$resolver = self::resolver();

		return null === $resolver ? $page_id : $resolver->localized_id( $page_id );
	}

	/**
	 * The plugin's resolver, or null without a language context.
	 *
	 * @return Page_Resolver|null
	 */
	private static function resolver(): ?Page_Resolver {
		if ( ! function_exists( 'hubu' ) ) {
			return null;
		}

		$context = hubu()->i18n ?? null;

		return $context instanceof Language_Context ? $context->pages() : null;
	}
}

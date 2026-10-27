<?php
/**
 * Endpoint URL builder.
 *
 * @since      3.2.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Single source of truth for endpoint URLs.
 *
 * Every endpoint link in the plugin must be built here. Concatenating a slug
 * onto `get_permalink()` breaks on two of WordPress's five built-in permalink
 * presets:
 *
 * - "Plain" (`permalink_structure` empty) — `WP_Rewrite::rewrite_rules()` returns
 *   an empty array, so no endpoint rule exists at all and `get_permalink()`
 *   returns `?page_id=12`. Concatenation produces `?page_id=12account`, which
 *   `absint()` reads back as page 12 with no endpoint: every panel link
 *   silently lands on the default endpoint.
 * - "Numeric" (`/archives/%post_id%`) — the structure has no trailing slash, so
 *   `WP_Rewrite::$use_trailing_slashes` is false and `get_permalink()` returns
 *   `/panel` without one. Concatenation produces `/panelaccount`, a hard 404.
 *
 * The read side already copes with both: `add_rewrite_endpoint()` registers the
 * slug as a public query var even when no rewrite rule is generated, and
 * {@see \Hubu\Panel\Application\Query::parse_request()} maps `$_GET` onto the endpoint keys.
 * Only URL generation was missing its half of the contract.
 *
 * Modelled on WooCommerce's `wc_get_endpoint_url()`.
 */
final class Endpoint_URL {


	/**
	 * Build the URL of an endpoint on a given base page.
	 *
	 * @param string $endpoint  Endpoint slug, e.g. 'account'.
	 * @param string $value     Optional sub-value, e.g. 'security'.
	 * @param string $permalink Base page permalink. Defaults to the current page.
	 *
	 * @return string Empty string when no base page could be resolved.
	 */
	public static function get( string $endpoint, string $value = '', string $permalink = '' ): string {
		if ( '' === $permalink ) {
			$permalink = (string) get_permalink();
		}

		// Nothing to build on: a caller with an unconfigured page gets an empty
		// string rather than a link to the site root.
		if ( '' === $permalink ) {
			return '';
		}

		if ( '' === $endpoint ) {
			return $permalink;
		}

		if ( get_option( 'permalink_structure' ) ) {
			// A base permalink can legitimately carry a query string — WPML and
			// Polylang append `?lang=`, and plugins add tracking parameters. It
			// has to survive to the end of the URL, after the endpoint segment.
			$query_string = '';
			if ( false !== strpos( $permalink, '?' ) ) {
				$parsed       = wp_parse_url( $permalink, PHP_URL_QUERY );
				$query_string = $parsed ? '?' . $parsed : '';
				$permalink    = current( explode( '?', $permalink ) );
			}

			// trailingslashit() rather than trusting get_permalink(): on a
			// permalink structure without a trailing slash it returns none.
			$url = trailingslashit( $permalink );

			// user_trailingslashit() honours the site's trailing-slash setting.
			// Without it every panel link costs a redirect_canonical() 301.
			$url .= '' !== $value
				? trailingslashit( $endpoint ) . user_trailingslashit( $value )
				: user_trailingslashit( $endpoint );

			$url .= $query_string;
		} else {
			// Plain permalinks: the endpoint travels as a query argument and is
			// picked up by Query::parse_request() on the way back in.
			$url = add_query_arg( $endpoint, $value, $permalink );
		}

		/**
		 * Filters a generated endpoint URL.
		 *
		 * @since 3.2.0
		 *
		 * @param string $url       The generated URL.
		 * @param string $endpoint  Endpoint slug.
		 * @param string $value     Sub-value, empty when the endpoint takes none.
		 * @param string $permalink Base page permalink the URL was built on.
		 */
		return apply_filters( 'hubu/endpoint_url', $url, $endpoint, $value, $permalink );
	}
}

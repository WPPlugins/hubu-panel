<?php
/**
 * Request_Origin — whether a browser request was sent by a page on another site.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Application
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Authentication\Application;

defined( 'ABSPATH' ) || exit;

/*
 * WHY THIS EXISTS (audit FA-10 and FA-18)
 *
 * The sign-in, sign-up and recovery endpoints are public, so WordPress asks
 * for no nonce on them, and the auth page re-displays what the previous step
 * POSTed to it. A page on any other site could therefore submit a form to
 * them in a visitor's browser: sign the visitor into an account the attacker
 * controls (login CSRF), or show "We sent a code to <any text>" on this
 * site's own page.
 *
 * A browser says where a request came from, and a page cannot forge it:
 * `Origin` on every cross-origin POST (and on same-origin POSTs in current
 * browsers), `Sec-Fetch-Site` on every request from a current browser, and
 * `Referer` unless a policy strips it. A client that is not a browser -- an
 * app, a script, a server -- sends none of them and is not a CSRF vector, so a
 * request with no such header is let through: that keeps every non-browser
 * integration working.
 *
 * Only the HOST is compared. A scheme mismatch (a site whose home URL is still
 * `http://` behind a TLS proxy) is not another site, and nobody but the site
 * itself answers on its own host name.
 */

/**
 * Reads where a request came from.
 */
final class Request_Origin {

	/**
	 * Whether the request was sent by a page on another site.
	 *
	 * Decided by the first header present, most reliable first:
	 *
	 *     Origin           its host must be one of this site's
	 *     Sec-Fetch-Site   `cross-site` is refused (`same-site` is a subdomain)
	 *     Referer          its host must be one of this site's
	 *
	 * None present means "not a browser", which is not a cross-site request.
	 *
	 * @param array<string, mixed> $headers `origin`, `sec_fetch_site`, `referer`; any may be absent.
	 * @param string[]             $hosts   URLs or host names that count as this site.
	 * @return bool
	 */
	public static function is_cross_site( array $headers, array $hosts ): bool {
		$own = array_values( array_filter( array_map( array( self::class, 'host_of' ), array_filter( $hosts, 'is_string' ) ) ) );

		$origin = self::header( $headers, 'origin' );

		if ( 'null' === strtolower( $origin ) ) {
			// `Origin: null` comes from a sandboxed frame or a `data:` page --
			// and also from a form this site posts from a page served with
			// `Referrer-Policy: no-referrer` (the reset page). Only the browser's
			// own fetch metadata can tell those apart.
			return 'same-origin' !== strtolower( self::header( $headers, 'sec_fetch_site' ) );
		}

		if ( '' !== $origin ) {
			return ! in_array( self::host_of( $origin ), $own, true );
		}

		if ( 'cross-site' === strtolower( self::header( $headers, 'sec_fetch_site' ) ) ) {
			return true;
		}

		$referer = self::header( $headers, 'referer' );

		if ( '' !== $referer ) {
			return ! in_array( self::host_of( $referer ), $own, true );
		}

		return false;
	}

	/**
	 * Whether the current request was sent by a page on another site.
	 *
	 * @return bool
	 */
	public static function current_is_cross_site(): bool {
		$headers = self::current_headers();

		// No provenance header at all: not a browser, nothing to compare.
		return array() !== array_filter( $headers ) && self::is_cross_site( $headers, self::own_hosts() );
	}

	/**
	 * The host names that count as this site.
	 *
	 * The home and WordPress addresses, and the host this very request was sent
	 * to (a translated page on its own domain answers there).
	 *
	 * @return string[]
	 */
	public static function own_hosts(): array {
		$hosts = array( home_url( '/' ), site_url( '/' ) );

		if ( isset( $_SERVER['HTTP_HOST'] ) && is_string( $_SERVER['HTTP_HOST'] ) ) {
			$hosts[] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) );
		}

		/**
		 * Filters the sites whose pages may submit Hubu's sign-in, sign-up and
		 * recovery forms.
		 *
		 * Add the address of a front end on another domain (a headless site,
		 * an app's web view) that posts to this site's auth endpoints.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $hosts URLs or host names.
		 */
		$hosts = apply_filters( 'hubu/auth/allowed_origins', $hosts );

		return is_array( $hosts ) ? array_values( array_filter( $hosts, 'is_string' ) ) : array();
	}

	/**
	 * The current request's provenance headers.
	 *
	 * @return array<string, string>
	 */
	public static function current_headers(): array {
		$headers = array();

		foreach ( array(
			'origin'         => 'HTTP_ORIGIN',
			'sec_fetch_site' => 'HTTP_SEC_FETCH_SITE',
			'referer'        => 'HTTP_REFERER',
		) as $name => $server_key ) {
			if ( isset( $_SERVER[ $server_key ] ) && is_string( $_SERVER[ $server_key ] ) ) {
				$headers[ $name ] = sanitize_text_field( wp_unslash( $_SERVER[ $server_key ] ) );
			}
		}

		return $headers;
	}

	/**
	 * The lower-cased host of a URL or bare host name.
	 *
	 * @param string $url_or_host A URL, or `host[:port]`.
	 * @return string Empty when there is none.
	 */
	public static function host_of( string $url_or_host ): string {
		$value = trim( $url_or_host );

		if ( '' === $value || 'null' === strtolower( $value ) ) {
			return '';
		}

		if ( false === strpos( $value, '//' ) ) {
			$value = '//' . $value;
		}

		$host = wp_parse_url( $value, PHP_URL_HOST );

		return is_string( $host ) ? strtolower( rtrim( $host, '.' ) ) : '';
	}

	/**
	 * One header's value as a trimmed string.
	 *
	 * @param array<string, mixed> $headers The headers.
	 * @param string               $name    Header key.
	 * @return string
	 */
	private static function header( array $headers, string $name ): string {
		$value = $headers[ $name ] ?? '';

		if ( is_array( $value ) ) {
			$value = reset( $value );
		}

		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}
}

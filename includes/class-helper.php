<?php
/**
 * Helper Functions.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

use Hubu\Helpers\Api;
use Hubu\Helpers\Conditional;
use Hubu\Helpers\WordPress;

defined( 'ABSPATH' ) || exit;

/**
 * Helper class.
 */
class Helper {

	use Api;
	use Conditional;
	use WordPress;

	/**
	 * The screens Hubu's admin notices appear on: those whose screen id
	 * contains this, which the notification center matches as a substring.
	 * Every Hubu page qualifies (`toplevel_page_hubu`, `hubu_page_…`, and a
	 * translated site's `…_page_hubu-…`); no WordPress screen does.
	 */
	public const NOTICE_SCREEN = 'hubu';

	/**
	 * Get midnight time for the date variables.
	 *
	 * @param int $time Timestamp of date.
	 * @return int
	 */
	public static function get_midnight( $time ) {
		$org_time = $time;
		if ( is_numeric( $time ) ) {
			$time = self::get_date( 'Y-m-d H:i:s', $time, false, true );
		}

		// Early bail if time format is invalid.
		if ( false === strtotime( $time ) ) {
			return $org_time;
		}

		$date = new \DateTime( $time );
		$date->setTime( 0, 0, 0 );

		return $date->getTimestamp();
	}

	/**
	 * Extract URL part.
	 *
	 * @param string $url The URL to parse.
	 * @param string $part The URL part to retrieve.
	 * @return string The extracted URL part.
	 *
	 * @copyright Copyright (C) 2008-2019, Yoast BV
	 * The following code is a derivative work of the code from the Yoast(https://github.com/Yoast/wordpress-seo/), which is licensed under GPL v3.
	 */
	public static function get_url_part( $url, $part ) {
		$url_parts = wp_parse_url( $url );

		if ( isset( $url_parts[ $part ] ) ) {
			return $url_parts[ $part ];
		}

		return '';
	}

	/**
	 * Get current page URL.
	 *
	 * @param bool $ignore_qs Ignore query string.
	 * @return string
	 */
	public static function get_current_page_url( $ignore_qs = false ) {
		// Built from home_url() rather than $_SERVER['HTTP_HOST']: the Host
		// header is client-supplied, so trusting it lets a request decide which
		// host this URL points at. home_url() comes from the site's own options.
		$path = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';
		$link = home_url( $path );

		if ( $ignore_qs ) {
			$link = explode( '?', $link );
			$link = $link[0];
		}

		return $link;
	}

	/**
	 * Get module by ID.
	 *
	 * @param string $id ID to get module.
	 * @return object Module class object.
	 */
	public static function get_module( $id ) {
		return hubu()->manager->get_module( $id );
	}

	/**
	 * Modify module status.
	 *
	 * @param array $modules Modules to modify.
	 */
	public static function update_modules( $modules ) {
		$stored = get_option( 'hubu_modules', [] );

		foreach ( $modules as $module => $action ) {
			if ( 'off' === $action ) {
				if ( in_array( $module, $stored, true ) ) {
					$stored = array_diff( $stored, [ $module ] );
				}
				continue;
			}

			$stored[] = $module;
			Installer::create_tables( [ $module ] );
		}

		update_option( 'hubu_modules', array_unique( $stored ) );
	}

	/**
	 * Get list of currently active modules.
	 *
	 * @return array
	 */
	public static function get_active_modules() {
		$registered_modules = hubu()->manager->modules;
		$stored             = array_values( get_option( 'hubu_modules', [] ) );
		foreach ( $stored as $key => $value ) {
			if (
				! isset( $registered_modules[ $value ] )
				|| ! is_object( $registered_modules[ $value ] )
				|| ! method_exists( $registered_modules[ $value ], 'is_disabled' )
				|| $registered_modules[ $value ]->is_disabled()
			) {
				unset( $stored[ $key ] );
			}
		}

		return $stored;
	}

	/**
	 * Is localhost.
	 *
	 * @return boolean
	 */
	public static function is_localhost() {
		$whitelist = [
			'127.0.0.1', // IPv4 address.
			'::1', // IPv6 address.
		];

		$ip = filter_input( INPUT_SERVER, 'REMOTE_ADDR', FILTER_VALIDATE_IP );

		return in_array( $ip, $whitelist, true );
	}

	/**
	 * Get date using date_i18n() or date().
	 *
	 * @param string      $format Format to display the date.
	 * @param int|boolean $timestamp_with_offset A sum of Unix timestamp and timezone offset in seconds.
	 * @param boolean     $gmt Whether to use GMT timezone. Only applies if timestamp is not provided.
	 * @param boolean     $mode Whether to use date() or date_i18n().
	 * @return mixin
	 */
	public static function get_date( $format, $timestamp_with_offset = false, $gmt = false, $mode = false ) {
		if ( true === $mode ) {
            return date($format, $timestamp_with_offset); // phpcs:ignore
		}
		return date_i18n( $format, $timestamp_with_offset, $gmt );
	}

	/**
	 * The visitor's IP address.
	 *
	 * Only REMOTE_ADDR — the actual TCP peer, which a client cannot forge — is
	 * trusted by default. `HTTP_CLIENT_IP` and `HTTP_X_FORWARDED_FOR` are plain
	 * request headers: anyone can set them to anything. Preferring them (as
	 * this method used to) meant a caller could send a different fake address
	 * on every request and never trip the per-IP OTP request limit in
	 * Authentication\OTP::is_request_limited(), and the unvalidated header
	 * value was stored in the OTP table as well.
	 *
	 * A site that genuinely sits behind a reverse proxy must opt in, because
	 * only then is the header trustworthy — the proxy overwrites it:
	 *
	 *     add_filter( 'hubu/trusted_proxy_headers', function () {
	 *         return array( 'HTTP_CF_CONNECTING_IP' ); // Cloudflare
	 *     } );
	 *
	 * Without that filter, every visitor behind such a proxy is seen as the
	 * proxy's own address and therefore shares one rate-limit bucket.
	 *
	 * AUDIT FA-17 / PA-12. An `X-Forwarded-For` chain is appended to, never
	 * overwritten: a proxy adds the address it saw to whatever the client
	 * sent. The LEFT-most hop -- what this method used to return -- is
	 * therefore the client's own claim, and a new fake one on every request
	 * walked past every per-address limit even on a site that opted in. The
	 * chain is now read from the RIGHT, the end the site's own proxies wrote:
	 *
	 * - with `hubu/trusted_proxies` naming the proxies (addresses or CIDR
	 *   ranges), a header is believed only when the request really arrived
	 *   from one of them, and the hops they added are skipped -- the first
	 *   one that is not a trusted proxy is the client;
	 * - without it, the right-most hop is taken: the address the one proxy in
	 *   front of the site saw. A single-value header such as
	 *   `CF-Connecting-IP` reads exactly as before.
	 *
	 * A site behind more than one proxy (a CDN in front of a load balancer)
	 * names them in `hubu/trusted_proxies`; otherwise every visitor is seen as
	 * the CDN's edge address, which is safe but coarse.
	 *
	 * @return string A valid IP address, or '' when none could be determined.
	 */
	public static function get_user_ip() {
		$remote_addr = isset( $_SERVER['REMOTE_ADDR'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) )
			: '';
		$remote_addr = filter_var( $remote_addr, FILTER_VALIDATE_IP ) ? $remote_addr : '';

		/**
		 * Request headers to read the client IP from, in priority order.
		 *
		 * Empty by default: a header is only worth trusting when a proxy in
		 * front of this site is known to overwrite whatever the client sent.
		 *
		 * @param string[] $headers $_SERVER keys, e.g. 'HTTP_X_FORWARDED_FOR'.
		 */
		$trusted_headers = (array) apply_filters( 'hubu/trusted_proxy_headers', [] );

		if ( empty( $trusted_headers ) ) {
			return $remote_addr;
		}

		/**
		 * The reverse proxies in front of this site: addresses or CIDR ranges.
		 *
		 * When set, the headers above are only believed on a request that
		 * came from one of them, and the hops they appended are skipped.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $proxies E.g. array( '10.0.0.0/8', '2001:db8::/32' ).
		 */
		$trusted_proxies = array_values( array_filter( array_map( 'strval', (array) apply_filters( 'hubu/trusted_proxies', [] ) ) ) );

		if ( ! empty( $trusted_proxies ) && ! self::ip_in_ranges( $remote_addr, $trusted_proxies ) ) {
			return $remote_addr;
		}

		foreach ( $trusted_headers as $header ) {
			if ( ! is_string( $header ) || empty( $_SERVER[ $header ] ) || ! is_string( $_SERVER[ $header ] ) ) {
				continue;
			}

			// Right to left: the end the site's own proxies wrote.
			$chain = array_reverse( explode( ',', sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ) ) );

			foreach ( $chain as $hop ) {
				$hop = trim( $hop );

				if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) {
					continue;
				}

				if ( ! empty( $trusted_proxies ) && self::ip_in_ranges( $hop, $trusted_proxies ) ) {
					continue;
				}

				return $hop;
			}
		}

		return $remote_addr;
	}

	/**
	 * Whether an address falls in any of a list of addresses / CIDR ranges.
	 *
	 * @param string   $ip     The address.
	 * @param string[] $ranges Addresses or CIDR ranges, IPv4 or IPv6.
	 * @return bool
	 */
	public static function ip_in_ranges( string $ip, array $ranges ): bool {
		$packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;

		if ( false === $packed ) {
			return false;
		}

		foreach ( $ranges as $range ) {
			$parts  = explode( '/', trim( (string) $range ), 2 );
			$subnet = filter_var( $parts[0], FILTER_VALIDATE_IP ) ? inet_pton( $parts[0] ) : false;

			if ( false === $subnet || strlen( $subnet ) !== strlen( $packed ) ) {
				continue;
			}

			$bits = strlen( $packed ) * 8;
			$mask = isset( $parts[1] ) && ctype_digit( $parts[1] ) ? min( (int) $parts[1], $bits ) : $bits;

			$whole = intdiv( $mask, 8 );
			$rest  = $mask % 8;

			if ( substr( $packed, 0, $whole ) !== substr( $subnet, 0, $whole ) ) {
				continue;
			}

			if ( 0 === $rest ) {
				return true;
			}

			$byte_mask = ( 0xFF << ( 8 - $rest ) ) & 0xFF;

			if ( ( ord( $packed[ $whole ] ) & $byte_mask ) === ( ord( $subnet[ $whole ] ) & $byte_mask ) ) {
				return true;
			}
		}

		return false;
	}
}

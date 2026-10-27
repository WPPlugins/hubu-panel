<?php
/**
 * Site_Secret — the one random secret Hubu keys its own hashes with.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core;

defined( 'ABSPATH' ) || exit;

/*
 * WordPress's own authentication keys and salts, set in wp-config.php, sign
 * and hash login sessions. They are not for a plugin to reuse: a plugin that
 * feeds them into its own hashes or ciphers widens what a leak of those values
 * would expose, and WordPress.org rejects it. Anything in Hubu that needs a
 * keyed hash or an encryption key derives it from this secret instead.
 *
 * Every use asks for its own derived key, named after its purpose, so no two
 * features ever share key material and rotating one never disturbs another.
 *
 * The secret is created on first use and kept in a non-autoloaded option. A
 * site can pin it in wp-config.php instead, which also keeps it out of the
 * database:
 *
 *     define( 'HUBU_SECRET_KEY', 'a long random string' );
 */
final class Site_Secret {

	/**
	 * Option holding the generated secret.
	 */
	public const OPTION = 'hubu_site_secret';

	/**
	 * Length of a generated secret, in characters.
	 */
	private const LENGTH = 64;

	/**
	 * A 32-byte key for one purpose, e.g. 'encryption' or 'rate-limit'.
	 *
	 * @param string $purpose What the key is for; different purposes get unrelated keys.
	 * @return string Raw binary key.
	 */
	public static function derive( string $purpose ): string {
		return hash_hmac( 'sha256', $purpose, self::secret(), true );
	}

	/**
	 * The site's secret, creating it on first use.
	 *
	 * @return string
	 */
	private static function secret(): string {
		if ( defined( 'HUBU_SECRET_KEY' ) && is_string( HUBU_SECRET_KEY ) && '' !== HUBU_SECRET_KEY ) {
			return HUBU_SECRET_KEY;
		}

		$secret = get_option( self::OPTION );
		if ( is_string( $secret ) && '' !== $secret ) {
			return $secret;
		}

		// add_option() does nothing when a concurrent request stored one
		// first, so read back whichever won: both requests must agree.
		add_option( self::OPTION, wp_generate_password( self::LENGTH, true, true ), '', false );

		return (string) get_option( self::OPTION );
	}
}

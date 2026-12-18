<?php
/**
 * This class handles the encryption/descryption of sensitive user data, like
 * the Hubu API key.
 *
 * Credits to Felix Arntz @ https://felix-arntz.me/
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

use Hubu\Core\Site_Secret;

defined( 'ABSPATH' ) || exit;

/**
 * The Data Encryption class.
 */
class Data_Encryption {

	/**
	 * Marks a value written by the current format.
	 *
	 * Encrypt-then-MAC (security audit FA-15): AES-256-CTR under one derived
	 * key, then HMAC-SHA256 over the prefix, IV and ciphertext under another.
	 * The prefix also tells this format from the legacy one, which is still
	 * read so no stored token is lost.
	 */
	private const PREFIX = 'hubu:v2:';

	/**
	 * The one cipher. There is no fallback to another one: a host without it
	 * is treated like a host without OpenSSL.
	 */
	private const CIPHER = 'aes-256-ctr';

	/**
	 * Length of the raw HMAC-SHA256 tag.
	 */
	private const MAC_LENGTH = 32;

	/**
	 * Enryption available or not.
	 *
	 * @var bool
	 */
	private static $encryption_possible = null;

	/**
	 * Get encryption key.
	 *
	 * HUBU_ENCRYPTION_KEY in wp-config.php wins. Otherwise the key is derived
	 * from Hubu's own site secret, never from WordPress's authentication keys:
	 * those exist to sign login sessions and must not double as a cipher key.
	 *
	 * @return string Key.
	 */
	public static function get_key() {
		if ( defined( 'HUBU_ENCRYPTION_KEY' ) && '' !== HUBU_ENCRYPTION_KEY ) {
			return HUBU_ENCRYPTION_KEY;
		}

		return Site_Secret::derive( 'encryption-key' );
	}

	/**
	 * Get salt.
	 *
	 * HUBU_ENCRYPTION_SALT in wp-config.php wins; otherwise it is derived like
	 * the key, under its own purpose.
	 *
	 * @return string Salt.
	 */
	public static function get_salt() {
		if ( defined( 'HUBU_ENCRYPTION_SALT' ) && '' !== HUBU_ENCRYPTION_SALT ) {
			return HUBU_ENCRYPTION_SALT;
		}

		return bin2hex( Site_Secret::derive( 'encryption-salt' ) );
	}

	/**
	 * Encrypt data.
	 *
	 * The result is `hubu:v2:` followed by base64( IV . ciphertext . MAC ).
	 *
	 * @param  mixed $value Original string.
	 * @return string       Encrypted string (the value itself when encryption is unavailable).
	 */
	public static function encrypt( $value ) {
		if ( ! self::is_available() ) {
			return $value;
		}

		$iv     = random_bytes( (int) openssl_cipher_iv_length( self::CIPHER ) );
		$cipher = openssl_encrypt( (string) $value, self::CIPHER, self::subkey( 'encrypt' ), OPENSSL_RAW_DATA, $iv );

		if ( false === $cipher ) {
			return $value;
		}

		$mac = hash_hmac( 'sha256', self::PREFIX . $iv . $cipher, self::subkey( 'mac' ), true );

		// base64 keeps the blob safe for an option or a transient; it is not
		// obfuscation, the MAC and the cipher are what protect it.
		return self::PREFIX . base64_encode( $iv . $cipher . $mac ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text, see above.
	}

	/**
	 * Decrypt string.
	 *
	 * Reads the current format and the legacy one. Anything that does not
	 * authenticate (a changed byte, another site's key, a truncated value)
	 * answers false, never a half-decrypted string.
	 *
	 * @param  string $raw_value Encrypted string.
	 * @return string|false      Decrypted string, or false when it cannot be read.
	 */
	public static function decrypt( $raw_value ) {
		if ( ! self::is_available() ) {
			return $raw_value;
		}

		if ( ! is_string( $raw_value ) || '' === $raw_value ) {
			return false;
		}

		if ( 0 === strpos( $raw_value, self::PREFIX ) ) {
			return self::decrypt_current( substr( $raw_value, strlen( self::PREFIX ) ) );
		}

		return self::decrypt_legacy( $raw_value );
	}

	/**
	 * Whether a stored value is in the current format, so a caller can
	 * rewrite a legacy one after reading it.
	 *
	 * @param mixed $raw_value Stored value.
	 * @return bool
	 */
	public static function is_current( $raw_value ): bool {
		return is_string( $raw_value ) && 0 === strpos( $raw_value, self::PREFIX );
	}

	/**
	 * Decrypt the current format: check the MAC first, in constant time.
	 *
	 * @param string $encoded base64( IV . ciphertext . MAC ).
	 * @return string|false
	 */
	private static function decrypt_current( string $encoded ) {
		$blob      = base64_decode( $encoded, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Text to binary, see encrypt().
		$iv_length = (int) openssl_cipher_iv_length( self::CIPHER );

		if ( false === $blob || strlen( $blob ) <= $iv_length + self::MAC_LENGTH ) {
			return false;
		}

		$iv       = substr( $blob, 0, $iv_length );
		$mac      = substr( $blob, - self::MAC_LENGTH );
		$cipher   = substr( $blob, $iv_length, - self::MAC_LENGTH );
		$expected = hash_hmac( 'sha256', self::PREFIX . $iv . $cipher, self::subkey( 'mac' ), true );

		if ( ! hash_equals( $expected, $mac ) ) {
			return false;
		}

		return openssl_decrypt( $cipher, self::CIPHER, self::subkey( 'encrypt' ), OPENSSL_RAW_DATA, $iv );
	}

	/**
	 * Decrypt the format written before 1.3.1: base64( IV . base64-ciphertext )
	 * with the salt appended to the plain text as its only check.
	 *
	 * @param string $raw_value Stored value.
	 * @return string|false
	 */
	private static function decrypt_legacy( string $raw_value ) {
		$blob      = base64_decode( $raw_value, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Legacy format.
		$iv_length = (int) openssl_cipher_iv_length( self::CIPHER );

		if ( false === $blob || strlen( $blob ) <= $iv_length ) {
			return false;
		}

		$value = openssl_decrypt( substr( $blob, $iv_length ), self::CIPHER, self::get_key(), 0, substr( $blob, 0, $iv_length ) );
		$salt  = self::get_salt();

		if ( ! is_string( $value ) || strlen( $value ) < strlen( $salt ) || ! hash_equals( $salt, substr( $value, - strlen( $salt ) ) ) ) {
			return false;
		}

		return substr( $value, 0, strlen( $value ) - strlen( $salt ) );
	}

	/**
	 * A key for one purpose, so encryption and authentication never share one.
	 *
	 * @param string $purpose `encrypt` or `mac`.
	 * @return string 32 raw bytes.
	 */
	private static function subkey( string $purpose ): string {
		return hash_hmac( 'sha256', 'hubu-data-encryption-v2|' . $purpose, self::get_key() . '|' . self::get_salt(), true );
	}

	/**
	 * Recursively encrypt array of strings.
	 *
	 * @param  mixed $data Original strings.
	 * @return string       Encrypted strings.
	 */
	public static function deep_encrypt( $data ) {
		if ( is_array( $data ) ) {
			$encrypted = [];
			foreach ( $data as $key => $value ) {
				$encrypted[ self::encrypt( $key ) ] = self::deep_encrypt( $value );
			}

			return $encrypted;
		}

		return self::encrypt( $data );
	}

	/**
	 * Recursively decrypt array of strings.
	 *
	 * @param  string $data Encrypted strings.
	 * @return string       Decrypted strings.
	 */
	public static function deep_decrypt( $data ) {
		if ( is_array( $data ) ) {
			$decrypted = [];
			foreach ( $data as $key => $value ) {
				$decrypted[ self::decrypt( $key ) ] = self::deep_decrypt( $value );
			}

			return $decrypted;
		}

		return self::decrypt( $data );
	}

	/**
	 * Check if OpenSSL is available and encryption is not disabled with filter.
	 *
	 * @return bool Whether encryption is possible or not.
	 */
	public static function is_available() {
		static $encryption_possible;
		if ( null === $encryption_possible ) {
			$encryption_possible = extension_loaded( 'openssl' )
				&& in_array( self::CIPHER, openssl_get_cipher_methods(), true )
				&& apply_filters( 'hubu/admin/sensitive_data_encryption', true )
				&& self::get_key()
				&& self::get_salt();
		}

		return (bool) $encryption_possible;
	}
}

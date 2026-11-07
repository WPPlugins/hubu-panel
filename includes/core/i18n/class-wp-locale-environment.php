<?php
/**
 * WordPress adapter for Locale_Environment_Interface.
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
 * Wp_Locale_Environment class.
 */
final class Wp_Locale_Environment implements Locale_Environment_Interface {

	/** The cookie a visitor's language choice is kept in. */
	public const COOKIE = 'hubu_lang';

	/** The language cookies of multilingual plugins: WPML, Polylang, TranslatePress. */
	public const PLUGIN_COOKIES = array( 'wp-wpml_current_language', '_icl_current_language', 'pll_language', 'trp_language' );

	/**
	 * The plugins' language cookies as the request arrived: they rewrite them
	 * from the address's language during the request.
	 *
	 * @var array<string, string>
	 */
	private array $arrived = array();

	/**
	 * Constructor: remember the plugins' language cookies early.
	 */
	public function __construct() {
		foreach ( self::PLUGIN_COOKIES as $name ) {
			if ( isset( $_COOKIE[ $name ] ) && is_string( $_COOKIE[ $name ] ) ) {
				$this->arrived[ $name ] = sanitize_key( wp_unslash( $_COOKIE[ $name ] ) );
			}
		}
	}

	/**
	 * {@inheritDoc}
	 *
	 * Read from the option itself, never through get_settings(): that goes
	 * through the multilingual layer, which would ask this again.
	 */
	public function multilingual_mode(): string {
		$options = get_option( 'hubu_options', array() );
		$mode    = is_array( $options ) ? (string) ( $options['multilingual_mode'] ?? '' ) : '';

		return in_array( $mode, array( 'on', 'off' ), true ) ? $mode : 'auto';
	}

	/**
	 * {@inheritDoc}
	 */
	public function plugin_language(): string {
		foreach ( self::PLUGIN_COOKIES as $name ) {
			if ( ! empty( $this->arrived[ $name ] ) ) {
				return $this->arrived[ $name ];
			}
		}

		return '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function remember_plugin_language( string $code ): void {
		if ( headers_sent() || '' === $code ) {
			return;
		}

		// Only the cookies the visitor already carries: a plugin that keeps
		// none gets none.
		foreach ( array_keys( $this->arrived ) as $name ) {
			setcookie(
				$name,
				$code,
				array(
					'expires'  => time() + DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => false,
					'samesite' => 'Lax',
				)
			);
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function site_locale(): string {
		return (string) get_locale();
	}

	/**
	 * {@inheritDoc}
	 */
	public function user_locale(): string {
		return (string) get_user_locale();
	}

	/**
	 * {@inheritDoc}
	 */
	public function site_language(): string {
		$locale = (string) get_option( 'WPLANG', '' );

		if ( '' === $locale && is_multisite() ) {
			$locale = (string) get_site_option( 'WPLANG', '' );
		}

		return '' !== $locale ? $locale : 'en_US';
	}

	/**
	 * {@inheritDoc}
	 */
	public function member_locale(): string {
		$user_id = function_exists( 'get_current_user_id' ) ? get_current_user_id() : 0;

		return $user_id > 0 ? (string) get_user_meta( $user_id, 'locale', true ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function chosen_language(): string {
		return isset( $_COOKIE[ self::COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE ] ) ) : '';
	}

	/**
	 * {@inheritDoc}
	 */
	public function browser_languages(): array {
		$header = isset( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT_LANGUAGE'] ) ) : '';

		return self::parse_accept_language( $header );
	}

	/**
	 * Tags of an `Accept-Language` header, most preferred first.
	 *
	 * @param string $header Header value.
	 * @return string[]
	 */
	public static function parse_accept_language( string $header ): array {
		$weighted = array();

		foreach ( explode( ',', $header ) as $index => $part ) {
			$bits = explode( ';', trim( $part ) );
			$tag  = trim( $bits[0] );

			if ( '' === $tag || '*' === $tag || 1 !== preg_match( '/^[A-Za-z]{1,8}(-[A-Za-z0-9]{1,8})*$/', $tag ) ) {
				continue;
			}

			$q = 1.0;
			foreach ( array_slice( $bits, 1 ) as $param ) {
				if ( 1 === preg_match( '/^\s*q=([0-9.]+)\s*$/', $param, $m ) ) {
					$q = (float) $m[1];
				}
			}

			// Stable order for equal weights.
			$weighted[] = array( $q, -$index, $tag );
		}

		rsort( $weighted );

		return array_column( $weighted, 2 );
	}

	/**
	 * {@inheritDoc}
	 */
	public function installed_locales(): array {
		return array_values( array_unique( array_merge( array( 'en_US' ), (array) get_available_languages() ) ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_admin_screen(): bool {
		return is_admin() && ! wp_doing_ajax();
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_logged_in(): bool {
		return function_exists( 'is_user_logged_in' ) && is_user_logged_in();
	}

	/**
	 * {@inheritDoc}
	 */
	public function plugins_loaded(): bool {
		return (bool) did_action( 'plugins_loaded' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function switch_locale( string $locale ): bool {
		return (bool) switch_to_locale( $locale );
	}

	/**
	 * {@inheritDoc}
	 */
	public function restore_locale(): void {
		restore_previous_locale();
	}

	/**
	 * {@inheritDoc}
	 */
	public function reload_textdomains( string $locale ): void {
		I18n_Hooks::fire( I18n_Hooks::INTERNAL_RELOAD_TEXTDOMAINS, $locale );
	}
}

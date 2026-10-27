<?php
/**
 * Asset cleanup rule parsing, normalization and matching.
 *
 * Pure logic — no WordPress calls, unit-testable in isolation. The `src`
 * given to matches() must already be relative (site_url stripped).
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\AssetCleanup
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\AssetCleanup;

defined( 'ABSPATH' ) || exit;

/**
 * Rules class.
 */
class Rules {

	private const TYPES  = array( 'style', 'script', 'both' );
	private const SCOPES = array( 'all', 'panel', 'auth' );
	private const MODES  = array( 'deregister', 'dequeue' );

	/**
	 * Validate raw rule arrays; fill defaults, drop unusable entries.
	 *
	 * @param array $raw Raw rules from any provider.
	 * @return array Normalized rules.
	 */
	public static function normalize( array $raw ): array {
		$out = array();
		foreach ( $raw as $rule ) {
			if ( ! is_array( $rule ) || empty( $rule['match'] ) || ! is_string( $rule['match'] ) ) {
				continue;
			}
			$out[] = array(
				'match' => trim( $rule['match'] ),
				'type'  => in_array( $rule['type'] ?? '', self::TYPES, true ) ? $rule['type'] : 'both',
				'scope' => in_array( $rule['scope'] ?? '', self::SCOPES, true ) ? $rule['scope'] : 'all',
				'mode'  => in_array( $rule['mode'] ?? '', self::MODES, true ) ? $rule['mode'] : 'deregister',
			);
		}
		return $out;
	}

	/**
	 * Parse the manual-rules textarea: one rule per line, `#` comments,
	 * optional `style:`/`script:` prefix restricting the asset type.
	 *
	 * @param string $text Textarea contents.
	 * @return array Normalized rules (scope all, mode deregister).
	 */
	public static function parse_lines( string $text ): array {
		$raw = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $text ) as $line ) {
			$line = trim( $line );
			if ( '' === $line || 0 === strpos( $line, '#' ) ) {
				continue;
			}
			$type = 'both';
			foreach ( array( 'style', 'script' ) as $prefix ) {
				if ( 0 === strpos( $line, $prefix . ':' ) ) {
					$type = $prefix;
					$line = trim( substr( $line, strlen( $prefix ) + 1 ) );
					break;
				}
			}
			if ( '' === $line ) {
				continue;
			}
			$raw[] = array(
				'match' => $line,
				'type'  => $type,
			);
		}
		return self::normalize( $raw );
	}

	/**
	 * Does a normalized rule remove the given asset on the given page scope?
	 *
	 * @param array       $rule   Normalized rule.
	 * @param string      $handle Registered handle.
	 * @param string|null $src    Site-relative src, or null when the handle has none.
	 * @param string      $type   'style' or 'script' — the collection being cleaned.
	 * @param string      $scope  'panel' or 'auth' — the current page scope.
	 * @return bool
	 */
	public static function matches( array $rule, string $handle, ?string $src, string $type, string $scope ): bool {
		if ( 'both' !== $rule['type'] && $rule['type'] !== $type ) {
			return false;
		}
		if ( 'all' !== $rule['scope'] && $rule['scope'] !== $scope ) {
			return false;
		}
		if ( $rule['match'] === $handle ) {
			return true;
		}
		return null !== $src && '' !== $src && false !== strpos( $src, $rule['match'] );
	}
}

<?php
/**
 * Email colour palette (infrastructure, WordPress-free).
 *
 * @since      1.0.4
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

defined( 'ABSPATH' ) || exit;

/**
 * Derives every colour the default email view paints from ONE accent colour.
 *
 * The accent is the plugin's primary colour (`general.panel_primary_color`,
 * the same setting the panel and auth pages are themed from), so an email
 * always matches the brand the site owner already picked. That colour is
 * user input, though, and an email cannot rely on a stylesheet to rescue an
 * unreadable combination — so every token that carries TEXT is contrast-
 * checked here against the surface it sits on and nudged (darker on light
 * surfaces, lighter on dark ones) until it passes WCAG AA (4.5:1). Purely
 * decorative tokens (the top accent bar, the brand dot) keep the exact
 * accent.
 *
 * Neutral tokens live here as well so the view contains no colour literals at
 * all: one place to audit, one place to change.
 *
 * Deliberately WordPress-free (pure functions over hex strings), so it is
 * unit-tested with no runtime loaded.
 */
final class Email_Palette {

	/**
	 * The panel's default primary colour (mirrors the `panel_primary_color`
	 * field default and the bundled `core.css` `$primary`).
	 */
	public const DEFAULT_ACCENT = '#7367f0';

	/** WCAG AA contrast for normal-size text. */
	private const AA_TEXT = 4.5;

	/** Light scheme neutrals. */
	private const LIGHT = array(
		'bg'      => '#f4f5f7',
		'surface' => '#ffffff',
		'border'  => '#e6e8ec',
		'rule'    => '#eef0f3',
		'heading' => '#111827',
		'text'    => '#3f4652',
		'muted'   => '#5d6470',
		'faint'   => '#646a76',
	);

	/** Dark scheme neutrals. */
	private const DARK = array(
		'bg'      => '#0f1115',
		'surface' => '#1a1d24',
		'border'  => '#2a2f3a',
		'rule'    => '#262a33',
		'heading' => '#f3f4f6',
		'text'    => '#c9cdd4',
		'muted'   => '#9aa0ab',
		'faint'   => '#8a909b',
	);

	/**
	 * Normalise anything to a 6-digit lowercase `#rrggbb`, or null.
	 *
	 * Accepts `#abc`, `#aabbcc` and the same without the leading hash — the
	 * shapes a colour picker or a hand-edited option can produce. Anything
	 * else (rgba(), names, garbage) is rejected rather than guessed.
	 *
	 * @param mixed $value Candidate colour.
	 * @return string|null
	 */
	public static function normalize_hex( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$hex = ltrim( trim( $value ), '#' );

		if ( 1 === preg_match( '/^[0-9a-fA-F]{3}$/', $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}

		if ( 1 !== preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			return null;
		}

		return '#' . strtolower( $hex );
	}

	/**
	 * The full token set for a given accent.
	 *
	 * @param mixed $accent Accent colour; anything invalid falls back to DEFAULT_ACCENT.
	 * @return array<string,string> Token name => `#rrggbb`.
	 */
	public static function from_accent( $accent ): array {
		$accent = self::normalize_hex( $accent ) ?? self::DEFAULT_ACCENT;
		$light  = self::LIGHT;
		$dark   = self::DARK;

		// Button: keep the exact accent when white text already reads on it;
		// use near-black text on a light accent (yellow, mint) when that
		// reads; otherwise darken the accent just enough for white text.
		$white = '#ffffff';
		if ( self::contrast( $accent, $white ) >= self::AA_TEXT ) {
			$button_bg   = $accent;
			$button_text = $white;
		} elseif ( self::luminance( $accent ) > 0.4 && self::contrast( $accent, $light['heading'] ) >= self::AA_TEXT ) {
			$button_bg   = $accent;
			$button_text = $light['heading'];
		} else {
			$button_bg   = self::ensure_contrast( $accent, $white, '#000000' );
			$button_text = $white;
		}

		$soft_bg      = self::mix( $accent, $light['surface'], 0.08 );
		$dark_soft_bg = self::mix( $accent, $dark['surface'], 0.18 );

		return array(
			// Exact brand colour — decorative use only (bars, dots).
			'accent'           => $accent,

			// Light scheme.
			'bg'               => $light['bg'],
			'surface'          => $light['surface'],
			'border'           => $light['border'],
			'rule'             => $light['rule'],
			'heading'          => $light['heading'],
			'text'             => $light['text'],
			'muted'            => $light['muted'],
			'faint'            => $light['faint'],
			'link'             => self::ensure_contrast( $accent, $light['surface'], '#000000' ),
			'footer_link'      => self::ensure_contrast( $accent, $light['bg'], '#000000' ),
			'button_bg'        => $button_bg,
			'button_text'      => $button_text,
			'soft_bg'          => $soft_bg,
			'soft_border'      => self::mix( $accent, $light['surface'], 0.32 ),
			'code'             => self::ensure_contrast( $accent, $soft_bg, '#000000' ),

			// Dark scheme (applied by the view's prefers-color-scheme rules).
			'dark_bg'          => $dark['bg'],
			'dark_surface'     => $dark['surface'],
			'dark_border'      => $dark['border'],
			'dark_rule'        => $dark['rule'],
			'dark_heading'     => $dark['heading'],
			'dark_text'        => $dark['text'],
			'dark_muted'       => $dark['muted'],
			'dark_faint'       => $dark['faint'],
			'dark_link'        => self::ensure_contrast( $accent, $dark['surface'], '#ffffff' ),
			'dark_footer_link' => self::ensure_contrast( $accent, $dark['bg'], '#ffffff' ),
			'dark_soft_bg'     => $dark_soft_bg,
			'dark_soft_border' => self::mix( $accent, $dark['surface'], 0.5 ),
			'dark_code'        => self::ensure_contrast( $accent, $dark_soft_bg, '#ffffff' ),
		);
	}

	/**
	 * WCAG contrast ratio between two colours (1–21).
	 *
	 * @param string $a `#rrggbb`.
	 * @param string $b `#rrggbb`.
	 * @return float
	 */
	public static function contrast( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );

		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * WCAG relative luminance (0–1).
	 *
	 * @param string $hex `#rrggbb`.
	 * @return float
	 */
	public static function luminance( string $hex ): float {
		$channels = array_map(
			static function ( int $c ): float {
				$s = $c / 255;
				return $s <= 0.03928 ? $s / 12.92 : ( ( $s + 0.055 ) / 1.055 ) ** 2.4;
			},
			self::rgb( $hex )
		);

		return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
	}

	/**
	 * Mix `$color` into `$base`: weight 0 returns `$base`, 1 returns `$color`.
	 *
	 * @param string $color  `#rrggbb`.
	 * @param string $base   `#rrggbb`.
	 * @param float  $weight 0–1 share of `$color`.
	 * @return string
	 */
	public static function mix( string $color, string $base, float $weight ): string {
		$weight = max( 0.0, min( 1.0, $weight ) );
		$c      = self::rgb( $color );
		$b      = self::rgb( $base );
		$out    = '#';

		for ( $i = 0; $i < 3; $i++ ) {
			$out .= sprintf( '%02x', (int) round( $c[ $i ] * $weight + $b[ $i ] * ( 1 - $weight ) ) );
		}

		return $out;
	}

	/**
	 * Walk `$color` toward `$toward` (black or white) in small steps until it
	 * reaches AA contrast against `$surface`. Returns the colour unchanged
	 * when it already passes, so a brand colour is only ever altered as much
	 * as legibility requires.
	 *
	 * @param string $color   `#rrggbb` to adjust.
	 * @param string $surface `#rrggbb` it sits on.
	 * @param string $toward  `#000000` (darken) or `#ffffff` (lighten).
	 * @return string
	 */
	private static function ensure_contrast( string $color, string $surface, string $toward ): string {
		$candidate = $color;
		$step      = 0;

		while ( $step < 20 && self::contrast( $candidate, $surface ) < self::AA_TEXT ) {
			++$step;
			$candidate = self::mix( $toward, $color, $step * 0.05 );
		}

		return $candidate;
	}

	/**
	 * Split `#rrggbb` into integer channels.
	 *
	 * @param string $hex `#rrggbb`.
	 * @return array{0:int,1:int,2:int}
	 */
	private static function rgb( string $hex ): array {
		$hex = self::normalize_hex( $hex ) ?? self::DEFAULT_ACCENT;

		return array(
			(int) hexdec( substr( $hex, 1, 2 ) ),
			(int) hexdec( substr( $hex, 3, 2 ) ),
			(int) hexdec( substr( $hex, 5, 2 ) ),
		);
	}
}

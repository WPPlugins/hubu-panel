<?php
/**
 * Plain-text alternative for HTML emails (infrastructure, WordPress-free).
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
 * Builds the `text/plain` part of a `multipart/alternative` message.
 *
 * An HTML-only message is a long-standing spam-filter signal (SpamAssassin's
 * MIME_HTML_ONLY, and the same heuristic in most commercial filters), and it
 * is also what a text-only client or a screen-reader-first setup is left
 * with. Every email the channel sends therefore carries a readable plain-text
 * twin built from the same parts as the HTML.
 *
 * Deliberately WordPress-free so it is unit-tested with no runtime loaded.
 */
final class Email_Plain_Text {

	/**
	 * Turn an HTML fragment into readable plain text.
	 *
	 * Links keep their destination (`label (https://…)`), block elements
	 * become paragraph breaks, list items become `- ` bullets, and entities
	 * are decoded — the result is what the HTML says, not what it looks like.
	 *
	 * @param string $html HTML fragment (already sanitised upstream).
	 * @return string
	 */
	public static function from_html( string $html ): string {
		if ( '' === trim( $html ) ) {
			return '';
		}

		// Drop non-content blocks entirely, including their text.
		$text = (string) preg_replace( '#<(head|style|script|title)\b[^>]*>.*?</\1>#is', '', $html );

		// Links: keep the URL next to its label (unless the label IS the URL).
		$text = (string) preg_replace_callback(
			'#<a\b[^>]*?\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
			static function ( array $m ): string {
				$url   = html_entity_decode( trim( $m[2] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$label = trim( self::decode( strip_tags( $m[3] ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- WordPress-free by design; output is plain text, never HTML.

				if ( '' === $url || 0 === stripos( $url, 'javascript:' ) ) {
					return $label;
				}

				if ( '' === $label || rtrim( $label, '/' ) === rtrim( $url, '/' ) ) {
					return $url;
				}

				return $label . ' (' . $url . ')';
			},
			$text
		);

		$text = (string) preg_replace( '#<br\s*/?>#i', "\n", $text );
		$text = (string) preg_replace( '#<li\b[^>]*>#i', "\n- ", $text );
		$text = (string) preg_replace( '#</(p|div|h[1-6]|ul|ol|table|tr|blockquote|pre)>#i', "\n\n", $text );
		$text = (string) preg_replace( '#</(td|th)>#i', "\n", $text );
		$text = (string) preg_replace( '#<hr\b[^>]*>#i', "\n\n---\n\n", $text );

		$text = self::decode( strip_tags( $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- <head>/<style>/<script> blocks already removed above.

		return self::tidy( $text );
	}

	/**
	 * Join message parts into one plain-text body, one blank line apart,
	 * skipping empty ones.
	 *
	 * @param array<int,string> $parts Already plain-text parts, in order.
	 * @return string
	 */
	public static function compose( array $parts ): string {
		$parts = array_filter(
			array_map( static fn( $part ): string => self::tidy( (string) $part ), $parts ),
			static fn( string $part ): bool => '' !== $part
		);

		return implode( "\n\n", $parts );
	}

	/**
	 * Decode HTML entities and normalise non-breaking / zero-width spaces.
	 *
	 * The zero-width non-joiner (U+200C) is deliberately kept: it is a
	 * meaningful character in Persian orthography (نیم‌فاصله), not padding.
	 *
	 * @param string $text Text possibly containing entities.
	 * @return string
	 */
	private static function decode( string $text ): string {
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		// NBSP → space; zero-width space / BOM / combining grapheme joiner → nothing.
		return str_replace( array( "\u{00A0}", "\u{200B}", "\u{FEFF}", "\u{034F}" ), array( ' ', '', '', '' ), $text );
	}

	/**
	 * Collapse runs of horizontal whitespace, trim every line, and allow at
	 * most one blank line in a row.
	 *
	 * @param string $text Raw text.
	 * @return string
	 */
	private static function tidy( string $text ): string {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$lines = array_map(
			static fn( string $line ): string => trim( (string) preg_replace( '/[ \t]+/u', ' ', $line ) ),
			explode( "\n", $text )
		);

		$text = (string) preg_replace( "/\n{3,}/", "\n\n", implode( "\n", $lines ) );

		return trim( $text );
	}
}

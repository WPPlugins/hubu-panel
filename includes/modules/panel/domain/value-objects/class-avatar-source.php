<?php
/**
 * Resolved avatar source value object.
 *
 * The answer to "what image does this user get, and where did it come from".
 * `origin` lets callers reason about the result (for example: only emit a
 * srcset for locally stored images, and never lazy-load an LCP avatar).
 *
 * @since      1.8.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain\Value_Objects
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Domain\Value_Objects;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Source class.
 */
final class Avatar_Source {

	public const ORIGIN_UPLOAD   = 'upload';
	public const ORIGIN_GRAVATAR = 'gravatar';
	public const ORIGIN_DEFAULT  = 'default';
	public const ORIGIN_FALLBACK = 'fallback';

	/**
	 * Nothing of ours applied and the URL came from WordPress itself.
	 *
	 * Distinct from the others because the WordPress avatar pipeline must then
	 * be left alone rather than short-circuited with its own answer.
	 */
	public const ORIGIN_WORDPRESS = 'wordpress';

	/**
	 * Constructor.
	 *
	 * @param string              $url    Absolute image URL (or a data URI for generated initials).
	 * @param int                 $size   Rendered square size in pixels.
	 * @param string              $origin One of the ORIGIN_* constants.
	 * @param array<int,string>   $srcset Size in pixels => URL, for locally stored images.
	 * @param array<string,mixed> $badge  Initials and hue, when the source is a generated image a
	 *                                    caller may need to draw itself. See `initials()`.
	 */
	public function __construct(
		private string $url,
		private int $size,
		private string $origin,
		private array $srcset = [],
		private array $badge = []
	) {
	}

	/**
	 * Absolute image URL.
	 *
	 * @return string
	 */
	public function url(): string {
		return $this->url;
	}

	/**
	 * Rendered square size in pixels.
	 *
	 * @return int
	 */
	public function size(): int {
		return $this->size;
	}

	/**
	 * Where the image came from.
	 *
	 * @return string
	 */
	public function origin(): string {
		return $this->origin;
	}

	/**
	 * Whether the image is inlined into the URL rather than fetched from one.
	 *
	 * This is the question every renderer has to ask first. `esc_url()` keeps
	 * only the schemes in `wp_allowed_protocols()`, which has never included
	 * `data`, so escaping an inline source into an `<img src>` produces an
	 * empty string — and, through core's `get_avatar()`, a `srcset=" 2x"` the
	 * browser resolves against the current path and requests. Callers that
	 * cannot render inline data must draw the badge from `initials()` and
	 * `hue()` instead.
	 *
	 * Deliberately a test of the URL rather than of `origin()`: the admin's
	 * default image can be a data URI too, and a future generated fallback
	 * served from disk would be a perfectly ordinary URL.
	 *
	 * @return bool
	 */
	public function is_inline(): bool {
		return 0 === stripos( ltrim( $this->url ), 'data:' );
	}

	/**
	 * Whether the URL is safe to put through `esc_url()` into an `<img src>`.
	 *
	 * @return bool
	 */
	public function is_renderable_url(): bool {
		return '' !== trim( $this->url ) && ! $this->is_inline();
	}

	/**
	 * Whether this is a locally stored upload.
	 *
	 * @return bool
	 */
	public function is_upload(): bool {
		return self::ORIGIN_UPLOAD === $this->origin;
	}

	/**
	 * Whether WordPress produced this URL, meaning our chain had nothing to
	 * contribute and core should be left to handle the avatar itself.
	 *
	 * @return bool
	 */
	public function defers_to_wordpress(): bool {
		return self::ORIGIN_WORDPRESS === $this->origin;
	}

	/**
	 * Up to two letters standing in for the user when there is no image.
	 *
	 * Supplied by whatever generated the fallback, so a template can render the
	 * theme's own initials badge instead of an `<img>` it cannot escape.
	 *
	 * @return string Empty when the source needs no badge.
	 */
	public function initials(): string {
		$initials = $this->badge['initials'] ?? '';

		return is_string( $initials ) ? $initials : '';
	}

	/**
	 * The badge's colour, as an `hsl()` hue angle.
	 *
	 * Clamped here rather than at the point of use: the value arrives through a
	 * filter and ends up inside a `style` attribute.
	 *
	 * @return int 0-359.
	 */
	public function hue(): int {
		$hue = (int) ( $this->badge['hue'] ?? 0 );

		return ( $hue % 360 + 360 ) % 360;
	}

	/**
	 * Candidate URLs keyed by pixel width.
	 *
	 * @return array<int,string>
	 */
	public function candidates(): array {
		return $this->srcset;
	}

	/**
	 * Rendered `srcset` attribute value, or an empty string when there is only
	 * one candidate.
	 *
	 * @return string
	 */
	public function srcset(): string {
		if ( count( $this->srcset ) < 2 ) {
			return '';
		}

		$parts = [];

		foreach ( $this->srcset as $width => $url ) {
			$parts[] = $url . ' ' . (int) $width . 'w';
		}

		return implode( ', ', $parts );
	}
}

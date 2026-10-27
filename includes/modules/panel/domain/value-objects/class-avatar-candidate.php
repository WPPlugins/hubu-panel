<?php
/**
 * Inspected upload candidate.
 *
 * What the infrastructure layer could actually determine about an uploaded
 * file, expressed as pure data so the Application layer can judge it against
 * the policy without touching the filesystem.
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
 * Avatar_Candidate class.
 */
final class Avatar_Candidate {

	/**
	 * Constructor.
	 *
	 * @param string $mime      MIME type reported by finfo (content sniffing, not the filename).
	 * @param int    $width     Decoded pixel width.
	 * @param int    $height    Decoded pixel height.
	 * @param int    $bytes     File size on disk.
	 * @param bool   $consistent Whether the image decoder's type agrees with $mime.
	 */
	public function __construct(
		private string $mime,
		private int $width,
		private int $height,
		private int $bytes,
		private bool $consistent
	) {
	}

	/**
	 * MIME type determined by content sniffing.
	 *
	 * @return string
	 */
	public function mime(): string {
		return $this->mime;
	}

	/**
	 * Decoded pixel width.
	 *
	 * @return int
	 */
	public function width(): int {
		return $this->width;
	}

	/**
	 * Decoded pixel height.
	 *
	 * @return int
	 */
	public function height(): int {
		return $this->height;
	}

	/**
	 * Longest edge, in pixels.
	 *
	 * @return int
	 */
	public function longest_edge(): int {
		return max( $this->width, $this->height );
	}

	/**
	 * Shortest edge, in pixels. This is what a square crop is limited by.
	 *
	 * @return int
	 */
	public function shortest_edge(): int {
		return min( $this->width, $this->height );
	}

	/**
	 * File size on disk, in bytes.
	 *
	 * @return int
	 */
	public function bytes(): int {
		return $this->bytes;
	}

	/**
	 * Whether the image decoder agreed with the sniffed MIME type.
	 *
	 * A mismatch means the file is claiming to be one format while decoding as
	 * another — the signature of a crafted or polyglot file.
	 *
	 * @return bool
	 */
	public function is_consistent(): bool {
		return $this->consistent;
	}
}

<?php
/**
 * Avatar data transfer object.
 *
 * Carries what is persisted about a user's uploaded avatar: the opaque file
 * hash, the stored extension, which square sizes exist, and when it was
 * written. Deliberately holds no URL — URLs are derived at read time so the
 * record survives a domain, protocol or CDN change.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain\Dto
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Domain\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Data class.
 */
final class Avatar_Data {

	/** A hash is exactly this many lowercase hex characters. */
	public const HASH_LENGTH = 20;

	/**
	 * Constructor. Private — build through a named factory (R3.12).
	 *
	 * @param string $hash    Opaque filename stem.
	 * @param string $ext     Stored file extension, without a dot.
	 * @param int[]  $sizes   Square sizes present on disk, ascending.
	 * @param int    $updated Unix timestamp of the last write.
	 */
	private function __construct(
		private string $hash,
		private string $ext,
		private array $sizes,
		private int $updated
	) {
	}

	/**
	 * Rebuild from a persisted user-meta array.
	 *
	 * Returns null for anything malformed, so a corrupted row degrades to
	 * "this user has no avatar" instead of rendering a broken image.
	 *
	 * @param mixed $meta Raw meta value.
	 * @return self|null
	 */
	public static function from_meta( $meta ): ?self {
		if ( ! is_array( $meta ) ) {
			return null;
		}

		$hash = isset( $meta['hash'] ) && is_string( $meta['hash'] ) ? $meta['hash'] : '';
		$ext  = isset( $meta['ext'] ) && is_string( $meta['ext'] ) ? strtolower( $meta['ext'] ) : '';

		if ( ! self::is_valid_hash( $hash ) || ! self::is_valid_ext( $ext ) ) {
			return null;
		}

		$sizes = self::normalize_sizes( $meta['sizes'] ?? [] );

		if ( ! $sizes ) {
			return null;
		}

		return new self( $hash, $ext, $sizes, (int) ( $meta['updated'] ?? 0 ) );
	}

	/**
	 * Build from a freshly processed upload.
	 *
	 * @param string $hash    Generated filename stem.
	 * @param string $ext     Written extension.
	 * @param int[]  $sizes   Sizes actually written.
	 * @param int    $updated Write timestamp.
	 * @return self|null
	 */
	public static function from_processed( string $hash, string $ext, array $sizes, int $updated ): ?self {
		return self::from_meta(
			[
				'hash'    => $hash,
				'ext'     => strtolower( $ext ),
				'sizes'   => $sizes,
				'updated' => $updated,
			]
		);
	}

	/**
	 * A hash is exactly HASH_LENGTH lowercase hex characters. Anything else
	 * could be a traversal attempt, so it is rejected outright.
	 *
	 * @param string $hash Candidate hash.
	 * @return bool
	 */
	private static function is_valid_hash( string $hash ): bool {
		return (bool) preg_match( '/^[a-f0-9]{' . self::HASH_LENGTH . '}$/', $hash );
	}

	/**
	 * Extensions are a tiny closed set; never trust a stored value beyond it.
	 *
	 * @param string $ext Candidate extension.
	 * @return bool
	 */
	private static function is_valid_ext( string $ext ): bool {
		return in_array( $ext, [ 'jpg', 'png', 'webp' ], true );
	}

	/**
	 * Coerce a size list into unique ascending positive integers.
	 *
	 * @param mixed $sizes Raw size list.
	 * @return int[]
	 */
	private static function normalize_sizes( $sizes ): array {
		if ( ! is_array( $sizes ) ) {
			return [];
		}

		$sizes = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $sizes ),
					static fn( int $size ): bool => $size > 0
				)
			)
		);

		sort( $sizes );

		return $sizes;
	}

	/**
	 * Opaque filename stem.
	 *
	 * @return string
	 */
	public function hash(): string {
		return $this->hash;
	}

	/**
	 * Stored extension, without a dot.
	 *
	 * @return string
	 */
	public function ext(): string {
		return $this->ext;
	}

	/**
	 * Square sizes present on disk, ascending.
	 *
	 * @return int[]
	 */
	public function sizes(): array {
		return $this->sizes;
	}

	/**
	 * Unix timestamp of the last write.
	 *
	 * @return int
	 */
	public function updated(): int {
		return $this->updated;
	}

	/**
	 * The smallest stored size that still covers the requested display size,
	 * falling back to the largest available when the request exceeds them all.
	 *
	 * @param int $requested Requested display size in pixels.
	 * @return int
	 */
	public function best_size( int $requested ): int {
		foreach ( $this->sizes as $size ) {
			if ( $size >= $requested ) {
				return $size;
			}
		}

		return (int) end( $this->sizes );
	}

	/**
	 * Filename for one stored size.
	 *
	 * @param int $size Square size in pixels.
	 * @return string
	 */
	public function filename( int $size ): string {
		return sprintf( '%s-%d.%s', $this->hash, $size, $this->ext );
	}

	/**
	 * Persistable representation.
	 *
	 * @return array<string,mixed>
	 */
	public function to_meta(): array {
		return [
			'hash'    => $this->hash,
			'ext'     => $this->ext,
			'sizes'   => $this->sizes,
			'updated' => $this->updated,
		];
	}
}

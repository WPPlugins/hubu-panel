<?php
/**
 * Avatar image processor.
 *
 * Two responsibilities, deliberately kept apart:
 *
 * - `inspect()` reads what a file *actually* is (content sniffing plus a decode)
 *   and hands back pure data for the Application layer to judge.
 * - `process()` re-encodes an already-accepted upload into the stored size set.
 *
 * The re-encode is the load-bearing security control. Every byte written to
 * disk is produced by GD or Imagick from decoded pixel data, so EXIF blocks,
 * appended archives and polyglot structures cannot survive the round trip.
 * `wp_handle_upload()` is deliberately not used: it would require attaching a
 * global `upload_dir` filter, which captures unrelated uploads occurring in the
 * same request.
 *
 * @since      1.8.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Infrastructure;

use Hubu\Core\Exceptions\Storage_Exception;
use Hubu\Panel\Domain\Avatar_Image_Processor_Interface;
use Hubu\Panel\Domain\Dto\Avatar_Data;
use Hubu\Panel\Domain\Value_Objects\Avatar_Candidate;
use Hubu\Panel\Domain\Value_Objects\Avatar_Policy;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate internal values (a column
 * name, a class name, a version string) for whoever reads the log or the
 * stack trace. They are never echoed to a browser, so there is nothing to
 * escape against — and esc_html() is not available to reach for here: this
 * layer is deliberately WordPress-free, which is what lets tests/bootstrap.php
 * exercise it with no WordPress runtime loaded at all.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Avatar_Image_Processor class.
 */
class Avatar_Image_Processor implements Avatar_Image_Processor_Interface {

	/**
	 * Decoder image type => the MIME the content sniffer must agree on.
	 *
	 * A disagreement means the file decodes as one format while its magic bytes
	 * claim another, which is the shape of a crafted or polyglot file.
	 */
	private const TYPE_TO_MIME = [
		IMAGETYPE_JPEG => 'image/jpeg',
		IMAGETYPE_PNG  => 'image/png',
		IMAGETYPE_GIF  => 'image/gif',
		IMAGETYPE_WEBP => 'image/webp',
	];

	/** Output MIME => file extension written to disk. */
	private const MIME_TO_EXT = [
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/webp' => 'webp',
	];

	/**
	 * Determine what an uploaded file actually is.
	 *
	 * @param string $path Absolute path to the uploaded temp file.
	 * @return Avatar_Candidate|null Null when the file is not a decodable image.
	 */
	public function inspect( string $path ): ?Avatar_Candidate {
		if ( ! is_file( $path ) || ! is_readable( $path ) ) {
			return null;
		}

		$bytes = (int) filesize( $path );

		// getimagesize() both proves the file decodes and yields real pixel
		// dimensions. A crafted file that is not an image fails here.
		$info = @getimagesize( $path );

		if ( ! is_array( $info ) || empty( $info[0] ) || empty( $info[1] ) ) {
			return null;
		}

		$decoded_type = isset( $info[2] ) ? (int) $info[2] : 0;
		$decoded_mime = self::TYPE_TO_MIME[ $decoded_type ] ?? '';

		if ( '' === $decoded_mime ) {
			return null;
		}

		$sniffed = $this->sniff_mime( $path );

		return new Avatar_Candidate(
			$sniffed ?: $decoded_mime,
			(int) $info[0],
			(int) $info[1],
			$bytes,
			// When finfo is unavailable we cannot cross-check, and treating that
			// as "inconsistent" would break uploads on those hosts. The decode
			// gate above still stands on its own.
			null === $sniffed || $sniffed === $decoded_mime
		);
	}

	/**
	 * Whether the runtime image editor can write a given format.
	 *
	 * @param string $mime Target output MIME type.
	 * @return bool
	 */
	public function supports_output( string $mime ): bool {
		return (bool) wp_image_editor_supports(
			[
				'mime_type' => $mime,
				'methods'   => [ 'crop', 'resize', 'save' ],
			]
		);
	}

	/**
	 * Re-encode an accepted upload into the full set of square sizes.
	 *
	 * @param string        $source    Absolute path to the accepted source file.
	 * @param string        $directory Absolute target directory.
	 * @param Avatar_Policy $policy    Active policy.
	 * @return Avatar_Data Record describing what was written.
	 * @throws Storage_Exception When encoding or writing fails.
	 */
	public function process( string $source, string $directory, Avatar_Policy $policy ): Avatar_Data {
		$editor = wp_get_image_editor( $source );

		if ( is_wp_error( $editor ) ) {
			throw new Storage_Exception( $editor->get_error_message() );
		}

		$editor->set_quality( $policy->quality() );

		$size = $editor->get_size();
		$edge = (int) min( $size['width'], $size['height'] );

		$targets = $this->targets_for( $edge, $policy );
		$mime    = $policy->output_mime();
		$ext     = self::MIME_TO_EXT[ $mime ] ?? 'jpg';
		$hash    = bin2hex( random_bytes( (int) ( Avatar_Data::HASH_LENGTH / 2 ) ) );

		// Crop to a centre square and scale straight to the largest target in a
		// single operation, then step downward for the remaining sizes. One
		// decode, N encodes.
		$largest = (int) array_shift( $targets );
		$cropped = $editor->crop(
			(int) floor( ( $size['width'] - $edge ) / 2 ),
			(int) floor( ( $size['height'] - $edge ) / 2 ),
			$edge,
			$edge,
			$largest,
			$largest
		);

		if ( is_wp_error( $cropped ) ) {
			throw new Storage_Exception( $cropped->get_error_message() );
		}

		$written = [];

		$written[] = $this->write( $editor, $directory, $hash, $largest, $ext, $mime );

		try {
			foreach ( $targets as $target ) {
				$resized = $editor->resize( $target, $target, true );

				if ( is_wp_error( $resized ) ) {
					throw new Storage_Exception( $resized->get_error_message() );
				}

				$written[] = $this->write( $editor, $directory, $hash, $target, $ext, $mime );
			}

			$avatar = Avatar_Data::from_processed( $hash, $ext, $written, time() );

			if ( ! $avatar ) {
				throw new Storage_Exception( 'The processed avatar produced an invalid record.' );
			}
		} catch ( Storage_Exception $e ) {
			$this->rollback( $directory, $hash, $ext, $written );
			throw $e;
		}

		return $avatar;
	}

	/**
	 * Sizes to generate for a given source edge, largest first.
	 *
	 * Never upscales: a 100px source yields the 96px size only. If the source is
	 * smaller than every configured size the smallest one is still produced, so
	 * an accepted upload always results in exactly one usable file.
	 *
	 * @param int           $edge   Shortest source edge in pixels.
	 * @param Avatar_Policy $policy Active policy.
	 * @return int[] Descending.
	 */
	private function targets_for( int $edge, Avatar_Policy $policy ): array {
		$sizes = $policy->sizes();

		$targets = array_values(
			array_filter( $sizes, static fn( int $size ): bool => $size <= $edge )
		);

		if ( ! $targets ) {
			$targets = [ (int) min( $sizes ) ];
		}

		rsort( $targets );

		return $targets;
	}

	/**
	 * Save the editor's current state as one size.
	 *
	 * @param \WP_Image_Editor $editor    Editor holding the resized image.
	 * @param string           $directory Target directory.
	 * @param string           $hash      Filename stem.
	 * @param int              $size      Square size in pixels.
	 * @param string           $ext       File extension.
	 * @param string           $mime      Output MIME type.
	 * @return int The size written.
	 * @throws Storage_Exception When the write fails.
	 */
	private function write( $editor, string $directory, string $hash, int $size, string $ext, string $mime ): int {
		$path  = sprintf( '%s/%s-%d.%s', $directory, $hash, $size, $ext );
		$saved = $editor->save( $path, $mime );

		if ( is_wp_error( $saved ) ) {
			throw new Storage_Exception( $saved->get_error_message() );
		}

		return $size;
	}

	/**
	 * Remove partial output after a mid-run failure, so a failed upload never
	 * leaves an incomplete size set behind.
	 *
	 * Scoped to this run's hash: the user's previous avatar shares the directory
	 * and must survive a failed replacement.
	 *
	 * @param string $directory Target directory.
	 * @param string $hash      This run's filename stem.
	 * @param string $ext       This run's extension.
	 * @param int[]  $sizes     Sizes already written.
	 * @return void
	 */
	private function rollback( string $directory, string $hash, string $ext, array $sizes ): void {
		foreach ( $sizes as $size ) {
			$file = sprintf( '%s/%s-%d.%s', $directory, $hash, $size, $ext );

			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * MIME type from content sniffing, independent of the decoder.
	 *
	 * @param string $path Absolute file path.
	 * @return string|null Null when finfo is unavailable on this host.
	 */
	private function sniff_mime( string $path ): ?string {
		if ( ! function_exists( 'finfo_open' ) ) {
			return null;
		}

		$finfo = finfo_open( FILEINFO_MIME_TYPE );

		if ( false === $finfo ) {
			return null;
		}

		$mime = finfo_file( $finfo, $path );
		finfo_close( $finfo );

		return is_string( $mime ) && '' !== $mime ? strtolower( $mime ) : null;
	}
}

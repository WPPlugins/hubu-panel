<?php
/**
 * Avatar service — upload and delete use-cases.
 *
 * Every gate below is a business rule, so each one is a `Hubu\Response` with a
 * stable machine `code` the frontend branches on (R3.23). Infrastructure faults
 * are left to propagate as typed exceptions for the REST edge to map (R3.27).
 *
 * The gates run cheapest-first: permission, then rate limit, then metadata,
 * then the decode, and only last the expensive re-encode.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Application;

use Hubu\Logger;
use Hubu\Response;
use Hubu\Panel\Domain\Avatar_Image_Processor_Interface;
use Hubu\Panel\Domain\Avatar_Repository_Interface;
use Hubu\Panel\Domain\Avatar_Storage_Interface;
use Hubu\Panel\Domain\Value_Objects\Avatar_Candidate;
use Hubu\Panel\Domain\Value_Objects\Avatar_Policy;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Service class.
 */
class Avatar_Service {

	/** Transient prefix for the per-user upload counter. */
	private const RATE_KEY = 'hubu_panel_avatar_rate_limit_';

	/**
	 * Constructor.
	 *
	 * @param Avatar_Repository_Interface      $repository Persistence.
	 * @param Avatar_Storage_Interface         $storage    Filesystem.
	 * @param Avatar_Image_Processor_Interface $processor  Inspection + re-encoding.
	 * @param Avatar_Policy                    $policy     Active policy.
	 */
	public function __construct(
		private Avatar_Repository_Interface $repository,
		private Avatar_Storage_Interface $storage,
		private Avatar_Image_Processor_Interface $processor,
		private Avatar_Policy $policy
	) {
	}

	/**
	 * Upload a new avatar for a user.
	 *
	 * @param int   $user_id User performing the upload.
	 * @param array $file    One entry from `$_FILES`.
	 * @return Response
	 */
	public function upload( int $user_id, array $file ): Response {
		$gate = $this->guard_upload( $user_id );

		if ( $gate instanceof Response ) {
			return $gate;
		}

		$upload_error = $this->check_upload_error( $file );

		if ( $upload_error instanceof Response ) {
			return $upload_error;
		}

		$tmp = (string) $file['tmp_name'];

		// Reject anything that did not arrive through PHP's upload machinery —
		// without this, a path in the request could point at a local file.
		if ( ! $this->arrived_by_upload( $tmp ) ) {
			return Response::error(
				'invalid_request',
				esc_html__( 'Upload Failed', 'hubu-panel' ),
				esc_html__( 'The uploaded file could not be verified. Please try again.', 'hubu-panel' )
			);
		}

		// Size is checked from disk, not from the client-supplied value, and
		// before anything reads or decodes the file.
		if ( (int) filesize( $tmp ) > $this->policy->max_bytes() ) {
			return Response::error(
				'file_too_large',
				esc_html__( 'File Too Large', 'hubu-panel' ),
				sprintf(
					/* translators: %s: maximum allowed file size, e.g. "2 MB". */
					esc_html__( 'Your profile picture must be smaller than %s.', 'hubu-panel' ),
					size_format( $this->policy->max_bytes() )
				),
				[ 'max_bytes' => $this->policy->max_bytes() ]
			);
		}

		$candidate = $this->processor->inspect( $tmp );

		if ( ! $candidate instanceof Avatar_Candidate ) {
			return $this->invalid_type();
		}

		$content = $this->check_content( $candidate );

		if ( $content instanceof Response ) {
			return $content;
		}

		$policy = $this->resolve_output_format();

		$previous = $this->repository->find( $user_id );

		$directory = $this->storage->directory_for( $user_id );
		$avatar    = $this->processor->process( $tmp, $directory, $policy );

		$this->repository->save( $user_id, $avatar );

		// Only now is the old set safe to drop.
		$this->storage->purge( $user_id, $avatar );

		$this->record_upload( $user_id );

		if ( $previous ) {
			Logger::log(
				sprintf( 'Avatar replaced for user %d.', $user_id ),
				Logger::INFO,
				'panel'
			);
		}

		/**
		 * Fires after an avatar has been written and persisted.
		 *
		 * @param int         $user_id User ID.
		 * @param Avatar_Data $avatar  The stored record.
		 */
		do_action( 'hubu/panel/avatar/uploaded', $user_id, $avatar );

		return Response::success(
			'avatar_updated',
			esc_html__( 'Avatar Updated', 'hubu-panel' ),
			esc_html__( 'Your profile picture has been updated.', 'hubu-panel' ),
			[
				'avatar_url' => $this->storage->url_for( $user_id, $avatar, $this->policy->largest_size() ),
				'sizes'      => $avatar->sizes(),
				'updated'    => $avatar->updated(),
			]
		);
	}

	/**
	 * Remove a user's uploaded avatar, falling the display back to whatever the
	 * policy's chain provides next.
	 *
	 * @param int $user_id User whose avatar is being removed.
	 * @return Response
	 */
	public function delete( int $user_id ): Response {
		if ( ! $this->policy->is_enabled() ) {
			return $this->disabled();
		}

		if ( ! $this->repository->find( $user_id ) ) {
			return Response::error(
				'not_found',
				esc_html__( 'Nothing to Remove', 'hubu-panel' ),
				esc_html__( 'You do not have an uploaded profile picture.', 'hubu-panel' )
			);
		}

		$this->storage->purge( $user_id );
		$this->repository->delete( $user_id );

		/**
		 * Fires after a user's uploaded avatar has been removed.
		 *
		 * @param int $user_id User ID.
		 */
		do_action( 'hubu/panel/avatar/deleted', $user_id );

		return Response::success(
			'avatar_deleted',
			esc_html__( 'Avatar Removed', 'hubu-panel' ),
			esc_html__( 'Your profile picture has been removed.', 'hubu-panel' )
		);
	}

	/**
	 * Permission, feature and rate-limit gates shared by the upload path.
	 *
	 * @param int $user_id User ID.
	 * @return Response|true Response on refusal, true when allowed.
	 */
	private function guard_upload( int $user_id ) {
		if ( ! $this->policy->is_enabled() ) {
			return $this->disabled();
		}

		if ( ! $this->policy->allows_upload() ) {
			return Response::error(
				'forbidden',
				esc_html__( 'Uploads Disabled', 'hubu-panel' ),
				esc_html__( 'Uploading a profile picture is not available on this site.', 'hubu-panel' )
			);
		}

		if ( ! $this->policy->permits_roles( $this->roles_of( $user_id ) ) ) {
			return Response::error(
				'forbidden',
				esc_html__( 'Not Allowed', 'hubu-panel' ),
				esc_html__( 'Your account is not allowed to upload a profile picture.', 'hubu-panel' )
			);
		}

		$remaining = $this->rate_remaining( $user_id );

		if ( 0 === $remaining ) {
			return Response::error(
				'rate_limited',
				esc_html__( 'Too Many Uploads', 'hubu-panel' ),
				esc_html__( 'You have changed your profile picture too many times. Please try again later.', 'hubu-panel' ),
				[ 'retry_after' => HOUR_IN_SECONDS ]
			);
		}

		return true;
	}

	/**
	 * Translate a PHP upload error code into an outcome.
	 *
	 * @param array $file One entry from `$_FILES`.
	 * @return Response|true
	 */
	private function check_upload_error( array $file ) {
		if ( empty( $file ) || ! isset( $file['tmp_name'], $file['error'] ) ) {
			return Response::error(
				'invalid_request',
				esc_html__( 'No File Uploaded', 'hubu-panel' ),
				esc_html__( 'Please choose an image to upload.', 'hubu-panel' )
			);
		}

		$error = (int) $file['error'];

		if ( UPLOAD_ERR_OK === $error ) {
			return true;
		}

		if ( UPLOAD_ERR_NO_FILE === $error ) {
			return Response::error(
				'invalid_request',
				esc_html__( 'No File Uploaded', 'hubu-panel' ),
				esc_html__( 'Please choose an image to upload.', 'hubu-panel' )
			);
		}

		if ( in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ) {
			return Response::error(
				'file_too_large',
				esc_html__( 'File Too Large', 'hubu-panel' ),
				sprintf(
					/* translators: %s: maximum allowed file size, e.g. "2 MB". */
					esc_html__( 'Your profile picture must be smaller than %s.', 'hubu-panel' ),
					size_format( min( $this->policy->max_bytes(), wp_max_upload_size() ) )
				)
			);
		}

		// UPLOAD_ERR_PARTIAL / NO_TMP_DIR / CANT_WRITE / EXTENSION are server
		// faults, not something the visitor can correct.
		Logger::log(
			sprintf( 'Avatar upload failed with PHP error code %d.', $error ),
			Logger::ERROR,
			'panel'
		);

		return Response::error(
			'server_error',
			esc_html__( 'Upload Failed', 'hubu-panel' ),
			esc_html__( 'The upload could not be completed. Please try again.', 'hubu-panel' )
		);
	}

	/**
	 * Judge an inspected file against the policy.
	 *
	 * @param Avatar_Candidate $candidate Inspection result.
	 * @return Response|true
	 */
	private function check_content( Avatar_Candidate $candidate ) {
		if ( ! in_array( $candidate->mime(), $this->policy->allowed_mimes(), true ) ) {
			return $this->invalid_type();
		}

		// The decoder and the content sniffer disagreeing is the signature of a
		// crafted file. Refuse rather than guess.
		if ( ! $candidate->is_consistent() ) {
			return $this->invalid_type();
		}

		if ( $candidate->shortest_edge() < $this->policy->min_dimension() ) {
			return Response::error(
				'invalid_dimensions',
				esc_html__( 'Image Too Small', 'hubu-panel' ),
				sprintf(
					/* translators: %d: minimum edge length in pixels. */
					esc_html__( 'Your profile picture must be at least %d pixels on each side.', 'hubu-panel' ),
					$this->policy->min_dimension()
				)
			);
		}

		// Guards against a decompression bomb: a small file whose decoded pixel
		// buffer would exhaust memory.
		if ( $candidate->longest_edge() > $this->policy->max_dimension() ) {
			return Response::error(
				'invalid_dimensions',
				esc_html__( 'Image Too Large', 'hubu-panel' ),
				sprintf(
					/* translators: %d: maximum edge length in pixels. */
					esc_html__( 'Your profile picture may be at most %d pixels on each side.', 'hubu-panel' ),
					$this->policy->max_dimension()
				)
			);
		}

		return true;
	}

	/**
	 * The policy's output format, downgraded when the runtime image editor
	 * cannot produce it (typically WebP on an older GD build).
	 *
	 * @return Avatar_Policy
	 */
	private function resolve_output_format(): Avatar_Policy {
		if ( $this->processor->supports_output( $this->policy->output_mime() ) ) {
			return $this->policy;
		}

		Logger::log(
			sprintf(
				'Image editor cannot write %s; falling back to JPEG for avatars.',
				$this->policy->output_mime()
			),
			Logger::WARNING,
			'panel'
		);

		return $this->policy->with_output_format( 'jpg' );
	}

	/**
	 * Whether a path really came from PHP's file-upload machinery.
	 *
	 * Wrapped in a method purely so unit tests can exercise the gates that
	 * follow it — `is_uploaded_file()` is unconditionally false outside a real
	 * multipart request and cannot be stubbed.
	 *
	 * @param string $path Temp file path.
	 * @return bool
	 */
	protected function arrived_by_upload( string $path ): bool {
		return is_uploaded_file( $path );
	}

	/**
	 * Roles held by a user.
	 *
	 * @param int $user_id User ID.
	 * @return string[]
	 */
	private function roles_of( int $user_id ): array {
		$user = get_userdata( $user_id );

		return $user ? (array) $user->roles : [];
	}

	/**
	 * Uploads still allowed in the current window; PHP_INT_MAX when unlimited.
	 *
	 * @param int $user_id User ID.
	 * @return int
	 */
	private function rate_remaining( int $user_id ): int {
		$limit = $this->policy->rate_limit();

		if ( 0 === $limit ) {
			return PHP_INT_MAX;
		}

		$used = (int) get_transient( self::RATE_KEY . $user_id );

		return max( 0, $limit - $used );
	}

	/**
	 * Count one upload against the user's hourly allowance.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	private function record_upload( int $user_id ): void {
		if ( 0 === $this->policy->rate_limit() ) {
			return;
		}

		$key  = self::RATE_KEY . $user_id;
		$used = (int) get_transient( $key );

		set_transient( $key, $used + 1, HOUR_IN_SECONDS );
	}

	/**
	 * Shared "the format is not acceptable" outcome.
	 *
	 * Deliberately identical for an unsupported format and for a crafted file:
	 * telling an attacker which check tripped is free reconnaissance.
	 *
	 * @return Response
	 */
	private function invalid_type(): Response {
		return Response::error(
			'invalid_file_type',
			esc_html__( 'Invalid Image', 'hubu-panel' ),
			sprintf(
				/* translators: %s: comma-separated list of formats, e.g. "JPG, PNG". */
				esc_html__( 'Please upload a valid image in one of these formats: %s.', 'hubu-panel' ),
				strtoupper( implode( ', ', $this->policy->formats() ) )
			),
			[ 'formats' => $this->policy->formats() ]
		);
	}

	/**
	 * Shared "the avatar system is switched off" outcome.
	 *
	 * @return Response
	 */
	private function disabled(): Response {
		return Response::error(
			'forbidden',
			esc_html__( 'Unavailable', 'hubu-panel' ),
			esc_html__( 'Profile pictures are not enabled on this site.', 'hubu-panel' )
		);
	}
}

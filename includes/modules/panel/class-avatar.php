<?php
/**
 * Avatar feature composition.
 *
 * Builds the policy once per request, wires the collaborators, and exposes the
 * resolver to everything that renders an avatar. Pro plugs into the policy
 * through the `hubu/panel/avatar/policy` filter — it never replaces any of the
 * classes below.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel;

use Hubu\Panel\Application\Avatar_Resolver;
use Hubu\Panel\Application\Avatar_Service;
use Hubu\Panel\Domain\Value_Objects\Avatar_Policy;
use Hubu\Panel\Infrastructure\Avatar_Image_Processor;
use Hubu\Panel\Infrastructure\Avatar_Repository;
use Hubu\Panel\Infrastructure\Avatar_Storage;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar class.
 */
class Avatar {

	/**
	 * Shared instance, so a page that renders fifty avatars builds the policy
	 * and the repository memo once.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Active policy.
	 *
	 * @var Avatar_Policy|null
	 */
	private ?Avatar_Policy $policy = null;

	/**
	 * Shared repository (holds the per-request memo).
	 *
	 * @var Avatar_Repository|null
	 */
	private ?Avatar_Repository $repository = null;

	/**
	 * Shared storage.
	 *
	 * @var Avatar_Storage|null
	 */
	private ?Avatar_Storage $storage = null;

	/**
	 * Shared resolver.
	 *
	 * @var Avatar_Resolver|null
	 */
	private ?Avatar_Resolver $resolver = null;

	/**
	 * Shared instance accessor.
	 *
	 * @return self
	 */
	public static function get(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register the WordPress-facing side of the feature.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->resolver()->register();

		// A deleted account's picture used to stay in uploads/ for good
		// (security audit FP-11). On a network, `delete_user` only means
		// "removed from this site", so there the files go with the account.
		if ( is_multisite() ) {
			add_action( 'wpmu_delete_user', [ $this, 'forget' ] );
		} else {
			add_action( 'delete_user', [ $this, 'forget' ] );
		}
	}

	/**
	 * Remove a user's uploaded picture: its files and its record.
	 *
	 * Runs whether or not uploads are switched on now, since the files may
	 * be from when they were.
	 *
	 * @since 1.3.1
	 *
	 * @param int|string $user_id User ID.
	 * @return void
	 */
	public function forget( $user_id ): void {
		$user_id = (int) $user_id;

		if ( $user_id <= 0 ) {
			return;
		}

		try {
			$this->storage()->purge( $user_id );
		} catch ( \Throwable $e ) {
			// An unusable uploads directory has no files to remove.
			unset( $e );
		}

		$this->repository()->delete( $user_id );
	}

	/**
	 * Active, fully clamped policy.
	 *
	 * Free supplies conservative defaults; Pro widens them through the filter.
	 *
	 * @return Avatar_Policy
	 */
	public function policy(): Avatar_Policy {
		if ( null === $this->policy ) {
			/**
			 * Filter the avatar policy arguments.
			 *
			 * This is the Free↔Pro seam: Pro maps its admin settings onto these
			 * keys. Every value is clamped afterwards, so a filter cannot widen
			 * the security envelope beyond what Avatar_Policy permits.
			 *
			 * @param array $args Policy arguments.
			 */
			$args = apply_filters( 'hubu/panel/avatar/policy', Avatar_Policy::defaults() );

			$this->policy = Avatar_Policy::from_array( is_array( $args ) ? $args : [] );
		}

		return $this->policy;
	}

	/**
	 * Shared resolver.
	 *
	 * @return Avatar_Resolver
	 */
	public function resolver(): Avatar_Resolver {
		if ( null === $this->resolver ) {
			$this->resolver = new Avatar_Resolver( $this->repository(), $this->storage(), $this->policy() );
		}

		return $this->resolver;
	}

	/**
	 * A service instance for the write use-cases.
	 *
	 * @return Avatar_Service
	 */
	public function service(): Avatar_Service {
		return new Avatar_Service(
			$this->repository(),
			$this->storage(),
			new Avatar_Image_Processor(),
			$this->policy()
		);
	}

	/**
	 * Shared repository.
	 *
	 * @return Avatar_Repository
	 */
	private function repository(): Avatar_Repository {
		if ( null === $this->repository ) {
			$this->repository = new Avatar_Repository();
		}

		return $this->repository;
	}

	/**
	 * Shared storage.
	 *
	 * @return Avatar_Storage
	 */
	private function storage(): Avatar_Storage {
		if ( null === $this->storage ) {
			$this->storage = new Avatar_Storage();
		}

		return $this->storage;
	}

	/**
	 * Resolved avatar URL for a user — the accessor templates should use.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Requested display size in pixels.
	 * @return string
	 */
	public static function url( int $user_id, int $size = 96 ): string {
		return self::get()->resolver()->url( $user_id, $size );
	}
}

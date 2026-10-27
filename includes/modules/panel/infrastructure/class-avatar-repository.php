<?php
/**
 * Avatar repository — user meta persistence.
 *
 * Stores the structured record from Avatar_Data, never a URL: a stored URL
 * breaks the moment the site changes domain, protocol or CDN.
 *
 * @since      1.8.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Infrastructure;

use Hubu\Core\Exceptions\Storage_Exception;
use Hubu\Panel\Domain\Avatar_Repository_Interface;
use Hubu\Panel\Domain\Dto\Avatar_Data;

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
 * Avatar_Repository class.
 */
class Avatar_Repository implements Avatar_Repository_Interface {

	/** User meta key (R3.6: hubu_{module}_*). */
	public const META_KEY = 'hubu_panel_avatar';

	/**
	 * Per-request memo, keyed by user ID. `false` records a known miss so a
	 * repeated lookup for a user without an avatar stays free.
	 *
	 * @var array<int,Avatar_Data|false>
	 */
	private array $memo = [];

	/**
	 * Read one user's avatar record.
	 *
	 * @param int $user_id User ID.
	 * @return Avatar_Data|null
	 */
	public function find( int $user_id ): ?Avatar_Data {
		if ( $user_id <= 0 ) {
			return null;
		}

		if ( array_key_exists( $user_id, $this->memo ) ) {
			return $this->memo[ $user_id ] ?: null;
		}

		$avatar = Avatar_Data::from_meta( get_user_meta( $user_id, self::META_KEY, true ) );

		$this->memo[ $user_id ] = $avatar ?? false;

		return $avatar;
	}

	/**
	 * Warm the WordPress meta cache for a batch of users.
	 *
	 * Rendering a 50-comment page otherwise costs 50 queries; with this it costs
	 * one. Called by the resolver before it walks a list.
	 *
	 * @param int[] $user_ids User IDs.
	 * @return void
	 */
	public function prime( array $user_ids ): void {
		$ids = array_values(
			array_unique(
				array_filter(
					array_map( 'intval', $user_ids ),
					fn( int $id ): bool => $id > 0 && ! array_key_exists( $id, $this->memo )
				)
			)
		);

		if ( ! $ids ) {
			return;
		}

		update_meta_cache( 'user', $ids );
	}

	/**
	 * Persist a user's avatar record.
	 *
	 * @param int         $user_id User ID.
	 * @param Avatar_Data $avatar  Record to store.
	 * @return void
	 * @throws Storage_Exception When the meta write fails.
	 */
	public function save( int $user_id, Avatar_Data $avatar ): void {
		$result = update_user_meta( $user_id, self::META_KEY, $avatar->to_meta() );

		if ( false === $result ) {
			throw new Storage_Exception(
				sprintf( 'Could not persist the avatar record for user %d.', $user_id )
			);
		}

		$this->memo[ $user_id ] = $avatar;
	}

	/**
	 * Remove a user's avatar record.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public function delete( int $user_id ): void {
		delete_user_meta( $user_id, self::META_KEY );

		$this->memo[ $user_id ] = false;
	}
}

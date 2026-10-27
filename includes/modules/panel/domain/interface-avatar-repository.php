<?php
/**
 * Avatar repository contract.
 *
 * @since      1.8.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Domain;

use Hubu\Panel\Domain\Dto\Avatar_Data;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Repository_Interface.
 *
 * Implementations return DTOs or null and throw a typed exception on
 * infrastructure failure — never a `Hubu\Response`, never a bare array (R3.25).
 */
interface Avatar_Repository_Interface {

	/**
	 * Read one user's avatar record.
	 *
	 * @param int $user_id User ID.
	 * @return Avatar_Data|null Null when the user has no valid record.
	 */
	public function find( int $user_id ): ?Avatar_Data;

	/**
	 * Prime an internal cache for several users at once, so rendering a list
	 * costs one query rather than one per row.
	 *
	 * @param int[] $user_ids User IDs.
	 * @return void
	 */
	public function prime( array $user_ids ): void;

	/**
	 * Persist a user's avatar record.
	 *
	 * @param int         $user_id User ID.
	 * @param Avatar_Data $avatar  Record to store.
	 * @return void
	 * @throws \Hubu\Core\Exceptions\Hubu_Exception On persistence failure.
	 */
	public function save( int $user_id, Avatar_Data $avatar ): void;

	/**
	 * Remove a user's avatar record.
	 *
	 * @param int $user_id User ID.
	 * @return void
	 */
	public function delete( int $user_id ): void;
}

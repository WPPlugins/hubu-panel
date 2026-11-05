<?php
/**
 * Avatar storage contract.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Domain;

use Hubu\Panel\Domain\Dto\Avatar_Data;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Storage_Interface.
 *
 * The filesystem side of the avatar subsystem: where files live, how they are
 * named, and how a stored record maps back to a URL.
 */
interface Avatar_Storage_Interface {

	/**
	 * Absolute directory for one user's avatars, created and hardened if it
	 * does not exist yet.
	 *
	 * @param int $user_id User ID.
	 * @return string Absolute path, without a trailing slash.
	 * @throws \Hubu\Core\Exceptions\Hubu_Exception When the directory cannot be created.
	 */
	public function directory_for( int $user_id ): string;

	/**
	 * Public URL of one stored size.
	 *
	 * @param int         $user_id User ID.
	 * @param Avatar_Data $avatar  Stored record.
	 * @param int         $size    Square size in pixels.
	 * @return string
	 */
	public function url_for( int $user_id, Avatar_Data $avatar, int $size ): string;

	/**
	 * Whether every size named by the record is present on disk.
	 *
	 * @param int         $user_id User ID.
	 * @param Avatar_Data $avatar  Stored record.
	 * @return bool
	 */
	public function exists( int $user_id, Avatar_Data $avatar ): bool;

	/**
	 * Delete every avatar file belonging to a user, optionally keeping one
	 * record's files (used to drop the previous set after a successful write).
	 *
	 * @param int              $user_id User ID.
	 * @param Avatar_Data|null $keep    Record whose files must survive.
	 * @return void
	 */
	public function purge( int $user_id, ?Avatar_Data $keep = null ): void;
}

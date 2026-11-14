<?php
/**
 * User Repository Interface
 *
 * Defines the contract for user repository operations
 * following Repository Pattern for data access abstraction.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Repositories
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Domain;

use Hubu\Response;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * User_Repository_Interface
 *
 * Contract for user repository operations
 */
interface User_Repository_Interface {

	/**
	 * The failure code `create()` answers when the account's phone number
	 * could not be written because another account holds it. Nothing is left
	 * behind: the account is removed again.
	 *
	 * @since 1.2.0
	 */
	public const PHONE_TAKEN = 'phone_exists';

	/**
	 * Create a new user
	 *
	 * Creating an account and giving it its phone number succeed or fail
	 * together: when the number is refused (`Phone_Uniqueness`, a race with
	 * another registration), the new account is deleted and the answer is a
	 * `PHONE_TAKEN` failure.
	 *
	 * @param array $user_data The user data
	 * @return int|Response User ID on success, Response on failure
	 */
	public function create( array $user_data ): int|Response;

	/**
	 * Find user by ID
	 *
	 * @param int $user_id The user ID
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_id( int $user_id ): ?WP_User;

	/**
	 * Find user by email
	 *
	 * @param string $email The email address
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_email( string $email ): ?WP_User;

	/**
	 * Find user by username
	 *
	 * @param string $username The username
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_username( string $username ): ?WP_User;

	/**
	 * Find user by meta field
	 *
	 * @param string $meta_key The meta key
	 * @param string $meta_value The meta value
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_meta( string $meta_key, string $meta_value ): ?WP_User;

	/**
	 * Find user by phone number
	 *
	 * @param string $phone The phone number
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_phone( string $phone ): ?WP_User;

	/**
	 * Check if user exists by email
	 *
	 * @param string $email The email address
	 * @return bool True if exists, false otherwise
	 */
	public function exists_by_email( string $email ): bool;

	/**
	 * Check if user exists by username
	 *
	 * @param string $username The username
	 * @return bool True if exists, false otherwise
	 */
	public function exists_by_username( string $username ): bool;

	/**
	 * Check if user exists by meta field
	 *
	 * @param string $meta_key The meta key
	 * @param string $meta_value The meta value
	 * @return bool True if exists, false otherwise
	 */
	public function exists_by_meta( string $meta_key, string $meta_value ): bool;

	/**
	 * Update user data
	 *
	 * @param int   $user_id The user ID
	 * @param array $user_data The user data to update
	 * @return int|Response User ID on success, Response on failure
	 */
	public function update( int $user_id, array $user_data ): int|Response;

	/**
	 * Update user meta
	 *
	 * @param int    $user_id The user ID
	 * @param string $meta_key The meta key
	 * @param mixed  $meta_value The meta value
	 * @return bool True on success, false on failure
	 */
	public function update_meta( int $user_id, string $meta_key, $meta_value ): bool;

	/**
	 * Get user meta
	 *
	 * @param int    $user_id The user ID
	 * @param string $meta_key The meta key
	 * @param bool   $single Whether to return single value
	 * @return mixed The meta value
	 */
	public function get_meta( int $user_id, string $meta_key, bool $single = true );

	/**
	 * Delete user meta
	 *
	 * @param int    $user_id The user ID
	 * @param string $meta_key The meta key
	 * @param mixed  $meta_value Optional meta value to delete specific entry
	 * @return bool True on success, false on failure
	 */
	public function delete_meta( int $user_id, string $meta_key, $meta_value = '' ): bool;

	/**
	 * Login user by ID
	 *
	 * @param int  $user_id The user ID
	 * @param bool $remember Whether to remember the user
	 * @return bool True on success, false on failure
	 */
	public function login_user( int $user_id, bool $remember = false ): bool;

	/**
	 * Update user password
	 *
	 * @param int    $user_id The user ID
	 * @param string $password The new password
	 * @return bool|Response True on success, Response on failure
	 */
	public function update_password( int $user_id, string $password ): bool|Response;

	/**
	 * Generate password reset key
	 *
	 * @param int $user_id The user ID
	 * @return string|Response Reset key on success, Response on failure
	 */
	public function generate_password_reset_key( int $user_id ): string|Response;

	/**
	 * Set user password
	 *
	 * @param int    $user_id The user ID
	 * @param string $password The new password
	 * @return void
	 */
	public function set_password( int $user_id, string $password ): void;

	/**
	 * Generate password reset key
	 *
	 * @param WP_User $user The user object
	 * @return string|Response Reset key on success, Response on failure
	 */
	public function generate_reset_key( WP_User $user ): string|Response;

	/**
	 * Verify password reset key
	 *
	 * @param string $key The reset key
	 * @param string $login The user login
	 * @return WP_User|Response User object on success, Response on failure
	 */
	public function verify_reset_key( string $key, string $login ): WP_User|Response;
}

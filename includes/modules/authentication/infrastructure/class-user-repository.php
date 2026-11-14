<?php
/**
 * User Repository Implementation
 *
 * Concrete implementation of User_Repository_Interface
 * providing WordPress-specific user operations with caching.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Repositories
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Infrastructure;

use Hubu\Core\Identity\Email_Address;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\Identity\Username;
use Hubu\Core\User_Cache;
use Hubu\Core\User_Meta_Keys;
use Hubu\Logger;
use Hubu\Response;
use WP_User;
use Hubu\Traits\Hooker;
use Hubu\Authentication\Domain\User_Repository_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * User_Repository class
 *
 * WordPress implementation of user repository
 */
class User_Repository implements User_Repository_Interface {

	use Hooker;

	/**
	 * Create a new user
	 *
	 * @param array $user_data The user data
	 * @return int|Response User ID on success, Response on failure
	 */
	public function create( array $user_data ): int|Response {
		$this->do_action( 'auth/before_user_create', $user_data );

		// Extract meta data if present
		$meta_input = [];
		if ( isset( $user_data['meta_input'] ) && is_array( $user_data['meta_input'] ) ) {
			$meta_input = $user_data['meta_input'];
		}

		// Insert the user
		$user_id = wp_insert_user( $user_data );

		if ( is_wp_error( $user_id ) ) {
			$this->do_action( 'auth/user_create_failed', $user_id, $user_data );
			return Response::error(
				$user_id->get_error_code(),
				__( 'User creation failed', 'hubu-panel' ),
				$user_id->get_error_message(),
				[ 'error_data' => $user_id->get_error_data() ]
			);
		}

		// Process meta data explicitly if needed
		if ( ! empty( $meta_input ) ) {
			foreach ( $meta_input as $meta_key => $meta_value ) {
				update_user_meta( $user_id, $meta_key, $meta_value );
			}
		}

		$phone_key = User_Meta_Keys::phone();
		$phone     = isset( $meta_input[ $phone_key ] ) && is_scalar( $meta_input[ $phone_key ] ) ? (string) $meta_input[ $phone_key ] : '';

		/*
		 * The account and its number succeed or fail together.
		 *
		 * Registration asked "is this number taken?" before creating the
		 * account, but another registration can take the number in between.
		 * `Phone_Uniqueness` then refuses the meta write -- silently, as a
		 * `false` from the metadata filter -- and an account would remain
		 * without the number it signed up with: unreachable by phone sign-in,
		 * and free to register again. So the number is read back, and a
		 * brand-new account that did not get it is removed again.
		 */
		if ( '' !== trim( $phone ) && '' === trim( (string) get_user_meta( $user_id, $phone_key, true ) ) ) {
			$this->discard_new_user( (int) $user_id );

			return Response::error(
				self::PHONE_TAKEN,
				__( 'User creation failed', 'hubu-panel' ),
				__( 'This phone number is already used by another account.', 'hubu-panel' )
			);
		}

		$this->clear_user_cache( $user_id );

		/*
		 * FINDING N-35. Registration's uniqueness check asked "is this email
		 * taken?" moments ago, the answer was no, and that NEGATIVE was
		 * cached for five minutes. It has no user id -- the account did not
		 * exist yet -- so it is in no per-account index and `forget_user()`
		 * cannot reach it.
		 *
		 * Left alone, the lookup service went on saying the account did not
		 * exist for five minutes: somebody who signed up thirty seconds ago
		 * and tried to log in with their address was told "User not found".
		 *
		 * So the identifiers this account was just created with are forgotten
		 * by name.
		 */
		$this->cache->forget_identifiers(
			array(
				'username' => (string) ( $user_data['user_login'] ?? '' ),
				'email'    => (string) ( $user_data['user_email'] ?? '' ),
				'auto'     => (string) ( $user_data['user_email'] ?? '' ),
			)
		);

		if ( '' !== $phone ) {
			$this->cache->forget_identifiers(
				array(
					'phone' => $phone,
					'auto'  => $phone,
					'meta'  => $phone_key . '_' . $phone,
				)
			);
		}

		$this->do_action( 'auth/user_created', $user_id, $user_data );

		return $user_id;
	}

	/**
	 * The module's one cache over accounts.
	 *
	 * Was a private group of this class's own (`hubu_user_repo`), beside a
	 * SECOND group belonging to `User_Lookup_Service` that nothing ever
	 * invalidated. See `Hubu\Core\User_Cache` for what that cost.
	 *
	 * @var User_Cache
	 */
	private User_Cache $cache;

	/**
	 * Constructor.
	 *
	 * @param User_Cache|null $cache The shared account cache.
	 */
	public function __construct( ?User_Cache $cache = null ) {
		$this->cache = $cache ?? new User_Cache();
	}

	/**
	 * Find user by ID
	 *
	 * @param int $user_id The user ID
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_id( int $user_id ): ?WP_User {
		if ( $user_id <= 0 ) {
			return null;
		}

		$cached = $this->cache->get( 'id', (string) $user_id );

		if ( null !== $cached ) {
			return $cached ?: null;
		}

		$user = get_user_by( 'id', $user_id );
		$this->cache->put( 'id', (string) $user_id, $user ?: false );

		return $user ?: null;
	}

	/**
	 * Find user by email
	 *
	 * @param string $email The email address
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_email( string $email ): ?WP_User {
		$address = Email_Address::try_from( $email );
		if ( $address === null ) {
			return null;
		}

		$email  = $address->value();
		$cached = $this->cache->get( 'email', $email );

		if ( null !== $cached ) {
			return $cached ?: null;
		}

		$user = get_user_by( 'email', $email );
		$this->cache->put( 'email', $email, $user ?: false );

		return $user ?: null;
	}

	/**
	 * Find user by username
	 *
	 * @param string $username The username
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_username( string $username ): ?WP_User {
		$name = Username::try_from( $username );
		if ( $name === null ) {
			return null;
		}

		// Keyed on the SANITISED login, which is the form clear_cache() below
		// composes its key from ($user->user_login is stored post-sanitising).
		// Keying on the raw argument, as this did, meant the invalidation
		// never found the entry it was meant to drop.
		$cached = $this->cache->get( 'username', $name->value() );

		if ( null !== $cached ) {
			return $cached ?: null;
		}

		$user = get_user_by( 'login', $name->value() );
		$this->cache->put( 'username', $name->value(), $user ?: false );

		return $user ?: null;
	}

	/**
	 * Find user by meta field
	 *
	 * @param string $meta_key The meta key
	 * @param string $meta_value The meta value
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_meta( string $meta_key, string $meta_value ): ?WP_User {
		if ( empty( $meta_key ) || empty( $meta_value ) ) {
			return null;
		}

		$cached = $this->cache->get( 'meta', $meta_key . '_' . $meta_value );

		if ( null !== $cached ) {
			return $cached ?: null;
		}

		$users = get_users(
			[
				'meta_key'   => $meta_key,
				'meta_value' => $meta_value,
				'number'     => 1,
				'fields'     => 'all',
			]
		);

		$user = ! empty( $users ) ? $users[0] : false;
		$this->cache->put( 'meta', $meta_key . '_' . $meta_value, $user ?: false );

		return $user ?: null;
	}

	/**
	 * Find user by phone number
	 *
	 * @param string $phone The phone number
	 * @return WP_User|null User object or null if not found
	 */
	public function find_by_phone( string $phone ): ?WP_User {
		// The array branch this replaces was unreachable — the parameter is
		// declared string. Phone_Number normalises either shape to the same
		// canonical parts, so one code path serves every caller.
		$number = Phone_Number::try_from( $phone );
		if ( $number === null ) {
			return null;
		}

		// E.164 ONLY. The `_main` key is stored but never searched: a national
		// significant number is unique only within a country, so on a plugin
		// supporting every country it identifies nobody on its own. See
		// Phone_Number's class docblock.
		return $this->find_by_meta( User_Meta_Keys::phone(), $number->full() );
	}

	/**
	 * Check if user exists by email
	 *
	 * @param string $email The email address
	 * @return bool True if exists, false otherwise
	 */
	public function exists_by_email( string $email ): bool {
		return $this->find_by_email( $email ) !== null;
	}

	/**
	 * Check if user exists by username
	 *
	 * @param string $username The username
	 * @return bool True if exists, false otherwise
	 */
	public function exists_by_username( string $username ): bool {
		return $this->find_by_username( $username ) !== null;
	}

	/**
	 * Check if user exists by meta field
	 *
	 * @param string $meta_key The meta key
	 * @param string $meta_value The meta value
	 * @return bool True if exists, false otherwise
	 */
	public function exists_by_meta( string $meta_key, string $meta_value ): bool {
		return $this->find_by_meta( $meta_key, $meta_value ) !== null;
	}

	/**
	 * Update user data
	 *
	 * @param int   $user_id The user ID
	 * @param array $user_data The user data to update
	 * @return int|Response User ID on success, Response on failure
	 */
	public function update( int $user_id, array $user_data ): int|Response {
		$user_data['ID'] = $user_id;

		$this->do_action( 'auth/before_user_update', $user_id, $user_data );

		$result = wp_update_user( $user_data );

		if ( is_wp_error( $result ) ) {
			$this->do_action( 'auth/user_update_failed', $result, $user_id, $user_data );
			return Response::error(
				$result->get_error_code(),
				__( 'User update failed', 'hubu-panel' ),
				$result->get_error_message(),
				[ 'error_data' => $result->get_error_data() ]
			);
		}

		// Clear user cache
		$this->clear_user_cache( $user_id );

		$this->do_action( 'auth/user_updated', $user_id, $user_data );

		return $result;
	}

	/**
	 * Update user meta
	 *
	 * @param int    $user_id The user ID
	 * @param string $meta_key The meta key
	 * @param mixed  $meta_value The meta value
	 * @return bool True on success, false on failure
	 */
	public function update_meta( int $user_id, string $meta_key, $meta_value ): bool {
		$this->do_action( 'auth/before_user_meta_update', $user_id, $meta_key, $meta_value );

		$result = update_user_meta( $user_id, $meta_key, $meta_value );

		if ( $result !== false ) {
			// Clear relevant caches
			$this->clear_user_cache( $user_id );
			$this->do_action( 'auth/user_meta_updated', $user_id, $meta_key, $meta_value );
		}

		return $result !== false;
	}

	/**
	 * Get user meta
	 *
	 * @param int    $user_id The user ID
	 * @param string $meta_key The meta key
	 * @param bool   $single Whether to return single value
	 * @return mixed The meta value
	 */
	public function get_meta( int $user_id, string $meta_key, bool $single = true ) {
		return get_user_meta( $user_id, $meta_key, $single );
	}

	/**
	 * Delete user meta
	 *
	 * @param int    $user_id The user ID
	 * @param string $meta_key The meta key
	 * @param mixed  $meta_value Optional meta value to delete specific entry
	 * @return bool True on success, false on failure
	 */
	public function delete_meta( int $user_id, string $meta_key, $meta_value = '' ): bool {
		$this->do_action( 'auth/before_user_meta_delete', $user_id, $meta_key, $meta_value );

		$result = delete_user_meta( $user_id, $meta_key, $meta_value );

		if ( $result ) {
			// Clear relevant caches
			$this->clear_user_cache( $user_id );
			$this->do_action( 'auth/user_meta_deleted', $user_id, $meta_key, $meta_value );
		}

		return $result;
	}

	/**
	 * Login user by ID
	 *
	 * @param int  $user_id The user ID
	 * @param bool $remember Whether to remember the user
	 * @return bool True on success, false on failure
	 */
	public function login_user( int $user_id, bool $remember = false ): bool {
		$user = $this->find_by_id( $user_id );
		if ( ! $user ) {
			return false;
		}

		$this->do_action( 'auth/before_user_login', $user_id, $user );

		// Clear user cache and set current user
		clean_user_cache( $user_id );
		wp_clear_auth_cookie();
		wp_set_current_user( $user_id );
		wp_set_auth_cookie( $user_id, $remember, is_ssl() );

		// Trigger WordPress login action
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own action. Every plugin that reacts to a login listens on wp_login, so a custom login flow has to fire it under core's name.
		do_action( 'wp_login', $user->user_login, $user );

		$this->do_action( 'auth/user_logged_in', $user_id, $user );

		return is_user_logged_in();
	}

	/**
	 * Set user password
	 *
	 * @param int    $user_id The user ID
	 * @param string $password The new password
	 * @return void
	 */
	public function set_password( int $user_id, string $password ): void {
		wp_set_password( $password, $user_id );

		/**
		 * Action fired after password is set
		 *
		 * @since 1.0.0
		 *
		 * @param int    $user_id  User ID
		 * @param string $password New password
		 */
		do_action( 'hubu_auth_user_password_set', $user_id, $password );
	}

	/**
	 * Update user password
	 *
	 * @param int    $user_id The user ID
	 * @param string $password The new password
	 * @return bool|Response True on success, Response on failure
	 */
	public function update_password( int $user_id, string $password ): bool|Response {
		try {
			wp_set_password( $password, $user_id );

			// Clear cache
			$this->clear_user_cache( $user_id );

			/**
			 * Action fired after password update
			 *
			 * @since 1.0.0
			 *
			 * @param int $user_id User ID
			 */
			do_action( 'hubu_auth_user_password_updated', $user_id );

			return true;

		} catch ( \Exception $e ) {
			return Response::error(
				'password_update_failed',
				__( 'Password update failed', 'hubu-panel' ),
				/* translators: %s: error message returned by WordPress. */
				sprintf( __( 'Failed to update password: %s', 'hubu-panel' ), $e->getMessage() )
			);
		}
	}

	/**
	 * Generate password reset key
	 *
	 * @param int $user_id The user ID
	 * @return string|Response Reset key on success, Response on failure
	 */
	public function generate_password_reset_key( int $user_id ): string|Response {
		$user = get_user_by( 'ID', $user_id );
		if ( ! $user ) {
			return Response::error(
				'user_not_found',
				__( 'User not found for reset key generation.', 'hubu-panel' )
			);
		}

		// Delegate to the WP_User-based implementation to ensure consistency
		return $this->generate_reset_key( $user );
	}

	/**
	 * Generate password reset key for a given user object
	 *
	 * @param WP_User $user The user object
	 * @return string|Response Reset key on success, Response on failure
	 */
	public function generate_reset_key( WP_User $user ): string|Response {
		try {
			$reset_key = get_password_reset_key( $user );

			if ( is_wp_error( $reset_key ) ) {
				return Response::error(
					$reset_key->get_error_code(),
					__( 'Reset key generation failed', 'hubu-panel' ),
					$reset_key->get_error_message(),
					[ 'error_data' => $reset_key->get_error_data() ]
				);
			}

			// Standardized hook with Hooker trait
			$this->do_action( 'auth/reset_key_generated', $user, $reset_key );
			// Legacy hook for backward compatibility
			do_action( 'hubu_auth_reset_key_generated', $user->ID, $reset_key );

			return $reset_key;

		} catch ( \Exception $e ) {
			return Response::error(
				'reset_key_generation_failed',
				__( 'Reset key generation failed', 'hubu-panel' ),
				/* translators: %s: error message returned by WordPress. */
				sprintf( __( 'Failed to generate reset key: %s', 'hubu-panel' ), $e->getMessage() )
			);
		}
	}

	/**
	 * Verify password reset key
	 *
	 * @param string $key The reset key
	 * @param string $login The user login
	 * @return WP_User|Response User object on success, Response on failure
	 */
	public function verify_reset_key( string $key, string $login ): WP_User|Response {
		$this->do_action( 'auth/before_reset_key_verify', $key, $login );

		$user = check_password_reset_key( $key, $login );

		if ( is_wp_error( $user ) ) {
			$this->do_action( 'auth/reset_key_verify_failed', $user, $key, $login );
			return Response::error(
				$user->get_error_code(),
				__( 'Reset key verification failed', 'hubu-panel' ),
				$user->get_error_message(),
				[ 'error_data' => $user->get_error_data() ]
			);
		}

		$this->do_action( 'auth/reset_key_verified', $user, $key, $login );

		return $user;
	}

	/**
	 * Forget every cached entry that resolved to this account.
	 *
	 * This used to hand-compose the keys and read the user AFTER the write to
	 * find them -- so on an email change it deleted the key for the NEW
	 * address and left the stale one, which is the entry that had actually
	 * gone wrong. `User_Cache` keeps a per-account index of the keys it wrote,
	 * populated when the OLD address was cached, so the entry that went stale
	 * is the one that gets dropped.
	 *
	 * @param int $user_id The account.
	 * @return void
	 */
	private function clear_user_cache( int $user_id ): void {
		// WordPress's own user cache as well as ours: `get_user_by()` reads
		// through it, so leaving it warm would defeat the invalidation.
		clean_user_cache( $user_id );

		$this->cache->forget_user( $user_id );
	}

	/**
	 * Remove an account this request created moments ago and could not
	 * finish. It owns nothing yet, so nothing is reassigned; on a network the
	 * account is removed from the network, not only from this site, so no
	 * half-made login remains anywhere.
	 *
	 * @param int $user_id The account just created.
	 * @return void
	 */
	private function discard_new_user( int $user_id ): void {
		if ( is_multisite() ) {
			if ( ! function_exists( 'wpmu_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/ms.php';
			}

			wpmu_delete_user( $user_id );
		} else {
			if ( ! function_exists( 'wp_delete_user' ) ) {
				require_once ABSPATH . 'wp-admin/includes/user.php';
			}

			wp_delete_user( $user_id );
		}

		$this->clear_user_cache( $user_id );

		Logger::log(
			sprintf( 'Removed new user #%d again: its phone number was taken by another account while it was being created.', $user_id ),
			Logger::WARNING,
			'authentication'
		);
	}

	/**
	 * Forget every cached entry that resolved to this account, from outside.
	 *
	 * Published because invalidation is not only this class's business: a
	 * profile edit, an admin action or another module changing an identifier
	 * all have to be able to say "whatever you knew about account 7 is now
	 * wrong". Without it, the only invalidation was a side effect of writes
	 * that happen to go through here.
	 *
	 * @param int $user_id The account.
	 * @return void
	 */
	public function clear_cache_for( int $user_id ): void {
		$this->clear_user_cache( $user_id );
	}

	/**
	 * Forget everything cached about every account.
	 *
	 * @return void
	 */
	public function clear_all_cache(): void {
		$this->cache->flush();
	}
}

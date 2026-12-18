<?php
/**
 * User_Cache — one object cache over accounts, and one place it is invalidated.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core;

use WP_User;

defined( 'ABSPATH' ) || exit;

/*
 * WHAT THIS REPLACES
 *
 * The authentication module kept TWO caches over the same users, in two groups
 * with two key schemes and the same 300-second lifetime:
 *
 *     User_Lookup_Service   group `hubu_user_lookup`   keyed by identifier
 *     User_Repository       group `hubu_user_repo`     keyed by id and identifier
 *
 * The repository invalidated its own group on every write. Nothing ever
 * invalidated the lookup service's: `clear_cache()` existed and had no
 * callers, which is the same shape of defect as A-16's dormant guard.
 *
 * Two consequences, and the first is the one a user meets:
 *
 * - **A new account did not exist for five minutes.** Registration's
 *   uniqueness check asks "is this email taken?", the answer is no, and that
 *   NEGATIVE is cached. The account is then created and the other group is
 *   invalidated. So somebody who signed up thirty seconds ago and tries to log
 *   in with their address is told "User not found" (N-35).
 * - **A changed identifier kept resolving.** A cached positive outlives the
 *   address it was cached under, and identifiers are what this module
 *   authenticates by, so "who owns this address" having a stale answer is
 *   security-relevant staleness rather than a display bug.
 *
 * THE PER-USER KEY INDEX, WHICH IS THE ONLY SUBTLE PART
 *
 * Identifier-keyed entries cannot be found from a user id. Invalidating "every
 * entry that resolved to account 7" therefore needs something to remember
 * which keys were written for it, so each `put()` appends its key to a
 * per-user index and `forget_user()` walks it. Without that, invalidation can
 * only clear the id entry and every identifier entry survives — which is
 * exactly the stale-address case.
 *
 * Negative answers are cached deliberately. A missing account is a legitimate
 * and frequent answer — the sign-up funnel depends on disclosing it (ADR-0004
 * decision 10) — and re-querying the user table for every attempt at a
 * non-existent address is how an enumeration attempt becomes a load problem.
 * They are held under the identifier only, since there is no id to index them
 * against, and `forget_identifier()` is how a newly created account clears
 * the "no such user" that was cached moments before it existed.
 */

/**
 * The module's one cache over accounts.
 */
final class User_Cache {

	/**
	 * The single object-cache group.
	 *
	 * One group, so a `wp_cache_flush_group()` clears everything and a reader
	 * cannot be looking at a different truth from a writer.
	 */
	public const GROUP = 'hubu_users';

	/**
	 * Seconds an entry lives. Both former caches used 300.
	 */
	public const TTL = 300;

	/**
	 * Marks a cached "no such account".
	 *
	 * A sentinel rather than `false`, because `wp_cache_get()` answers `false`
	 * for a MISS and the two have to be distinguishable: a miss must query,
	 * and a cached negative must not.
	 */
	private const ABSENT = '__hubu_absent__';

	/**
	 * What the cache holds for this identifier.
	 *
	 * @param string $kind  Lookup kind: `id`, `username`, `email`, `phone`, `auto`.
	 * @param string $value The identifier.
	 * @return WP_User|false|null The account; `false` for a cached "no such
	 *                            account"; `null` for a miss, meaning ask.
	 */
	public function get( string $kind, string $value ) {
		$cached = wp_cache_get( $this->key( $kind, $value ), self::GROUP );

		if ( false === $cached ) {
			return null;
		}

		if ( self::ABSENT === $cached ) {
			return false;
		}

		return $cached instanceof WP_User ? $cached : null;
	}

	/**
	 * Remember what this identifier resolved to.
	 *
	 * @param string        $kind  Lookup kind.
	 * @param string        $value The identifier.
	 * @param WP_User|false $user  The account, or false for "no such account".
	 * @return void
	 */
	public function put( string $kind, string $value, $user ): void {
		$key = $this->key( $kind, $value );

		if ( ! $user instanceof WP_User ) {
			wp_cache_set( $key, self::ABSENT, self::GROUP, self::TTL );

			return;
		}

		wp_cache_set( $key, $user, self::GROUP, self::TTL );

		// Indexed so `forget_user()` can find this key again. An identifier
		// entry is unreachable from a user id without it.
		$this->index( (int) $user->ID, $key );
	}

	/**
	 * Forget one identifier.
	 *
	 * The way a newly created account clears the "no such user" that its own
	 * uniqueness check cached moments earlier — a negative has no id, so it is
	 * in no index and can only be cleared by name.
	 *
	 * @param string $kind  Lookup kind.
	 * @param string $value The identifier.
	 * @return void
	 */
	public function forget( string $kind, string $value ): void {
		wp_cache_delete( $this->key( $kind, $value ), self::GROUP );
	}

	/**
	 * Forget several identifiers at once.
	 *
	 * @param array<string, string> $identifiers Kind => value.
	 * @return void
	 */
	public function forget_identifiers( array $identifiers ): void {
		foreach ( $identifiers as $kind => $value ) {
			if ( '' !== (string) $value ) {
				$this->forget( (string) $kind, (string) $value );
			}
		}
	}

	/**
	 * Forget every entry that resolved to this account.
	 *
	 * @param int $user_id The account.
	 * @return void
	 */
	public function forget_user( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		$index_key = $this->index_key( $user_id );
		$keys      = wp_cache_get( $index_key, self::GROUP );

		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				wp_cache_delete( (string) $key, self::GROUP );
			}
		}

		wp_cache_delete( $index_key, self::GROUP );
		wp_cache_delete( $this->key( 'id', (string) $user_id ), self::GROUP );
	}

	/**
	 * Keep the cache honest when an account changes anywhere, not only
	 * through Hubu.
	 *
	 * AUDIT FA-08. Only Hubu's own repository writes invalidated this cache,
	 * so on a site with a persistent object cache an address changed in
	 * wp-admin went on resolving to the account for five minutes -- and the
	 * recovery form mailed a reset link to whoever owned the OLD address. A
	 * user created in wp-admin could not sign in for five minutes if their
	 * address had been looked up shortly before.
	 *
	 * WordPress announces every change worth knowing about:
	 *
	 *     clean_user_cache      any update through wp_update_user(), a new
	 *                           password, a deletion -- core's own cache is
	 *                           being dropped, so ours goes with it
	 *     profile_update        the same, for a caller that skips the above
	 *     deleted_user          the account is gone
	 *     set_user_role         the role changed
	 *     user_register         a new account: clear the "no such user" its
	 *                           identifiers may have been cached as
	 *     *_user_meta (phone)   the phone number, which lives in meta
	 *
	 * @return void
	 */
	public static function listen(): void {
		$cache = new self();

		foreach ( array( 'clean_user_cache', 'profile_update', 'deleted_user', 'set_user_role' ) as $hook ) {
			add_action( $hook, array( $cache, 'on_account_changed' ), 10, 1 );
		}

		add_action( 'user_register', array( $cache, 'on_account_created' ), 10, 1 );

		foreach ( array( 'added_user_meta', 'updated_user_meta', 'deleted_user_meta' ) as $hook ) {
			add_action( $hook, array( $cache, 'on_meta_changed' ), 10, 4 );
		}
	}

	/**
	 * An account changed: forget everything that resolved to it.
	 *
	 * @param mixed $user_id The account.
	 * @return void
	 */
	public function on_account_changed( $user_id ): void {
		$this->forget_user( (int) $user_id );
	}

	/**
	 * An account was created: forget it, and the "no such account" its
	 * identifiers may be cached as. A negative has no account id, so it is in
	 * no index and can only be cleared by name.
	 *
	 * @param mixed $user_id The new account.
	 * @return void
	 */
	public function on_account_created( $user_id ): void {
		$user_id = (int) $user_id;

		$this->forget_user( $user_id );

		$user = $user_id > 0 ? get_userdata( $user_id ) : false;

		if ( ! $user instanceof WP_User ) {
			return;
		}

		foreach ( array_unique( array( (string) $user->user_login, strtolower( (string) $user->user_login ) ) ) as $login ) {
			$this->forget( 'username', $login );
		}

		foreach ( array_unique( array( (string) $user->user_email, strtolower( (string) $user->user_email ) ) ) as $email ) {
			$this->forget_identifiers(
				array(
					'email' => $email,
					'auto'  => $email,
				)
			);
		}

		$this->forget_phone( User_Meta_Keys::phone(), get_user_meta( $user_id, User_Meta_Keys::phone(), true ) );
	}

	/**
	 * A user meta row changed: when it is the phone number, forget the account
	 * and the number's own entries.
	 *
	 * @param mixed $meta_id    Meta row id(s) (unused).
	 * @param mixed $user_id    The account.
	 * @param mixed $meta_key   The key.
	 * @param mixed $meta_value The value written (or deleted).
	 * @return void
	 */
	public function on_meta_changed( $meta_id, $user_id, $meta_key = '', $meta_value = '' ): void {
		$phone_keys = array( User_Meta_Keys::phone(), User_Meta_Keys::phone_main(), User_Meta_Keys::phone_country() );

		if ( ! in_array( $meta_key, $phone_keys, true ) ) {
			return;
		}

		$this->forget_user( (int) $user_id );
		$this->forget_phone( (string) $meta_key, $meta_value );
	}

	/**
	 * Forget the entries a phone number may be cached under.
	 *
	 * @param string $meta_key The key it is stored under.
	 * @param mixed  $number   The number.
	 * @return void
	 */
	private function forget_phone( string $meta_key, $number ): void {
		if ( ! is_string( $number ) || '' === trim( $number ) ) {
			return;
		}

		// The lookup service caches a number under `User_Meta_Keys::PHONE`,
		// the repository under `phone` and `meta`.
		$this->forget_identifiers(
			array(
				'phone'               => $number,
				User_Meta_Keys::PHONE => $number,
				'auto'                => $number,
				'meta'                => $meta_key . '_' . $number,
			)
		);
	}

	/**
	 * Forget everything.
	 *
	 * `wp_cache_flush_group()` arrived in WordPress 6.1 and this plugin
	 * supports 5.5, so on older versions entries expire on their own TTL
	 * instead. That is the pre-6.1 status quo rather than a regression;
	 * flushing the whole object cache would evict every other plugin's data
	 * too, which is not ours to do.
	 *
	 * @return void
	 */
	public function flush(): void {
		if ( function_exists( 'wp_cache_flush_group' ) ) {
			wp_cache_flush_group( self::GROUP );
		}
	}

	/**
	 * The cache key for one identifier.
	 *
	 * Hashed because an identifier can be an email address or a phone number
	 * with characters an object-cache backend may not accept in a key, and
	 * because a raw address in a key is a raw address in whatever inspects the
	 * cache.
	 *
	 * @param string $kind  Lookup kind.
	 * @param string $value The identifier.
	 * @return string
	 */
	private function key( string $kind, string $value ): string {
		return sprintf( 'user_%s_%s', $kind, md5( $value ) );
	}

	/**
	 * The key holding one account's list of cached keys.
	 *
	 * @param int $user_id The account.
	 * @return string
	 */
	private function index_key( int $user_id ): string {
		return 'user_keys_' . $user_id;
	}

	/**
	 * Note that this key resolved to this account.
	 *
	 * @param int    $user_id The account.
	 * @param string $key     The key just written.
	 * @return void
	 */
	private function index( int $user_id, string $key ): void {
		if ( $user_id <= 0 ) {
			return;
		}

		$index_key = $this->index_key( $user_id );
		$keys      = wp_cache_get( $index_key, self::GROUP );
		$keys      = is_array( $keys ) ? $keys : array();

		if ( ! in_array( $key, $keys, true ) ) {
			$keys[] = $key;
		}

		// The index outlives the entries it points at, deliberately: a stale
		// pointer costs one wasted delete, where a too-short index would leave
		// an entry nothing can reach.
		wp_cache_set( $index_key, $keys, self::GROUP, self::TTL * 2 );
	}
}

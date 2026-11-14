<?php
/**
 * Phone_Uniqueness — the one rule that a phone number belongs to one account.
 *
 * A phone number is a sign-in identifier: with two accounts holding one
 * number, `find_by_phone()` opens whichever it finds first, a code proves
 * nothing about which person asked, and verification could be recorded for
 * a stranger. So uniqueness is not a form rule repeated on every screen, it
 * is this class, asked by every screen for a clear message (registration,
 * the panel's account form, wp-admin, Pro's held changes) and enforced once
 * more where the number is written (`register()`: a guard on the phone meta
 * key), so a write path nobody thought of cannot create a duplicate either.
 *
 * WHAT "THE SAME NUMBER" MEANS
 *
 * The canonical form: the digits of the international number, so
 * `+98 912 123 4567`, `+989121234567` and the Persian-digit spelling (folded
 * by `Phone_Number`) collide. A stored number is read from all three keys,
 * so a legacy row whose `full` is in national format (`0912…`) still
 * collides through its country code and national number.
 *
 * WHO KEEPS IT
 *
 * An account always keeps its own number. Where a site already has
 * duplicates (written before this rule), nothing is changed: `holders()`
 * lists them, lowest id first, the admin report shows them, and
 * `Identity_Verification` records a phone as verified only for the first
 * holder.
 *
 * RACES
 *
 * The guard takes a MySQL named lock on the canonical number before it
 * checks and holds it until the write is done, so two registrations of one
 * number in the same instant are serialised and the second sees the first.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Core\Identity
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Identity;

use Hubu\Core\User_Meta_Keys;
use Hubu\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Finds who holds a phone number, and refuses a second holder.
 */
class Phone_Uniqueness {

	/**
	 * Seconds a write waits for another write of the same number.
	 */
	private const LOCK_WAIT_SECONDS = 5;

	/**
	 * Digits from the end of a number used to find candidate rows.
	 */
	private const TAIL_DIGITS = 7;

	/**
	 * Named locks this request holds, by canonical number.
	 *
	 * @var array<string, true>
	 */
	private array $locks = array();

	/**
	 * Listen to writes of the phone key: the last line of defence.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'add_user_metadata', array( $this, 'guard_add' ), 10, 4 );
		add_filter( 'update_user_metadata', array( $this, 'guard_update' ), 10, 4 );
		add_action( 'added_user_meta', array( $this, 'release_after_write' ), 10, 3 );
		add_action( 'updated_user_meta', array( $this, 'release_after_write' ), 10, 3 );
		add_action( 'shutdown', array( $this, 'release_all' ) );
	}

	/**
	 * Whether another account holds this number.
	 *
	 * @param Phone_Number $number         The number.
	 * @param int          $except_user_id The account that may keep it (0 for none).
	 * @return bool
	 */
	public function is_taken( Phone_Number $number, int $except_user_id = 0 ): bool {
		return array() !== array_diff( $this->holders( $number ), array( $except_user_id ) );
	}

	/**
	 * Every account holding this number, lowest id (the first holder) first.
	 *
	 * @param Phone_Number $number The number.
	 * @return int[]
	 */
	public function holders( Phone_Number $number ): array {
		$wanted  = $number->normalized();
		$holders = array();

		foreach ( $this->candidates( $number ) as $user_id => $meta ) {
			if ( in_array( $wanted, self::canonical_forms( $meta ), true ) ) {
				$holders[] = (int) $user_id;
			}
		}

		sort( $holders );

		return $holders;
	}

	/**
	 * The first account holding this number, or 0.
	 *
	 * @param Phone_Number $number The number.
	 * @return int
	 */
	public function first_holder( Phone_Number $number ): int {
		return $this->holders( $number )[0] ?? 0;
	}

	/**
	 * Numbers several accounts hold today, for the admin's report.
	 *
	 * Reads every stored number once and groups them canonically; nothing is
	 * changed.
	 *
	 * @param int $limit Groups returned at most.
	 * @return array<string, int[]> Canonical number => account ids, lowest first.
	 */
	public function duplicate_groups( int $limit = 50 ): array {
		$groups = array();

		foreach ( $this->all_numbers() as $user_id => $meta ) {
			$forms = self::canonical_forms( $meta );

			if ( array() !== $forms ) {
				$groups[ $forms[0] ][] = (int) $user_id;
			}
		}

		$groups = array_filter( $groups, static fn( array $ids ): bool => count( $ids ) > 1 );

		foreach ( $groups as &$ids ) {
			sort( $ids );
		}
		unset( $ids );

		ksort( $groups );

		return array_slice( $groups, 0, $limit, true );
	}

	/**
	 * Refuse adding a phone another account holds.
	 *
	 * @param mixed  $check    Null to let the write go on.
	 * @param int    $user_id  The account.
	 * @param string $meta_key The key.
	 * @param mixed  $value    The value about to be stored.
	 * @return mixed False refuses the write.
	 */
	public function guard_add( $check, $user_id, $meta_key, $value ) {
		return $this->guard( $check, (int) $user_id, (string) $meta_key, $value );
	}

	/**
	 * Refuse updating to a phone another account holds.
	 *
	 * @param mixed  $check    Null to let the write go on.
	 * @param int    $user_id  The account.
	 * @param string $meta_key The key.
	 * @param mixed  $value    The value about to be stored.
	 * @return mixed False refuses the write.
	 */
	public function guard_update( $check, $user_id, $meta_key, $value ) {
		return $this->guard( $check, (int) $user_id, (string) $meta_key, $value );
	}

	/**
	 * Let the next writer of this number in, once this write is stored.
	 *
	 * @param int    $meta_id  Row id.
	 * @param int    $user_id  The account.
	 * @param string $meta_key The key.
	 * @return void
	 */
	public function release_after_write( $meta_id, $user_id, $meta_key ): void {
		unset( $meta_id, $user_id );

		if ( User_Meta_Keys::phone() === $meta_key ) {
			$this->release_all();
		}
	}

	/**
	 * Release every lock this request holds.
	 *
	 * @return void
	 */
	public function release_all(): void {
		foreach ( array_keys( $this->locks ) as $canonical ) {
			$this->unlock( (string) $canonical );
		}

		$this->locks = array();
	}

	/**
	 * The guard both filters share.
	 *
	 * Only the full-number key is guarded: it is the one a number is found
	 * by, and the companions are written beside it. Clearing a number, or
	 * writing something that is not a number, is not this rule's business.
	 *
	 * @param mixed  $check    Null to let the write go on.
	 * @param int    $user_id  The account.
	 * @param string $meta_key The key.
	 * @param mixed  $value    The value about to be stored.
	 * @return mixed
	 */
	private function guard( $check, int $user_id, string $meta_key, $value ) {
		if ( null !== $check || User_Meta_Keys::phone() !== $meta_key || ! is_string( $value ) || '' === trim( $value ) ) {
			return $check;
		}

		$number = Phone_Number::try_from( $value );

		$current = Phone_Number::try_from( (string) get_user_meta( $user_id, User_Meta_Keys::phone(), true ) );

		// Rewriting the account's own number (in any spelling) is never refused,
		// even where an older site let a second account hold it too.
		if ( null === $number || ( null !== $current && $current->equals( $number ) ) ) {
			return $check;
		}

		$this->lock( $number->normalized() );

		if ( ! $this->is_taken( $number, $user_id ) ) {
			// Held until the write lands (`release_after_write()`).
			return $check;
		}

		$this->unlock( $number->normalized() );

		Logger::log(
			sprintf( 'Refused to give user #%d a phone number another account already holds.', $user_id ),
			Logger::WARNING,
			'identity'
		);

		return false;
	}

	/**
	 * Stored phone meta of the accounts that might hold this number.
	 *
	 * A cheap pre-filter on the last digits over both number keys; the exact
	 * comparison is `canonical_forms()`.
	 *
	 * @param Phone_Number $number The number.
	 * @return array<int, array<string, string>> Account id => its three phone keys.
	 */
	protected function candidates( Phone_Number $number ): array {
		global $wpdb;

		$tail = substr( $number->normalized(), -self::TAIL_DIGITS );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A suffix match over two meta keys; WP_User_Query cannot express it, and a cached answer would let a duplicate through.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN ( %s, %s ) AND meta_value LIKE %s",
				User_Meta_Keys::phone(),
				User_Meta_Keys::phone_main(),
				'%' . $wpdb->esc_like( $tail )
			)
		);

		return $this->meta_of( array_map( 'intval', (array) $ids ) );
	}

	/**
	 * Every stored number, for the duplicate report.
	 *
	 * @return array<int, array<string, string>> Account id => its three phone keys.
	 */
	protected function all_numbers(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin report over every number; cached by its caller.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value <> ''",
				User_Meta_Keys::phone()
			)
		);

		return $this->meta_of( array_map( 'intval', (array) $ids ) );
	}

	/**
	 * The canonical spellings a stored number answers to: its full number,
	 * and its country code plus national number (a legacy row may hold only
	 * one of them usefully).
	 *
	 * @param array<string, string> $meta The account's three phone keys.
	 * @return string[]
	 */
	public static function canonical_forms( array $meta ): array {
		$forms  = array();
		$stored = Phone_Number::try_from_meta( $meta );

		if ( null !== $stored ) {
			$forms[] = $stored->normalized();
		}

		$country = (string) preg_replace( '/\D/', '', (string) ( $meta[ User_Meta_Keys::phone_country() ] ?? '' ) );
		$main    = ltrim( (string) preg_replace( '/\D/', '', (string) ( $meta[ User_Meta_Keys::phone_main() ] ?? '' ) ), '0' );

		if ( '' !== $country && '' !== $main ) {
			$forms[] = $country . $main;
		}

		return array_values( array_unique( $forms ) );
	}

	/**
	 * The three phone keys of these accounts.
	 *
	 * @param int[] $user_ids Accounts.
	 * @return array<int, array<string, string>>
	 */
	private function meta_of( array $user_ids ): array {
		$meta = array();

		foreach ( $user_ids as $user_id ) {
			foreach ( array( User_Meta_Keys::phone(), User_Meta_Keys::phone_main(), User_Meta_Keys::phone_country() ) as $key ) {
				$meta[ $user_id ][ $key ] = (string) get_user_meta( $user_id, $key, true );
			}
		}

		return $meta;
	}

	/**
	 * Take the named lock for a number (waits briefly for another writer).
	 *
	 * Without the lock (the database refused it) the check still runs: the
	 * rule holds, only the race window is no longer closed.
	 *
	 * @param string $canonical The canonical number.
	 * @return void
	 */
	private function lock( string $canonical ): void {
		if ( ! isset( $this->locks[ $canonical ] ) && $this->acquire( $canonical ) ) {
			$this->locks[ $canonical ] = true;
		}
	}

	/**
	 * Release the named lock for a number, if this request holds it.
	 *
	 * @param string $canonical The canonical number.
	 * @return void
	 */
	private function unlock( string $canonical ): void {
		if ( isset( $this->locks[ $canonical ] ) ) {
			unset( $this->locks[ $canonical ] );
			$this->release( $canonical );
		}
	}

	/**
	 * MySQL's named lock, taken.
	 *
	 * @param string $canonical The canonical number.
	 * @return bool Whether it was granted.
	 */
	protected function acquire( string $canonical ): bool {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- A MySQL named lock, released after the write.
		return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, %d )', self::lock_name( $canonical ), self::LOCK_WAIT_SECONDS ) );
	}

	/**
	 * MySQL's named lock, released.
	 *
	 * @param string $canonical The canonical number.
	 * @return void
	 */
	protected function release( string $canonical ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Releases the lock taken in acquire().
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', self::lock_name( $canonical ) ) );
	}

	/**
	 * The lock's name: per site, per number, within MySQL's 64 characters.
	 *
	 * @param string $canonical The canonical number.
	 * @return string
	 */
	private static function lock_name( string $canonical ): string {
		global $wpdb;

		return 'hubu_unique_number_' . substr( md5( $wpdb->prefix . '|' . $canonical ), 0, 32 );
	}
}

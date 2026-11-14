<?php
/**
 * Identity_Verification — whether an account's email address and phone number
 * were proved to belong to it.
 *
 * Before this class nothing remembered a proof. Pro's one-time codes proved
 * control of an address or a number at sign-up, sign-in and reset, and the
 * result was thrown away: an account registered by code looked exactly like
 * one an administrator typed in.
 *
 * VALUE-BOUND, NOT A FLAG. Each record is the timestamp, the exact value that
 * was proved, and how. An identifier counts as verified only while its CURRENT
 * value equals the proved one. That makes revocation automatic on every write
 * path at once — this screen, the panel profile, REST, `wp_update_user()`, an
 * import, a direct `update_user_meta()` — without any of them having to
 * remember to clear something. A flag would need every writer to cooperate,
 * and the `up_phone`/`hubu_phone` drift is what relying on that cost.
 *
 * The cleanup listeners registered by {@see self::register()} delete a stale
 * record when the identifier changes and fire `revoked`, so listeners and
 * the stored data agree with the answer. They are a tidy-up, not the source
 * of truth: a write that bypasses every hook is still caught by the value
 * comparison.
 *
 * THE ONLY WRITER of the `User_Meta_Keys::*_VERIFIED_*` keys. Pro marks codes
 * through {@see self::mark_verified()}; nothing writes the meta directly.
 *
 * Reached as `hubu()->identity_verification`.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Core\Identity
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Identity;

use Hubu\Core\Clock_Interface;
use Hubu\Core\User_Meta_Keys;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Identity_Verification class.
 */
final class Identity_Verification {

	use Hooker;

	/**
	 * The account's email address (`user_email`).
	 */
	public const CHANNEL_EMAIL = 'email';

	/**
	 * The account's phone number (`User_Meta_Keys::phone()`).
	 */
	public const CHANNEL_PHONE = 'phone';

	/**
	 * A one-time code delivered to that identifier, and only to it, was entered.
	 */
	public const SOURCE_OTP = 'otp';

	/**
	 * An administrator vouched for it on the user screens.
	 */
	public const SOURCE_ADMIN = 'admin';

	/**
	 * A password-reset link emailed to the address was used.
	 */
	public const SOURCE_RESET_LINK = 'reset_link';

	/**
	 * Carried over from another system by an import.
	 */
	public const SOURCE_IMPORT = 'import';

	/**
	 * The reason `revoked` carries when the identifier itself changed.
	 */
	public const REASON_CHANGED = 'changed';

	/**
	 * The reason `revoked` carries when an administrator removed it by hand.
	 */
	public const REASON_ADMIN = 'admin';

	/**
	 * Constructor.
	 *
	 * @param Clock_Interface       $clock  Where "verified at" comes from (UTC, R3.33).
	 * @param Phone_Uniqueness|null $phones Who holds a number; null skips the
	 *                                      first-holder rule (unit tests that
	 *                                      do not exercise duplicates).
	 */
	public function __construct( private Clock_Interface $clock, private ?Phone_Uniqueness $phones = null ) {
	}

	/**
	 * Register the cleanup listeners.
	 *
	 * `profile_update` fires after core has written `user_email`;
	 * `updated_user_meta`/`deleted_user_meta` after the phone key changed.
	 * Order against a same-request `mark_verified()` does not matter: either
	 * the stale record goes first and the new one is written, or the new one
	 * is written first and then matches.
	 *
	 * @return void
	 */
	public function register(): void {
		$this->action( 'profile_update', 'tidy_email', 20 );
		$this->action( 'updated_user_meta', 'tidy_phone', 20, 3 );
		$this->action( 'deleted_user_meta', 'tidy_phone', 20, 3 );
	}

	/**
	 * Every channel this class records.
	 *
	 * @return string[]
	 */
	public static function channels(): array {
		return array( self::CHANNEL_EMAIL, self::CHANNEL_PHONE );
	}

	/**
	 * Every source a record may name.
	 *
	 * @return string[]
	 */
	public static function sources(): array {
		return array( self::SOURCE_OTP, self::SOURCE_ADMIN, self::SOURCE_RESET_LINK, self::SOURCE_IMPORT );
	}

	// -- Reading ------------------------------------------------------------

	/**
	 * Whether the identifier's current value is the one that was proved.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @return bool
	 */
	public function is_verified( int $user_id, string $channel ): bool {
		$verified = null !== $this->current_record( $user_id, $channel );

		/**
		 * Filter whether an identifier counts as verified.
		 *
		 * For a site with its own trust model (an SSO that already proves
		 * email, say). The record itself is unchanged by this filter.
		 *
		 * @since 1.2.0
		 *
		 * @param bool   $verified Whether the stored record matches the current value.
		 * @param int    $user_id  The account.
		 * @param string $channel  `email` or `phone`.
		 */
		return (bool) Identity_Hooks::filter( Identity_Hooks::IS_VERIFIED, $verified, $user_id, $channel );
	}

	/**
	 * When the identifier was proved.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @return int|null Unix timestamp; null when not currently verified, or
	 *                  when only the filter says so and nothing is recorded.
	 */
	public function verified_at( int $user_id, string $channel ): ?int {
		$record = $this->is_verified( $user_id, $channel ) ? $this->current_record( $user_id, $channel ) : null;

		return null !== $record ? $record['at'] : null;
	}

	/**
	 * How the identifier was proved.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @return string|null One of the SOURCE_* constants; null as for `verified_at()`.
	 */
	public function source( int $user_id, string $channel ): ?string {
		$record = $this->is_verified( $user_id, $channel ) ? $this->current_record( $user_id, $channel ) : null;

		return null !== $record ? $record['source'] : null;
	}

	/**
	 * Both identifiers at once, for a screen that shows them.
	 *
	 * @param int $user_id The account.
	 * @return array<string, array{verified: bool, at: int|null, source: string|null, value: string|null}>
	 *         Keyed by channel. `value` is the identifier's CURRENT value, or
	 *         null when the account has none.
	 */
	public function status( int $user_id ): array {
		$status = array();

		foreach ( self::channels() as $channel ) {
			$verified = $this->is_verified( $user_id, $channel );
			$record   = $verified ? $this->current_record( $user_id, $channel ) : null;

			$status[ $channel ] = array(
				'verified' => $verified,
				'at'       => null !== $record ? $record['at'] : null,
				'source'   => null !== $record ? $record['source'] : null,
				'value'    => $this->current_value( $user_id, $channel ),
			);
		}

		return $status;
	}

	// -- Writing ------------------------------------------------------------

	/**
	 * Record that the identifier's CURRENT value was proved.
	 *
	 * Takes no value argument on purpose: the caller proves control of what
	 * the account holds now, so the account is read here rather than trusting
	 * a value the caller might have taken from a request.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @param string $source  One of the SOURCE_* constants.
	 * @return bool False, writing nothing, for an unknown channel or source,
	 *              or when the account has no usable value on that channel.
	 */
	public function mark_verified( int $user_id, string $channel, string $source ): bool {
		$keys  = User_Meta_Keys::verification( $channel );
		$value = $user_id > 0 ? $this->current_value( $user_id, $channel ) : null;

		if ( null === $keys || null === $value || ! in_array( $source, self::sources(), true ) ) {
			return false;
		}

		// A number held by several accounts (written before uniqueness was
		// enforced) is verified for its first holder only, so a proof can
		// never be credited to two people.
		if ( self::CHANNEL_PHONE === $channel && null !== $this->phones ) {
			$number = Phone_Number::try_from( $value );

			if ( null !== $number && ! in_array( $this->phones->first_holder( $number ), array( 0, $user_id ), true ) ) {
				return false;
			}
		}

		update_user_meta( $user_id, $keys['at'], $this->clock->timestamp() );
		update_user_meta( $user_id, $keys['value'], $value );
		update_user_meta( $user_id, $keys['source'], $source );

		/**
		 * Fires after an identifier was marked verified.
		 *
		 * @since 1.2.0
		 *
		 * @param int    $user_id The account.
		 * @param string $channel `email` or `phone`.
		 * @param string $source  How it was proved.
		 */
		Identity_Hooks::fire( Identity_Hooks::VERIFIED, $user_id, $channel, $source );

		return true;
	}

	/**
	 * Remove the identifier's verification record.
	 *
	 * Does nothing, and fires nothing, when there is no record to remove.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @param string $reason  Free text for listeners and logs; REASON_CHANGED
	 *                        when the identifier itself changed.
	 * @return void
	 */
	public function revoke( int $user_id, string $channel, string $reason = '' ): void {
		$keys = User_Meta_Keys::verification( $channel );

		if ( null === $keys || $user_id <= 0 || '' === (string) get_user_meta( $user_id, $keys['at'], true ) ) {
			return;
		}

		foreach ( $keys as $key ) {
			delete_user_meta( $user_id, $key );
		}

		/**
		 * Fires after a verification record was removed.
		 *
		 * @since 1.2.0
		 *
		 * @param int    $user_id The account.
		 * @param string $channel `email` or `phone`.
		 * @param string $reason  Why; `changed` when the identifier changed.
		 */
		Identity_Hooks::fire( Identity_Hooks::REVOKED, $user_id, $channel, $reason );
	}

	// -- Cleanup listeners --------------------------------------------------

	/**
	 * Drop a stale email record after a user update.
	 *
	 * @param mixed $user_id The account.
	 * @return void
	 */
	public function tidy_email( $user_id ): void {
		$this->tidy( (int) $user_id, self::CHANNEL_EMAIL );
	}

	/**
	 * Drop a stale phone record after the phone key was written or deleted.
	 *
	 * @param mixed $meta_id  Ignored; core passes it first.
	 * @param mixed $user_id  The account.
	 * @param mixed $meta_key The key that changed.
	 * @return void
	 */
	public function tidy_phone( $meta_id, $user_id, $meta_key ): void {
		if ( User_Meta_Keys::phone() === $meta_key ) {
			$this->tidy( (int) $user_id, self::CHANNEL_PHONE );
		}
	}

	/**
	 * Remove a record that no longer matches the identifier.
	 *
	 * Reads the record directly rather than through `is_verified()`: a site
	 * filter that trusts everyone must not stop stale data being removed.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @return void
	 */
	private function tidy( int $user_id, string $channel ): void {
		if ( null === $this->current_record( $user_id, $channel ) ) {
			$this->revoke( $user_id, $channel, self::REASON_CHANGED );
		}
	}

	// -- Internals ----------------------------------------------------------

	/**
	 * The stored record, but only while it still describes the current value.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @return array{at: int, source: string}|null
	 */
	private function current_record( int $user_id, string $channel ): ?array {
		$keys = User_Meta_Keys::verification( $channel );

		if ( null === $keys || $user_id <= 0 ) {
			return null;
		}

		$at      = (int) get_user_meta( $user_id, $keys['at'], true );
		$proved  = (string) get_user_meta( $user_id, $keys['value'], true );
		$current = $this->current_value( $user_id, $channel );

		if ( $at <= 0 || null === $current || ! $this->same( $channel, $proved, $current ) ) {
			return null;
		}

		return array(
			'at'     => $at,
			'source' => (string) get_user_meta( $user_id, $keys['source'], true ),
		);
	}

	/**
	 * The identifier's current value in the form a record stores.
	 *
	 * Email: `Email_Address::normalized()`, lower case, because WordPress
	 * treats addresses case-insensitively and so must the comparison. Phone:
	 * `Phone_Number::full()`, the E.164 form the login lookup finds.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel One of the CHANNEL_* constants.
	 * @return string|null Null when the account has no usable value.
	 */
	private function current_value( int $user_id, string $channel ): ?string {
		if ( self::CHANNEL_EMAIL === $channel ) {
			$user  = get_userdata( $user_id );
			$email = $user ? Email_Address::try_from( $user->user_email ?? null ) : null;

			return null !== $email ? $email->normalized() : null;
		}

		if ( self::CHANNEL_PHONE === $channel ) {
			$phone = Phone_Number::try_from( get_user_meta( $user_id, User_Meta_Keys::phone(), true ) );

			return null !== $phone ? $phone->full() : null;
		}

		return null;
	}

	/**
	 * Whether a stored value and a current one name the same identifier.
	 *
	 * Phones compare through `Phone_Number::equals()`, so a record written
	 * before an admin re-spelled the number (`+44 7700…` → `+447700…`) still
	 * holds: it is the same number.
	 *
	 * @param string $channel One of the CHANNEL_* constants.
	 * @param string $proved  The stored value.
	 * @param string $current The current value, as `current_value()` gives it.
	 * @return bool
	 */
	private function same( string $channel, string $proved, string $current ): bool {
		if ( self::CHANNEL_PHONE === $channel ) {
			$stored = Phone_Number::try_from( $proved );

			return null !== $stored && $stored->equals( Phone_Number::from( $current ) );
		}

		return '' !== $proved && strtolower( $proved ) === $current;
	}
}

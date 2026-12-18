<?php
/**
 * User Lookup Service for Authentication Module
 *
 * Centralizes all user lookup operations with caching support
 * to improve performance and reduce database queries.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Services
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Authentication\Domain\Dto\Account_Summary;
use Hubu\Core\Identity\Email_Address;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\Identity\Phone_Uniqueness;
use Hubu\Core\Identity\Username;
use Hubu\Core\User_Cache;
use Hubu\Core\User_Meta_Keys;
use Hubu\Response;
use WP_User;
use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * User_Lookup_Service class
 *
 * Handles all user lookup operations with caching
 */
class User_Lookup_Service {

	use Hooker;

	/**
	 * Lookup type: an email address.
	 */
	const TYPE_EMAIL = 'email';

	/**
	 * Lookup type: a WordPress login name.
	 */
	const TYPE_USERNAME = 'username';

	/**
	 * Lookup type: a phone number.
	 *
	 * A LOOKUP TYPE, which is not the same thing as a META KEY — and the two
	 * used to be one value here. Because the type was `User_Meta_Keys::phone()`
	 * rather than the constant, a site filtering the phone meta key also
	 * renamed the lookup type, so `detect_lookup_type()` started returning a
	 * type that nothing else in the codebase recognised, and the type crossing
	 * the published `auth/user_lookup_unique_fields` and
	 * `auth/unique_field_titles` filters shifted underneath third-party code
	 * that branches on its literal value.
	 *
	 * Bound to the CONSTANT, so the published value is fixed at `hubu_phone`
	 * — byte-identical to what every site without an override already sees —
	 * while the meta key the lookup actually reads still follows the filter.
	 * `normalize_lookup_type()` maps the resolved meta key onto this type at
	 * the boundary, so a caller naming the phone lookup either way still works.
	 */
	const TYPE_PHONE = User_Meta_Keys::PHONE;

	/**
	 * Cache group for user lookups
	 */

	/**
	 * Cache expiration time (in seconds)
	 */

	/**
	 * Allowed unique fields for user lookup
	 *
	 * @var array
	 */
	private array $unique_fields;

	/**
	 * The module's one cache over accounts.
	 *
	 * This class used to own a second group (`hubu_user_lookup`) beside the
	 * repository's, and NOTHING ever invalidated it -- `clear_cache()` had no
	 * callers, the same shape of defect as A-16's dormant guard. See
	 * `Hubu\Core\User_Cache` for what that cost.
	 *
	 * @var User_Cache
	 */
	private User_Cache $cache;

	/**
	 * Constructor
	 */
	public function __construct() {
		$this->cache = new User_Cache();
		$this->initialize_unique_fields();
	}

	/**
	 * Initialize unique fields from settings
	 *
	 * @return void
	 */
	private function initialize_unique_fields(): void {
		$basic_fields = [
			self::TYPE_EMAIL    => true,
			self::TYPE_USERNAME => true,
			self::TYPE_PHONE    => true,
		];

		// Get custom unique fields from auth form settings
		$custom_fields = $this->get_auth_form_unique_fields();

		$this->unique_fields = array_merge( $basic_fields, $custom_fields );
		$this->unique_fields = $this->do_filter( 'auth/user_lookup_unique_fields', $this->unique_fields );
	}

	/**
	 * Get custom unique fields from auth form
	 *
	 * @return array
	 */
	private function get_auth_form_unique_fields(): array {
		$options = Helper::get_settings( 'auth_form' )['auth_form'] ?? [];
		$fields  = [];

		if ( ! empty( $options ) ) {
			foreach ( $options as $field ) {
				if ( ! empty( $field['unique'] ) ) {
					$fields[ $field['key'] ] = true;
				}
			}
		}

		return $fields;
	}

	/**
	 * Find user by various methods
	 *
	 * @param string $identifier The user identifier
	 * @param string $lookup_type The type of lookup (email, username, hubu_phone, meta)
	 * @return WP_User|false|Response User object if found, false if not found, Response on error
	 */
	public function find_user( string $identifier, string $lookup_type = 'auto' ) {
		if ( empty( $identifier ) ) {
			return Response::error( 'empty_identifier', __( 'User identifier cannot be empty.', 'hubu-panel' ) );
		}

		// Auto-detect lookup type if not specified
		if ( $lookup_type === 'auto' ) {
			$lookup_type = $this->detect_lookup_type( $identifier );
		}

		$lookup_type = $this->normalize_lookup_type( $lookup_type );

		// Check if the lookup type is allowed
		if ( ! $this->is_lookup_type_allowed( $lookup_type ) ) {
			return Response::error( 'invalid_lookup_type', __( 'Invalid lookup type.', 'hubu-panel' ) );
		}

		$cached = $this->cache->get( $lookup_type, $identifier );

		if ( null !== $cached ) {
			return $cached;
		}

		$user = $this->perform_user_lookup( $identifier, $lookup_type );

		/*
		 * Only a real answer is cached.
		 *
		 * `perform_user_lookup()` can also answer a `Response` -- a lookup
		 * that FAILED rather than a lookup that found nobody -- and caching
		 * that as "no such account" would turn one transient failure into five
		 * minutes of a real account being invisible. It would also swallow the
		 * error: the second caller gets `false` instead of the reason.
		 */
		if ( $user instanceof WP_User || false === $user || null === $user ) {
			$this->cache->put( $lookup_type, $identifier, $user instanceof WP_User ? $user : false );
		}

		return $user;
	}

	/**
	 * Find user by username
	 *
	 * @param string $username The username
	 * @return WP_User|false User object if found, false otherwise
	 */
	public function find_by_username( string $username ) {
		return $this->find_user( $username, self::TYPE_USERNAME );
	}

	/**
	 * Find user by email
	 *
	 * @param string $email The email address
	 * @return WP_User|false|Response User object if found, false if not found, Response on error
	 */
	public function find_by_email( string $email ) {
		return $this->find_user( $email, self::TYPE_EMAIL );
	}

	/**
	 * Find user by phone number
	 *
	 * @param string $phone The phone number
	 * @return WP_User|false|Response User object if found, false if not found, Response on error
	 */
	public function find_by_phone( string $phone ) {
		return $this->find_user( $phone, self::TYPE_PHONE );
	}

	/**
	 * The account a sign-in or recovery identifier names: a login name or an
	 * email address.
	 *
	 * AUDIT FA-05 / HUBU-07. This used to try the login name first and the
	 * address second, so anybody could register the LOGIN NAME
	 * `victim@example.com` and from then on own every sign-in and recovery
	 * attempt made with that address: the victim was told their password was
	 * wrong, and their reset link went to the attacker's account.
	 *
	 * Something that parses as an address is now looked up as an address
	 * first, as WordPress's own `wp_authenticate_email_password()` does, and
	 * only then as a login name -- so an account whose login merely LOOKS like
	 * an address it does not own still signs in with it, unless that address
	 * belongs to someone else, who wins. Anything else is a login name only.
	 * Phone numbers are not tried; see `Password_Verifier::find_user()`.
	 *
	 * @param string $identifier What the visitor typed.
	 * @return WP_User|false The account, or false when none matches.
	 */
	public function find_by_login_identifier( string $identifier ) {
		if ( null !== Email_Address::try_from( $identifier ) ) {
			$user = $this->find_by_email( $identifier );

			if ( $user instanceof WP_User ) {
				return $user;
			}
		}

		$user = $this->find_by_username( $identifier );

		return $user instanceof WP_User ? $user : false;
	}

	/**
	 * Auto-detect the lookup type based on identifier format
	 *
	 * Returns one of the TYPE_* constants. Those literals reach third-party
	 * code through the published `auth/*` filters, so they are fixed: the
	 * classification below may get smarter, the vocabulary it answers in may
	 * not.
	 *
	 * @param string $identifier The user identifier
	 * @return string The detected lookup type
	 */
	private function detect_lookup_type( string $identifier ): string {
		// Check if it's an email
		if ( Email_Address::try_from( $identifier ) !== null ) {
			return self::TYPE_EMAIL;
		}

		// Check if it's a phone number. One definition of that shape, shared
		// with every other phone-handling site; the pattern this replaced was
		// looser (it accepted a bare "12345", and any string of separators).
		if ( Phone_Number::try_from( $identifier ) !== null ) {
			return self::TYPE_PHONE;
		}

		// Default to username
		return self::TYPE_USERNAME;
	}

	/**
	 * Resolve a caller-supplied lookup type to its canonical form.
	 *
	 * The boundary between "lookup type" and "meta key". A caller may name the
	 * phone lookup by the meta key it resolves to — that is what this service
	 * published before the two were separated, and what any code copied from
	 * it still passes — so both spellings arrive at TYPE_PHONE.
	 *
	 * @param string $lookup_type The caller's lookup type.
	 * @return string The canonical lookup type.
	 */
	private function normalize_lookup_type( string $lookup_type ): string {
		return $lookup_type === User_Meta_Keys::phone() ? self::TYPE_PHONE : $lookup_type;
	}

	/**
	 * Check if lookup type is allowed
	 *
	 * @param string $lookup_type The lookup type
	 * @return bool
	 */
	private function is_lookup_type_allowed( string $lookup_type ): bool {
		return isset( $this->unique_fields[ $lookup_type ] ) && $this->unique_fields[ $lookup_type ];
	}

	/**
	 * Perform the actual user lookup
	 *
	 * @param string $identifier The user identifier
	 * @param string $lookup_type The lookup type
	 * @return WP_User|false|Response
	 */
	private function perform_user_lookup( string $identifier, string $lookup_type ) {
		switch ( $lookup_type ) {
			case self::TYPE_EMAIL:
				return $this->find_user_by_email( $identifier );

			case self::TYPE_USERNAME:
				return $this->find_user_by_username( $identifier );

			case self::TYPE_PHONE:
				return $this->find_user_by_phone( $identifier );

			default:
				// Handle custom meta fields
				return $this->find_user_by_meta( $lookup_type, $identifier );
		}
	}

	/**
	 * Find user by email
	 *
	 * @param string $email The email address
	 * @return WP_User|false|Response User object if found, false if not found, Response on error
	 */
	private function find_user_by_email( string $email ) {
		$address = Email_Address::try_from( $email );

		if ( $address === null ) {
			return Response::error( 'invalid_email', __( 'Invalid email address.', 'hubu-panel' ) );
		}

		$user = get_user_by( 'email', $address->value() );
		return $user ?: false;
	}

	/**
	 * Find user by username
	 *
	 * @param string $username The username
	 * @return WP_User|false User object if found, false if not found
	 */
	private function find_user_by_username( string $username ) {
		$name = Username::try_from( $username );

		// Nothing survived sanitising, so there is nothing to look up. This
		// used to hand `''` to get_user_by(), a query for the empty login.
		if ( $name === null ) {
			return false;
		}

		$user = get_user_by( 'login', $name->value() );
		return $user ?: false;
	}

	/**
	 * Find user by phone number
	 *
	 * @param string $phone The phone number
	 * @return WP_User|false|Response User object if found, false if not found, Response on error
	 */
	private function find_user_by_phone( string $phone ) {
		if ( trim( $phone ) === '' ) {
			return Response::error( 'empty_phone', __( 'Phone number cannot be empty.', 'hubu-panel' ) );
		}

		// The array branch this replaces was unreachable — the parameter is
		// declared string. Phone_Number normalises either shape to the same
		// canonical parts, so one code path serves every caller.
		$number = Phone_Number::try_from( $phone );

		if ( $number === null ) {
			return Response::error( 'invalid_phone', __( 'Please enter a valid phone number.', 'hubu-panel' ) );
		}

		// E.164 ONLY. The `_main` key is stored but never searched: a national
		// significant number is unique only within a country, so on a plugin
		// supporting every country it identifies nobody on its own. See
		// Phone_Number's class docblock.
		//
		// The site's uniqueness rule answers when it is loaded, so sign-in and
		// every "is this number taken" question compare the CANONICAL number
		// (any spelling, legacy rows included) and agree on its first holder.
		$phones = function_exists( 'hubu' ) && isset( hubu()->phone_uniqueness ) ? hubu()->phone_uniqueness : null;

		if ( $phones instanceof Phone_Uniqueness ) {
			$holder = $phones->first_holder( $number );

			return $holder > 0 ? get_user_by( 'id', $holder ) : false;
		}

		return $this->find_user_by_meta( User_Meta_Keys::phone(), $number->full() );
	}

	/**
	 * Find user by meta field
	 *
	 * @param string $meta_key The meta key
	 * @param string $meta_value The meta value
	 * @return WP_User|false|Response User object if found, false if not found, Response on error
	 */
	private function find_user_by_meta( string $meta_key, string $meta_value ) {
		if ( empty( $meta_key ) || empty( $meta_value ) ) {
			return Response::error( 'invalid_meta', __( 'Meta key and value cannot be empty.', 'hubu-panel' ) );
		}

		$users = get_users(
			[
				'meta_key'   => $meta_key,
				'meta_value' => $meta_value,
				'number'     => 1,
				'fields'     => 'all',
			]
		);

		return ! empty( $users ) ? $users[0] : false;
	}

	/**
	 * Find user by ID
	 *
	 * @param int $user_id The user ID
	 * @return WP_User|false|Response User object if found, false if not found, Response on error
	 */
	public function find_user_by_id( int $user_id ) {
		if ( $user_id <= 0 ) {
			return Response::error( 'invalid_user_id', __( 'Invalid user ID.', 'hubu-panel' ) );
		}

		$cached = $this->cache->get( 'id', (string) $user_id );

		if ( null !== $cached ) {
			return $cached;
		}

		$user = get_user_by( 'id', $user_id );
		$this->cache->put( 'id', (string) $user_id, $user ?: false );

		return $user ?: false;
	}

	/**
	 * Check if user exists by identifier
	 *
	 * @param string $identifier The user identifier
	 * @param string $lookup_type The lookup type
	 * @return bool
	 */
	public function user_exists( string $identifier, string $lookup_type = 'auto' ): bool {
		$user = $this->find_user( $identifier, $lookup_type );
		return $user && ! ( $user instanceof Response && $user->is_error() );
	}

	/**
	 * Find multiple users by meta query
	 *
	 * @param array $meta_query The meta query parameters
	 * @return array|false Array of users or false if none found
	 */
	public function find_users_by_meta_query( array $meta_query ) {
		if ( empty( $meta_query ) ) {
			return false;
		}

		$users = get_users( $meta_query );
		return ! empty( $users ) ? $users : false;
	}

	/**
	 * Get unique fields configuration
	 *
	 * @return array
	 */
	public function get_unique_fields(): array {
		return $this->unique_fields;
	}

	/**
	 * Get normalized unique fields for specific context
	 *
	 * @param array $field_keys The field keys to normalize
	 * @return array
	 */
	public function normalize_unique_fields( array $field_keys ): array {
		$normalized = [];

		foreach ( $field_keys as $key ) {
			if ( $key === self::TYPE_EMAIL ) {
				$normalized[ self::TYPE_EMAIL ] = true;
			} elseif ( $key === self::TYPE_USERNAME ) {
				$normalized[ self::TYPE_USERNAME ] = true;
			} elseif ( $this->normalize_lookup_type( $key ) === self::TYPE_PHONE ) {
				// Either spelling of the phone lookup — the canonical type or
				// the meta key it resolves to — normalises to the one type,
				// instead of falling through to the generic 'meta' bucket.
				$normalized[ self::TYPE_PHONE ] = true;
			} else {
				$normalized['meta'][] = $key;
			}
		}

		return $normalized;
	}



	/**
	 * Forget cached lookups.
	 *
	 * Delegates, because there is one cache now. This method had NO callers
	 * while it owned a group of its own, so nothing ever invalidated it --
	 * a stale identifier resolved for five minutes after it changed, and a
	 * brand-new account did not exist for five minutes after it was created
	 * (N-35). Invalidation is the repository's job now, on every write, and
	 * this remains as the way a caller can drop one identifier it knows has
	 * gone stale.
	 *
	 * @param string|null $identifier  One identifier, or null for everything.
	 * @param string|null $lookup_type Its kind, required with an identifier.
	 * @return void
	 */
	public function clear_cache( ?string $identifier = null, ?string $lookup_type = null ): void {
		if ( null !== $identifier && null !== $lookup_type ) {
			$this->cache->forget( $lookup_type, $identifier );

			return;
		}

		$this->cache->flush();
	}

	/**
	 * Get all unique field titles for display
	 *
	 * @return array
	 */
	public function get_unique_field_titles(): array {
		$titles = [
			self::TYPE_EMAIL    => __( 'Email', 'hubu-panel' ),
			self::TYPE_USERNAME => __( 'Username', 'hubu-panel' ),
			self::TYPE_PHONE    => __( 'Phone number', 'hubu-panel' ),
		];

		return $this->do_filter( 'auth/unique_field_titles', $titles );
	}

	/**
	 * Get title for a specific unique field
	 *
	 * @param string $field_key The field key
	 * @return string
	 */
	public function get_unique_field_title( string $field_key ): string {
		$titles = $this->get_unique_field_titles();
		return $titles[ $field_key ] ?? ucfirst( str_replace( '_', ' ', $field_key ) );
	}

	/**
	 * Map a WordPress account onto the Domain's read-only view of it.
	 *
	 * Lives here because this is the Application service that owns finding
	 * accounts, so turning what it found into the shape the Domain speaks is
	 * its job. It is deliberately NOT a factory on `Account_Summary` itself: a
	 * static method there would put a `WP_User` type hint in the Domain layer,
	 * and "no WordPress in Domain" is the rule that keeps that layer testable
	 * without a WordPress install.
	 *
	 * Static because it holds no state and Pro's verifiers need it too.
	 *
	 * @param WP_User $user The account WordPress found.
	 * @return Account_Summary
	 */
	public static function summarize( WP_User $user ): Account_Summary {
		return new Account_Summary(
			(int) $user->ID,
			(string) $user->user_login,
			(string) $user->user_email,
			(string) $user->display_name
		);
	}
}

<?php
/**
 * Username Generator
 *
 * Builds a login name for a registration that did not bring one.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Authentication\Application;

use Closure;
use Hubu\Authentication\Auth_Common;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Username_Generator class.
 *
 * Why this exists: a sign-up form is allowed to leave the username out, but
 * `wp_insert_user()` is not — an empty `user_login` is an `empty_user_login`
 * error, which surfaced as "User creation failed". This class is the one place
 * that decides what a login name is made of when the visitor did not choose it.
 *
 * Three strategies, picked by the `auth_registration_username_mode` setting
 * (see {@see Auth_Common::registration_username_mode()}):
 *
 * - `email`     — the part of the address before the `@`, tidied; the phone
 *                 number is the fallback.
 * - `phone`     — the phone number's digits; the email is the fallback.
 * - `generated` — an opaque `u12345678` identifier. Email and phone are ignored.
 *
 * Whatever the strategy, the answer is always a name that does not exist yet:
 * every candidate is checked with core's `username_exists()` (authoritative —
 * never the lookup service's cache, which also remembers "not found"), and when
 * the readable base is taken it gets a short random digit suffix that grows
 * longer on repeated collisions. If a readable name cannot be had at all, the
 * opaque identifier is the last resort, so this class never returns an empty
 * string and never returns a taken name.
 *
 * Two choices worth knowing about:
 *
 * - **The opaque name starts with a letter.** `User_Lookup_Service` treats any
 *   identifier made only of digits (six or more) as a phone number, so an
 *   all-digit login could not be used in the sign-in box.
 * - **A name that looks like a phone number gets the same prefix.** An address
 *   such as `09121234567@example.com` would otherwise produce exactly that
 *   unusable login.
 *
 * `wp_users.user_login` has no unique index, so the existence check cannot be
 * the whole guarantee: the caller retries once more when `wp_insert_user()`
 * still reports `existing_user_login` (two sign-ups racing for one name).
 */
class Username_Generator {

	use Hooker;

	/**
	 * Derive from the email address first, then the phone number.
	 */
	public const MODE_EMAIL = 'email';

	/**
	 * Derive from the phone number first, then the email address.
	 */
	public const MODE_PHONE = 'phone';

	/**
	 * Ignore email and phone; use an opaque unique identifier.
	 */
	public const MODE_GENERATED = 'generated';

	/**
	 * The shortest readable base. Anything shorter is not worth keeping as a
	 * login and falls through to the next source.
	 */
	private const MIN_BASE_LENGTH = 3;

	/**
	 * The longest readable base. WordPress stores `user_login` in 60 characters
	 * and derives `user_nicename` (50) from it; 30 leaves room for a suffix.
	 */
	private const MAX_BASE_LENGTH = 30;

	/**
	 * Random digits for an opaque identifier, before it has to grow.
	 */
	private const GENERATED_DIGITS = 8;

	/**
	 * Draws per identifier length before that length is widened by one digit.
	 */
	private const ATTEMPTS_PER_LENGTH = 5;

	/**
	 * The widest an opaque identifier gets before the hex fallback takes over.
	 */
	private const MAX_GENERATED_DIGITS = 12;

	/**
	 * Digit counts tried, in order, when a readable base is already taken.
	 *
	 * Three draws at each of the first widths keep `john482` short for the
	 * common case, while the later entries absorb a popular base.
	 *
	 * @var int[]
	 */
	private const SUFFIX_DIGITS = array( 3, 3, 3, 4, 4, 4, 5, 5, 6 );

	/**
	 * Local parts that name a role or a mailbox, not a person.
	 *
	 * `info@shop.test` as a login helps nobody and `admin` invites guessing, so
	 * these skip to the next source. Filterable through
	 * `hubu/auth/reserved_usernames`.
	 *
	 * @var string[]
	 */
	private const RESERVED = array(
		'abuse',
		'admin',
		'administrator',
		'billing',
		'contact',
		'help',
		'hello',
		'info',
		'mail',
		'no-reply',
		'noreply',
		'office',
		'postmaster',
		'root',
		'sales',
		'security',
		'support',
		'team',
		'webmaster',
	);

	/**
	 * Existence check, injectable for tests. Receives a login, answers whether
	 * an account already holds it.
	 *
	 * @var Closure(string): bool
	 */
	private Closure $exists;

	/**
	 * Constructor.
	 *
	 * @param Closure(string): bool|null $exists Existence check; defaults to
	 *                                           core's `username_exists()`.
	 */
	public function __construct( ?Closure $exists = null ) {
		$this->exists = $exists ?? static fn( string $login ): bool => false !== username_exists( $login );
	}

	/**
	 * A login for a registration, per the configured strategy.
	 *
	 * @param string|null $email Email address the visitor gave, if any.
	 * @param string|null $phone Phone number the visitor gave, if any.
	 * @return string Non-empty, valid, and not held by any existing account.
	 */
	public function for_registration( ?string $email, ?string $phone ): string {
		$mode = Auth_Common::registration_username_mode();

		if ( self::MODE_GENERATED === $mode ) {
			return $this->generate();
		}

		$email_base = null !== $email ? $this->base_from_email( $email ) : null;
		$phone_base = null !== $phone ? $this->base_from_phone( $phone ) : null;

		$bases = self::MODE_PHONE === $mode
			? array( $phone_base, $email_base )
			: array( $email_base, $phone_base );

		foreach ( $bases as $base ) {
			if ( null === $base ) {
				continue;
			}

			$login = $this->make_unique( $base );

			if ( null !== $login ) {
				return $login;
			}
		}

		return $this->generate();
	}

	/**
	 * A readable base from an email address, or null when nothing usable is left.
	 *
	 * @param string $email Email address.
	 * @return string|null
	 */
	public function base_from_email( string $email ): ?string {
		$at = strrpos( $email, '@' );

		if ( false === $at || 0 === $at ) {
			return null;
		}

		$local = strtolower( substr( $email, 0, $at ) );

		// `john+shop@…` and `john@…` are the same mailbox; the tag is not part of
		// who the person is.
		$plus = strpos( $local, '+' );
		if ( false !== $plus ) {
			$local = substr( $local, 0, $plus );
		}

		$local = (string) preg_replace( '/[^a-z0-9._-]+/', '', $local );
		$local = (string) preg_replace( '/([._-])[._-]+/', '$1', $local );
		$local = trim( $local, '._-' );

		if ( strlen( $local ) > self::MAX_BASE_LENGTH ) {
			$local = trim( substr( $local, 0, self::MAX_BASE_LENGTH ), '._-' );
		}

		if ( strlen( $local ) < self::MIN_BASE_LENGTH || $this->is_reserved( $local ) ) {
			return null;
		}

		return $this->keep_out_of_phone_shape( $local );
	}

	/**
	 * A base from a phone number — its international digits — or null when the
	 * value is not a phone number.
	 *
	 * Digits-only on purpose: this is the one strategy where the visitor asked
	 * for the number as the login. Signing in with it still works, because the
	 * sign-in box resolves a digit string as a phone number and finds the same
	 * account by it.
	 *
	 * @param string $phone Phone number.
	 * @return string|null
	 */
	public function base_from_phone( string $phone ): ?string {
		$number = Phone_Number::try_from( $phone );

		if ( null === $number ) {
			return null;
		}

		$digits = $number->normalized();

		return '' === $digits ? null : substr( $digits, 0, self::MAX_BASE_LENGTH );
	}

	/**
	 * An opaque identifier — `u` plus digits — that no account holds.
	 *
	 * Starts with a letter so the sign-in box does not mistake it for a phone
	 * number, and with a non-zero digit so it reads as an ordinary number.
	 * Collisions redraw; persistent ones widen the identifier; the hex tail is
	 * a last resort that cannot realistically collide.
	 *
	 * @return string
	 */
	public function generate(): string {
		$prefix = $this->prefix();

		for ( $digits = self::GENERATED_DIGITS; $digits <= self::MAX_GENERATED_DIGITS; $digits++ ) {
			for ( $attempt = 0; $attempt < self::ATTEMPTS_PER_LENGTH; $attempt++ ) {
				$candidate = $prefix . (string) random_int( 10 ** ( $digits - 1 ), ( 10 ** $digits ) - 1 );

				if ( $this->is_available( $candidate ) ) {
					return $candidate;
				}
			}
		}

		do {
			$candidate = $prefix . bin2hex( random_bytes( 8 ) );
		} while ( ! $this->is_available( $candidate ) );

		return $candidate;
	}

	/**
	 * The base itself if free, otherwise the base plus random digits, otherwise
	 * null so the caller can try its next source.
	 *
	 * @param string $base Readable base.
	 * @return string|null
	 */
	private function make_unique( string $base ): ?string {
		if ( $this->is_available( $base ) ) {
			return $base;
		}

		foreach ( self::SUFFIX_DIGITS as $digits ) {
			$candidate = $base . str_pad( (string) random_int( 0, ( 10 ** $digits ) - 1 ), $digits, '0', STR_PAD_LEFT );

			if ( $this->is_available( $candidate ) ) {
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * Whether a login may be given to a new account: valid for WordPress, not a
	 * name the site has blocked, and not held by anyone.
	 *
	 * @param string $login Candidate login.
	 * @return bool
	 */
	private function is_available( string $login ): bool {
		if ( '' === $login || strlen( $login ) > 60 || ! validate_username( $login ) ) {
			return false;
		}

		// WordPress core's own filter, so it carries no Hubu prefix.
		$blocked = apply_filters( 'illegal_user_logins', array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$illegal = array_map( 'strtolower', (array) $blocked );

		if ( in_array( strtolower( $login ), $illegal, true ) ) {
			return false;
		}

		return ! ( $this->exists )( $login );
	}

	/**
	 * Whether a local part names a role rather than a person.
	 *
	 * @param string $local Lower-case local part.
	 * @return bool
	 */
	private function is_reserved( string $local ): bool {
		/**
		 * Filters the names that are never derived from an email address.
		 *
		 * @since 1.2.0
		 *
		 * @param string[] $reserved Lower-case local parts to skip.
		 */
		$reserved = $this->do_filter( 'auth/reserved_usernames', self::RESERVED );

		return is_array( $reserved ) && in_array( $local, $reserved, true );
	}

	/**
	 * Prefix a base that the sign-in box would read as a phone number.
	 *
	 * @param string $base Readable base.
	 * @return string
	 */
	private function keep_out_of_phone_shape( string $base ): string {
		return 1 === preg_match( Phone_Number::PATTERN, $base ) ? $this->prefix() . $base : $base;
	}

	/**
	 * The letter(s) an opaque or phone-shaped login starts with.
	 *
	 * @return string
	 */
	private function prefix(): string {
		/**
		 * Filters the prefix of a system-generated username.
		 *
		 * Keep it non-empty and starting with a letter: an all-digit login is
		 * read as a phone number by the sign-in box and could not be used there.
		 *
		 * @since 1.2.0
		 *
		 * @param string $prefix Default `u`.
		 */
		$prefix = $this->do_filter( 'auth/generated_username_prefix', 'u' );
		$prefix = is_string( $prefix ) ? strtolower( (string) preg_replace( '/[^a-zA-Z0-9._-]/', '', $prefix ) ) : '';

		// A leading digit would put the name back in the phone-number shape.
		if ( '' === $prefix || ! ctype_alpha( $prefix[0] ) ) {
			$prefix = 'u' . $prefix;
		}

		return $prefix;
	}
}

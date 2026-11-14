<?php
/**
 * Account_Status — whether an account may sign in at all.
 *
 * ADR-0004 decision 7. The module has always had a place for this question:
 * `can_user_login()` and its `hubu/auth/can_user_login` filter. What it did
 * not have was an answer, and it was never asked -- finding A-16, closed in
 * Phase 6, which made the guard fire with a default of "allowed".
 *
 * This is the default it was waiting for.
 *
 * WHY ABSENCE MEANS ACTIVE, AND WHY THAT IS THE WHOLE DESIGN
 *
 * Every existing account has no status meta. If absence meant anything other
 * than `active`, switching this on would lock every user out of every site on
 * upgrade -- which is exactly the trap the guard's ORIGINAL built-in check
 * was: `! is_user_logged_in() && ! user_can( $user, 'read' )`, which refuses
 * any account without the `read` capability. Phase 6 removed that rather than
 * enabling it, precisely so this could land without a lockout.
 *
 * So: only an explicit `locked` value locks anything, and nothing writes one
 * except a deliberate admin action.
 *
 * WHY NOT A PHP ENUM
 *
 * Same reason as `Auth_Method`. A closed set would mean a third party's
 * `suspended` or `pending_review` could not be expressed, and the veto filter
 * exists so a site CAN have its own states. `of()` validates the shape and
 * `is_locked()` is the only question the login flow asks -- anything that is
 * not `active` is refused, so an unknown state fails closed.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Domain
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Domain;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate the rejected value — the id or
 * key the caller actually passed — for whoever reads the log or the stack
 * trace. They are thrown, never echoed, so there is nothing to escape
 * against. This layer is deliberately WordPress-free — there
 * is no esc_html() to reach for, which is what lets the unit suite exercise it
 * with no WordPress runtime loaded.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled. This file
 * contains no echo or print at all.
 *
 * Same reasoning, and same annotation, as Core\Identity\Phone_Number.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * One account's ability to sign in.
 */
final class Account_Status {

	/**
	 * The account may sign in. The default, and what absence means.
	 */
	public const ACTIVE = 'active';

	/**
	 * The account may not sign in. Only ever written by an admin action.
	 */
	public const LOCKED = 'locked';

	/**
	 * A new account that must prove its email address or phone number before
	 * it may sign in. Written by Pro's registration verification and cleared
	 * by it once the codes come back; like any non-`active` value it is
	 * refused by the login guard, so Free needs no other rule for it.
	 *
	 * @since 1.2.0
	 */
	public const PENDING_VERIFICATION = 'pending_verification';

	/**
	 * The status value.
	 *
	 * @var string
	 */
	private string $value;

	/**
	 * Private: every instance comes from a named factory, so the validation
	 * below cannot be skipped.
	 *
	 * @param string $value The status.
	 */
	private function __construct( string $value ) {
		$this->value = $value;
	}

	/**
	 * Build a status from a stored value.
	 *
	 * @param string $value The status. Lowercase letters, digits, `_`, `-`.
	 * @return self
	 *
	 * @throws InvalidArgumentException If the value is not a usable key.
	 */
	public static function of( string $value ): self {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $value ) ) {
			throw new InvalidArgumentException(
				sprintf( 'An account status must be a lowercase machine key; got "%s".', $value )
			);
		}

		return new self( $value );
	}

	/**
	 * The status a stored meta value means.
	 *
	 * The ONLY place absence is interpreted, and it interprets it as active.
	 * An unrecognised value is kept rather than coerced, so a site with its own
	 * states keeps them -- and since anything that is not `active` is refused,
	 * an unknown value fails closed rather than open.
	 *
	 * @param mixed $stored Whatever was in the meta field.
	 * @return self
	 */
	public static function from_meta( $stored ): self {
		if ( ! is_string( $stored ) || '' === trim( $stored ) ) {
			return self::active();
		}

		$value = strtolower( trim( $stored ) );

		return preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $value ) ? new self( $value ) : self::locked();
	}

	/**
	 * The default.
	 *
	 * @return self
	 */
	public static function active(): self {
		return new self( self::ACTIVE );
	}

	/**
	 * Locked out.
	 *
	 * @return self
	 */
	public static function locked(): self {
		return new self( self::LOCKED );
	}

	/**
	 * The stored value.
	 *
	 * @return string
	 */
	public function value(): string {
		return $this->value;
	}

	/**
	 * Whether this account may sign in.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return self::ACTIVE === $this->value;
	}

	/**
	 * Whether this account is barred.
	 *
	 * Anything that is not `active`, so a state nobody here has heard of is
	 * treated as a bar rather than waved through. A site adding
	 * `pending_review` gets the safe reading without changing this class.
	 *
	 * @return bool
	 */
	public function is_locked(): bool {
		return ! $this->is_active();
	}

	/**
	 * Whether this is the same status.
	 *
	 * @param self $other The status to compare with.
	 * @return bool
	 */
	public function equals( self $other ): bool {
		return $this->value === $other->value;
	}
}

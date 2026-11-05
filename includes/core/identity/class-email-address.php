<?php
/**
 * Email address value object.
 *
 * One definition of "this is a usable email address". The check itself was
 * written out as a bare `is_email()` in nineteen production files across auth,
 * panel and notification, each deciding for itself what to do when the answer
 * was no — return false, return null, return a `Response`, or carry on with the
 * value anyway. The check is not the problem; the nineteen independent answers
 * to "and then what?" are.
 *
 * So the decision is made once, here, and offered in exactly two flavours:
 *
 * - {@see self::from()}     — invalid input is a bug; throw.
 * - {@see self::try_from()} — invalid input is expected; return null.
 *
 * A migrated call site therefore STATES which semantics it wants, in code,
 * instead of inheriting whichever `??`/`!` happened to be typed there.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Identity
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Core\Identity;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate internal values (a column
 * name, a class name, a version string) for whoever reads the log or the
 * stack trace. They are never echoed to a browser, so there is nothing to
 * escape against — and esc_html() is not available to reach for here: this
 * layer is deliberately WordPress-free, which is what lets tests/bootstrap.php
 * exercise it with no WordPress runtime loaded at all.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Email_Address class.
 */
final class Email_Address {

	/**
	 * Constructor. Private: an instance may only come from a named factory, so
	 * an unvalidated address cannot exist.
	 *
	 * @param string $value The address, trimmed, exactly as the user typed it.
	 */
	private function __construct( private string $value ) {
	}

	/**
	 * Build from an address that MUST be valid.
	 *
	 * Use this where an invalid address means the calling code is wrong — a
	 * value that was already validated upstream, or one this class itself
	 * produced. Anywhere the address arrives from a form, a REST payload or the
	 * database, use {@see self::try_from()} instead.
	 *
	 * @param mixed $value Candidate address. Accepts `mixed` deliberately:
	 *                     call sites hold raw `$_POST`/meta values, and pushing
	 *                     the type check in here is the point of the class.
	 * @return self
	 * @throws InvalidArgumentException When `$value` is not a usable address.
	 */
	public static function from( $value ): self {
		if ( ! is_string( $value ) ) {
			throw new InvalidArgumentException( 'An email address must be a string.' );
		}

		$trimmed = trim( $value );

		if ( '' === $trimmed ) {
			throw new InvalidArgumentException( 'An email address cannot be empty.' );
		}

		// The one production call to is_email(); locked by
		// tests/unit/class-identity-vo-lock-test.php.
		if ( ! is_email( $trimmed ) ) {
			throw new InvalidArgumentException( sprintf( '"%s" is not a valid email address.', $trimmed ) );
		}

		return new self( $trimmed );
	}

	/**
	 * Build from an address that MAY be invalid, returning null when it is.
	 *
	 * Implemented on top of {@see self::from()} rather than beside it, so the
	 * two factories can never disagree about what "valid" means.
	 *
	 * @param mixed $value Candidate address.
	 * @return self|null Null when `$value` is not a usable address.
	 */
	public static function try_from( $value ): ?self {
		try {
			return self::from( $value );
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * The address as the user typed it, minus surrounding whitespace.
	 *
	 * Deliberately explicit: this class has no `__toString()`, so no meta
	 * write, SQL parameter or mail header can pick up an address by accident.
	 *
	 * @return string
	 */
	public function value(): string {
		return $this->value;
	}

	/**
	 * The address folded to lower case — the form {@see self::equals()}
	 * compares, and the form to key a cache or an index on.
	 *
	 * Only the address is folded, not stored: RFC 5321 leaves local-part case
	 * significant, and WordPress preserves what the user typed, so `value()`
	 * stays authoritative for anything user-visible.
	 *
	 * @return string
	 */
	public function normalized(): string {
		return strtolower( $this->value );
	}

	/**
	 * Value equality, comparing normalised addresses.
	 *
	 * @param self $other Address to compare against.
	 * @return bool
	 */
	public function equals( self $other ): bool {
		return $this->normalized() === $other->normalized();
	}
}

<?php
/**
 * Recipient value object.
 *
 * A notification target that may be a WordPress user, a bare email address, a
 * phone number, or an opaque "raw" address (a device token, webhook slug, …)
 * a channel knows how to interpret on its own. Storage is a single
 * `type:value` string so a `Delivery_Record` row can carry any of the four
 * shapes in one column and round-trip losslessly.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain\Value_Objects
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain\Value_Objects;

use Hubu\Core\Identity\Phone_Number;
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
 * Recipient class.
 */
final class Recipient {

	public const TYPE_USER  = 'user';
	public const TYPE_EMAIL = 'email';
	public const TYPE_PHONE = 'phone';
	public const TYPE_RAW   = 'raw';

	/** Every recognised storage prefix, used to decide when from_storage() must fall back to raw. */
	private const KNOWN_TYPES = array( self::TYPE_USER, self::TYPE_EMAIL, self::TYPE_PHONE, self::TYPE_RAW );

	/** A whole numeric string (optionally signed) is treated as a user id candidate. */
	private const NUMERIC_PATTERN = '/^-?\d+$/';

	/**
	 * Loose phone shape: a leading digit (optional `+`), then five or more
	 * digits/space/paren/dash.
	 *
	 * Bound to `Phone_Number::PATTERN` rather than restated, so this classifier
	 * and every other phone-handling site in either plugin can never disagree
	 * about what a phone number looks like. A class constant is a compile-time
	 * value — no WordPress call is added, so this layer stays WP-free.
	 */
	private const PHONE_PATTERN = Phone_Number::PATTERN;

	/**
	 * Constructor. Private — build through a named factory so no invalid
	 * type/value combination can ever be constructed.
	 *
	 * @param string   $type    One of the TYPE_* constants.
	 * @param string   $value   Recipient value, in its type's own shape.
	 * @param int|null $user_id Set only when `$type` is TYPE_USER.
	 */
	private function __construct(
		private string $type,
		private string $value,
		private ?int $user_id = null
	) {
	}

	/**
	 * A WordPress user, addressed by id.
	 *
	 * @param int $user_id User ID.
	 * @return self
	 */
	public static function user( int $user_id ): self {
		if ( $user_id <= 0 ) {
			throw new InvalidArgumentException( 'Recipient user id must be a positive integer.' );
		}

		return new self( self::TYPE_USER, (string) $user_id, $user_id );
	}

	/**
	 * A bare email address.
	 *
	 * @param string $email Email address.
	 * @return self
	 */
	public static function email( string $email ): self {
		$email = trim( $email );

		if ( '' === $email ) {
			throw new InvalidArgumentException( 'Recipient email cannot be empty.' );
		}

		return new self( self::TYPE_EMAIL, $email );
	}

	/**
	 * A phone number.
	 *
	 * @param string $phone Phone number, in whatever shape the caller has it.
	 * @return self
	 */
	public static function phone( string $phone ): self {
		$phone = trim( $phone );

		if ( '' === $phone ) {
			throw new InvalidArgumentException( 'Recipient phone cannot be empty.' );
		}

		return new self( self::TYPE_PHONE, $phone );
	}

	/**
	 * An opaque address a channel interprets on its own (device token, webhook
	 * slug, …).
	 *
	 * @param string $value Opaque value.
	 * @return self
	 */
	public static function raw( string $value ): self {
		$value = trim( $value );

		if ( '' === $value ) {
			throw new InvalidArgumentException( 'Recipient raw value cannot be empty.' );
		}

		return new self( self::TYPE_RAW, $value );
	}

	/**
	 * Classify an untyped value into the right kind of Recipient.
	 *
	 * Classification order matters: an int or a whole numeric string is always
	 * a user id, even if it happens to also look like a phone number — callers
	 * that mean "phone number" for an all-digit value must call
	 * {@see self::phone()} directly rather than routing it through here.
	 *
	 * @param string|int $value Untyped recipient value.
	 * @return self
	 */
	public static function from_mixed( $value ): self {
		if ( is_int( $value ) ) {
			return self::user( $value );
		}

		if ( ! is_string( $value ) ) {
			throw new InvalidArgumentException( 'Recipient value must be a string or an int.' );
		}

		$trimmed = trim( $value );

		if ( '' === $trimmed ) {
			throw new InvalidArgumentException( 'Recipient value cannot be empty.' );
		}

		if ( preg_match( self::NUMERIC_PATTERN, $trimmed ) ) {
			return self::user( (int) $trimmed );
		}

		if ( false !== strpos( $trimmed, '@' ) ) {
			return self::email( $trimmed );
		}

		if ( preg_match( self::PHONE_PATTERN, $trimmed ) ) {
			return self::phone( $trimmed );
		}

		return self::raw( $trimmed );
	}

	/**
	 * Rebuild from a `type:value` storage string.
	 *
	 * A string with no recognised `type:` prefix is treated as raw in its
	 * entirety, so an address written before the raw type existed (or one that
	 * simply contains no colon) still round-trips instead of throwing. A
	 * recognised prefix with nothing after the colon is always malformed.
	 *
	 * @param string $stored Storage-format string.
	 * @return self
	 */
	public static function from_storage( string $stored ): self {
		if ( '' === trim( $stored ) ) {
			throw new InvalidArgumentException( 'Recipient storage value cannot be empty.' );
		}

		$pos = strpos( $stored, ':' );

		if ( false === $pos ) {
			return self::raw( $stored );
		}

		$prefix    = substr( $stored, 0, $pos );
		$remainder = substr( $stored, $pos + 1 );

		if ( ! in_array( $prefix, self::KNOWN_TYPES, true ) ) {
			return self::raw( $stored );
		}

		if ( '' === $remainder ) {
			throw new InvalidArgumentException( sprintf( 'Recipient storage value for type "%s" is empty.', $prefix ) );
		}

		switch ( $prefix ) {
			case self::TYPE_USER:
				return self::user( (int) $remainder );
			case self::TYPE_EMAIL:
				return self::email( $remainder );
			case self::TYPE_PHONE:
				return self::phone( $remainder );
			default:
				return self::raw( $remainder );
		}
	}

	/**
	 * Serialise to the `type:value` string a single DB column can hold.
	 *
	 * @return string
	 */
	public function to_storage(): string {
		return $this->type . ':' . $this->value;
	}

	/**
	 * One of the TYPE_* constants.
	 *
	 * @return string
	 */
	public function type(): string {
		return $this->type;
	}

	/**
	 * Recipient value, in its type's own shape.
	 *
	 * @return string
	 */
	public function value(): string {
		return $this->value;
	}

	/**
	 * The WordPress user id, when this recipient is a user.
	 *
	 * @return int|null
	 */
	public function user_id(): ?int {
		return $this->user_id;
	}

	/**
	 * Whether this recipient addresses a WordPress user.
	 *
	 * @return bool
	 */
	public function is_user(): bool {
		return self::TYPE_USER === $this->type;
	}

	/**
	 * Value equality: same type, same value.
	 *
	 * @param self $other Recipient to compare against.
	 * @return bool
	 */
	public function equals( self $other ): bool {
		return $this->type === $other->type && $this->value === $other->value;
	}
}

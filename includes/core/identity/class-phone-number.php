<?php
/**
 * Phone number value object.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Identity
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Core\Identity;

use Hubu\Core\User_Meta_Keys;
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
 * Phone_Number class.
 *
 * A phone number reaches Hubu in three parts, because that is what the
 * international-telephone widget posts: `full` (`+989121234567`), `main` (the
 * national number, `9121234567`) and `country` (the dial code, `98`). All three
 * are stored, under `User_Meta_Keys::phone()` and its `_main`/`_country`
 * companions, because a login may be attempted with either the full number or
 * the national one.
 *
 * That three-key decomposition used to be written out at three separate call
 * sites, which gave three different answers to the same question — what happens
 * when the input is incomplete:
 *
 * - `class-auth-form.php`        read `$value['full']` unguarded: a PHP notice,
 *                                then a null written to user meta.
 * - `dto/class-register-request.php` used `$value['full'] ?? ''`: three empty
 *                                strings written.
 * - `panel/.../class-profile-service.php` guarded on `full` and wrote nothing —
 *                                but then read `$value['main']` unguarded.
 *
 * None of those is wrong on its own. They simply disagree, and disagreement
 * between copies is the exact shape that let `up_phone` and `hubu_phone` drift
 * apart and silently kill password-reset-by-SMS for months.
 *
 * So the decomposition lives here, once, with one answer: a phone number IS its
 * `full` form. If `full` is absent or malformed there is no phone number, the
 * factory says so, and the caller decides — {@see self::from()} throws,
 * {@see self::try_from()} returns null. `main` and `country` are companions:
 * carried when present, empty when not, never a reason to reject a number the
 * user did give us. (Rejecting a whole number because a legacy `country` value
 * looks odd would lose the number; that trade is deliberate.)
 *
 * "No phone number" is not the same as "no input". A profile form can also be
 * SUBMITTED EMPTY, which means clear the number — a different instruction from
 * "I typed something you could not parse", and the only one of the two that may
 * touch a stored value. {@see self::input_is_blank()} tells those apart and
 * {@see self::cleared_meta()} expresses the clear, so the update path does not
 * have to re-derive either.
 *
 * CANONICAL STORAGE FORM — the one rule this class must not break. The three
 * parts come from intl-tel-input, via `assets/front/src/hubu.js`, and are
 * stored exactly as that library produced them:
 *
 * - `full`    `iti.getNumber()` — E.164, e.g. `+989121234567`.
 * - `country` `getSelectedCountry().dialCode` — e.g. `98`, no `+`.
 * - `main`    `full` with `+{dialCode}` removed — the national significant
 *             number, e.g. `9121234567`.
 *
 * Hubu supports numbers from every country, and **only the library knows where
 * a given country's dial code ends and what its national significant number
 * legitimately looks like.** So this class does not reinterpret its output. In
 * particular it does NOT strip leading zeros from `main`: an Italian number is
 * `+39 06…`, where the `0` is part of the national significant number and not
 * a trunk prefix, and stripping it would silently corrupt the stored value for
 * every country like it. It also never re-derives `main` from `full` itself,
 * for the same reason — a fixed dial-code length is an assumption no caller
 * here is entitled to make.
 *
 * NOTHING IS LOOKED UP BY `main`. A national significant number is unique only
 * WITHIN a country, so on a plugin that supports every country it is not an
 * identity: `+1 555 0100` and `+44 555 0100` both reduce to `5550100`. Only
 * {@see self::full()} identifies an account, because E.164 carries the country
 * with it and is unique worldwide. `main` and `country` are stored because the
 * widget produces them and consumers display and dial them — never to be
 * searched on.
 *
 * Round-trips losslessly and byte-identically: `from( $posted )` →
 * `to_meta()` → `from_meta()` returns an equal object with the same three
 * parts, whatever country they came from.
 */
/**
 * Phone_Number class.
 */
final class Phone_Number {

	/**
	 * THE phone-number shape: an optional `+`, a digit, then five or more
	 * digits or formatting characters.
	 *
	 * Public so `Hubu\Notification\Domain\Value_Objects\Recipient` can bind its
	 * own classification constant to it at compile time. The notification
	 * domain layer must stay free of WordPress calls, and this constant is a
	 * plain string — no autoloaded behaviour, no `apply_filters()` — so reusing
	 * it costs the domain nothing while removing the last second copy of the
	 * pattern.
	 *
	 * @var string
	 */
	public const PATTERN = '/^\+?[0-9][0-9 ()\-]{5,}$/';

	/** Input-array key holding the full international number. */
	public const PART_FULL = 'full';

	/** Input-array key holding the national number. */
	public const PART_MAIN = 'main';

	/** Input-array key holding the country dial code. */
	public const PART_COUNTRY = 'country';

	/**
	 * Constructor. Private: an instance may only come from a named factory, so
	 * a number without a usable `full` form cannot exist.
	 *
	 * @param string $full    Full international number.
	 * @param string $main    National number, or '' when unknown.
	 * @param string $country Country dial code, or '' when unknown.
	 */
	private function __construct(
		private string $full,
		private string $main,
		private string $country
	) {
	}

	/**
	 * Build from a number that MUST be usable.
	 *
	 * Accepts either the three-part array the phone widget posts, or a bare
	 * string holding just the full number (the shape a form without the widget
	 * submits, and the shape stored under the phone meta key). Extra array keys
	 * are ignored.
	 *
	 * Use this where an unusable number means the calling code is wrong.
	 * Anywhere the number arrives from a form, a REST payload or user meta, use
	 * {@see self::try_from()} instead.
	 *
	 * @param mixed $value Three-part array, or a string holding `full`.
	 * @return self
	 * @throws InvalidArgumentException When no usable `full` number is present.
	 */
	public static function from( $value ): self {
		if ( is_string( $value ) ) {
			return self::from_parts( $value, '', '' );
		}

		if ( ! is_array( $value ) ) {
			throw new InvalidArgumentException( 'A phone number must be a string or a three-part array.' );
		}

		return self::from_parts(
			$value[ self::PART_FULL ] ?? null,
			$value[ self::PART_MAIN ] ?? '',
			$value[ self::PART_COUNTRY ] ?? ''
		);
	}

	/**
	 * Build from a number that MAY be unusable, returning null when it is.
	 *
	 * Implemented on top of {@see self::from()}, so the two factories can never
	 * disagree about what "usable" means.
	 *
	 * @param mixed $value Three-part array, or a string holding `full`.
	 * @return self|null Null when no usable `full` number is present.
	 */
	public static function try_from( $value ): ?self {
		try {
			return self::from( $value );
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * Build from the user-meta array this object writes.
	 *
	 * The inverse of {@see self::to_meta()}, and the reason the decomposition
	 * is worth having in one place: the keys are resolved through
	 * `User_Meta_Keys`, so a site that filters the phone meta key round-trips
	 * under its own key family rather than half under each.
	 *
	 * @param array<string, mixed> $meta Meta array keyed as `to_meta()` writes.
	 * @return self
	 * @throws InvalidArgumentException When no usable `full` number is present.
	 */
	public static function from_meta( array $meta ): self {
		return self::from_parts(
			$meta[ User_Meta_Keys::phone() ] ?? null,
			$meta[ User_Meta_Keys::phone_main() ] ?? '',
			$meta[ User_Meta_Keys::phone_country() ] ?? ''
		);
	}

	/**
	 * Lenient counterpart of {@see self::from_meta()}.
	 *
	 * @param array<string, mixed> $meta Meta array keyed as `to_meta()` writes.
	 * @return self|null Null when no usable `full` number is present.
	 */
	public static function try_from_meta( array $meta ): ?self {
		try {
			return self::from_meta( $meta );
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * Build from the three parts, named.
	 *
	 * @param mixed $full    Full international number.
	 * @param mixed $main    National number; '' when unknown.
	 * @param mixed $country Country dial code; '' when unknown.
	 * @return self
	 * @throws InvalidArgumentException When `$full` is not a usable number.
	 */
	public static function from_parts( $full, $main = '', $country = '' ): self {
		if ( ! is_string( $full ) ) {
			throw new InvalidArgumentException( 'A phone number\'s full form must be a string.' );
		}

		$full = trim( $full );

		if ( '' === $full ) {
			throw new InvalidArgumentException( 'A phone number cannot be empty.' );
		}

		if ( 1 !== preg_match( self::PATTERN, $full ) ) {
			throw new InvalidArgumentException( sprintf( '"%s" is not a valid phone number.', $full ) );
		}

		return new self( self::canonical( $full ), self::national_part( $main ), self::dial_code_part( $country ) );
	}

	/**
	 * Whether a posted phone value means "there is nothing here" rather than
	 * "I typed something you could not parse".
	 *
	 * The distinction is the whole difference between a create path and an
	 * update path. On registration, absent and empty are the same thing — no
	 * number for a new user either way. On a profile save they are opposites:
	 * an empty submission is the user CLEARING their number and must reach the
	 * stored value, while an unparseable one must leave it alone. Deciding that
	 * by hand at the call site is what this class exists to prevent, so it is
	 * decided here.
	 *
	 * Blank means: no value at all, a string that trims to nothing, or an array
	 * whose three parts all trim to nothing. Content in ANY part — even content
	 * that cannot be parsed — is not blank.
	 *
	 * @param mixed $value Posted phone value.
	 * @return bool
	 */
	public static function input_is_blank( $value ): bool {
		if ( null === $value ) {
			return true;
		}

		if ( is_string( $value ) ) {
			return '' === trim( $value );
		}

		if ( ! is_array( $value ) ) {
			return false;
		}

		foreach ( array( self::PART_FULL, self::PART_MAIN, self::PART_COUNTRY ) as $part ) {
			if ( '' !== self::companion( $value[ $part ] ?? '' ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * The three-key user-meta array that CLEARS a stored phone number.
	 *
	 * The inverse of {@see self::to_meta()}, and the reason it is here rather
	 * than spelled out at the one update path that needs it: the panel's
	 * meta writer reads `''` as "delete this key", so clearing the number means
	 * writing `''` to the whole key family. Omitting the keys instead leaves the
	 * old number on the account — which is exactly the regression that made
	 * this method necessary.
	 *
	 * @return array<string, string>
	 */
	public static function cleared_meta(): array {
		return array(
			User_Meta_Keys::phone()         => '',
			User_Meta_Keys::phone_main()    => '',
			User_Meta_Keys::phone_country() => '',
		);
	}

	/**
	 * The three-key user-meta array the storage layer writes.
	 *
	 * Always all three keys. An absent companion is written as '' rather than
	 * omitted on purpose: leaving the previous number's `_main`/`_country`
	 * standing beside a new `full` would let a login by national number resolve
	 * to the number the user just replaced.
	 *
	 * Each part is written exactly as intl-tel-input produced it — see the
	 * class docblock on why this class must not "improve" the library's output.
	 *
	 * @return array<string, string>
	 */
	public function to_meta(): array {
		return array(
			User_Meta_Keys::phone()         => $this->full,
			User_Meta_Keys::phone_main()    => $this->main,
			User_Meta_Keys::phone_country() => $this->country,
		);
	}

	/**
	 * The three-part array, keyed as the phone widget posts it. The inverse of
	 * {@see self::from()}.
	 *
	 * @return array<string, string>
	 */
	public function to_parts(): array {
		return array(
			self::PART_FULL    => $this->full,
			self::PART_MAIN    => $this->main,
			self::PART_COUNTRY => $this->country,
		);
	}

	/**
	 * The full international number. Explicit by design — no `__toString()`.
	 *
	 * @return string
	 */
	public function full(): string {
		return $this->full;
	}

	/**
	 * The national significant number exactly as intl-tel-input produced it,
	 * or '' when the input did not carry one.
	 *
	 * Not reinterpreted, and specifically not stripped of leading zeros: for
	 * an Italian number (`+39 06…`) that zero is part of the national
	 * significant number. This is the value `to_meta()` writes to the `_main`
	 * key, byte for byte.
	 *
	 * NOT AN IDENTITY, so never a lookup key — see the class docblock. Use
	 * {@see self::full()} to find an account.
	 *
	 * @return string
	 */
	public function main(): string {
		return $this->main;
	}

	/**
	 * The country dial code, or '' when the input did not carry one.
	 *
	 * @return string
	 */
	public function country(): string {
		return $this->country;
	}

	/**
	 * The full number reduced to its digits — the form {@see self::equals()}
	 * compares, so `+98 912 123 4567` and `+989121234567` are one number.
	 *
	 * @return string
	 */
	public function normalized(): string {
		return (string) preg_replace( '/\D/', '', $this->full );
	}

	/**
	 * Value equality, comparing normalised full numbers.
	 *
	 * The companions are derived from `full` and may simply be unknown on one
	 * side, so they are deliberately not part of identity.
	 *
	 * @param self $other Number to compare against.
	 * @return bool
	 */
	public function equals( self $other ): bool {
		return $this->normalized() === $other->normalized();
	}

	/**
	 * A companion part, trimmed. Anything that is not a string — an array from
	 * a malformed payload, a null from an absent key — is "unknown", not a
	 * reason to reject the number the user did give us.
	 *
	 * @param mixed $value Candidate companion value.
	 * @return string
	 */
	private static function companion( $value ): string {
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * The `main` companion, reduced to what a phone number can contain.
	 *
	 * AUDIT FA-12. The companions arrive from the sign-up form -- an
	 * unauthenticated request -- and are stored as user meta. They were only
	 * trimmed, so `phone[main]=<svg onload=…>` was stored verbatim, waiting
	 * for any screen that printed it unescaped. The widget only ever produces
	 * digits here; the characters `PATTERN` allows in a number (spaces,
	 * parentheses, hyphens, `+`) are kept so an older stored value reads back
	 * unchanged, and anything else is dropped.
	 *
	 * @param mixed $value Candidate companion value.
	 * @return string
	 */
	private static function national_part( $value ): string {
		return trim( (string) preg_replace( '/[^0-9 ()+\-]/', '', self::companion( $value ) ) );
	}

	/**
	 * The `country` companion: a dial code, digits only, at most four of them.
	 *
	 * Every reader treats it as digits already (`Phone_Uniqueness`, Pro's
	 * send guard); a value that cannot be a dial code is unknown, not a
	 * reason to reject the number (audit FA-12).
	 *
	 * @param mixed $value Candidate companion value.
	 * @return string
	 */
	private static function dial_code_part( $value ): string {
		$digits = (string) preg_replace( '/\D/', '', self::companion( $value ) );

		return strlen( $digits ) <= 4 ? $digits : '';
	}

	/**
	 * The E.164 form of a `full` number: `+` and digits, nothing else.
	 *
	 * FINDING N-42, and it is this class's OWN documented invariant being
	 * enforced rather than a new rule. The docblock calls `full` "E.164, e.g.
	 * `+989121234567`" and calls that the one rule the class must not break --
	 * but `PATTERN` accepts spaces, parentheses and hyphens, so the factory
	 * admitted values into the canonical slot that were not canonical.
	 *
	 * The cost of that was silent and severe. `find_by_phone()` searches the
	 * stored `full` STRING, so two spellings of one number did not match each
	 * other:
	 *
	 *     stored +44 7700 900123   submitted +447700900123   ->  not found
	 *     stored +44-7700-900123   submitted +447700900123   ->  not found
	 *
	 * Which is to say: an administrator repairing a number by hand on the
	 * user-edit screen (ADR-0004 decision 8) could produce a number the login
	 * lookup cannot find. That is the `up_phone`/`hubu_phone` failure again --
	 * one writer disagreeing with the reader -- and the screen exists to
	 * prevent exactly it.
	 *
	 * The class already knew better than its own storage: `equals()` compares
	 * `normalized()`, so the VO has always considered the two spellings the
	 * same number while the lookup considered them different.
	 *
	 * This is NOT the "do not reinterpret the library's output" rule being
	 * broken. That rule is about `main` and `country` -- leading zeros, and
	 * where a country's dial code ends -- and neither is touched here.
	 * `iti.getNumber()` already returns E.164, so for every value the widget
	 * produces this is a no-op and the byte-identical round trip holds. It
	 * changes only hand-typed and legacy input, which was violating the
	 * documented form.
	 *
	 * A LEADING `+` IS PRESERVED AS FOUND, never added. `PATTERN` accepts a
	 * number without one, and `09120000002` -- an Iranian national form, and a
	 * real stored value on migrated sites -- is not made into E.164 by
	 * prefixing a `+`: no country's dial code begins with a zero, so
	 * `+09120000002` is a number that cannot exist. Fabricating one would
	 * unfind every such account instead of the none this fixes. Whether a
	 * bare number carries a country code is a question only the library can
	 * answer, and it is not being asked here.
	 *
	 * @param string $full The validated `full` value.
	 * @return string
	 */
	private static function canonical( string $full ): string {
		$digits = (string) preg_replace( '/\D/', '', $full );

		return 0 === strpos( $full, '+' ) ? '+' . $digits : $digits;
	}
}

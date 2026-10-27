<?php
/**
 * Auth_Method — the name of one way to prove who you are.
 *
 * An enum-like value object rather than an actual `enum`, and the distinction
 * is the whole point. A PHP enum is a closed set: adding `webauthn` to it
 * would be an edit to Free's core, which is exactly the cost this refactor
 * exists to remove. A value object with a validating factory is open — Pro
 * names `otp`, and a fourth method names itself — while still being a real
 * type, so a method id cannot be confused with a username or a mode string
 * by the type system.
 *
 * Free names only what Free implements. `otp` is Pro's word and is declared
 * by `Otp_Verifier`; nothing here knows it exists.
 *
 * @since      1.2.0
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
 * against. The only WordPress function this file touches is
 * __() for a human-readable label; the exception messages themselves are plain
 * sprintf() over an internal identifier.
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
 * One authentication method, identified by a stable machine id.
 */
final class Auth_Method {

	/**
	 * Free's own method: a password checked against the WordPress user table.
	 */
	public const PASSWORD = 'password';

	/**
	 * Signed in because the account was just created.
	 *
	 * Not a credential verifier and never registered as one -- nothing can be
	 * "logged in with registration" on a later request. It exists because
	 * registration auto-login issues a real session and the issuer records how
	 * every session was obtained, and recording that one as `password` would
	 * be a plain lie to any listener that reads it. Creating the account is
	 * the proof of identity here.
	 */
	public const REGISTRATION = 'registration';

	/**
	 * The machine id. Stable, lowercase, safe in a JSON key and a hook name.
	 *
	 * @var string
	 */
	private string $id;

	/**
	 * Human-readable label, already translated by whoever built this.
	 *
	 * Not translated in here: a Domain object has no business calling `__()`,
	 * and the caller knows its own text domain — Pro's label belongs to
	 * `hubu-panel-pro`, not to `hubu`.
	 *
	 * @var string
	 */
	private string $label;

	/**
	 * Private: every instance comes from a named factory, so the validation
	 * below cannot be skipped.
	 *
	 * @param string $id    Machine id.
	 * @param string $label Translated label.
	 */
	private function __construct( string $id, string $label ) {
		$this->id    = $id;
		$this->label = $label;
	}

	/**
	 * Build a method with any id.
	 *
	 * This is the extension point: Pro calls it, and so would a plugin adding
	 * a magic link. The id is constrained because it travels into hook names
	 * (`hubu/auth/verifier/{id}`) and into the response envelope, so an id
	 * containing a slash or a space would produce a hook nobody can target
	 * and a payload key nobody can read.
	 *
	 * @param string $id    Machine id: lowercase letters, digits, `_` and `-`.
	 * @param string $label Translated, human-readable label.
	 * @return self
	 *
	 * @throws InvalidArgumentException If the id is not a usable machine key.
	 */
	public static function of( string $id, string $label = '' ): self {
		if ( ! preg_match( '/^[a-z0-9][a-z0-9_-]*$/', $id ) ) {
			throw new InvalidArgumentException(
				sprintf(
					'An auth method id must be lowercase alphanumeric with underscores or dashes; got "%s".',
					$id
				)
			);
		}

		return new self( $id, '' !== $label ? $label : $id );
	}

	/**
	 * Free's password method.
	 *
	 * @param string $label Optional translated label.
	 * @return self
	 */
	public static function password( string $label = '' ): self {
		return self::of( self::PASSWORD, $label );
	}

	/**
	 * The pseudo-method recorded for a registration auto-login.
	 *
	 * @param string $label Optional translated label.
	 * @return self
	 */
	public static function registration( string $label = '' ): self {
		return self::of( self::REGISTRATION, $label );
	}

	/**
	 * The machine id.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * The human-readable label.
	 *
	 * @return string
	 */
	public function label(): string {
		return $this->label;
	}

	/**
	 * Compare against a raw id.
	 *
	 * Kept so call sites can ask `$method->is( Auth_Method::PASSWORD )`
	 * instead of reaching for `id()` and comparing strings by hand, which is
	 * where a stray `==` or a case difference would creep in.
	 *
	 * @param string $id Machine id to compare.
	 * @return bool
	 */
	public function is( string $id ): bool {
		return $this->id === $id;
	}

	/**
	 * Value equality: two methods are the same method if their ids match.
	 *
	 * The label is presentation and deliberately excluded — the same method
	 * relabelled by a filter is still the same method.
	 *
	 * @param self $other The method to compare with.
	 * @return bool
	 */
	public function equals( self $other ): bool {
		return $this->id === $other->id;
	}

	/**
	 * The id, for string interpolation into hook names and log lines.
	 *
	 * @return string
	 */
	public function __toString(): string {
		return $this->id;
	}
}

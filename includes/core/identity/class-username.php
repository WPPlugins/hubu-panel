<?php
/**
 * Username value object.
 *
 * One definition of "this is a usable login name". `sanitize_user()` was called
 * at five production call sites, each immediately handing the result to a
 * lookup without checking whether anything survived sanitising — so a login
 * name consisting entirely of characters WordPress strips became an empty
 * string, and the lookup that followed searched for `''`.
 *
 * What this class owns is deliberately narrow: sanitise once, and guarantee
 * the result is non-empty. It does NOT own the site's *policy* — the length
 * ceiling and character pattern live in `auth/validation_rules`, where an
 * administrator can filter them. A value object that silently applied policy
 * would make a filterable rule unfilterable.
 *
 * Two factories, same contract as its siblings:
 *
 * - {@see self::from()}     — unusable input is a bug; throw.
 * - {@see self::try_from()} — unusable input is expected; return null.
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

/**
 * Username class.
 */
final class Username {

	/**
	 * Constructor. Private: an instance may only come from a named factory, so
	 * an unsanitised or empty login name cannot exist.
	 *
	 * @param string $value Sanitised, non-empty login name.
	 */
	private function __construct( private string $value ) {
	}

	/**
	 * Build from a login name that MUST survive sanitising.
	 *
	 * @param mixed $value Candidate login name. `mixed` deliberately — call
	 *                     sites hold raw request values.
	 * @return self
	 * @throws InvalidArgumentException When nothing usable survives sanitising.
	 */
	public static function from( $value ): self {
		if ( ! is_string( $value ) ) {
			throw new InvalidArgumentException( 'A username must be a string.' );
		}

		// The one production call to sanitize_user(); locked by
		// tests/unit/class-identity-vo-lock-test.php.
		$sanitized = sanitize_user( trim( $value ) );

		if ( '' === $sanitized ) {
			throw new InvalidArgumentException( 'A username cannot be empty once sanitised.' );
		}

		return new self( $sanitized );
	}

	/**
	 * Build from a login name that MAY be unusable, returning null when it is.
	 *
	 * Implemented on top of {@see self::from()}, so the two factories can never
	 * disagree about what "usable" means.
	 *
	 * @param mixed $value Candidate login name.
	 * @return self|null Null when nothing usable survives sanitising.
	 */
	public static function try_from( $value ): ?self {
		try {
			return self::from( $value );
		} catch ( InvalidArgumentException $e ) {
			return null;
		}
	}

	/**
	 * The sanitised login name. Explicit by design — no `__toString()`.
	 *
	 * @return string
	 */
	public function value(): string {
		return $this->value;
	}

	/**
	 * The login name folded to lower case — the form {@see self::equals()}
	 * compares.
	 *
	 * Folded rather than stored: WordPress preserves the case a login was
	 * registered with, while `get_user_by( 'login', … )` resolves it through a
	 * case-insensitive column collation. Comparing case-sensitively here would
	 * therefore disagree with the lookup it is used to guard.
	 *
	 * @return string
	 */
	public function normalized(): string {
		return strtolower( $this->value );
	}

	/**
	 * Value equality, comparing normalised login names.
	 *
	 * @param self $other Login name to compare against.
	 * @return bool
	 */
	public function equals( self $other ): bool {
		return $this->normalized() === $other->normalized();
	}
}

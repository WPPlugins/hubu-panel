<?php
/**
 * Method_Selector — which ways this account may prove who it is.
 *
 * The registry the login handler asks instead of branching on a `mode`
 * string. Three handlers used to dispatch on that string independently, and
 * the audit's worst login bug came from exactly that: a site with OTP enabled
 * and password disabled answered "Invalid OTP request." because each of the
 * three guards was looking for a stage the others had already consumed, and
 * no guard covered the combination.
 *
 * Two separate questions live here, and keeping them separate is the point:
 *
 *   - Is the method switched on for this site? A settings question, answered
 *     by `is_enabled()`, which Pro overrides because Pro owns the settings.
 *   - Could it actually work for this account? An account question, answered
 *     by the verifier's own `can_verify_for()` — finding A-17. Offering SMS to
 *     an account with no phone number is worse than not offering it: the user
 *     chooses it, waits for a code that was never sent, and has no way back.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Authentication\Domain\Auth_Method;
use Hubu\Authentication\Domain\Credential_Verifier_Interface;
use Hubu\Authentication\Domain\Dto\Account_Summary;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the registered credential verifiers and decides which apply.
 */
class Method_Selector {

	use Hooker;

	/**
	 * The verifiers this module ships, before the filter runs.
	 *
	 * @var array<int, Credential_Verifier_Interface>
	 */
	private array $seeded;

	/**
	 * Constructor.
	 *
	 * @param array<int, Credential_Verifier_Interface> $verifiers The verifiers the
	 *                                                             composition root wired.
	 */
	public function __construct( array $verifiers = array() ) {
		$this->seeded = $verifiers;
	}

	/**
	 * Every registered verifier, keyed by method id.
	 *
	 * Seeded from the container and then filtered, which is the ordinary
	 * WordPress shape: the tier that owns a method contributes it, and a third
	 * party can add or remove one without either tier knowing.
	 *
	 * Not cached on purpose. It is read two or three times in a request, so
	 * the saving would be invisible, and a cache would make the registry
	 * depend on which call happened first — the kind of order dependency this
	 * refactor is removing, not adding.
	 *
	 * @return array<string, Credential_Verifier_Interface>
	 */
	public function all(): array {
		$verifiers = array();

		foreach ( $this->seeded as $verifier ) {
			$verifiers[ $verifier->method()->id() ] = $verifier;
		}

		/**
		 * Filter the registered credential verifiers.
		 *
		 * This is the seam that makes a new authentication method cost one
		 * class. Pro registers its OTP verifier here; a WebAuthn or magic-link
		 * add-on would do the same, with no edit to this module.
		 *
		 * @since 1.2.0
		 *
		 * @param array<string, Credential_Verifier_Interface> $verifiers Keyed by method id.
		 */
		$filtered = $this->do_filter( 'auth/credential_verifiers', $verifiers );

		if ( ! is_array( $filtered ) ) {
			return $verifiers;
		}

		// Re-keyed and type-checked rather than trusted. A filter is public
		// API: a callback that appends with `[] =` instead of a method-id key,
		// or that appends something that is not a verifier at all, must not be
		// able to turn a login into a fatal error.
		$valid = array();

		foreach ( $filtered as $verifier ) {
			if ( $verifier instanceof Credential_Verifier_Interface ) {
				$valid[ $verifier->method()->id() ] = $verifier;
			}
		}

		return $valid;
	}

	/**
	 * One verifier by method id, or null if nothing implements it.
	 *
	 * @param string $method_id The method's machine id.
	 * @return Credential_Verifier_Interface|null
	 */
	public function for_method( string $method_id ): ?Credential_Verifier_Interface {
		$all = $this->all();

		return $all[ $method_id ] ?? null;
	}

	/**
	 * The verifiers that are both switched on and usable for this account.
	 *
	 * @param Account_Summary $account The resolved account.
	 * @return array<string, Credential_Verifier_Interface>
	 */
	public function available_for( Account_Summary $account ): array {
		$available = array();

		foreach ( $this->all() as $id => $verifier ) {
			if ( ! $this->is_enabled( $verifier->method() ) ) {
				continue;
			}

			if ( ! $verifier->can_verify_for( $account ) ) {
				continue;
			}

			$available[ $id ] = $verifier;
		}

		return $available;
	}

	/**
	 * Whether one method is registered and switched on, account aside.
	 *
	 * Separate from `is_available()` because the verify stage has no account
	 * to ask about -- for a one-time code the token IS the identity, so there
	 * is nothing to resolve until the code has been checked. The site-level
	 * question can still be asked, and must be: the live code refused a
	 * disabled method even at verification, and dropping that would let a
	 * code issued before an admin turned the method off still be redeemed.
	 *
	 * @param string $method_id The method's machine id.
	 * @return bool
	 */
	public function is_method_enabled( string $method_id ): bool {
		$verifier = $this->for_method( $method_id );

		return null !== $verifier && $this->is_enabled( $verifier->method() );
	}

	/**
	 * Whether one method is switched on and usable for this account.
	 *
	 * @param string          $method_id The method's machine id.
	 * @param Account_Summary $account   The resolved account.
	 * @return bool
	 */
	public function is_available( string $method_id, Account_Summary $account ): bool {
		return isset( $this->available_for( $account )[ $method_id ] );
	}

	/**
	 * Whether the client must be asked to choose rather than told what happens next.
	 *
	 * True when there is more than one option, and also when one of the
	 * options needs no server-side preparation. The second half looks like a
	 * special case and is not: a password is a credential the user already
	 * holds, so the only sensible response is to ask for it — there is nothing
	 * to prepare, and `begin()` would have nothing to do. A one-time code is
	 * the opposite: it does not exist until the server makes one, so when it
	 * is the only option the server just makes it.
	 *
	 * This reproduces the live rule exactly, including the case where password
	 * is the only enabled method and the response is still a chooser carrying
	 * one option. Whether that chooser should be skipped is a product question
	 * (finding B-6's neighbour) and not this phase's to answer.
	 *
	 * @param array<string, Credential_Verifier_Interface> $available From `available_for()`.
	 * @return bool
	 */
	public function requires_choice( array $available ): bool {
		if ( count( $available ) > 1 ) {
			return true;
		}

		return isset( $available[ Auth_Method::PASSWORD ] );
	}

	/**
	 * Whether the site has this method switched on.
	 *
	 * Free has no setting for it: the login form it ships collects a password,
	 * so the password method is on. Pro overrides this and reads the two
	 * settings that already exist, which is the only thing its subclass needs
	 * to do.
	 *
	 * A method this class has never heard of is treated as enabled. Its owner
	 * registered it deliberately, and Free has no setting that could speak for
	 * it — the alternative would be silently ignoring a third-party method.
	 *
	 * @param Auth_Method $method The method to test.
	 * @return bool
	 */
	// phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- A template method: Free has no setting to consult, and Pro's override reads it.
	protected function is_enabled( Auth_Method $method ): bool {
		return true;
	}
}

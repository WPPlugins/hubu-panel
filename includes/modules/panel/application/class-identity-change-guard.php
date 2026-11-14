<?php
/**
 * Identity_Change_Guard — which parts of a profile save wait for a code.
 *
 * The profile form may change the account's email address or phone number.
 * When the Account Form element asks for it ("Verify before saving a change")
 * and a gate can prove the new value (`Identity_Change_Gate_Interface`, offered
 * by Pro), the change is taken out of the save and handed to the gate; the
 * rest of the form is saved as usual. Everything else — no gate, the option
 * off, a channel the gate cannot reach, an unchanged value, a cleared phone
 * number — passes through untouched, so Free alone saves exactly as before.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Panel\Application;

use Hubu\Core\Identity\Email_Address;
use Hubu\Core\Identity\Identity_Change_Gate_Interface;
use Hubu\Core\Identity\Identity_Hooks;
use Hubu\Core\Identity\Identity_Verification;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\User_Meta_Keys;
use Hubu\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Splits a normalised profile save into "write now" and "prove first".
 */
final class Identity_Change_Guard {

	/**
	 * Constructor.
	 *
	 * @param Identity_Change_Gate_Interface|null $gate The gate, or null to hold nothing.
	 */
	public function __construct( private ?Identity_Change_Gate_Interface $gate ) {}

	/**
	 * The guard with whichever gate an extension registered.
	 *
	 * @return self
	 */
	public static function from_hooks(): self {
		$gate = Identity_Hooks::filter( Identity_Hooks::CHANGE_GATE, null );

		return new self( $gate instanceof Identity_Change_Gate_Interface ? $gate : null );
	}

	/**
	 * Whether any change could be held at all.
	 *
	 * Lets the caller skip gathering what `screen()` needs when no gate is
	 * registered (Free alone), so that path costs nothing it did not before.
	 *
	 * @return bool
	 */
	public function is_active(): bool {
		return null !== $this->gate;
	}

	/**
	 * Take the changes that must be proven out of a profile save.
	 *
	 * @param int                                 $user_id     The account being edited.
	 * @param array<string, mixed>                $user_data   The normalised save (`user_email`, phone meta keys, …).
	 * @param array<string, array<string, mixed>> $fields_data `Account_Form_Service::fields_data()`.
	 * @param array{email: string, phone: string} $current     The account's values now.
	 * @param string                              $return_to   Where to come back once proven.
	 * @return array{0: array<string, mixed>, 1: Response|null} The data to write
	 *         now, and the gate's outcome: null when nothing was held; a
	 *         success when changes are held (return it after saving the rest);
	 *         anything else refuses the whole save (return it, write nothing).
	 */
	public function screen( int $user_id, array $user_data, array $fields_data, array $current, string $return_to ): array {
		if ( null === $this->gate ) {
			return array( $user_data, null );
		}

		$changes = array();
		$held    = array();

		$email = $this->changed_email( $user_data, $fields_data, $current['email'] );
		if ( null !== $email ) {
			$changes[ Identity_Verification::CHANNEL_EMAIL ] = $email;
			$held[] = 'user_email';
		}

		$phone = $this->changed_phone( $user_data, $fields_data, $current['phone'] );
		if ( null !== $phone ) {
			$changes[ Identity_Verification::CHANNEL_PHONE ] = $phone;
			$held = array_merge( $held, array_keys( Phone_Number::cleared_meta() ) );
		}

		if ( array() === $changes ) {
			return array( $user_data, null );
		}

		$outcome = $this->gate->hold( $user_id, $changes, $return_to );

		if ( ! $outcome->is_success() ) {
			return array( $user_data, $outcome );
		}

		return array( array_diff_key( $user_data, array_flip( $held ) ), $outcome );
	}

	/**
	 * The new email address, when it is a change the gate should hold.
	 *
	 * A change of letter case only is not a change: the verification record
	 * compares normalised addresses, so it stays valid and saves at once.
	 *
	 * @param array<string, mixed>                $user_data   The normalised save.
	 * @param array<string, array<string, mixed>> $fields_data Form metadata.
	 * @param string                              $current     The address on the account.
	 * @return Email_Address|null
	 */
	private function changed_email( array $user_data, array $fields_data, string $current ): ?Email_Address {
		if ( ! isset( $user_data['user_email'] ) || ! $this->verifies( $fields_data, 'email', Identity_Verification::CHANNEL_EMAIL ) ) {
			return null;
		}

		$new = Email_Address::try_from( $user_data['user_email'] );
		$old = Email_Address::try_from( $current );

		if ( null === $new || ( null !== $old && $new->equals( $old ) ) ) {
			return null;
		}

		return $new;
	}

	/**
	 * The new phone number, when it is a change the gate should hold.
	 *
	 * Clearing the number is not held: there is nothing to prove, and the
	 * member removing a number must not need a code to do it.
	 *
	 * @param array<string, mixed>                $user_data   The normalised save.
	 * @param array<string, array<string, mixed>> $fields_data Form metadata.
	 * @param string                              $current     The number on the account.
	 * @return Phone_Number|null
	 */
	private function changed_phone( array $user_data, array $fields_data, string $current ): ?Phone_Number {
		if ( ! isset( $user_data[ User_Meta_Keys::phone() ] ) || ! $this->verifies( $fields_data, 'phone', Identity_Verification::CHANNEL_PHONE ) ) {
			return null;
		}

		$new = Phone_Number::try_from_meta( $user_data );
		$old = Phone_Number::try_from( $current );

		if ( null === $new || ( null !== $old && $new->equals( $old ) ) ) {
			return null;
		}

		return $new;
	}

	/**
	 * Whether this field asks for proof and the gate can provide it.
	 *
	 * @param array<string, array<string, mixed>> $fields_data Form metadata.
	 * @param string                              $field       The field name (`email`, `phone`).
	 * @param string                              $channel     The identity channel.
	 * @return bool
	 */
	private function verifies( array $fields_data, string $field, string $channel ): bool {
		$enabled = $fields_data[ $field ][ Account_Form_Service::CHANGE_VERIFICATION_KEY ] ?? false;

		return true === $enabled && null !== $this->gate && $this->gate->guards( $channel );
	}
}

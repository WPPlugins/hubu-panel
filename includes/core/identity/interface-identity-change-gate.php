<?php
/**
 * Identity_Change_Gate_Interface — "prove the new value before it is saved".
 *
 * Free saves a changed email address or phone number at once, and the change
 * itself un-verifies the identifier (the record is value-bound). A plugin that
 * can deliver a one-time code to the NEW value — Pro — offers a gate through
 * `Identity_Hooks::CHANGE_GATE`; the panel's profile save then hands the
 * change to it instead of writing it, and the old value stays on the account
 * until the code for the new one is accepted.
 *
 * With no gate (Free alone), or a gate that does not guard a channel, the
 * profile save behaves exactly as it always has.
 *
 * @api
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Core\Identity
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Identity;

use Hubu\Response;

defined( 'ABSPATH' ) || exit;

/**
 * Holds an identifier change until the new value is proven.
 */
interface Identity_Change_Gate_Interface {

	/**
	 * Whether a change on this channel can be held and verified right now.
	 *
	 * False when the new value could not be reached (no SMS gateway for a
	 * phone number, say): the caller then saves the change immediately, as
	 * it would without a gate, rather than holding a change nobody can prove.
	 *
	 * @param string $channel `Identity_Verification::CHANNEL_EMAIL` or `CHANNEL_PHONE`.
	 * @return bool
	 */
	public function guards( string $channel ): bool;

	/**
	 * Hold these changes and start proving the first of them.
	 *
	 * @param int                                       $user_id   The account being edited.
	 * @param array<string, Email_Address|Phone_Number> $changes   Channel => the new value, only
	 *                                                             channels `guards()` accepted.
	 * @param string                                    $return_to Where the member goes once every
	 *                                                             held change is proven.
	 * @return Response A success outcome (code `verification_required`) when
	 *                  the changes are held: the caller must not write them,
	 *                  and returns this outcome, whose payload tells the
	 *                  client where to continue. Any other outcome refuses the
	 *                  whole save (a value taken by another account, a code
	 *                  that could not be sent): the caller returns it and
	 *                  writes nothing.
	 */
	public function hold( int $user_id, array $changes, string $return_to ): Response;
}

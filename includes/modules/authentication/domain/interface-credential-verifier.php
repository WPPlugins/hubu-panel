<?php
/**
 * Credential_Verifier_Interface — one strategy per proof of identity.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Domain
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Domain;

use Hubu\Authentication\Domain\Dto\Account_Summary;
use Hubu\Authentication\Domain\Dto\Login_Request;
use Hubu\Response;

defined( 'ABSPATH' ) || exit;

/*
 * Before this contract, "check a password" and "check a code" were two
 * entirely separate control flows that happened to end in the same place.
 * That is why `Pro_Login_Handler` had to re-dispatch on a `mode` string that
 * Free's handler had already dispatched on, why `handle_password_login()`
 * existed as dead duplicate code beside `parent::handle()`, and why the one
 * configuration with OTP but no password answered "Invalid OTP request."
 * instead of sending a code: three guards on the same string, and a
 * combination none of them covered.
 *
 * With a strategy per method the handler stops knowing what a mode is. It
 * asks the selector which verifiers apply and delegates. Adding WebAuthn or a
 * magic link is then one new class and one filter, with no edit to Free.
 *
 * THE LOCKED INVARIANT IS IN THE SIGNATURES
 *
 * `verify()` receives the request and NOT the account, and that asymmetry
 * against `begin()` is deliberate and load-bearing. A verification is
 * identified by what the client can prove, never by an identifier it
 * resubmits: the two-steps form only ever carries the MASKED destination
 * forward ("+9*******5581"), so resolving the account from the returned field
 * is impossible by construction — and it must stay impossible. A verifier
 * that wants an account at step two derives it from the credential itself
 * (the OTP row has stored the user id since the code was issued), which is
 * both the only thing that works and the narrower of the two.
 *
 * ON RETURNING `Hubu\Response` FROM A DOMAIN CONTRACT
 *
 * R3.25 keeps `Response` out of repositories, and that rule is about
 * repositories: a data gateway that returns an outcome type has swallowed a
 * decision that belongs to the Application layer. A verifier is not a
 * gateway — producing the outcome IS its job — so ADR-0004 ratified
 * `Response` here. It is the one Domain contract in this module that speaks
 * it, and that is on purpose.
 */

/**
 * One way of proving identity, from the login flow's point of view.
 */
interface Credential_Verifier_Interface {

	/**
	 * Which method this verifier implements.
	 *
	 * The id is the verifier's identity everywhere else: it keys the selector,
	 * it is what a client sends back to choose this method, and it is what
	 * `Session_Issuer_Interface` records as the way the session was obtained.
	 *
	 * @return Auth_Method
	 */
	public function method(): Auth_Method;

	/**
	 * Whether this method could actually work for this account.
	 *
	 * Separate from "is the method switched on", which is the selector's
	 * question. This one is about the account: an OTP verifier with only SMS
	 * enabled cannot serve an account with no phone number on file.
	 *
	 * This is finding A-17. Offering a method that then fails is worse than
	 * not offering it — the user picks it, waits for a code that was never
	 * sent, and has no way back.
	 *
	 * @param Account_Summary $account The resolved account.
	 * @return bool
	 */
	public function can_verify_for( Account_Summary $account ): bool;

	/**
	 * Where this method will reach the account, masked for display.
	 *
	 * The chooser has to tell the user what picking an option will do -- "we
	 * will text 09*****0001" -- and only the method knows. The old
	 * `select_method` payload could not carry this at all: it was two
	 * booleans named after the two methods that existed.
	 *
	 * MASKED, always. This value goes to a client that has proven nothing yet
	 * beyond knowing an identifier, so a full address or number here would
	 * turn the chooser into an account-enumeration oracle that hands back
	 * contact details.
	 *
	 * `''` when the method needs no delivery, which is the honest answer for a
	 * password: the user already holds it.
	 *
	 * @param Account_Summary $account The resolved account.
	 * @return string
	 */
	public function destination_for( Account_Summary $account ): string;

	/**
	 * Prepare this method for use, if it needs preparing.
	 *
	 * Called when the method has been chosen but the credential cannot exist
	 * yet — an OTP has to be generated and delivered before the user can type
	 * it. A method whose credential the user already holds needs no
	 * preparation and is offered directly instead of begun.
	 *
	 * @param Account_Summary $account The account to prepare for.
	 * @param Login_Request   $request The originating request.
	 * @return Response Non-error: what the client must do next, with any
	 *                  server-issued material (a token, masked destinations)
	 *                  in the data. Error: why preparation failed.
	 */
	public function begin( Account_Summary $account, Login_Request $request ): Response;

	/**
	 * Check the submitted credential and say whose it is.
	 *
	 * Takes no account, by design — see the locked invariant above.
	 *
	 * @param Login_Request $request The request carrying the credential.
	 * @return Response On success, `data['user_id']` is the verified account's
	 *                 id and is the ONLY thing the caller may trust about
	 *                 identity. On failure, why it failed.
	 */
	public function verify( Login_Request $request ): Response;
}

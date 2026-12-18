<?php
/**
 * Login Handler
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Authentication\Domain\Account_Status;
use Hubu\Authentication\Domain\Auth_Method;
use Hubu\Authentication\Domain\Credential_Verifier_Interface;
use Hubu\Authentication\Domain\Dto\Account_Summary;
use Hubu\Authentication\Domain\Dto\Login_Request;
use Hubu\Authentication\Domain\Session_Issuer_Interface;
use Hubu\Authentication\Domain\User_Repository_Interface;
use Hubu\Core\User_Meta_Keys;
use Hubu\Helper;
use Hubu\Response;
use WP_User;

defined( 'ABSPATH' ) || exit;

/*
 * Orchestrates a login without knowing how identity is proven.
 *
 * WHAT CHANGED AND WHY
 *
 * This handler used to know that logging in meant checking a password, and
 * Pro's subclass used to know that it might instead mean checking a code. Each
 * of them dispatched on the same `mode` string, independently, and the audit's
 * worst login defect came straight out of that: with OTP enabled and password
 * disabled, every guard was looking for a stage another had already consumed,
 * so the one configuration that has nothing BUT one-time codes answered
 * "Invalid OTP request." instead of sending one.
 *
 * Now there are three stages and no methods:
 *
 *   1. The request carries a finished credential -> verify it, issue a session.
 *   2. The request names a method but has no credential yet -> prepare it.
 *   3. The request carries only an identifier -> offer what this account may use.
 *
 * `mode` is still accepted and still means what it meant, so no client
 * changes; it is now mapped onto a method instead of being branched on. What
 * a method IS lives in a `Credential_Verifier_Interface`, and adding a fourth
 * one costs one class and one filter.
 *
 * THE TEMPLATE METHODS ARE TEMPORARY
 *
 * Several `protected` seams below exist only to let Pro reproduce response
 * shapes that differ between methods today — an OTP login and a password
 * login return different titles, different data keys and, in one case, a
 * response with no `success` key at all. They are not the design; they are the
 * cost of leaving the wire contract untouched in this phase. The phase that
 * normalizes the envelope deletes most of them.
 */

/**
 * Login_Handler class.
 *
 * Resolves an account, decides how it may authenticate, and turns a verified
 * identity into a session. It never checks a credential itself.
 */
class Login_Handler extends Abstract_Auth_Handler {

	/**
	 * Stage: the request carries a credential that can be checked now.
	 */
	protected const STAGE_VERIFY = 'verify';

	/**
	 * Stage: a method has been chosen but its credential does not exist yet.
	 */
	protected const STAGE_BEGIN = 'begin';

	/**
	 * Stage: only an identifier was supplied; ask what this account may use.
	 */
	protected const STAGE_OFFER = 'offer';

	/**
	 * The registered credential verifiers.
	 *
	 * @var Method_Selector
	 */
	protected Method_Selector $method_selector;

	/**
	 * The one place a session begins.
	 *
	 * @var Session_Issuer_Interface
	 */
	protected Session_Issuer_Interface $session_issuer;

	/**
	 * @param Response_Service          $response_service    Wire-shape builder.
	 * @param User_Lookup_Service       $user_lookup_service Account lookup.
	 * @param User_Repository_Interface $user_repository     Account persistence.
	 * @param Validation_Service        $validation_service  Input validation.
	 * @param Method_Selector           $method_selector     Registered verifiers.
	 * @param Session_Issuer_Interface  $session_issuer      Session issuance.
	 */
	public function __construct(
		Response_Service $response_service,
		User_Lookup_Service $user_lookup_service,
		User_Repository_Interface $user_repository,
		Validation_Service $validation_service,
		Method_Selector $method_selector,
		Session_Issuer_Interface $session_issuer
	) {
		parent::__construct( $response_service, $user_lookup_service, $user_repository, $validation_service );

		$this->method_selector = $method_selector;
		$this->session_issuer  = $session_issuer;
	}

	/**
	 * Handle login request.
	 *
	 * @param array $request_data Raw request data from form submission.
	 * @return array Response array with success/error status and message.
	 */
	public function handle( array $request_data ): Response {
		$request           = $this->make_request( $request_data );
		$validation_result = $request->validate();

		if ( $validation_result instanceof Response && $validation_result->is_error() ) {
			return $validation_result;
		}

		list( $stage, $method_id ) = $this->stage_for( $request );

		if ( self::STAGE_VERIFY === $stage ) {
			return $this->complete_login( $method_id, $request );
		}

		// Both remaining stages need to know whose account this is. Note that
		// the verify stage above deliberately does NOT: at that point the
		// credential is the identity, and an identifier submitted alongside it
		// is at best redundant. For a one-time code it is not even available —
		// the two-steps form only ever carries the MASKED destination forward.
		$account = $this->resolve_account( $request );

		if ( ! $account instanceof Account_Summary ) {
			return $this->account_not_found( $request, $stage );
		}

		$refusal = $this->login_refusal( $this->can_user_login( $account ) );

		if ( null !== $refusal ) {
			return $refusal;
		}

		if ( self::STAGE_BEGIN === $stage ) {
			return $this->begin_method( $method_id, $account, $request );
		}

		return $this->offer_methods( $account, $request );
	}

	// -- The three stages --------------------------------------------------

	/**
	 * Check a submitted credential and, if it holds, start a session.
	 *
	 * @param string        $method_id Which method to verify with.
	 * @param Login_Request $request   The request carrying the credential.
	 * @return array
	 */
	protected function complete_login( string $method_id, Login_Request $request ): Response {
		$verifier = $this->method_selector->for_method( $method_id );

		if ( ! $verifier instanceof Credential_Verifier_Interface
			|| ! $this->method_selector->is_method_enabled( $method_id ) ) {
			return $this->method_unavailable( $method_id );
		}

		$outcome = $verifier->verify( $request );

		if ( ! $outcome->is_success() ) {
			return $this->verification_failed( $method_id, $outcome );
		}

		$account = $this->verified_account( $outcome );

		if ( ! $account instanceof Account_Summary ) {
			return $this->response_service->login_invalid_user();
		}

		/*
		 * The veto is asked here, and not before verification, because on
		 * this path the account is not known until the credential has been
		 * checked -- for a one-time code the token IS the identity. So it is
		 * asked at the last moment before a session could exist, which is the
		 * moment that decides anything.
		 *
		 * The other two stages ask it earlier, against the account they
		 * resolved, so a locked account is not even offered a way in. Either
		 * way it is asked exactly once per request.
		 */
		$refusal = $this->login_refusal( $this->can_user_login( $account ) );

		if ( null !== $refusal ) {
			return $refusal;
		}

		$session = $this->session_issuer->issue(
			$account,
			$verifier->method(),
			$request->should_remember()
		);

		if ( ! $session->is_success() ) {
			return $session;
		}

		return $this->login_succeeded( $account, $verifier->method(), $request );
	}

	/**
	 * Prepare a chosen method so its credential can exist.
	 *
	 * @param string          $method_id Which method was chosen.
	 * @param Account_Summary $account   The resolved account.
	 * @param Login_Request   $request   The originating request.
	 * @return array
	 */
	protected function begin_method( string $method_id, Account_Summary $account, Login_Request $request ): Response {
		$verifier = $this->method_selector->for_method( $method_id );

		if ( ! $verifier instanceof Credential_Verifier_Interface
			|| ! $this->method_selector->is_available( $method_id, $account ) ) {
			return $this->method_unavailable( $method_id );
		}

		return $verifier->begin( $account, $request );
	}

	/**
	 * Tell the client which methods this account may use.
	 *
	 * @param Account_Summary $account The resolved account.
	 * @param Login_Request   $request The originating request.
	 * @return array
	 */
	protected function offer_methods( Account_Summary $account, Login_Request $request ): Response {
		$available = $this->method_selector->available_for( $account );

		if ( array() === $available ) {
			return $this->no_method_available();
		}

		if ( ! $this->method_selector->requires_choice( $available ) ) {
			$only = reset( $available );

			return $only->begin( $account, $request );
		}

		/*
		 * A LIST of the methods that apply, not a boolean per method that
		 * exists.
		 *
		 * The old shape was `{code, type, password: bool, otp: bool}` -- two
		 * keys named after the two methods that happened to exist, so a third
		 * one could not be offered without changing the contract, and with no
		 * `success` key for a client to branch on at all. Only the available
		 * methods appear now, each describing itself, which is what makes
		 * `hubu/auth/credential_verifiers` worth having.
		 */
		$methods = array();

		foreach ( $available as $id => $verifier ) {
			$methods[] = array(
				'id'          => $id,
				'label'       => $verifier->method()->label(),
				'destination' => $verifier->destination_for( $account ),
			);
		}

		// The destination survives the choice: the chooser is rendered in
		// place, but the step AFTER it is a fresh request, and this is what
		// carries the target into it.
		return $this->response_service->select_method_response(
			$methods,
			$this->requested_redirect_to( $request->get_raw_data() )
		);
	}

	/**
	 * What to answer when this account has no way in at all.
	 *
	 * Two very different causes hide behind an empty method list, and telling
	 * them apart is worth the branch:
	 *
	 * - Nothing is switched on. That is a misconfiguration on the site, not
	 *   anything about this account, and it stays `internal_error` -- which is
	 *   what the live code answered and what the September fix specifically
	 *   made it answer instead of a malformed-request error.
	 * - Something IS switched on but none of it can reach this account. That
	 *   is finding A-17. The live code did not detect this case at all: it
	 *   offered the method anyway, issued a one-time code, tried to deliver it
	 *   nowhere, and reported `otp_notification_failed` -- leaving an
	 *   undeliverable code in the database and a slot of the account's issue
	 *   budget spent. Reporting a DELIVERY failure for something never sent
	 *   also told the user the wrong thing.
	 *
	 * @return array
	 */
	protected function no_method_available(): Response {
		foreach ( array_keys( $this->method_selector->all() ) as $method_id ) {
			if ( $this->method_selector->is_method_enabled( $method_id ) ) {
				return $this->response_service->error(
					'no_delivery_channel',
					__( 'We cannot verify this account', 'hubu-panel' ),
					__( 'No sign-in method can reach this account. Please contact the site administrator.', 'hubu-panel' )
				);
			}
		}

		return $this->response_service->common_error( 'internal_error' );
	}

	// -- Seams Pro overrides ------------------------------------------------

	/**
	 * Build the request DTO.
	 *
	 * @param array $request_data Raw request data.
	 * @return Login_Request
	 */
	protected function make_request( array $request_data ): Login_Request {
		return new Login_Request( $request_data, $this->validation_service );
	}

	/**
	 * Decide which stage this request is at, and for which method.
	 *
	 * Free ships one method and a form that submits the identifier and the
	 * password together, so every request is already at the verify stage.
	 * There is no `mode` in Free's form and no chooser to reach.
	 *
	 * @param Login_Request $request The validated request.
	 * @return array{0: string, 1: string} Stage, and the method id it concerns.
	 */
	protected function stage_for( Login_Request $request ): array {
		return array( self::STAGE_VERIFY, Auth_Method::PASSWORD );
	}

	/**
	 * Resolve the account the request is about.
	 *
	 * Email first when the string parses as one, then username (audit FA-05).
	 * Phone numbers are deliberately not tried: widening this changes who
	 * can sign in, which is finding B-5 and belongs with `Identifier_Resolver`.
	 *
	 * @param Login_Request $request The validated request.
	 * @return Account_Summary|null Null when no account matches.
	 */
	protected function resolve_account( Login_Request $request ): ?Account_Summary {
		// An address is looked up as an address first (audit FA-05).
		$user = $this->user_lookup_service->find_by_login_identifier( (string) $request->get_username() );

		return $user instanceof WP_User ? User_Lookup_Service::summarize( $user ) : null;
	}

	/**
	 * The response when no account matches the identifier.
	 *
	 * Reached only at the identifier-first stages (`offer`, `begin`): the
	 * verify stage never resolves an account up front, and a password for an
	 * unknown account is answered by `verification_failed()`.
	 *
	 * AUDIT FA-04, residual by design. An identifier-first flow has to know
	 * whether the account exists before any credential is asked for -- it
	 * offers the methods that can reach THIS account, or sends a stranger to
	 * sign up -- so it cannot answer a known and an unknown identifier alike.
	 * It therefore discloses by default (`discloses_unknown_accounts(
	 * 'identifier' )`), throttled by the rate limiter. A site that prefers
	 * not to can switch it off; the answer is then a neutral refusal, which
	 * no longer names the account but still differs from a known account's
	 * method list.
	 *
	 * @param Login_Request $request The validated request.
	 * @param string        $stage   The stage that needed the account.
	 * @return array
	 */
	protected function account_not_found( Login_Request $request, string $stage ): Response {
		if ( self::STAGE_VERIFY === $stage || ! $this->discloses_unknown_accounts( self::DISCLOSURE_IDENTIFIER ) ) {
			return $this->response_service->error(
				'login_failed',
				__( 'Sign-in failed', 'hubu-panel' ),
				__( 'Please check what you entered and try again.', 'hubu-panel' )
			);
		}

		return $this->response_service->error(
			'user_not_found',
			__( 'User not found', 'hubu-panel' ),
			__( 'User not found. Please check your credentials.', 'hubu-panel' )
		);
	}

	/**
	 * The response when a credential did not check out.
	 *
	 * A password submitted for an account that does not exist gets the answer
	 * a wrong password gets (audit FA-04), unless the site opts back into
	 * disclosing it (`discloses_unknown_accounts()`; ADR-0004 decision 10 made
	 * disclosure the default, the security audit reversed it).
	 *
	 * @param string   $method_id The method that rejected the credential.
	 * @param Response $outcome   The verifier's failure outcome.
	 * @return array
	 */
	protected function verification_failed( string $method_id, Response $outcome ): Response {
		if ( 'user_not_found' === $outcome->get_code() ) {
			return Auth_Method::PASSWORD === $method_id && ! $this->discloses_unknown_accounts()
				? $this->response_service->login_invalid_password()
				: $this->account_not_found_for_credential();
		}

		/*
		 * Only a PASSWORD failure is rephrased. Every other method already
		 * described its own failure -- "expired", "too many attempts" -- and
		 * flattening those into "the password is wrong" would be worse than
		 * unhelpful, it would be false. This is why Pro no longer overrides
		 * this method.
		 */
		if ( Auth_Method::PASSWORD !== $method_id ) {
			return $outcome;
		}

		return $this->response_service->login_invalid_password();
	}

	/**
	 * The response when a method is unknown, switched off, or unusable here.
	 *
	 * @param string $method_id The method that cannot be used.
	 * @return array
	 */
	protected function method_unavailable( string $method_id ): Response {
		return $this->response_service->common_error( 'internal_error' );
	}

	/**
	 * The success response for a completed login.
	 *
	 * @param Account_Summary $account The account that signed in.
	 * @param Auth_Method     $method  How it proved identity.
	 * @param Login_Request   $request The originating request.
	 * @return array
	 */
	protected function login_succeeded( Account_Summary $account, Auth_Method $method, Login_Request $request ): Response {
		$user = get_userdata( $account->id() );

		if ( ! $user instanceof WP_User ) {
			return $this->response_service->login_invalid_user();
		}

		$this->trigger_login_hooks( $user );

		// The payload goes through, so a `redirect_to` that arrived in a JSON
		// body reaches the final destination the same way a form-posted one
		// does. Every step before this one already carries it.
		return $this->response_service->login_success(
			$user,
			$this->get_redirect_url( $user, $request->get_raw_data() )
		);
	}

	// -- Helpers -----------------------------------------------------------

	/**
	 * The account a successful verification identified.
	 *
	 * Read from the outcome's data and nowhere else. This is the locked
	 * invariant in code: whoever the credential belongs to is who signs in,
	 * never whoever the form said.
	 *
	 * @param Response $outcome A successful verification outcome.
	 * @return Account_Summary|null
	 */
	protected function verified_account( Response $outcome ): ?Account_Summary {
		$data    = $outcome->get_data();
		$user_id = (int) ( $data['user_id'] ?? 0 );

		if ( $user_id <= 0 ) {
			return null;
		}

		$user = get_userdata( $user_id );

		return $user instanceof WP_User ? User_Lookup_Service::summarize( $user ) : null;
	}

	/**
	 * Free's "no such account" response, shared by both paths that need it.
	 *
	 * @return array
	 */
	private function account_not_found_for_credential(): Response {
		return $this->response_service->error(
			'user_not_found',
			__( 'User not found', 'hubu-panel' ),
			__( 'User not found. Please check your credentials.', 'hubu-panel' )
		);
	}

	/**
	 * Turn whatever a veto listener returned into a refusal, or nothing.
	 *
	 * `hubu/auth/can_user_login` is published as `bool|Response`, and the
	 * guard's own built-in answer is an array, so three shapes can arrive
	 * here. They are interpreted rather than trusted, because the filter is
	 * public API and a listener that returns the wrong thing must not be able
	 * to decide a login by accident.
	 *
	 * Only an EXPLICIT refusal refuses: `false`, a response array, or an error
	 * `Response`. A listener that returns `null` -- the classic mistake of
	 * forgetting to return the value it was passed -- is not expressing a veto
	 * and does not get treated as one. That is a deliberate choice about which
	 * way to fail: the control's documented default is "allowed", so reading
	 * silence as refusal would let one buggy listener lock every account out
	 * of a site.
	 *
	 * @param mixed $veto Whatever `can_user_login()` returned.
	 * @return Response|null An outcome when refused, null when allowed.
	 */
	protected function login_refusal( $veto ): ?Response {
		if ( $veto instanceof Response ) {
			return $veto->is_success() ? null : $veto;
		}

		if ( false === $veto ) {
			return $this->response_service->error(
				'login_not_allowed',
				__( 'Sign-in unavailable', 'hubu-panel' ),
				__( 'This account cannot sign in at the moment. Please contact the site administrator.', 'hubu-panel' )
			);
		}

		return null;
	}

	/**
	 * Trigger login success hooks.
	 *
	 * @param WP_User $user Authenticated user.
	 * @return void
	 */
	protected function trigger_login_hooks( WP_User $user ): void {
		/**
		 * Action fired before login redirect.
		 *
		 * @since 1.0.0
		 *
		 * @param WP_User $user Authenticated user.
		 */
		$this->do_action( 'auth/before_login_redirect', $user );
	}

	/**
	 * Get redirect URL after successful login.
	 *
	 * @param WP_User             $user         Authenticated user.
	 * @param array<string,mixed> $request_data The step's own payload, so a
	 *                                          `redirect_to` that arrived in a
	 *                                          JSON body is not lost at the
	 *                                          last moment.
	 * @return string Redirect URL.
	 */
	public function get_redirect_url( WP_User $user, array $request_data = array() ): string {
		$redirect_url = $this->get_default_redirect_url( 'general.auth_login_redirect_enabled', 'general.auth_login_redirect_url.url', $user, $request_data );

		/**
		 * Filter login redirect URL.
		 *
		 * @since 1.0.0
		 *
		 * @param string  $redirect_url Redirect URL.
		 * @param WP_User $user         Authenticated user.
		 */
		return $this->do_filter( 'auth/login_redirect_url', $redirect_url, $user );
	}

	/**
	 * Check whether this account is allowed to sign in at all.
	 *
	 * FINDING A-16: this method and its filter existed and were never called
	 * from any path, so neither the guard nor the extension point had ever run
	 * in production. It is called now.
	 *
	 * The built-in `user_can( $user, 'read' )` test that used to sit here has
	 * been removed rather than switched on. It never ran, so removing it
	 * changes no behaviour — whereas enabling it would refuse any account
	 * without the `read` capability, which is a lockout nobody asked for.
	 * ADR-0004 decision 7 replaces it with an `Account_Status` value object
	 * whose absence means active, so no existing account's ability to sign in
	 * changes on upgrade. Until that lands, the default is "allowed" and the
	 * filter is the whole guard.
	 *
	 * The return type is `mixed`, and deliberately so. This method's answer is
	 * whatever a public filter returned, and a filter can return anything: a
	 * declared `bool|array` turned a listener's stray `null` -- the classic
	 * mistake of forgetting to return the value it was handed -- into a
	 * TypeError, which is to say a third-party plugin bug became an HTTP 500
	 * on every sign-in attempt. Narrow types belong on values this code
	 * produces, not on values it receives from someone else's callback.
	 * `login_refusal()` is the single place that interprets it.
	 *
	 * @param Account_Summary $account The resolved account.
	 * @return mixed True when allowed; `false`, a wire response array or an
	 *               error `Response` to refuse. Anything else means allowed.
	 */
	protected function can_user_login( Account_Summary $account ) {
		$status = Account_Status::from_meta(
			get_user_meta( $account->id(), User_Meta_Keys::account_status(), true )
		);

		/*
		 * ADR-0004 decision 7, and the default this guard was waiting for.
		 *
		 * Phase 6 made the guard fire (A-16) with a default of "allowed",
		 * deliberately: its ORIGINAL built-in check was
		 * `! is_user_logged_in() && ! user_can( $user, 'read' )`, which refuses
		 * any account without the `read` capability -- a lockout nobody asked
		 * for on any site with custom roles. Removing it rather than switching
		 * it on is what let this land without one.
		 *
		 * ABSENCE MEANS ACTIVE, so no existing account's ability to sign in
		 * changes on upgrade. Only an explicit admin action writes a lock.
		 */
		$verdict = $status->is_locked()
			? $this->locked_account_response()
			: true;

		/**
		 * Filter to check if a user may sign in.
		 *
		 * Return `false`, a response array or an error `Response` to refuse.
		 * Anything else means allowed, so a listener that forgets to return is
		 * not read as a veto -- see `login_refusal()` for why that way round.
		 *
		 * A site with its own states (`suspended`, `pending_review`) can
		 * either store them under the status key -- anything that is not
		 * `active` is refused -- or answer here.
		 *
		 * @since 1.0.0
		 *
		 * @param bool|array|Response $can_login Whether the account may sign in.
		 * @param Account_Summary     $account   The resolved account.
		 * @param Account_Status      $status    The stored status.
		 */
		return $this->do_filter( 'auth/can_user_login', $verdict, $account, $status );
	}

	/**
	 * What a locked account is told.
	 *
	 * Deliberately says nothing about WHY. A lock is an administrative
	 * decision the account holder cannot act on, and the reasons a site locks
	 * accounts -- fraud review, abuse, non-payment -- are not things to
	 * disclose to whoever is holding the password. The site can replace the
	 * text with `auth_locked_account_message` when it has something useful to
	 * say.
	 *
	 * @return Response
	 */
	protected function locked_account_response(): Response {
		$body = (string) Helper::get_settings( 'general.auth_locked_account_message', '' );

		return $this->response_service->error(
			'account_locked',
			__( 'This account cannot sign in', 'hubu-panel' ),
			'' !== $body
				? $body
				: __( 'Please contact the site administrator.', 'hubu-panel' )
		);
	}
}

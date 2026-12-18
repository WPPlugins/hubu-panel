<?php
/**
 * Rate Limiter
 *
 * Throttles the public authentication endpoints. Login, registration and
 * password-recovery are reachable without any credential, so without a limiter
 * they are usable for credential stuffing, user enumeration and for making the
 * site send mail or SMS on an attacker's behalf.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Services
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Application;

use Hubu\Core\Site_Secret;
use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Rate_Limiter class.
 *
 * Counter-per-window limiter backed by transients, so it works on any host
 * without extra infrastructure and degrades to the object cache when one is
 * available.
 */
class Rate_Limiter {

	/**
	 * Transient key prefix.
	 */
	private const PREFIX = 'hubu_auth_rl_';

	/**
	 * Default limits per action: [max attempts, window in seconds].
	 *
	 * @var array<string, array{0:int, 1:int}>
	 */
	/**
	 * Which actions have admin settings, and the key fragment they use.
	 *
	 * Only the three reachable without any credential. `reset` and `otp` are
	 * reached with a server-issued token, so they are not an open door in the
	 * same way and their limits stay developer-only.
	 *
	 * This map is deliberately the seam between two vocabularies. The KEYS are
	 * the runtime action names, used at every `attempt()` call site and in the
	 * filter tags. The VALUES are the settings vocabulary, which says
	 * `registration` and `password_reset` (R3.6f). They were identical until
	 * the settings keys were renamed; keeping the mapping here is what stopped
	 * that rename leaking into the module's runtime names.
	 *
	 * @var array<string, string>
	 */
	private const SETTINGS = [
		'login'    => 'login',
		'register' => 'registration',
		'forgot'   => 'password_reset',
	];

	private const DEFAULTS = [
		'login'    => [ 10, 900 ],   // 10 attempts per 15 minutes
		'register' => [ 5, 3600 ],   // 5 sign-ups per hour
		'forgot'   => [ 5, 3600 ],   // 5 recovery mails per hour
		'reset'    => [ 10, 900 ],   // 10 reset submissions per 15 minutes
		'otp'      => [ 10, 900 ],   // 10 OTP submissions per 15 minutes
	];

	/**
	 * Register one attempt against an action.
	 *
	 * Call this before doing the work. It returns false once the caller has
	 * exhausted the allowance for the current window.
	 *
	 * @param string $action     Action key, e.g. 'login'.
	 * @param string $identifier Optional per-subject discriminator (username,
	 *                           email, phone). Hashed before use.
	 * @return bool True when the request may proceed.
	 */
	public function attempt( string $action, string $identifier = '' ): bool {
		list($max, $window) = $this->get_limit( $action );

		// A limit of zero disables throttling for this action entirely.
		if ( $max <= 0 ) {
			return true;
		}

		/*
		 * The address-wide bucket (security audit HUBU-03 / HUBU-08). The
		 * (address, identifier) bucket alone let one address try a password
		 * against a new account on every request and never fill anything.
		 *
		 * It is filled ONLY by failures (`record_failure()`), never by a
		 * successful attempt: many people behind one address -- an office
		 * NAT, a carrier's CGNAT, a CDN that does not restore the visitor's
		 * address -- must be able to register, recover and sign in without
		 * throttling each other. And there is deliberately no bucket per
		 * identifier across addresses: it would refuse the real owner's
		 * correct password whenever someone else had been guessing it, which
		 * is a lockout anyone could trigger against any known account.
		 */
		foreach ( $this->wide_buckets( $action, $max ) as $bucket ) {
			if ( (int) get_transient( $bucket['key'] ) >= $bucket['max'] ) {
				/** This action is documented below. */
				do_action( 'hubu/auth/rate_limited', $action, $identifier );

				return false;
			}
		}

		$key   = $this->build_key( $action, $identifier );
		$count = (int) get_transient( $key );

		if ( $count >= $max ) {
			/**
			 * Fires when a caller is throttled.
			 *
			 * @since 1.0.0
			 *
			 * @param string $action     Action key.
			 * @param string $identifier Raw identifier (may be empty).
			 */
			do_action( 'hubu/auth/rate_limited', $action, $identifier );

			return false;
		}

		/*
		 * FINDING N-39. This used to be commented "re-arm the window from the
		 * first attempt only, so an attacker cannot hold the window open
		 * indefinitely by keeping the counter warm", and the code has never
		 * done that: `set_transient()` resets the expiry every time.
		 *
		 * What it actually implements is a SLIDING window, and that is
		 * stricter than the comment described rather than looser -- keeping
		 * the counter warm keeps the COUNT alive, and the count is what
		 * refuses you. A refused attempt returns above without writing, so a
		 * caller cannot extend their own lockout either.
		 *
		 * The comment was corrected rather than the code: making the window
		 * fixed-from-first-attempt would let a slow attacker reset their
		 * allowance on a schedule, which is a real weakening of a security
		 * control for the sake of a docblock.
		 */
		$next = $count + 1;

		/*
		 * ADR-0004 decision 5: the lockout is separable from the window.
		 *
		 * The counter's TTL was the only clock here, so "how long the window
		 * is" and "how long you are locked out after exhausting it" were
		 * necessarily the same number -- a 15-minute login window meant a
		 * 15-minute lockout and there was no way to say otherwise.
		 *
		 * The switch happens on the attempt that REACHES the limit, not on the
		 * refusals afterwards. A refused attempt returns above without writing,
		 * so a caller cannot extend their own lockout by hammering it, and the
		 * lockout runs from the moment the allowance ran out.
		 */
		$ttl = $next >= $max ? $this->get_lockout( $action, $window ) : $window;

		set_transient( $key, $next, $ttl );

		return true;
	}

	/**
	 * Count a failed attempt (a wrong password) against the address-wide
	 * bucket.
	 *
	 * Call it after the credential check failed. Successful attempts are
	 * never counted there, see `attempt()`.
	 *
	 * @since 1.3.1
	 *
	 * @param string $action     Action key.
	 * @param string $identifier The submitted identifier (unused today; kept
	 *                           so callers pass the same subject they pass
	 *                           to `attempt()`).
	 * @return void
	 */
	public function record_failure( string $action, string $identifier = '' ): void {
		unset( $identifier );

		list($max, $window) = $this->get_limit( $action );

		if ( $max <= 0 ) {
			return;
		}

		foreach ( $this->wide_buckets( $action, $max ) as $bucket ) {
			$next = (int) get_transient( $bucket['key'] ) + 1;

			set_transient( $bucket['key'], $next, $next >= $bucket['max'] ? $this->get_lockout( $action, $window ) : $window );
		}
	}

	/**
	 * The address-wide bucket for an action, unless a site switched it off.
	 *
	 * @param string $action Action key.
	 * @param int    $max    The configured allowance.
	 * @return array<int, array{key: string, max: int}>
	 */
	private function wide_buckets( string $action, int $max ): array {
		/**
		 * Filters how many times the configured allowance of FAILED attempts
		 * one address may make across all identifiers in a window.
		 *
		 * @since 1.3.1
		 *
		 * @param int    $factor Multiple of the allowance (0 switches it off).
		 * @param string $action Action key.
		 */
		$factor = (int) apply_filters( 'hubu/auth/rate_limit_address_factor', 10, $action );

		if ( $factor <= 0 ) {
			return array();
		}

		return array(
			array(
				'key' => self::PREFIX . $action . '_' . substr( hash_hmac( 'sha256', 'ip:' . $this->get_client_ip(), Site_Secret::derive( 'rate-limit' ) ), 0, 32 ),
				'max' => $max * $factor,
			),
		);
	}

	/**
	 * One spelling per identifier: case, surrounding and inner white space do
	 * not make a new subject.
	 *
	 * @param string $identifier The submitted identifier.
	 * @return string
	 */
	private function normalise_identifier( string $identifier ): string {
		return strtolower( (string) preg_replace( '/\s+/u', '', $identifier ) );
	}

	/**
	 * Clear the counter for a subject, e.g. after a successful login.
	 *
	 * @param string $action     Action key.
	 * @param string $identifier Optional per-subject discriminator.
	 * @return void
	 */
	public function reset( string $action, string $identifier = '' ): void {
		delete_transient( $this->build_key( $action, $identifier ) );
	}

	/**
	 * Seconds a throttled caller should wait before retrying.
	 *
	 * @param string $action Action key.
	 * @return int
	 */
	public function get_retry_after( string $action ): int {
		list(, $window) = $this->get_limit( $action );

		// The LOCKOUT, not the window. This is only ever read to fill in the
		// `Retry-After` header on a 429, and a caller who has just been refused
		// waits out the lockout -- reporting the window would understate it on
		// any site that configured the two differently. Unconfigured, the
		// lockout IS the window, so nothing changes for a site that has not
		// touched the setting.
		return $this->get_lockout( $action, $window );
	}

	/**
	 * Resolve the limit for an action.
	 *
	 * @param string $action Action key.
	 * @return array{0:int, 1:int} [max attempts, window seconds]
	 */
	private function get_limit( string $action ): array {
		$limit = self::DEFAULTS[ $action ] ?? [ 10, 900 ];

		/*
		 * ADR-0004 decision 5: the numbers become admin-operable.
		 *
		 * This is not a convenience. Decision 10 accepts account-existence
		 * disclosure -- an unregistered identifier gets an explicit "no
		 * account, register" answer -- ON THE GROUNDS that throttling is the
		 * control which makes that safe. A control only a developer can adjust
		 * is not one the site operator has, so the premise of decision 10 was
		 * only half true while these were constants behind a filter.
		 *
		 * Defaults are the constants above, so an unconfigured site keeps
		 * exactly today's numbers -- the same posture as `Otp_Policy`.
		 *
		 * Only the three public, unauthenticated actions get settings.
		 * `reset` and `otp` are reached with a server-issued token, so their
		 * exposure is different in kind and the filter remains the way to
		 * change them.
		 */
		$settings_key = self::SETTINGS[ $action ] ?? null;

		if ( null !== $settings_key ) {
			$attempts = Helper::get_settings( 'general.auth_throttle_' . $settings_key . '_attempts', null );
			$window   = Helper::get_settings( 'general.auth_throttle_' . $settings_key . '_window_seconds', null );

			// `null` rather than the default as the fallback, so an
			// unconfigured site is distinguishable from one that saved the
			// same number -- and so a saved `0`, which switches throttling
			// off, is honoured instead of being read as "not set".
			if ( null !== $attempts && '' !== $attempts ) {
				$limit[0] = (int) $attempts;
			}

			if ( null !== $window && '' !== $window ) {
				$limit[1] = (int) $window;
			}
		}

		/**
		 * Filter the rate limit for an authentication action.
		 *
		 * Return [0, $window] to switch throttling off for that action.
		 *
		 * @since 1.0.0
		 *
		 * @param array  $limit  [max attempts, window in seconds].
		 * @param string $action Action key.
		 */
		$limit = apply_filters( 'hubu/auth/rate_limit', $limit, $action );

		return [
			max( 0, (int) ( $limit[0] ?? 10 ) ),
			max( 60, (int) ( $limit[1] ?? 900 ) ),
		];
	}

	/**
	 * How long a caller stays locked out after exhausting the allowance.
	 *
	 * Site-wide rather than per-action, as ADR-0004 §5 specifies it: "how long
	 * you are locked out" is one policy, where the allowances differ per action
	 * because the actions cost different amounts. The filter carries the action
	 * so a site that disagrees can vary it.
	 *
	 * Unlike the per-action allowances this applies to `reset` and `otp` too.
	 * Those have no attempt settings deliberately -- they are reached with a
	 * server-issued token -- but nothing about that makes a different lockout
	 * policy right for them.
	 *
	 * @param string $action Action key.
	 * @param int    $window The action's window, which is the floor and the
	 *                       default.
	 * @return int
	 */
	private function get_lockout( string $action, int $window ): int {
		$configured = Helper::get_settings( 'general.auth_throttle_lockout_seconds', null );

		$lockout = ( null !== $configured && '' !== $configured ) ? (int) $configured : $window;

		/**
		 * Filter how long a throttled caller stays locked out.
		 *
		 * @since 1.0.0
		 *
		 * @param int    $lockout Seconds.
		 * @param string $action  Action key.
		 * @param int    $window  The action's window.
		 */
		$lockout = (int) apply_filters( 'hubu/auth/rate_limit_lockout', $lockout, $action, $window );

		/*
		 * Floored at the window, because the counter's TTL IS the window: a
		 * shorter lockout would not separate the two, it would shorten the
		 * window and hand the caller a fresh allowance early. An admin who
		 * types a small number here is trying to be lenient about the lockout,
		 * not to weaken the throttle, and silently doing the second would be a
		 * security control quietly loosened from a settings box.
		 */
		return max( $window, $lockout );
	}

	/**
	 * Build the transient key for an action + subject.
	 *
	 * @param string $action     Action key.
	 * @param string $identifier Optional per-subject discriminator.
	 * @return string
	 */
	private function build_key( string $action, string $identifier ): string {
		$subject = $this->get_client_ip() . '|' . $this->normalise_identifier( $identifier );

		// Transient keys are capped at 172 chars; hashing also keeps the raw
		// address and the submitted username out of the options table. The
		// hash is keyed with Hubu's own secret, never a WordPress auth salt.
		$hash = hash_hmac( 'sha256', $subject, Site_Secret::derive( 'rate-limit' ) );

		return self::PREFIX . $action . '_' . substr( $hash, 0, 32 );
	}

	/**
	 * Best-effort client address.
	 *
	 * Proxy headers are spoofable, so they are ignored unless a site owner
	 * opts in — behind a real reverse proxy, hook the filter and return the
	 * address your proxy is known to set.
	 *
	 * @return string
	 */
	private function get_client_ip(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] )
			? (string) filter_var( wp_unslash( $_SERVER['REMOTE_ADDR'] ), FILTER_VALIDATE_IP )
			: '';

		/**
		 * Filter the client address used for rate limiting.
		 *
		 * @since 1.0.0
		 *
		 * @param string $ip Validated REMOTE_ADDR, or '' when it is unusable.
		 */
		$ip = (string) apply_filters( 'hubu/auth/client_ip', $ip );

		// An empty address collapses every anonymous caller into one bucket,
		// which is the safe direction to fail.
		return '' === $ip ? 'unknown' : $ip;
	}
}

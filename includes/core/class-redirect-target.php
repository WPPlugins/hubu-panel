<?php
/**
 * Redirect_Target — where a caller asked to be sent, judged once.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core;

use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/*
 * A sign-in is rarely the thing somebody came to do. They followed a link to a
 * page, were asked to authenticate, and want that page afterwards — which is
 * what `?redirect_to=` on an auth page means.
 *
 * The awkward part is that authentication here is a MULTI-STEP flow. An
 * identifier is submitted, methods are offered, a code is issued on another
 * page, the code is verified, and only then is anybody signed in. Every one of
 * those steps has to hand the destination on, and each is a fresh HTTP request
 * whose own URL need not repeat it. So the question "where does this person go
 * when we are done" is asked four or five times per sign-in, by four or five
 * different classes.
 *
 * WHY THIS IS ONE CLASS
 *
 * Because the alternative is what happened to the phone number. `Phone_Number`
 * exists because a three-part decomposition was written out at three call
 * sites and gave three different answers; `User_Meta_Keys` exists because one
 * meta key appeared in thirteen files and one copy drifted. A destination that
 * four classes each validate for themselves is the same setup: four chances to
 * disagree about whether a target is allowed, and the one that disagrees
 * leniently is an open redirect.
 *
 * SECURITY, WHICH IS THE WHOLE REASON THIS IS NOT A ONE-LINER
 *
 * `esc_url_raw()` cleans a URL. It does NOT constrain the host. So on its own
 * it happily returns a URL on any other host — and a link that authenticates
 * somebody and then hands them to an attacker's page is a phishing primitive,
 * not a convenience. `wp_validate_redirect()` is what refuses an off-host
 * target, and it is given `''` as the fallback here rather than a default
 * destination: a rejected target must read as "the caller asked for nothing",
 * so the ordinary logic picks the destination instead of silently inheriting
 * somebody else's idea of one.
 *
 * A site that legitimately redirects to another host adds it to WordPress's
 * own `allowed_redirect_hosts`. The filter below runs BEFORE validation and
 * cannot be used to get around it.
 */

/**
 * The one reading of `redirect_to`.
 */
final class Redirect_Target {

	use Hooker;

	/**
	 * The request key, named once.
	 *
	 * `redirect_to` rather than `redirect_url`: WordPress uses this name on
	 * `wp-login.php`, so a link built by anything else in the ecosystem
	 * already carries it. `redirect_url` is a DIFFERENT thing in this
	 * module's envelope — where the FLOW goes next, which is the two-steps
	 * page or the sign-up page. Where the USER goes when the flow is finished
	 * is this. Answering both questions with one key is what makes a hand-off
	 * overwrite the destination.
	 */
	public const KEY = 'redirect_to';

	/**
	 * Hooker is an instance trait; this holds the one instance the static
	 * accessor dispatches through.
	 *
	 * @var self|null
	 */
	private static ?self $hooks = null;

	/**
	 * Not constructible: this is a reading, not a collaborator.
	 */
	private function __construct() {
	}

	/**
	 * Where the caller asked to be sent, if it is somewhere they may go.
	 *
	 * Reads the STEP'S OWN PAYLOAD first and the query string second. The
	 * payload is how a step carries the value forward — a two-steps page is a
	 * fresh page load, and its own URL need not repeat the destination — and a
	 * query parameter is how the value arrives in the first place.
	 *
	 * @param array<string,mixed> $payload The current step's request data.
	 * @return string A target that passed validation, or '' for none.
	 */
	public static function requested( array $payload = array() ): string {
		/*
		 * Scoped to the one read, and to one sniff.
		 *
		 * `phpcs:ignore` covers only the NEXT line, and the expression below
		 * spans three — the formatter that runs on commit reflowed it and the
		 * annotation stopped covering the line the sniff actually flags. A
		 * bounded disable/enable pair survives reformatting.
		 *
		 * There is no nonce to verify: this is a read-only GET parameter that
		 * arrives on a public login link, it is `esc_url_raw()`d on the way in
		 * and host-validated by `wp_validate_redirect()` on the way out, and
		 * requiring a nonce would break the ordinary case of linking somebody
		 * to a page that needs sign-in.
		 */
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$from_query = isset( $_REQUEST[ self::KEY ] ) && is_string( $_REQUEST[ self::KEY ] )
			? esc_url_raw( wp_unslash( $_REQUEST[ self::KEY ] ) )
			: null;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$raw = self::first_non_empty( $payload[ self::KEY ] ?? null, $from_query );

		if ( '' === $raw ) {
			return '';
		}

		/**
		 * Filter the destination a caller asked for, before it is validated.
		 *
		 * Runs BEFORE `wp_validate_redirect()`, so returning an off-host URL
		 * here does not bypass the host check — a site that means to allow
		 * another host adds it to `allowed_redirect_hosts`.
		 *
		 * @since 1.0.0
		 *
		 * @param string              $raw     The cleaned but unvalidated target.
		 * @param array<string,mixed> $payload The step's request data.
		 */
		$raw = (string) self::hooks()->do_filter( 'auth/requested_redirect_to', esc_url_raw( $raw ), $payload );

		// '' as the fallback, NOT a default destination: a refused target must
		// mean "nothing was asked for".
		return (string) wp_validate_redirect( $raw, '' );
	}

	/**
	 * The page this request addressed, as a target to come back to.
	 *
	 * What a guard hands to the sign-in page when it turns a guest away: the
	 * WHOLE address — endpoint, sub-value and query string — so somebody who
	 * opened `/panel/account/security/?tab=2` returns there, not to the panel's
	 * front page. A fragment never reaches the server and cannot be kept.
	 *
	 * @since 1.0.2
	 *
	 * @return string An absolute URL on this site, or '' when there is none.
	 */
	public static function current(): string {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Only the path is used, rebuilt on this site's origin and judged by on_this_site().
		$path = isset( $_SERVER['REQUEST_URI'] ) && is_string( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '';

		return self::on_this_site( $path );
	}

	/**
	 * A path of this site, as an absolute URL that passed validation.
	 *
	 * The path is a request path, so it already holds any directory the site
	 * lives in: it goes on the site's ORIGIN, not on its home URL, or a site in
	 * `/blog` would come back as `/blog/blog/…`. Anything that is not a plain
	 * path — a full URL, or `//host` which a browser reads as one — is refused
	 * rather than repaired.
	 *
	 * @since 1.0.2
	 *
	 * @param string $path A request path, starting with `/`.
	 * @return string An absolute URL, or '' when the path is refused.
	 */
	public static function on_this_site( string $path ): string {
		$home = wp_parse_url( home_url() );

		if ( '' === $path || '/' !== $path[0] || 0 === strpos( $path, '//' ) || 0 === strpos( $path, '/\\' ) ) {
			return '';
		}

		if ( ! is_array( $home ) || empty( $home['host'] ) ) {
			return '';
		}

		$origin = ( $home['scheme'] ?? 'http' ) . '://' . $home['host'] . ( isset( $home['port'] ) ? ':' . $home['port'] : '' );

		return (string) wp_validate_redirect( esc_url_raw( $origin . $path ), '' );
	}

	/**
	 * The payload entry that carries the target to the next step.
	 *
	 * Empty when there is nothing to carry, so the key is ABSENT from the
	 * envelope rather than present and empty — a client carrying `''` forward
	 * eventually navigates to the page it is already on, which is the dead end
	 * this whole mechanism exists to avoid.
	 *
	 * @param string $target A target from {@see self::requested()}.
	 * @return array<string,string>
	 */
	public static function carried( string $target ): array {
		return '' === $target ? array() : array( self::KEY => $target );
	}

	/**
	 * Add the target to a URL as a query parameter.
	 *
	 * Through `add_query_arg()` for the `?`-versus-`&` decision, because
	 * `$url . '?redirect_to=' . $target` produces a SECOND `?` on a URL that
	 * already has a query string — and endpoint URLs do, under Plain
	 * permalinks.
	 *
	 * And `rawurlencode()`d explicitly, because `add_query_arg()` does NOT
	 * encode values — verified against this install rather than assumed. An
	 * unencoded target carrying `?` or `&` leaks into the OUTER query string,
	 * so `/panel/orders?a=1&b=2` arrives as three parameters of the auth page
	 * and the destination is truncated at the first `?`.
	 *
	 * @param string $url    The URL to extend.
	 * @param string $target A target from {@see self::requested()}.
	 * @return string
	 */
	public static function appended( string $url, string $target ): string {
		if ( '' === $target || '' === $url ) {
			return $url;
		}

		return add_query_arg( self::KEY, rawurlencode( $target ), $url );
	}

	/**
	 * The first of the candidates that is a non-blank string.
	 *
	 * @param mixed ...$candidates Values in precedence order.
	 * @return string
	 */
	private static function first_non_empty( ...$candidates ): string {
		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return trim( $candidate );
			}
		}

		return '';
	}

	/**
	 * The lazily built Hooker carrier.
	 *
	 * @return self
	 */
	private static function hooks(): self {
		if ( null === self::$hooks ) {
			self::$hooks = new self();
		}

		return self::$hooks;
	}
}

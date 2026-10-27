<?php
/**
 * Account_Summary — the part of an account the login flow actually needs.
 *
 * `WP_User` was leaking into every layer, including the two places a
 * credential verifier now lives. That is a problem beyond tidiness: a
 * verifier that receives a `WP_User` can reach `->roles`, `->caps`, the whole
 * meta table and `wp_update_user()`, so nothing in the type system says a
 * strategy whose one job is "check a proof of identity" will not quietly
 * rewrite the account it is checking.
 *
 * This carries the four fields identification and delivery need, and nothing
 * else. It is immutable, it holds no `WP_User`, and it has no way to write.
 *
 * DELIBERATELY ABSENT: the phone number. Free does not own the phone meta key
 * — Pro's `Otp_Notification_Service` resolves it, and the `up_phone` /
 * `hubu_phone` divergence that silently killed reset-by-SMS for months was
 * exactly a second reader naming its own key. A verifier that needs a phone
 * asks the service that owns it, with the id from here.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Domain\Dto
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Domain\Dto;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * An immutable, read-only view of one resolved account.
 */
final class Account_Summary {

	/**
	 * WordPress user id.
	 *
	 * @var int
	 */
	private int $id;

	/**
	 * The `user_login` value. Needed because `wp_authenticate()` and the
	 * `wp_login` action are both keyed on it, not on the id.
	 *
	 * @var string
	 */
	private string $login;

	/**
	 * Registered email address, or `''` when the account has none.
	 *
	 * @var string
	 */
	private string $email;

	/**
	 * Display name, for the greeting in a success response.
	 *
	 * @var string
	 */
	private string $display_name;

	/**
	 * Constructor.
	 *
	 * @param int    $id           WordPress user id. Must be positive.
	 * @param string $login        The `user_login` value. Must be non-empty.
	 * @param string $email        Registered email, or `''`.
	 * @param string $display_name Display name, defaults to the login.
	 *
	 * @throws InvalidArgumentException If the id or login could not identify an account.
	 */
	public function __construct( int $id, string $login, string $email = '', string $display_name = '' ) {
		// Guarded rather than trusted. `get_user_by()` answers `false` for a
		// miss, and the audit found two paths that passed that `false` on into
		// an id-typed parameter, where it became `0` and addressed nobody. An
		// Account_Summary that exists is an account that was found.
		if ( $id <= 0 ) {
			throw new InvalidArgumentException( 'An account summary needs a positive user id.' );
		}

		if ( '' === trim( $login ) ) {
			throw new InvalidArgumentException( 'An account summary needs a non-empty user login.' );
		}

		$this->id           = $id;
		$this->login        = $login;
		$this->email        = $email;
		$this->display_name = '' !== $display_name ? $display_name : $login;
	}

	/**
	 * WordPress user id.
	 *
	 * @return int
	 */
	public function id(): int {
		return $this->id;
	}

	/**
	 * The `user_login` value.
	 *
	 * @return string
	 */
	public function login(): string {
		return $this->login;
	}

	/**
	 * Registered email address, possibly `''`.
	 *
	 * @return string
	 */
	public function email(): string {
		return $this->email;
	}

	/**
	 * Display name; never empty, falls back to the login.
	 *
	 * @return string
	 */
	public function display_name(): string {
		return $this->display_name;
	}

	/**
	 * Whether this account has an email address a code could be sent to.
	 *
	 * @return bool
	 */
	public function has_email(): bool {
		return '' !== trim( $this->email );
	}
}

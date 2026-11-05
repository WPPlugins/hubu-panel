<?php
/**
 * The user-meta keys Hubu owns, named once.
 *
 * A user's phone number is a profile/identity fact, not a notification one, so
 * the key it is stored under belongs in the kernel both plugins already depend
 * on — `Hubu\Core`, home of the shared container and exception hierarchy — and
 * not in whichever module happened to name it first. Auth, panel, the
 * notification resolver and Pro all read it; routing them through the
 * notification module for a profile key would invert the layering.
 *
 * Why a class instead of thirty string literals: the literal `hubu_phone` used
 * to appear in thirteen production files. One of those copies drifted to a key
 * nothing ever wrote, and password-reset-by-SMS silently sent nothing for
 * months with no log line to say so. Thirty independent literals cannot be kept
 * in agreement by convention; one definition can.
 *
 * The single override point stays the filter the notification module already
 * published, `hubu/notification/user_phone_meta_key`. It is applied HERE, once,
 * so every consumer of `phone()` honours a site's override — including the
 * companion `_main`/`_country` keys, which are derived from the resolved key
 * rather than re-stated.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Core;

use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * User_Meta_Keys class.
 */
final class User_Meta_Keys {

	use Hooker;

	/**
	 * The user-meta key a phone number is stored under, absent a site override.
	 *
	 * THE definition. This is the only place in production code the string is
	 * allowed to be written; `tests/unit/class-phone-meta-key-lock-test.php`
	 * fails the build if a second copy appears.
	 *
	 * @var string
	 */
	public const PHONE = 'hubu_phone';

	/**
	 * The user-meta key an account's sign-in status is stored under.
	 *
	 * ADR-0004 decision 7. Here rather than in the authentication module for
	 * the same reason `PHONE` is: it is a profile fact that more than one
	 * consumer reads -- the login guard, and the user-edit screen that sets
	 * it -- and a key named in two places is a key that drifts.
	 *
	 * ABSENCE MEANS ACTIVE. No existing account has this meta, so any other
	 * reading would lock every user out of every site on upgrade. Only a
	 * deliberate admin action ever writes it.
	 *
	 * @var string
	 */
	public const ACCOUNT_STATUS = 'hubu_account_status';

	/**
	 * Hooker-relative tag of the one override point. Resolves to
	 * `hubu/notification/user_phone_meta_key` — the tag the notification
	 * module published and third-party sites already filter, kept verbatim so
	 * moving the key here does not silently retire anyone's override.
	 *
	 * @var string
	 */
	private const PHONE_FILTER = 'notification/user_phone_meta_key';

	/**
	 * Hooker is an instance trait; this holds the one instance the static
	 * accessors dispatch through. The RESOLVED KEY is deliberately not cached:
	 * a filter added after the first call must still take effect.
	 *
	 * @var self|null
	 */
	private static ?self $hooks = null;

	/**
	 * Not constructible from outside: this class is a set of keys, not a
	 * collaborator.
	 */
	private function __construct() {
	}

	/**
	 * The key an account's sign-in status is stored under.
	 *
	 * No filter: unlike the phone key, nothing has ever published an override
	 * for this and there is no existing site convention to preserve. One can
	 * be added when somebody needs it, which is cheaper than retiring one
	 * nobody used.
	 *
	 * @return string
	 */
	public static function account_status(): string {
		return self::ACCOUNT_STATUS;
	}

	/**
	 * The user-meta key a phone number is stored under on this site.
	 *
	 * @return string
	 */
	public static function phone(): string {
		return self::hooks()->filtered_phone();
	}

	/**
	 * The companion key holding the national part of the phone number.
	 *
	 * @return string
	 */
	public static function phone_main(): string {
		return self::phone() . '_main';
	}

	/**
	 * The companion key holding the phone number's country dial code.
	 *
	 * @return string
	 */
	public static function phone_country(): string {
		return self::phone() . '_country';
	}

	/**
	 * Apply the override filter, refusing anything that is not a usable key.
	 *
	 * A filter returning `''`, null or an array must not be allowed through:
	 * an empty meta key makes every phone lookup resolve to nothing, which is
	 * the exact failure mode this class exists to prevent.
	 *
	 * @return string
	 */
	private function filtered_phone(): string {
		// Real tag: hubu/notification/user_phone_meta_key.
		$key = $this->do_filter( self::PHONE_FILTER, self::PHONE );

		if ( ! is_string( $key ) || '' === $key ) {
			return self::PHONE;
		}

		return $key;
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

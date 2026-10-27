<?php
/**
 * Recipient resolver.
 *
 * The single place a `Recipient` value object becomes the actual address a
 * channel sends to. Before this class existed, the phone-number lookup was
 * duplicated across the codebase under two different user-meta keys
 * (`hubu_phone` in most places, `up_phone` in one) — the second copy silently
 * killed an entire SMS flow, because it always resolved to nothing. Every
 * other call site must go through `phone_for()`/`email_for()` here instead of
 * reading user meta directly, so there is exactly one lookup to get right.
 *
 * @since      1.9.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Application;

use Hubu\Core\Identity\Email_Address;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\User_Meta_Keys;
use Hubu\Notification\Domain\Value_Objects\Recipient;

defined( 'ABSPATH' ) || exit;

/**
 * Recipient_Resolver class.
 */
final class Recipient_Resolver {

	/**
	 * User-meta key a phone number is stored under, absent a filter override.
	 *
	 * Mirrors `Hubu\Core\User_Meta_Keys::PHONE` rather than restating it: a
	 * phone number is a profile fact, so the key is owned by the kernel and
	 * merely republished here for the callers that already read this constant.
	 */
	public const DEFAULT_PHONE_META_KEY = User_Meta_Keys::PHONE;

	/**
	 * Constructor. No required collaborators.
	 */
	public function __construct() {
	}

	/**
	 * The email address a recipient resolves to, or null when it has none.
	 *
	 * @param Recipient $recipient Recipient to resolve.
	 * @return string|null
	 */
	public function email_for( Recipient $recipient ): ?string {
		switch ( $recipient->type() ) {
			case Recipient::TYPE_EMAIL:
				return self::address_or_null( $recipient->value() );

			case Recipient::TYPE_USER:
				$user_id = $recipient->user_id();

				if ( null === $user_id ) {
					return null;
				}

				$user = get_userdata( $user_id );

				// Deleted/nonexistent user id: never dereference $user.
				if ( ! $user ) {
					return null;
				}

				return self::address_or_null( (string) ( $user->user_email ?? '' ) );

			case Recipient::TYPE_RAW:
				// A raw value may still happen to be an email address.
				return self::address_or_null( $recipient->value() );

			case Recipient::TYPE_PHONE:
			default:
				// A phone number never yields an email.
				return null;
		}
	}

	/**
	 * The phone number a recipient resolves to, or null when it has none.
	 *
	 * @param Recipient $recipient Recipient to resolve.
	 * @return string|null
	 */
	public function phone_for( Recipient $recipient ): ?string {
		switch ( $recipient->type() ) {
			case Recipient::TYPE_PHONE:
				return trim( $recipient->value() );

			case Recipient::TYPE_USER:
				$user_id = $recipient->user_id();

				if ( null === $user_id ) {
					return null;
				}

				// This is the ONLY place a user id becomes a phone number —
				// see class docblock. Always through phone_meta_key(), never
				// a hardcoded meta key at the call site.
				$meta = get_user_meta( $user_id, $this->phone_meta_key(), true );

				if ( ! is_string( $meta ) ) {
					return null;
				}

				$meta = trim( $meta );

				return '' === $meta ? null : $meta;

			case Recipient::TYPE_RAW:
				// A raw value may still happen to be a phone number. The shape
				// is Phone_Number's, shared with Recipient's own classifier.
				$phone = Phone_Number::try_from( $recipient->value() );

				return null === $phone ? null : $phone->full();

			case Recipient::TYPE_EMAIL:
			default:
				return null;
		}
	}

	/**
	 * A usable email address, or null.
	 *
	 * @param string $candidate Candidate address.
	 * @return string|null
	 */
	private static function address_or_null( string $candidate ): ?string {
		$email = Email_Address::try_from( $candidate );

		return null === $email ? null : $email->value();
	}

	/**
	 * User-meta key a phone number is stored under.
	 *
	 * @return string
	 */
	public function phone_meta_key(): string {
		// Delegated, not duplicated: `User_Meta_Keys::phone()` applies the same
		// `hubu/notification/user_phone_meta_key` filter this method used to
		// apply itself, so this resolver and every auth/panel/Pro consumer can
		// never disagree about which key a site stores phone numbers under.
		return User_Meta_Keys::phone();
	}
}

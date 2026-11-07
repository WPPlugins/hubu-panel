<?php
/**
 * Recipient languages through Hubu's language layer.
 *
 * Dark sites (one language) stamp nothing and switch nothing, so their
 * notifications are byte-for-byte what they were (D9). Native sites (several
 * WordPress languages, no multilingual plugin) and provider sites send each
 * recipient their own language.
 *
 * The user's language is WordPress's own profile `locale` (spec P2): what the
 * member chose in their account, or what Hubu wrote when they registered.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Core\I18n\Language_Context;
use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Recipient_Language_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * I18n_Recipient_Language class.
 */
final class I18n_Recipient_Language implements Recipient_Language_Interface {

	/**
	 * Constructor.
	 *
	 * @param Language_Context|null $context     Language layer; `hubu()->i18n` when null.
	 * @param callable|null         $user_locale `fn( int $user_id ): string`; the profile locale (tests).
	 */
	public function __construct(
		private ?Language_Context $context = null,
		private $user_locale = null
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function stamp( Notification_Data $notification ): Notification_Data {
		$context = $this->context();

		if ( null === $context || Language_Context::MODE_DARK === $context->mode() ) {
			return $notification;
		}

		$request = $context->current()->code();
		$default = $context->default()->code();
		$found   = array();

		// One query for every user's meta instead of one per recipient: a
		// batch has up to 200 of them.
		$user_ids = array_values( array_filter( array_map( static fn( $recipient ) => $recipient->user_id(), $notification->recipients() ) ) );
		if ( null === $this->user_locale && count( $user_ids ) > 1 && function_exists( 'update_meta_cache' ) ) {
			update_meta_cache( 'user', $user_ids );
		}

		foreach ( $notification->recipients() as $recipient ) {
			if ( null !== $notification->language_for( $recipient ) ) {
				continue;
			}

			$code = $request;

			if ( null !== $recipient->user_id() ) {
				$locale   = $this->user_locale( (int) $recipient->user_id() );
				$language = '' === $locale ? null : $context->for_locale( $locale );
				$code     = null !== $language ? $language->code() : $default;
			}

			$found[ $recipient->to_storage() ] = $code;
		}

		return array() === $found ? $notification : $notification->with_languages( $found );
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_in( string $code, callable $callback ) {
		$context = $this->context();

		return null === $context ? $callback() : $context->with_language( $code, $callback );
	}

	/**
	 * The language layer, if this Free has one.
	 *
	 * @return Language_Context|null
	 */
	private function context(): ?Language_Context {
		if ( null !== $this->context ) {
			return $this->context;
		}

		$context = function_exists( 'hubu' ) ? ( hubu()->i18n ?? null ) : null;

		return $context instanceof Language_Context ? $context : null;
	}

	/**
	 * The user's own profile locale, '' when they chose none.
	 *
	 * Read raw from user meta, not through get_user_locale(): that falls back
	 * to the SITE locale, which would hide "no choice" and send every member
	 * without one the sender's site language instead of the default
	 * language's.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private function user_locale( int $user_id ): string {
		if ( null !== $this->user_locale ) {
			return (string) ( $this->user_locale )( $user_id );
		}

		return (string) get_user_meta( $user_id, 'locale', true );
	}
}

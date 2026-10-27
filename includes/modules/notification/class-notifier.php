<?php
/**
 * Notification module facade.
 *
 * THE MODULE'S ONLY STATIC SURFACE. Everything else in this module is
 * constructor-injected and reachable through the composition root's container;
 * this class exists so a caller that has no container of its own — a handler,
 * a legacy class, a Pro module — can raise a notification in one fluent line
 * without reaching into the module's internals.
 *
 * The FQN (`Hubu\Notification\Notifier`) is deliberately unchanged from the
 * facade it replaces, so every existing `use Hubu\Notification\Notifier;`
 * keeps working. The RETURN TYPES changed: `trigger()` now yields a
 * `Notification_Builder` whose `dispatch()` returns a `Hubu\Response`, where
 * the predecessor returned a bool.
 *
 * Never fatals and never returns null. When the module has not booted — the
 * module manager did not load it, or it is being called before `init` 5 —
 * `trigger()` still returns a real builder whose `dispatch()` reports
 * `not_ready`, so a caller's fluent chain cannot explode mid-statement.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification;

use Hubu\Notification\Application\Notification_Builder;
use Hubu\Notification\Application\Notification_Service;
use Hubu\Notification\Domain\Channel_Registry_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Static entry point to the notification module.
 */
final class Notifier {

	/**
	 * Start building a notification for an event.
	 *
	 * @param string $event Event key, e.g. `password_reset`.
	 * @return Notification_Builder Fluent builder; `dispatch()` returns a `Hubu\Response`.
	 */
	public static function trigger( string $event ): Notification_Builder {
		// A null service yields a builder whose dispatch() answers
		// `not_ready` — see the class docblock.
		return new Notification_Builder( self::service(), $event );
	}

	/**
	 * Every registered channel, keyed by channel id.
	 *
	 * This is the published replacement for the old
	 * bootstrap-singleton → registry → get_all_channels() reach-in that the
	 * Pro announcement module performed. Consumers ask the facade; they never
	 * walk the module's internals.
	 *
	 * @return array<string, \Hubu\Notification\Domain\Channel_Interface> Empty when the module has not booted.
	 */
	public static function channels(): array {
		$module = Notification::instance();

		if ( null === $module || ! $module->is_ready() ) {
			return array();
		}

		return $module->container()->get( Channel_Registry_Interface::class )->all();
	}

	/**
	 * Whether the module booted and is able to dispatch.
	 *
	 * @return bool
	 */
	public static function is_ready(): bool {
		$module = Notification::instance();

		return null !== $module && $module->is_ready();
	}

	/**
	 * Runtime status: queue availability, per-channel configuration, and
	 * delivery counts by status.
	 *
	 * @return array<string, mixed>
	 */
	public static function status(): array {
		$service = self::service();

		if ( null === $service ) {
			return array(
				'ready'           => false,
				'queue_available' => false,
				'channels'        => array(),
				'deliveries'      => array(),
			);
		}

		return array_merge( array( 'ready' => true ), $service->status() );
	}

	/**
	 * Resolve the dispatch service from the composition root, or null when
	 * the module has not booted.
	 *
	 * @return Notification_Service|null
	 */
	private static function service(): ?Notification_Service {
		$module = Notification::instance();

		if ( null === $module || ! $module->is_ready() ) {
			return null;
		}

		return $module->container()->get( Notification_Service::class );
	}
}

/**
 * Usage.
 *
 * Immediate send, literal content:
 *
 *     $response = Notifier::trigger( 'password_reset' )
 *         ->to( $user->user_email )
 *         ->content( 'Reset your password: {{link}}' )
 *         ->with( array( 'link' => $reset_link ) )
 *         ->via( array( 'email' ) )
 *         ->user( $user->ID )
 *         ->dispatch();
 *
 *     if ( $response->is_error() ) { … }
 *
 * Registered template (preferred — the body becomes admin-editable):
 *
 *     Notifier::trigger( 'password_reset' )
 *         ->to( $user->ID )
 *         ->template( 'auth_password_reset_email' )
 *         ->with( array( 'link' => $reset_link ) )
 *         ->dispatch();
 *
 * Scheduled send across several channels:
 *
 *     Notifier::trigger( 'payment_reminder' )
 *         ->to( array( 123, 456 ) )
 *         ->template( 'billing_payment_reminder_email' )
 *         ->with( array( 'amount' => 99.99 ) )
 *         ->via( array( 'email', 'sms' ) )
 *         ->schedule( '+3 days' )
 *         ->dispatch();
 *
 * Fan out to a large audience — hand over the WHOLE recipient set and let the
 * module chunk it across queued jobs. No `array_chunk`, no
 * `as_schedule_single_action()`, no batch-size constant on the caller's side:
 *
 *     Notifier::trigger( 'announcement_published' )
 *         ->to( $user_ids )              // 10 or 10 000 — the caller does not care.
 *         ->template( 'announcement_published_email' )
 *         ->via( array( 'email' ) )
 *         ->batched()                    // ->batched( 500 ) to suggest a size.
 *         ->dispatch();
 *
 * Answers `notification_batched`, `notification_batched_partial`, or
 * `queue_unavailable` (which sends NOTHING — there is deliberately no inline
 * fallback; see the module README).
 *
 * Contribute a channel (real tag: `hubu/notification/channels`; the value may
 * be a class name for an argument-less channel, or an already-constructed
 * Channel_Interface instance for one with dependencies):
 *
 *     add_filter( 'hubu/notification/channels', function ( array $channels ) {
 *         $channels[] = new \MyPlugin\Channels\Slack_Channel( $deps );
 *         return $channels;
 *     } );
 *
 * Contribute a template (real tag: `hubu/notification/templates`):
 *
 *     add_filter( 'hubu/notification/templates', function ( array $templates ) {
 *         $templates[] = Template_Definition::create( … );
 *         return $templates;
 *     } );
 */

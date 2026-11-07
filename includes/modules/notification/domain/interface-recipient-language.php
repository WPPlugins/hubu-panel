<?php
/**
 * The language each recipient receives a notification in (W-04, spec §5.3).
 *
 * A port: the application layer decides WHEN languages are resolved (at
 * dispatch or enqueue) and that each delivery renders in its recipient's
 * language; the adapter decides HOW (Hubu's language layer, WordPress's
 * locale switch).
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain
 * @author     Hubu <support@hubu.pro>
 * @api
 */

declare( strict_types=1 );

namespace Hubu\Notification\Domain;

use Hubu\Notification\Domain\Dto\Notification_Data;

defined( 'ABSPATH' ) || exit;

/**
 * Recipient_Language_Interface.
 */
interface Recipient_Language_Interface {

	/**
	 * Fill in the language of every recipient that has none yet.
	 *
	 * Order: a language already on the notification (set by the caller,
	 * e.g. stamped on a ticket), else the user's own language, else the
	 * language of the request that is sending. Returns the notification
	 * unchanged when the site has one language.
	 *
	 * @param Notification_Data $notification Notification.
	 * @return Notification_Data
	 */
	public function stamp( Notification_Data $notification ): Notification_Data;

	/**
	 * Run `$callback` in a language, then come back.
	 *
	 * @param string   $code     Language code.
	 * @param callable $callback What to run.
	 * @return mixed The callback's result.
	 */
	public function run_in( string $code, callable $callback );
}

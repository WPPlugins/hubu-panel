<?php
/**
 * No recipient languages: every delivery renders in the sending request's
 * language, as before the language layer. The default for callers that
 * construct the application services without one (older wiring, tests).
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Recipient_Language_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Null_Recipient_Language class.
 */
final class Null_Recipient_Language implements Recipient_Language_Interface {

	/**
	 * {@inheritDoc}
	 */
	public function stamp( Notification_Data $notification ): Notification_Data {
		return $notification;
	}

	/**
	 * {@inheritDoc}
	 */
	public function run_in( string $code, callable $callback ) {
		return $callback();
	}
}

<?php
/**
 * Notification channel contract.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain;

use Hubu\Notification\Domain\Dto\Delivery_Receipt;
use Hubu\Notification\Domain\Dto\Notification_Data;

defined( 'ABSPATH' ) || exit;

/**
 * Channel_Interface.
 *
 * One outbound medium (email, sms, push, voice, …). Implementations live in
 * Infrastructure and must never return a `Hubu\Response` — infrastructure
 * throws typed exceptions, and the Application layer decides what a failure
 * means (R3.24/R3.25).
 */
interface Channel_Interface {

	/**
	 * Stable channel id, e.g. `email`, `sms`.
	 *
	 * @return string
	 */
	public function get_id(): string;

	/**
	 * Admin-facing name.
	 *
	 * @return string
	 */
	public function get_name(): string;

	/**
	 * Content format this channel renders templates in.
	 *
	 * @return string One of Template_Definition::FORMAT_HTML|FORMAT_TEXT.
	 */
	public function get_content_format(): string;

	/**
	 * Whether this channel has everything it needs (credentials, sender id,
	 * …) to attempt a send at all.
	 *
	 * @return bool
	 */
	public function is_configured(): bool;

	/**
	 * Attempt delivery to every recipient the notification targets on this
	 * channel.
	 *
	 * Per-recipient problems (bad address, nothing to send to on this
	 * channel, provider rejected this one message) are never thrown — they
	 * are `Delivery::failed()`/`Delivery::skipped()` entries inside the
	 * returned receipt, so one bad recipient never aborts the others.
	 *
	 * @param Notification_Data $notification Notification to dispatch.
	 * @return Delivery_Receipt
	 * @throws \Hubu\Core\Exceptions\Channel_Exception Channel-wide infrastructure failure only (not configured, transport down, …).
	 */
	public function send( Notification_Data $notification ): Delivery_Receipt;
}

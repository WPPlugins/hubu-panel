<?php
/**
 * Delivery receipt data transfer object.
 *
 * What one channel's `send()` call produced: one `Delivery` per recipient it
 * was asked to reach. An empty receipt (zero deliveries) is legal — it means
 * the channel had nobody addressable among the recipients it was given — and
 * must never be read as a success; `has_any_success()` is false for it just
 * like a receipt full of failures would be.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain\Dto
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain\Dto;

use Hubu\Notification\Domain\Value_Objects\Delivery;
use Hubu\Notification\Domain\Value_Objects\Recipient;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery_Receipt class.
 */
final class Delivery_Receipt {

	/**
	 * Constructor. Private — build through a named factory below.
	 *
	 * @param string     $channel_id  Channel this receipt is from.
	 * @param Delivery[] $deliveries  One outcome per recipient attempted.
	 */
	private function __construct(
		private string $channel_id,
		private array $deliveries
	) {
	}

	/**
	 * Build a receipt from a channel's own delivery outcomes.
	 *
	 * @param string     $channel_id Channel this receipt is from.
	 * @param Delivery[] $deliveries One outcome per recipient attempted; may be empty.
	 * @return self
	 */
	public static function of( string $channel_id, array $deliveries ): self {
		foreach ( $deliveries as $delivery ) {
			if ( ! $delivery instanceof Delivery ) {
				throw new InvalidArgumentException( 'Every delivery must be a Delivery instance.' );
			}
		}

		return new self( $channel_id, array_values( $deliveries ) );
	}

	/**
	 * Build a receipt for a channel that failed outright before it could
	 * attempt any individual recipient — every recipient becomes a failed
	 * `Delivery` sharing the same error.
	 *
	 * @param string      $channel_id    Channel this receipt is from.
	 * @param Recipient[] $recipients    Recipients the channel was asked to reach.
	 * @param string      $error_code    Stable machine code shared by every entry.
	 * @param string      $error_message Human/log-facing detail shared by every entry.
	 * @param bool        $retryable     Whether retrying later might succeed.
	 * @return self
	 */
	public static function channel_failed( string $channel_id, array $recipients, string $error_code, string $error_message, bool $retryable ): self {
		$deliveries = array();

		foreach ( $recipients as $recipient ) {
			if ( ! $recipient instanceof Recipient ) {
				throw new InvalidArgumentException( 'Every recipient must be a Recipient instance.' );
			}

			$deliveries[] = Delivery::failed( $recipient, $error_code, $error_message, $retryable );
		}

		return new self( $channel_id, $deliveries );
	}

	/**
	 * Channel this receipt is from.
	 *
	 * @return string
	 */
	public function channel_id(): string {
		return $this->channel_id;
	}

	/**
	 * One outcome per recipient attempted.
	 *
	 * @return Delivery[]
	 */
	public function deliveries(): array {
		return $this->deliveries;
	}

	/**
	 * Count of recipients successfully reached.
	 *
	 * @return int
	 */
	public function sent_count(): int {
		return $this->count_by( static fn( Delivery $delivery ): bool => $delivery->is_sent() );
	}

	/**
	 * Count of recipients that could not be reached.
	 *
	 * @return int
	 */
	public function failed_count(): int {
		return $this->count_by( static fn( Delivery $delivery ): bool => $delivery->is_failed() );
	}

	/**
	 * Count of recipients that were never attempted.
	 *
	 * @return int
	 */
	public function skipped_count(): int {
		return $this->count_by( static fn( Delivery $delivery ): bool => $delivery->is_skipped() );
	}

	/**
	 * Whether at least one recipient was successfully reached.
	 *
	 * False for an empty receipt — zero deliveries is never a success (E7).
	 *
	 * @return bool
	 */
	public function has_any_success(): bool {
		return $this->sent_count() > 0;
	}

	/**
	 * Whether this receipt has no deliveries at all.
	 *
	 * @return bool
	 */
	public function is_empty(): bool {
		return array() === $this->deliveries;
	}

	/**
	 * Count deliveries matching a predicate.
	 *
	 * @param callable $predicate Predicate accepting a Delivery, returning bool.
	 * @return int
	 */
	private function count_by( callable $predicate ): int {
		return count( array_filter( $this->deliveries, $predicate ) );
	}

	/**
	 * Serialise to a log/debug-friendly array.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'channel_id'    => $this->channel_id,
			'sent_count'    => $this->sent_count(),
			'failed_count'  => $this->failed_count(),
			'skipped_count' => $this->skipped_count(),
			'deliveries'    => array_map(
				static fn( Delivery $delivery ): array => array(
					'recipient'           => $delivery->recipient()->to_storage(),
					'status'              => $delivery->status(),
					'error_code'          => $delivery->error_code(),
					'error_message'       => $delivery->error_message(),
					'provider_message_id' => $delivery->provider_message_id(),
				),
				$this->deliveries
			),
		);
	}
}

<?php
/**
 * Dispatch report data transfer object.
 *
 * Aggregates one `Delivery_Receipt` per channel a `Notification_Data` was
 * dispatched to, into the whole-notification outcome the application layer
 * reports back to whatever raised the event.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain\Dto
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain\Dto;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Dispatch_Report class.
 */
final class Dispatch_Report {

	/**
	 * Constructor. Private — build through `from_receipts()`.
	 *
	 * @param array<string,Delivery_Receipt> $receipts Channel id => receipt.
	 */
	private function __construct( private array $receipts ) {
	}

	/**
	 * Build a report from one receipt per channel.
	 *
	 * @param array<string,Delivery_Receipt> $receipts Channel id => receipt.
	 * @return self
	 */
	public static function from_receipts( array $receipts ): self {
		foreach ( $receipts as $channel_id => $receipt ) {
			if ( ! is_string( $channel_id ) || '' === $channel_id ) {
				throw new InvalidArgumentException( 'Dispatch report receipts must be keyed by channel id.' );
			}

			if ( ! $receipt instanceof Delivery_Receipt ) {
				throw new InvalidArgumentException( 'Every dispatch report entry must be a Delivery_Receipt instance.' );
			}
		}

		return new self( $receipts );
	}

	/**
	 * Channel id => receipt.
	 *
	 * @return array<string,Delivery_Receipt>
	 */
	public function receipts(): array {
		return $this->receipts;
	}

	/**
	 * The receipt for one channel, or null when that channel was not
	 * attempted.
	 *
	 * @param string $channel_id Channel id.
	 * @return Delivery_Receipt|null
	 */
	public function receipt_for( string $channel_id ): ?Delivery_Receipt {
		return $this->receipts[ $channel_id ] ?? null;
	}

	/**
	 * Total recipients successfully reached, across every channel.
	 *
	 * @return int
	 */
	public function total_sent(): int {
		return $this->sum( static fn( Delivery_Receipt $receipt ): int => $receipt->sent_count() );
	}

	/**
	 * Total recipients that could not be reached, across every channel.
	 *
	 * @return int
	 */
	public function total_failed(): int {
		return $this->sum( static fn( Delivery_Receipt $receipt ): int => $receipt->failed_count() );
	}

	/**
	 * Total recipients that were never attempted, across every channel.
	 *
	 * @return int
	 */
	public function total_skipped(): int {
		return $this->sum( static fn( Delivery_Receipt $receipt ): int => $receipt->skipped_count() );
	}

	/**
	 * Whether at least one delivery was attempted and every single one of
	 * them succeeded.
	 *
	 * @return bool
	 */
	public function all_sent(): bool {
		return $this->total_sent() > 0 && 0 === $this->total_failed() && 0 === $this->total_skipped();
	}

	/**
	 * Whether at least one recipient was successfully reached.
	 *
	 * @return bool
	 */
	public function any_sent(): bool {
		return $this->total_sent() > 0;
	}

	/**
	 * Whether nobody was successfully reached.
	 *
	 * @return bool
	 */
	public function none_sent(): bool {
		return 0 === $this->total_sent();
	}

	/**
	 * Whether any channel actually attempted a delivery — false when every
	 * receipt is empty (E7: an all-empty report is not a dispatch).
	 *
	 * @return bool
	 */
	public function attempted(): bool {
		foreach ( $this->receipts as $receipt ) {
			if ( ! $receipt->is_empty() ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Sum a per-receipt count across every channel.
	 *
	 * @param callable $extractor Accepts a Delivery_Receipt, returns an int.
	 * @return int
	 */
	private function sum( callable $extractor ): int {
		return array_sum( array_map( $extractor, $this->receipts ) );
	}

	/**
	 * Serialise to a log/debug-friendly array.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'total_sent'    => $this->total_sent(),
			'total_failed'  => $this->total_failed(),
			'total_skipped' => $this->total_skipped(),
			'receipts'      => array_map(
				static fn( Delivery_Receipt $receipt ): array => $receipt->to_array(),
				$this->receipts
			),
		);
	}
}

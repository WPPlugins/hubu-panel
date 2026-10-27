<?php
/**
 * Delivery value object.
 *
 * The outcome of trying to reach a single recipient on a single channel.
 * Distinct from a `Delivery_Record`: this is the in-memory result a channel
 * hands back synchronously from `send()`; the record is what a repository
 * persists as a log row from it.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain\Value_Objects
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain\Value_Objects;

defined( 'ABSPATH' ) || exit;

/**
 * Delivery class.
 */
final class Delivery {

	public const STATUS_SENT    = 'sent';
	public const STATUS_FAILED  = 'failed';
	public const STATUS_SKIPPED = 'skipped';

	/**
	 * Constructor. Private — build through a named factory below.
	 *
	 * @param Recipient   $recipient            Recipient this outcome is about.
	 * @param string      $status               One of the STATUS_* constants.
	 * @param string|null $error_code           Stable machine code; for `skipped`, the skip reason.
	 * @param string|null $error_message        Human/log-facing detail; null for `skipped`.
	 * @param string|null $provider_message_id  Provider-assigned id, when sent.
	 * @param bool        $retryable            Whether a failure is worth retrying.
	 */
	private function __construct(
		private Recipient $recipient,
		private string $status,
		private ?string $error_code = null,
		private ?string $error_message = null,
		private ?string $provider_message_id = null,
		private bool $retryable = false
	) {
	}

	/**
	 * The recipient was reached.
	 *
	 * @param Recipient   $recipient           Recipient reached.
	 * @param string|null $provider_message_id Provider-assigned id, if any.
	 * @return self
	 */
	public static function sent( Recipient $recipient, ?string $provider_message_id = null ): self {
		return new self( $recipient, self::STATUS_SENT, null, null, $provider_message_id );
	}

	/**
	 * The attempt to reach the recipient failed.
	 *
	 * @param Recipient $recipient     Recipient that could not be reached.
	 * @param string    $error_code    Stable machine code.
	 * @param string    $error_message Human/log-facing detail.
	 * @param bool      $retryable     Whether retrying later might succeed.
	 * @return self
	 */
	public static function failed( Recipient $recipient, string $error_code, string $error_message, bool $retryable = false ): self {
		return new self( $recipient, self::STATUS_FAILED, $error_code, $error_message, null, $retryable );
	}

	/**
	 * The recipient was never attempted (e.g. no address on this channel).
	 *
	 * The reason is stored as `error_code` so callers that only branch on
	 * `error_code()` do not need a separate accessor for it.
	 *
	 * @param Recipient $recipient Recipient that was skipped.
	 * @param string    $reason    Machine-readable skip reason, e.g. `no_address`.
	 * @return self
	 */
	public static function skipped( Recipient $recipient, string $reason ): self {
		return new self( $recipient, self::STATUS_SKIPPED, $reason );
	}

	/**
	 * Recipient this outcome is about.
	 *
	 * @return Recipient
	 */
	public function recipient(): Recipient {
		return $this->recipient;
	}

	/**
	 * One of the STATUS_* constants.
	 *
	 * @return string
	 */
	public function status(): string {
		return $this->status;
	}

	/**
	 * Stable machine code. For `skipped`, this carries the skip reason.
	 *
	 * @return string|null
	 */
	public function error_code(): ?string {
		return $this->error_code;
	}

	/**
	 * Human/log-facing detail. Always null for `skipped`.
	 *
	 * @return string|null
	 */
	public function error_message(): ?string {
		return $this->error_message;
	}

	/**
	 * Provider-assigned id, when sent.
	 *
	 * @return string|null
	 */
	public function provider_message_id(): ?string {
		return $this->provider_message_id;
	}

	/**
	 * Whether retrying later might succeed. Only ever true for a failed
	 * delivery marked retryable — sent and skipped are never retryable.
	 *
	 * @return bool
	 */
	public function is_retryable(): bool {
		return $this->is_failed() && $this->retryable;
	}

	/**
	 * Whether the recipient was reached.
	 *
	 * @return bool
	 */
	public function is_sent(): bool {
		return self::STATUS_SENT === $this->status;
	}

	/**
	 * Whether the attempt failed.
	 *
	 * @return bool
	 */
	public function is_failed(): bool {
		return self::STATUS_FAILED === $this->status;
	}

	/**
	 * Whether the recipient was never attempted.
	 *
	 * @return bool
	 */
	public function is_skipped(): bool {
		return self::STATUS_SKIPPED === $this->status;
	}
}

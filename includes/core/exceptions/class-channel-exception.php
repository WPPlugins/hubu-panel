<?php
/**
 * Exception thrown when a notification channel cannot deliver.
 *
 * A channel (email, sms, push, voice, …) lives in the Infrastructure layer, so
 * it may not return a `Hubu\Response` — that would couple Infrastructure
 * upward. Instead `Channel_Interface::send()` throws this exception for
 * channel-wide infrastructure failure only, carrying a stable machine
 * `error_code` the Application layer can branch on:
 *
 *     try {
 *         $receipt = $channel->send( $notification );
 *     } catch ( Channel_Exception $e ) {
 *         if ( $e->is_retryable() ) {
 *             // queue::schedule_retry(...)
 *         }
 *     }
 *
 * Per-recipient problems (bad address, no template for that channel, …) are
 * never this exception — they are `Delivery::failed()` / `Delivery::skipped()`
 * entries inside the `Delivery_Receipt` the channel still returns.
 *
 * Messages on this exception are developer- and log-facing, so they are not
 * translated.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\Exceptions
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Exceptions;

use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Channel_Exception class.
 */
final class Channel_Exception extends Hubu_Exception {

	/** A required setting (credentials, sender id, …) is empty. Not retryable — nothing will change until an admin fixes it. */
	public const NOT_CONFIGURED = 'not_configured';

	/** The underlying gateway/transport failed while sending. Retryable. */
	public const TRANSPORT_ERROR = 'transport_error';

	/** The channel cannot run right now for a reason other than configuration (e.g. Action Scheduler down). Retryable. */
	public const UNAVAILABLE = 'unavailable';

	/**
	 * ID of the channel that failed, e.g. `email`, `sms`.
	 *
	 * @var string
	 */
	private string $channel_id;

	/**
	 * Stable machine key the Application layer branches on.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * Setting keys that were empty. Names only — never values.
	 *
	 * @var string[]
	 */
	private array $missing_keys;

	/**
	 * Use the named constructors below rather than `new`.
	 *
	 * @param string         $channel_id   Failing channel ID.
	 * @param string         $error_code   One of the class constants.
	 * @param string         $message      Developer-facing, untranslated.
	 * @param string[]       $missing_keys Setting keys that were empty, if relevant.
	 * @param Throwable|null $previous     Underlying cause, if any.
	 */
	private function __construct(
		string $channel_id,
		string $error_code,
		string $message,
		array $missing_keys = array(),
		?Throwable $previous = null
	) {
		parent::__construct( $message, 0, $previous );

		$this->channel_id   = $channel_id;
		$this->error_code   = $error_code;
		$this->missing_keys = $missing_keys;
	}

	/**
	 * The channel is missing required configuration.
	 *
	 * @param string   $channel_id   Failing channel ID.
	 * @param string[] $missing_keys Setting keys that are empty. Names only — never values.
	 * @return self
	 */
	public static function not_configured( string $channel_id, array $missing_keys = array() ): self {
		$message = array() === $missing_keys
			? sprintf( 'Channel "%s" is not configured.', $channel_id )
			: sprintf( 'Channel "%s" is missing required settings: %s.', $channel_id, implode( ', ', $missing_keys ) );

		return new self( $channel_id, self::NOT_CONFIGURED, $message, $missing_keys );
	}

	/**
	 * The underlying gateway/transport failed while sending.
	 *
	 * @param string         $channel_id Failing channel ID.
	 * @param string         $reason     Transport-level reason.
	 * @param Throwable|null $previous   Underlying cause, if any.
	 * @return self
	 */
	public static function transport( string $channel_id, string $reason, ?Throwable $previous = null ): self {
		return new self(
			$channel_id,
			self::TRANSPORT_ERROR,
			sprintf( 'Channel "%s" transport failed: %s', $channel_id, $reason ),
			array(),
			$previous
		);
	}

	/**
	 * The channel cannot run right now for a reason other than configuration.
	 *
	 * @param string $channel_id Failing channel ID.
	 * @param string $reason     Why the channel is unavailable.
	 * @return self
	 */
	public static function unavailable( string $channel_id, string $reason ): self {
		return new self(
			$channel_id,
			self::UNAVAILABLE,
			sprintf( 'Channel "%s" is unavailable: %s', $channel_id, $reason )
		);
	}

	/**
	 * ID of the channel that failed.
	 *
	 * @return string
	 */
	public function get_channel_id(): string {
		return $this->channel_id;
	}

	/**
	 * Stable machine key. Branch on this, never on the message text.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}

	/**
	 * Setting keys that were empty. Names only — never values.
	 *
	 * @return string[]
	 */
	public function get_missing_keys(): array {
		return $this->missing_keys;
	}

	/**
	 * Whether retrying later has a chance of succeeding.
	 *
	 * `NOT_CONFIGURED` is never retryable: nothing changes until an admin fixes
	 * the setting. `TRANSPORT_ERROR` and `UNAVAILABLE` are transient by nature.
	 *
	 * @return bool
	 */
	public function is_retryable(): bool {
		return in_array( $this->error_code, array( self::TRANSPORT_ERROR, self::UNAVAILABLE ), true );
	}
}

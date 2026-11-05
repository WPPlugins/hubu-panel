<?php
/**
 * Exception thrown when an outbound gateway (SMS, voice, payment, …) fails.
 *
 * A gateway lives in the Infrastructure layer, so it may not return a
 * `Hubu\Response` — that would couple Infrastructure upward. Instead it throws
 * this exception carrying a stable machine `error_code`, and the Application
 * layer decides what the failure *means* to the caller:
 *
 *     try {
 *         $receipt = $gateway->deliver( $message );
 *     } catch ( Gateway_Exception $e ) {
 *         return Response::error( $e->get_error_code(), __( 'Could not send', 'hubu' ) );
 *     }
 *
 * Note there is deliberately no `Rate_Limited_Exception`. "Rate limited" is an
 * expected business outcome, and typed exceptions are reserved for the
 * exceptional. The provider's 429 is reported here as an error *code* and
 * becomes `Response::error( 'rate_limited', … )` one layer up.
 *
 * Messages on this exception are developer- and log-facing, so they are not
 * translated — and they must never contain a recipient number, credential, or
 * any other PII, because they are written to the log verbatim.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Exceptions
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Exceptions;

use Throwable;

defined( 'ABSPATH' ) || exit;

/**
 * Gateway_Exception class.
 */
final class Gateway_Exception extends Hubu_Exception {

	/** The request never reached the provider (DNS, TLS, timeout, WP_Error). */
	public const TRANSPORT_ERROR = 'transport_error';

	/** The provider answered, but not in a shape we can read (bad status, unparseable body). */
	public const UNEXPECTED_RESPONSE = 'unexpected_response';

	/** The provider understood the request and refused it (bad sender, no credit, blocked). */
	public const PROVIDER_REJECTED = 'provider_rejected';

	/** The provider is throttling us. Maps to `Response::error( 'rate_limited' )`. */
	public const RATE_LIMITED = 'rate_limited';

	/** The gateway cannot run because a required setting is empty. */
	public const MISSING_CONFIGURATION = 'missing_configuration';

	/**
	 * The destination is not addressable, so nothing was sent.
	 *
	 * Never retryable: the same value will be just as unaddressable next time.
	 * A gateway raises this instead of guessing at what the caller meant — for
	 * a phone number, a missing country code cannot be filled in from a default
	 * without sending the message to the wrong country.
	 */
	public const INVALID_RECIPIENT = 'invalid_recipient';

	/**
	 * Stable machine key the Application layer branches on.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * ID of the gateway that failed, e.g. `ippanel`.
	 *
	 * @var string
	 */
	private string $gateway_id;

	/**
	 * Structured, PII-free detail for the log.
	 *
	 * @var array<string, mixed>
	 */
	private array $context;

	/**
	 * Use the named constructors below rather than `new`.
	 *
	 * @param string               $error_code One of the class constants.
	 * @param string               $gateway_id Failing gateway ID.
	 * @param string               $message    Developer-facing, untranslated, PII-free.
	 * @param array<string, mixed> $context    Structured detail for the log.
	 * @param Throwable|null       $previous   Underlying cause, if any.
	 */
	private function __construct(
		string $error_code,
		string $gateway_id,
		string $message,
		array $context = array(),
		?Throwable $previous = null
	) {
		parent::__construct( $message, 0, $previous );

		$this->error_code = $error_code;
		$this->gateway_id = $gateway_id;
		$this->context    = $context;
	}

	/**
	 * The request never reached the provider.
	 *
	 * @param string         $gateway_id Failing gateway ID.
	 * @param string         $reason     Transport-level reason, e.g. a WP_Error message.
	 * @param Throwable|null $previous   Underlying cause, if any.
	 * @return self
	 */
	public static function transport( string $gateway_id, string $reason, ?Throwable $previous = null ): self {
		return new self(
			self::TRANSPORT_ERROR,
			$gateway_id,
			sprintf( 'Gateway "%s" could not be reached: %s', $gateway_id, $reason ),
			array( 'reason' => $reason ),
			$previous
		);
	}

	/**
	 * The provider answered in a shape we cannot read.
	 *
	 * @param string $gateway_id Failing gateway ID.
	 * @param int    $status     HTTP status returned.
	 * @param string $reason     What was wrong with the body, if known.
	 * @return self
	 */
	public static function unexpected_response( string $gateway_id, int $status, string $reason = '' ): self {
		return new self(
			self::UNEXPECTED_RESPONSE,
			$gateway_id,
			sprintf( 'Gateway "%s" returned an unreadable response (HTTP %d).', $gateway_id, $status ),
			array(
				'status' => $status,
				'reason' => $reason,
			)
		);
	}

	/**
	 * The provider understood the request and refused it.
	 *
	 * @param string               $gateway_id       Failing gateway ID.
	 * @param string               $provider_message The provider's own error text.
	 * @param array<string, mixed> $context          Extra PII-free detail, e.g. the provider's error code.
	 * @return self
	 */
	public static function provider_rejected( string $gateway_id, string $provider_message, array $context = array() ): self {
		return new self(
			self::PROVIDER_REJECTED,
			$gateway_id,
			sprintf( 'Gateway "%s" rejected the message: %s', $gateway_id, $provider_message ),
			array_merge( array( 'provider_message' => $provider_message ), $context )
		);
	}

	/**
	 * The provider is throttling us.
	 *
	 * @param string   $gateway_id  Failing gateway ID.
	 * @param int|null $retry_after Seconds to wait, if the provider said.
	 * @return self
	 */
	public static function rate_limited( string $gateway_id, ?int $retry_after = null ): self {
		return new self(
			self::RATE_LIMITED,
			$gateway_id,
			sprintf( 'Gateway "%s" is rate limiting requests.', $gateway_id ),
			null === $retry_after ? array() : array( 'retry_after' => $retry_after )
		);
	}

	/**
	 * The gateway cannot run because required settings are empty.
	 *
	 * @param string        $gateway_id   Failing gateway ID.
	 * @param array<string> $missing_keys Setting keys that are empty. Names only — never values.
	 * @return self
	 */
	public static function missing_configuration( string $gateway_id, array $missing_keys ): self {
		return new self(
			self::MISSING_CONFIGURATION,
			$gateway_id,
			sprintf( 'Gateway "%s" is missing required settings: %s.', $gateway_id, implode( ', ', $missing_keys ) ),
			array( 'missing_keys' => $missing_keys )
		);
	}

	/**
	 * The destination is not addressable, so nothing was sent.
	 *
	 * THE NUMBER ITSELF IS NOT PASSED, and there is no parameter for it: this
	 * message goes to the log verbatim, and a recipient number is PII. `$reason`
	 * describes the SHAPE that was wrong, never the value.
	 *
	 * @param string $gateway_id Failing gateway ID.
	 * @param string $reason     What is wrong with the destination's shape. No PII.
	 * @return self
	 */
	public static function invalid_recipient( string $gateway_id, string $reason ): self {
		return new self(
			self::INVALID_RECIPIENT,
			$gateway_id,
			sprintf( 'Gateway "%s" cannot address this recipient: %s.', $gateway_id, $reason ),
			array( 'reason' => $reason )
		);
	}

	/**
	 * Whether sending the same thing again could plausibly succeed.
	 *
	 * The decision lives HERE rather than at each catch site, which is where it
	 * used to live — `Sms_Channel` passed `true` for every gateway failure
	 * alike, so an unaddressable recipient and a missing API key were both
	 * retried on the queue twice before being recorded as failed. Neither can
	 * change between attempts, and both wasted a scheduled action and delayed
	 * the operator's error by twenty minutes.
	 *
	 * Retryable: the request never arrived (`TRANSPORT_ERROR`), the provider is
	 * throttling (`RATE_LIMITED`), or it answered in a shape we could not read
	 * (`UNEXPECTED_RESPONSE`) — all transient by nature.
	 *
	 * Not retryable: the destination is not addressable
	 * (`INVALID_RECIPIENT`), a setting is empty (`MISSING_CONFIGURATION`), or
	 * the provider understood the request and refused it (`PROVIDER_REJECTED`)
	 * — an operator has to change something first.
	 *
	 * @return bool
	 */
	public function is_retryable(): bool {
		return in_array(
			$this->error_code,
			array( self::TRANSPORT_ERROR, self::RATE_LIMITED, self::UNEXPECTED_RESPONSE ),
			true
		);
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
	 * ID of the gateway that failed.
	 *
	 * @return string
	 */
	public function get_gateway_id(): string {
		return $this->gateway_id;
	}

	/**
	 * Structured, PII-free detail for the log.
	 *
	 * @return array<string, mixed>
	 */
	public function get_context(): array {
		return $this->context;
	}
}

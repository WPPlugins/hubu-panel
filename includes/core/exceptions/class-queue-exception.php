<?php
/**
 * Exception thrown when the notification queue cannot accept or schedule work.
 *
 * `Queue_Interface` sits in front of Action Scheduler (Infrastructure). When
 * Action Scheduler is not loaded, or when it accepts a call but hands back `0`
 * instead of a real action id, there is nothing the caller did wrong and
 * nothing to branch a business outcome on — so it throws (R3.24) rather than
 * returning a `Hubu\Response`.
 *
 * Messages on this exception are developer- and log-facing, so they are not
 * translated.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Exceptions
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Queue_Exception class.
 */
final class Queue_Exception extends Hubu_Exception {

	/** Action Scheduler is not loaded, so nothing can be queued at all. */
	public const QUEUE_UNAVAILABLE = 'queue_unavailable';

	/** Action Scheduler accepted the call but returned `0` instead of an action id. */
	public const NOT_SCHEDULED = 'not_scheduled';

	/**
	 * Stable machine key the caller branches on.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * Use the named constructors below rather than `new`.
	 *
	 * @param string $error_code One of the class constants.
	 * @param string $message    Developer-facing, untranslated.
	 */
	private function __construct( string $error_code, string $message ) {
		parent::__construct( $message );

		$this->error_code = $error_code;
	}

	/**
	 * Action Scheduler is not loaded.
	 *
	 * @return self
	 */
	public static function unavailable(): self {
		return new self(
			self::QUEUE_UNAVAILABLE,
			'Action Scheduler is not loaded; the notification queue is unavailable.'
		);
	}

	/**
	 * Action Scheduler returned `0` instead of an action id.
	 *
	 * @param string $hook The hook that failed to schedule.
	 * @return self
	 */
	public static function not_scheduled( string $hook ): self {
		return new self(
			self::NOT_SCHEDULED,
			sprintf( 'Action Scheduler did not schedule the "%s" hook.', $hook )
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
}

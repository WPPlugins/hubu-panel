<?php
/**
 * Delivery record data transfer object.
 *
 * The log-row carrier a `Delivery_Log_Repository_Interface` implementation
 * persists and rehydrates. Distinct from `Delivery` (the Value_Objects VO): a
 * `Delivery` is the in-memory outcome a channel hands back synchronously from
 * `send()`, while a `Delivery_Record` is the durable row that outcome gets
 * turned into for auditing, retry bookkeeping, and the admin delivery log.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain\Dto
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain\Dto;

use Hubu\Notification\Domain\Value_Objects\Recipient;
use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate internal values (a column
 * name, a class name, a version string) for whoever reads the log or the
 * stack trace. They are never echoed to a browser, so there is nothing to
 * escape against — and esc_html() is not available to reach for here: this
 * layer is deliberately WordPress-free, which is what lets tests/bootstrap.php
 * exercise it with no WordPress runtime loaded at all.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Delivery_Record class.
 */
final class Delivery_Record {

	public const STATUS_QUEUED    = 'queued';
	public const STATUS_SENT      = 'sent';
	public const STATUS_FAILED    = 'failed';
	public const STATUS_RETRYING  = 'retrying';
	public const STATUS_SKIPPED   = 'skipped';
	public const STATUS_CANCELLED = 'cancelled';

	private const KNOWN_STATUSES = array(
		self::STATUS_QUEUED,
		self::STATUS_SENT,
		self::STATUS_FAILED,
		self::STATUS_RETRYING,
		self::STATUS_SKIPPED,
		self::STATUS_CANCELLED,
	);

	/**
	 * Constructor. Private — build through `create()` or `from_row()` so no
	 * unknown status can ever be constructed.
	 *
	 * @param int|null    $id                   Row id; null before the repository assigns one.
	 * @param string      $notification_uid     Correlation id shared with the originating Notification_Data.
	 * @param string      $event                Event key.
	 * @param string      $channel              Channel id.
	 * @param Recipient   $recipient            Recipient this row is about.
	 * @param int|null    $user_id              Acting/owning user id, when relevant.
	 * @param string|null $template_id          Template id, when this notification used one.
	 * @param string      $status               One of the STATUS_* constants.
	 * @param int         $attempts             Attempts made so far.
	 * @param int         $max_attempts         Attempts allowed in total.
	 * @param string|null $error_code           Stable machine code, on failure.
	 * @param string|null $error_message        Human/log-facing detail, on failure.
	 * @param string|null $provider_message_id  Provider-assigned id, when sent.
	 * @param int|null    $action_id            Action Scheduler action id backing this row, if any.
	 * @param string|null $created_at           Row creation timestamp, repository-owned.
	 * @param string|null $updated_at           Row last-update timestamp, repository-owned.
	 */
	private function __construct(
		private ?int $id,
		private string $notification_uid,
		private string $event,
		private string $channel,
		private Recipient $recipient,
		private ?int $user_id,
		private ?string $template_id,
		private string $status,
		private int $attempts,
		private int $max_attempts,
		private ?string $error_code,
		private ?string $error_message,
		private ?string $provider_message_id,
		private ?int $action_id,
		private ?string $created_at,
		private ?string $updated_at
	) {
	}

	/**
	 * Build a fresh record, not yet persisted (unless `$id` is passed).
	 *
	 * @param string      $notification_uid    Correlation id shared with the originating Notification_Data.
	 * @param string      $event               Event key.
	 * @param string      $channel             Channel id.
	 * @param Recipient   $recipient           Recipient this row is about.
	 * @param int|null    $user_id             Acting/owning user id, when relevant.
	 * @param string|null $template_id         Template id, when this notification used one.
	 * @param string      $status              One of the STATUS_* constants.
	 * @param int         $attempts            Attempts made so far.
	 * @param int         $max_attempts        Attempts allowed in total.
	 * @param string|null $error_code          Stable machine code, on failure.
	 * @param string|null $error_message       Human/log-facing detail, on failure.
	 * @param string|null $provider_message_id Provider-assigned id, when sent.
	 * @param int|null    $action_id           Action Scheduler action id backing this row, if any.
	 * @param int|null    $id                  Row id, when this represents an existing row.
	 * @return self
	 */
	public static function create(
		string $notification_uid,
		string $event,
		string $channel,
		Recipient $recipient,
		?int $user_id,
		?string $template_id,
		string $status,
		int $attempts,
		int $max_attempts,
		?string $error_code = null,
		?string $error_message = null,
		?string $provider_message_id = null,
		?int $action_id = null,
		?int $id = null
	): self {
		self::assert_status( $status );

		return new self(
			$id,
			$notification_uid,
			$event,
			$channel,
			$recipient,
			$user_id,
			$template_id,
			$status,
			$attempts,
			$max_attempts,
			$error_code,
			$error_message,
			$provider_message_id,
			$action_id,
			null,
			null
		);
	}

	/**
	 * Rebuild from a raw DB row.
	 *
	 * @param array<string,mixed> $row Row as returned by the repository, column name => value.
	 * @return self
	 */
	public static function from_row( array $row ): self {
		$status = isset( $row['status'] ) ? (string) $row['status'] : '';

		self::assert_status( $status );

		return new self(
			isset( $row['id'] ) ? (int) $row['id'] : null,
			(string) ( $row['notification_uid'] ?? '' ),
			(string) ( $row['event'] ?? '' ),
			(string) ( $row['channel'] ?? '' ),
			Recipient::from_storage( (string) ( $row['recipient'] ?? '' ) ),
			isset( $row['user_id'] ) && null !== $row['user_id'] ? (int) $row['user_id'] : null,
			isset( $row['template_id'] ) && null !== $row['template_id'] ? (string) $row['template_id'] : null,
			$status,
			(int) ( $row['attempts'] ?? 0 ),
			(int) ( $row['max_attempts'] ?? 0 ),
			isset( $row['error_code'] ) && null !== $row['error_code'] ? (string) $row['error_code'] : null,
			isset( $row['error_message'] ) && null !== $row['error_message'] ? (string) $row['error_message'] : null,
			isset( $row['provider_message_id'] ) && null !== $row['provider_message_id'] ? (string) $row['provider_message_id'] : null,
			isset( $row['action_id'] ) && null !== $row['action_id'] ? (int) $row['action_id'] : null,
			isset( $row['created_at'] ) ? (string) $row['created_at'] : null,
			isset( $row['updated_at'] ) ? (string) $row['updated_at'] : null
		);
	}

	/**
	 * Validate a status against the known set.
	 *
	 * @param string $status Candidate status.
	 * @return void
	 */
	private static function assert_status( string $status ): void {
		if ( ! in_array( $status, self::KNOWN_STATUSES, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Delivery record status "%s" is not known.', $status ) );
		}
	}

	/**
	 * Serialise to DB column names for a repository to persist.
	 *
	 * Never carries an `id` key when this record has none yet, and never
	 * carries `created_at`/`updated_at` — those timestamps are the
	 * repository's own responsibility to stamp.
	 *
	 * @return array<string,mixed>
	 */
	public function to_row(): array {
		$row = array(
			'notification_uid'    => $this->notification_uid,
			'event'               => $this->event,
			'channel'             => $this->channel,
			'recipient'           => $this->recipient->to_storage(),
			'user_id'             => $this->user_id,
			'template_id'         => $this->template_id,
			'status'              => $this->status,
			'attempts'            => $this->attempts,
			'max_attempts'        => $this->max_attempts,
			'error_code'          => $this->error_code,
			'error_message'       => $this->error_message,
			'provider_message_id' => $this->provider_message_id,
			'action_id'           => $this->action_id,
		);

		if ( null !== $this->id ) {
			$row = array( 'id' => $this->id ) + $row;
		}

		return $row;
	}

	/**
	 * Row id; null before the repository assigns one.
	 *
	 * @return int|null
	 */
	public function id(): ?int {
		return $this->id;
	}

	/**
	 * Correlation id shared with the originating Notification_Data.
	 *
	 * @return string
	 */
	public function notification_uid(): string {
		return $this->notification_uid;
	}

	/**
	 * Event key.
	 *
	 * @return string
	 */
	public function event(): string {
		return $this->event;
	}

	/**
	 * Channel id.
	 *
	 * @return string
	 */
	public function channel(): string {
		return $this->channel;
	}

	/**
	 * Recipient this row is about.
	 *
	 * @return Recipient
	 */
	public function recipient(): Recipient {
		return $this->recipient;
	}

	/**
	 * Acting/owning user id, when relevant.
	 *
	 * @return int|null
	 */
	public function user_id(): ?int {
		return $this->user_id;
	}

	/**
	 * Template id, when this notification used one.
	 *
	 * @return string|null
	 */
	public function template_id(): ?string {
		return $this->template_id;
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
	 * Attempts made so far.
	 *
	 * @return int
	 */
	public function attempts(): int {
		return $this->attempts;
	}

	/**
	 * Attempts allowed in total.
	 *
	 * @return int
	 */
	public function max_attempts(): int {
		return $this->max_attempts;
	}

	/**
	 * Stable machine code, on failure.
	 *
	 * @return string|null
	 */
	public function error_code(): ?string {
		return $this->error_code;
	}

	/**
	 * Human/log-facing detail, on failure.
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
	 * Action Scheduler action id backing this row, if any.
	 *
	 * @return int|null
	 */
	public function action_id(): ?int {
		return $this->action_id;
	}

	/**
	 * Row creation timestamp, repository-owned.
	 *
	 * @return string|null
	 */
	public function created_at(): ?string {
		return $this->created_at;
	}

	/**
	 * Row last-update timestamp, repository-owned.
	 *
	 * @return string|null
	 */
	public function updated_at(): ?string {
		return $this->updated_at;
	}
}

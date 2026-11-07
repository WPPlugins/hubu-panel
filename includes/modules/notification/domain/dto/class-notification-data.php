<?php
/**
 * Notification data transfer object.
 *
 * The one payload that flows through the whole notification pipeline: built
 * by the application layer, optionally queued via Action Scheduler, and
 * rehydrated by the queue worker to dispatch across channels.
 *
 * **`create()` vs `from_array()` — read this before touching either.**
 * `create()` enforces the full business invariant set, including that a
 * `scheduled_time` must be strictly in the future: that is what "schedule a
 * notification" means when a human or the application layer is building one
 * fresh. `from_array()` enforces structural validation only, and deliberately
 * does *not* re-check that `scheduled_time` is still in the future, because it
 * is the factory Action Scheduler's queue worker uses to rehydrate a payload
 * it stored earlier — by the time that callback runs, the scheduled time has,
 * by definition, already arrived or passed. An earlier version of this module
 * ran the future check in both places, so every scheduled notification failed
 * to rehydrate and was silently discarded the moment its schedule fired. Do
 * not "fix" that check back into `from_array()`.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain\Dto
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain\Dto;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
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
 * Notification_Data class.
 */
final class Notification_Data {

	public const DELIVERY_ALL = 'all';

	/** Data key holding per-language template variables, `code => vars`. */
	public const I18N_DATA              = '__i18n';
	public const DELIVERY_FIRST_SUCCESS = 'first_success';

	public const DEFAULT_MAX_RETRIES = 2;

	private const KNOWN_DELIVERIES = array( self::DELIVERY_ALL, self::DELIVERY_FIRST_SUCCESS );

	private const EVENT_PATTERN    = '/^[a-z0-9_]+$/';
	private const CHANNEL_PATTERN  = '/^[a-z0-9_]+$/';
	private const TEMPLATE_PATTERN = '/^[a-z0-9_]+$/';
	private const UID_PATTERN      = '/^[0-9a-f]{32}$/';

	/**
	 * Constructor. Private — build through `create()` or `from_array()` so the
	 * two invariant sets can never be bypassed.
	 *
	 * @param string                 $uid             32-hex-char correlation id.
	 * @param string                 $event           Event key this notification was raised for.
	 * @param Recipient[]            $recipients      Notification recipients.
	 * @param string|null            $template_id     Registered template id; mutually exclusive with `$content`.
	 * @param string|null            $content         Literal content; mutually exclusive with `$template_id`.
	 * @param string|null            $subject         Subject line, when the channel uses one.
	 * @param array<string,mixed>    $data            Free-form template/data variables.
	 * @param string[]               $channels        Target channel ids, de-duplicated.
	 * @param DateTimeImmutable|null $scheduled_time   UTC dispatch time; null means "dispatch immediately".
	 * @param int|null               $user_id         Acting/owning user id, when relevant.
	 * @param string                 $delivery        One of the DELIVERY_* constants.
	 * @param int|null               $max_retries     Per-recipient retry ceiling; null resolves to DEFAULT_MAX_RETRIES.
	 */
	private function __construct(
		private string $uid,
		private string $event,
		private array $recipients,
		private ?string $template_id,
		private ?string $content,
		private ?string $subject,
		private array $data,
		private array $channels,
		private ?DateTimeImmutable $scheduled_time,
		private ?int $user_id,
		private string $delivery,
		private ?int $max_retries,
		private array $languages = array()
	) {
	}

	/**
	 * Each recipient's language, keyed by `Recipient::to_storage()`.
	 *
	 * Resolved when the notification is dispatched or enqueued, never at send
	 * time: a cron run has no request language, and the member may have
	 * changed theirs in between (spec 2026-11-06 §5.3). Empty on a
	 * single-language site, where nothing is switched.
	 *
	 * @return array<string, string> Storage key => Hubu language code.
	 */
	public function languages(): array {
		return $this->languages;
	}

	/**
	 * One recipient's language code, or null when none was resolved.
	 *
	 * @param Recipient $recipient Recipient.
	 * @return string|null
	 */
	public function language_for( Recipient $recipient ): ?string {
		$code = $this->languages[ $recipient->to_storage() ] ?? null;

		return is_string( $code ) && '' !== $code ? $code : null;
	}

	/**
	 * A copy with these recipient languages merged over the current ones.
	 * Keys that are not recipients of this notification are dropped.
	 *
	 * @param array<string, string> $languages Storage key => language code.
	 * @return self
	 */
	public function with_languages( array $languages ): self {
		$copy            = clone $this;
		$copy->languages = self::languages_for( $this->recipients, array_merge( $this->languages, $languages ) );

		return $copy;
	}

	/**
	 * A copy whose template variables are the ones for a language.
	 *
	 * A caller with translated content (an announcement's title in English)
	 * puts it under `data['__i18n'][ code ]`; the dispatcher calls this for each
	 * language group, so every recipient reads their own language's values.
	 * The `__i18n` key itself never reaches the renderer.
	 *
	 * @param string $code Language code ('' for none).
	 * @return self
	 */
	public function for_language( string $code ): self {
		if ( ! isset( $this->data[ self::I18N_DATA ] ) ) {
			return $this;
		}

		$copy = clone $this;
		$map  = $this->data[ self::I18N_DATA ];
		$data = $this->data;
		unset( $data[ self::I18N_DATA ] );

		if ( '' !== $code && is_array( $map ) && isset( $map[ $code ] ) && is_array( $map[ $code ] ) ) {
			$data = array_merge( $data, $map[ $code ] );
		}

		$copy->data = $data;

		return $copy;
	}

	/**
	 * The entries of `$languages` that belong to `$recipients`, valid only.
	 *
	 * @param Recipient[]  $recipients Recipients.
	 * @param array<mixed> $languages  Candidate map.
	 * @return array<string, string>
	 */
	private static function languages_for( array $recipients, array $languages ): array {
		$out = array();

		foreach ( $recipients as $recipient ) {
			$key  = $recipient->to_storage();
			$code = $languages[ $key ] ?? null;

			if ( is_string( $code ) && '' !== $code && strlen( $code ) <= 35 ) {
				$out[ $key ] = $code;
			}
		}

		return $out;
	}

	/**
	 * Build a fresh, fully-validated notification.
	 *
	 * @param string                 $event           Event key, `/^[a-z0-9_]+$/`.
	 * @param Recipient[]            $recipients      Non-empty list of Recipient instances; de-duplicated by identity.
	 * @param string|null            $template_id     Registered template id; exactly one of this/`$content` must be set.
	 * @param string|null            $content         Literal content; exactly one of this/`$template_id` must be set.
	 * @param array<string,mixed>    $data            Free-form template/data variables.
	 * @param string[]               $channels        Target channel ids; non-empty, de-duplicated.
	 * @param DateTimeImmutable|null $scheduled_time   When set, must be strictly in the future.
	 * @param int|null               $user_id         Must be > 0 when set.
	 * @param string                 $delivery        One of the DELIVERY_* constants.
	 * @param int|null               $max_retries     Must be >= 0 when set; null resolves to DEFAULT_MAX_RETRIES.
	 * @param string|null            $subject         Subject line, when the channel uses one.
	 * @param string|null            $uid             32-hex-char correlation id; generated when null.
	 * @return self
	 */
	public static function create(
		string $event,
		array $recipients,
		?string $template_id,
		?string $content,
		array $data = array(),
		array $channels = array( 'email' ),
		?DateTimeImmutable $scheduled_time = null,
		?int $user_id = null,
		string $delivery = self::DELIVERY_ALL,
		?int $max_retries = null,
		?string $subject = null,
		?string $uid = null
	): self {
		self::assert_event( $event );

		$recipients = self::assert_recipients( $recipients );

		self::assert_template_xor_content( $template_id, $content );

		if ( null !== $template_id && ! preg_match( self::TEMPLATE_PATTERN, $template_id ) ) {
			throw new InvalidArgumentException( sprintf( 'Notification template id "%s" is not valid.', $template_id ) );
		}

		$channels = self::assert_channels( $channels );

		if ( ! in_array( $delivery, self::KNOWN_DELIVERIES, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Notification delivery mode "%s" is not known.', $delivery ) );
		}

		if ( null !== $user_id && $user_id <= 0 ) {
			throw new InvalidArgumentException( 'Notification user id must be a positive integer.' );
		}

		if ( null !== $max_retries && $max_retries < 0 ) {
			throw new InvalidArgumentException( 'Notification max_retries cannot be negative.' );
		}

		$normalized_time = null;

		if ( null !== $scheduled_time ) {
			$normalized_time = $scheduled_time->setTimezone( new DateTimeZone( 'UTC' ) );
			$now             = new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );

			if ( $normalized_time <= $now ) {
				throw new InvalidArgumentException( 'Notification scheduled_time must be strictly in the future.' );
			}
		}

		$uid = self::assert_or_generate_uid( $uid );

		return new self(
			$uid,
			$event,
			$recipients,
			$template_id,
			$content,
			$subject,
			$data,
			$channels,
			$normalized_time,
			$user_id,
			$delivery,
			$max_retries
		);
	}

	/**
	 * Rebuild from a persisted/queued payload.
	 *
	 * Structural validation only — see the class docblock for why this must
	 * never re-run the "scheduled_time is in the future" check `create()` runs.
	 *
	 * @param array<string,mixed> $payload Payload previously produced by `to_array()`.
	 * @return self
	 */
	public static function from_array( array $payload ): self {
		foreach ( array( 'uid', 'event', 'recipients', 'channels', 'delivery' ) as $key ) {
			if ( ! array_key_exists( $key, $payload ) ) {
				throw new InvalidArgumentException( sprintf( 'Notification payload is missing required key "%s".', $key ) );
			}
		}

		$uid = $payload['uid'];

		if ( ! is_string( $uid ) || ! preg_match( self::UID_PATTERN, $uid ) ) {
			throw new InvalidArgumentException( 'Notification payload uid is not valid.' );
		}

		$event = is_string( $payload['event'] ) ? $payload['event'] : '';
		self::assert_event( $event );

		if ( ! is_array( $payload['recipients'] ) || array() === $payload['recipients'] ) {
			throw new InvalidArgumentException( 'Notification payload recipients must be a non-empty array.' );
		}

		$recipients = array();

		foreach ( $payload['recipients'] as $stored ) {
			if ( ! is_string( $stored ) ) {
				throw new InvalidArgumentException( 'Notification payload recipients must be storage strings.' );
			}

			$recipients[] = Recipient::from_storage( $stored );
		}

		$template_id = isset( $payload['template_id'] ) && is_string( $payload['template_id'] ) ? $payload['template_id'] : null;
		$content     = isset( $payload['content'] ) && is_string( $payload['content'] ) ? $payload['content'] : null;
		$subject     = isset( $payload['subject'] ) && is_string( $payload['subject'] ) ? $payload['subject'] : null;

		self::assert_template_xor_content( $template_id, $content );

		if ( ! is_array( $payload['channels'] ) ) {
			throw new InvalidArgumentException( 'Notification payload channels must be an array.' );
		}

		$channels = self::assert_channels( $payload['channels'] );

		$delivery = $payload['delivery'];

		if ( ! is_string( $delivery ) || ! in_array( $delivery, self::KNOWN_DELIVERIES, true ) ) {
			throw new InvalidArgumentException( 'Notification payload delivery mode is not known.' );
		}

		$data = isset( $payload['data'] ) && is_array( $payload['data'] ) ? $payload['data'] : array();

		$user_id = null;

		if ( isset( $payload['user_id'] ) && null !== $payload['user_id'] ) {
			$user_id = (int) $payload['user_id'];

			if ( $user_id <= 0 ) {
				throw new InvalidArgumentException( 'Notification payload user_id must be a positive integer.' );
			}
		}

		$max_retries = null;

		if ( isset( $payload['max_retries'] ) && null !== $payload['max_retries'] ) {
			$max_retries = (int) $payload['max_retries'];

			if ( $max_retries < 0 ) {
				throw new InvalidArgumentException( 'Notification payload max_retries cannot be negative.' );
			}
		}

		$scheduled_time = null;

		if ( isset( $payload['scheduled_time'] ) && null !== $payload['scheduled_time'] ) {
			if ( ! is_string( $payload['scheduled_time'] ) ) {
				throw new InvalidArgumentException( 'Notification payload scheduled_time must be an ATOM-format string.' );
			}

			$parsed = DateTimeImmutable::createFromFormat( DateTimeInterface::ATOM, $payload['scheduled_time'] );

			if ( false === $parsed ) {
				throw new InvalidArgumentException( 'Notification payload scheduled_time is not a valid ATOM timestamp.' );
			}

			// No "must be in the future" check here — see the class docblock (C1).
			$scheduled_time = $parsed->setTimezone( new DateTimeZone( 'UTC' ) );
		}

		return new self(
			$uid,
			$event,
			$recipients,
			$template_id,
			$content,
			$subject,
			$data,
			$channels,
			$scheduled_time,
			$user_id,
			$delivery,
			$max_retries,
			// Optional: payloads queued before recipient languages existed
			// have no key, and resolve at send time as before.
			self::languages_for( $recipients, isset( $payload['languages'] ) && is_array( $payload['languages'] ) ? $payload['languages'] : array() )
		);
	}

	/**
	 * Validate the event key.
	 *
	 * @param string $event Event key.
	 * @return void
	 */
	private static function assert_event( string $event ): void {
		if ( '' === $event || ! preg_match( self::EVENT_PATTERN, $event ) ) {
			throw new InvalidArgumentException( sprintf( 'Notification event "%s" is not valid.', $event ) );
		}
	}

	/**
	 * Validate the recipient list, then de-duplicate it.
	 *
	 * @param mixed[] $recipients Raw recipient list.
	 * @return Recipient[]
	 */
	private static function assert_recipients( array $recipients ): array {
		if ( array() === $recipients ) {
			throw new InvalidArgumentException( 'Notification must have at least one recipient.' );
		}

		foreach ( $recipients as $recipient ) {
			if ( ! $recipient instanceof Recipient ) {
				throw new InvalidArgumentException( 'Every notification recipient must be a Recipient instance.' );
			}
		}

		return self::dedupe_recipients( $recipients );
	}

	/**
	 * De-duplicate a recipient list by identity (`Recipient::to_storage()`),
	 * preserving first-seen order — the same treatment `assert_channels()`
	 * already gives the channel list; recipients being left un-deduped was
	 * an inconsistency, not a design choice, and sending the same person
	 * the same message twice on the same channel is never an intended
	 * outcome.
	 *
	 * Fix round 4: an un-deduped repeated (channel, recipient) pair is what
	 * let a `queued` delivery-log row get silently orphaned even after the
	 * round-3 reconciliation fix — two `Delivery_Record` rows are written
	 * for the pair, but the reconciliation map (keyed by
	 * `"{channel}|{recipient storage}"`) can only ever hold one entry per
	 * key, so the second write's `insert_row()` fallback masked the first
	 * row going unreconciled. De-duplicating at construction removes the
	 * whole class of collision: the queued rows, the deliveries, and the
	 * reconciliation map all become one-to-one by construction, and no
	 * downstream code has to defend against it.
	 *
	 * `create()`-only, deliberately never applied inside `from_array()`:
	 * that factory must stay purely structural (see the class docblock's
	 * C1 rule) so a rehydrated payload reconstructs exactly what was
	 * stored, including a duplicate that predates this fix.
	 *
	 * @param Recipient[] $recipients Recipient list, already type-checked.
	 * @return Recipient[]
	 */
	private static function dedupe_recipients( array $recipients ): array {
		$seen    = array();
		$deduped = array();

		foreach ( $recipients as $recipient ) {
			$key = $recipient->to_storage();

			if ( isset( $seen[ $key ] ) ) {
				continue;
			}

			$seen[ $key ] = true;
			$deduped[]    = $recipient;
		}

		return $deduped;
	}

	/**
	 * Enforce that exactly one of template_id/content is set.
	 *
	 * @param string|null $template_id Template id, if any.
	 * @param string|null $content     Literal content, if any.
	 * @return void
	 */
	private static function assert_template_xor_content( ?string $template_id, ?string $content ): void {
		$has_template = null !== $template_id && '' !== $template_id;
		$has_content  = null !== $content && '' !== $content;

		if ( $has_template === $has_content ) {
			throw new InvalidArgumentException( 'Notification must set exactly one of template_id or content.' );
		}
	}

	/**
	 * Validate, normalise and de-duplicate the channel list.
	 *
	 * @param mixed[] $channels Raw channel list.
	 * @return string[]
	 */
	private static function assert_channels( array $channels ): array {
		if ( array() === $channels ) {
			throw new InvalidArgumentException( 'Notification must target at least one channel.' );
		}

		$deduped = array();

		foreach ( $channels as $channel ) {
			if ( ! is_string( $channel ) || '' === $channel || ! preg_match( self::CHANNEL_PATTERN, $channel ) ) {
				throw new InvalidArgumentException( 'Every notification channel must be a non-empty lowercase-alphanumeric string.' );
			}

			if ( ! in_array( $channel, $deduped, true ) ) {
				$deduped[] = $channel;
			}
		}

		return $deduped;
	}

	/**
	 * Validate a supplied uid, or generate one without any WordPress
	 * dependency so this DTO stays unit-testable outside WP.
	 *
	 * @param string|null $uid Supplied uid, if any.
	 * @return string
	 */
	private static function assert_or_generate_uid( ?string $uid ): string {
		if ( null === $uid ) {
			return bin2hex( random_bytes( 16 ) );
		}

		if ( ! preg_match( self::UID_PATTERN, $uid ) ) {
			throw new InvalidArgumentException( sprintf( 'Notification uid "%s" is not valid.', $uid ) );
		}

		return $uid;
	}

	/**
	 * 32-hex-char correlation id.
	 *
	 * @return string
	 */
	public function uid(): string {
		return $this->uid;
	}

	/**
	 * Event key this notification was raised for.
	 *
	 * @return string
	 */
	public function event(): string {
		return $this->event;
	}

	/**
	 * Notification recipients.
	 *
	 * @return Recipient[]
	 */
	public function recipients(): array {
		return $this->recipients;
	}

	/**
	 * Registered template id, when this notification uses one.
	 *
	 * @return string|null
	 */
	public function template_id(): ?string {
		return $this->template_id;
	}

	/**
	 * Literal content, when this notification does not use a template.
	 *
	 * @return string|null
	 */
	public function content(): ?string {
		return $this->content;
	}

	/**
	 * Subject line, when the channel uses one.
	 *
	 * @return string|null
	 */
	public function subject(): ?string {
		return $this->subject;
	}

	/**
	 * Free-form template/data variables.
	 *
	 * @return array<string,mixed>
	 */
	public function data(): array {
		return $this->data;
	}

	/**
	 * Target channel ids, de-duplicated, in original order.
	 *
	 * @return string[]
	 */
	public function channels(): array {
		return $this->channels;
	}

	/**
	 * UTC dispatch time; null means "dispatch immediately".
	 *
	 * @return DateTimeImmutable|null
	 */
	public function scheduled_time(): ?DateTimeImmutable {
		return $this->scheduled_time;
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
	 * One of the DELIVERY_* constants.
	 *
	 * @return string
	 */
	public function delivery(): string {
		return $this->delivery;
	}

	/**
	 * Per-recipient retry ceiling, resolving the unset case to
	 * DEFAULT_MAX_RETRIES.
	 *
	 * @return int
	 */
	public function max_retries(): int {
		return $this->max_retries ?? self::DEFAULT_MAX_RETRIES;
	}

	/**
	 * Whether this notification renders through a registered template.
	 *
	 * @return bool
	 */
	public function uses_template(): bool {
		return null !== $this->template_id;
	}

	/**
	 * Whether this notification has a future dispatch time.
	 *
	 * @return bool
	 */
	public function is_scheduled(): bool {
		return null !== $this->scheduled_time;
	}

	/**
	 * Whether this notification dispatches immediately.
	 *
	 * @return bool
	 */
	public function is_immediate(): bool {
		return null === $this->scheduled_time;
	}

	/**
	 * Whether dispatch should stop at the first channel that succeeds.
	 *
	 * @return bool
	 */
	public function stops_at_first_success(): bool {
		return self::DELIVERY_FIRST_SUCCESS === $this->delivery;
	}

	/**
	 * Number of recipients.
	 *
	 * @return int
	 */
	public function recipient_count(): int {
		return count( $this->recipients );
	}

	/**
	 * Number of target channels.
	 *
	 * @return int
	 */
	public function channel_count(): int {
		return count( $this->channels );
	}

	/**
	 * Serialise to the array `from_array()` accepts, losslessly.
	 *
	 * @return array<string,mixed>
	 */
	public function to_array(): array {
		return array(
			'uid'            => $this->uid,
			'event'          => $this->event,
			'recipients'     => array_map(
				static fn( Recipient $recipient ): string => $recipient->to_storage(),
				$this->recipients
			),
			'template_id'    => $this->template_id,
			'content'        => $this->content,
			'subject'        => $this->subject,
			'data'           => $this->data,
			'channels'       => $this->channels,
			'scheduled_time' => null === $this->scheduled_time ? null : $this->scheduled_time->format( DateTimeInterface::ATOM ),
			'user_id'        => $this->user_id,
			'delivery'       => $this->delivery,
			'max_retries'    => $this->max_retries,
			'languages'      => $this->languages,
		);
	}

	/**
	 * A clone narrowed to a SUBSET OF THIS NOTIFICATION'S RECIPIENTS, for
	 * queueing one batch of a fan-out.
	 *
	 * Keeps this notification's `uid`, so every batch of one logical send
	 * stays correlated in the delivery log and `find_by_uid()` answers for the
	 * whole broadcast rather than a fragment of it. Keeps every channel: the
	 * split is across recipients only.
	 *
	 * `scheduled_time` is deliberately dropped to null. A batch is dispatched
	 * the moment its own Action Scheduler action runs; the run time lives on
	 * the action (`Queue_Interface::enqueue_batch()`'s `$timestamp`), not in
	 * the payload. Carrying a past `scheduled_time` into the batch payload
	 * would make `is_scheduled()` true inside the worker and send the batch
	 * back around the scheduling path it just came off.
	 *
	 * Callers pass a slice of `recipients()`, which `create()` already
	 * de-duplicated, so the batches of one send are disjoint by construction —
	 * that is what lets each batch reconcile its own `queued` log rows without
	 * touching another batch's.
	 *
	 * @param Recipient[] $recipients This batch's recipients; must be non-empty.
	 * @return self
	 */
	public function for_batch( array $recipients ): self {
		$recipients = self::assert_recipients( $recipients );

		return new self(
			$this->uid,
			$this->event,
			$recipients,
			$this->template_id,
			$this->content,
			$this->subject,
			$this->data,
			$this->channels,
			null,
			$this->user_id,
			$this->delivery,
			$this->max_retries,
			self::languages_for( $recipients, $this->languages )
		);
	}

	/**
	 * A clone narrowed to exactly one recipient and one channel, for
	 * dispatching a single retry attempt.
	 *
	 * The retry keeps this notification's `uid` so its log rows stay
	 * correlated with the original, dispatches immediately (a retry is
	 * scheduled as its own Action Scheduler action, not carried as
	 * `scheduled_time`), and always uses DELIVERY_ALL since there is nothing
	 * left to race against.
	 *
	 * @param Recipient $recipient  The single recipient to retry.
	 * @param string    $channel_id The single channel to retry on; must be one of `channels()`.
	 * @return self
	 */
	public function for_retry( Recipient $recipient, string $channel_id ): self {
		if ( ! in_array( $channel_id, $this->channels, true ) ) {
			throw new InvalidArgumentException(
				sprintf( 'Channel "%s" is not among this notification\'s channels.', $channel_id )
			);
		}

		return new self(
			$this->uid,
			$this->event,
			array( $recipient ),
			$this->template_id,
			$this->content,
			$this->subject,
			$this->data,
			array( $channel_id ),
			null,
			$this->user_id,
			self::DELIVERY_ALL,
			$this->max_retries,
			self::languages_for( array( $recipient ), $this->languages )
		);
	}
}

<?php
/**
 * Notification builder — the fluent entry point call sites use to raise one.
 *
 * Short-lived: build one, call a handful of setters, call dispatch(). Holds
 * no global state and reaches for no singleton, so nothing here needs to be
 * reset between requests or between unit tests.
 *
 * `dispatch()` is the only place this class ever produces a `Hubu\Response`,
 * and no setter below it ever throws either (project rule R3.23 extends to
 * the whole chain, not just the final call): `to()`/`to_phone()`/`to_email()`
 * catch a bad recipient's construction failure and `schedule()` catches an
 * unparseable date/time string, each remembering the first such failure and
 * deferring it to `dispatch()`, which turns it — along with every invariant
 * `Notification_Data::create()` itself can throw — into
 * `Response::error( 'invalid_notification', … )`. A fluent chain that could
 * explode partway through would be a trap for every caller; every setter is
 * free to accumulate state, including state that later turns out invalid,
 * without that state ever surfacing before dispatch() is actually called.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Application;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Value_Objects\Recipient;
use Hubu\Response;
use InvalidArgumentException;
use Throwable;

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
 * Notification_Builder class.
 */
final class Notification_Builder {

	/** @var Recipient[] */
	private array $recipients = array();

	/** Set when to()/to_phone()/to_email() was given something that could not become a Recipient — surfaced at dispatch(), never thrown mid-chain. First failure wins. */
	private ?string $recipient_error = null;

	private ?string $template_id = null;

	private ?string $content = null;

	private ?string $subject = null;

	/** @var array<string,mixed> */
	private array $data = array();

	/** @var string[] */
	private array $channels = array( 'email' );

	private ?DateTimeImmutable $scheduled_time = null;

	/** Set when schedule() was given something it could not parse — surfaced at dispatch(), never thrown mid-chain. */
	private ?string $schedule_error = null;

	private ?int $user_id = null;

	private string $delivery = Notification_Data::DELIVERY_ALL;

	private ?int $max_retries = null;

	/** Set by batched(): dispatch() hands off to send_batched() instead of send(). */
	private bool $batched = false;

	/** Caller's preferred batch size, or null for the module's own. Only read when $batched. */
	private ?int $batch_size = null;

	/**
	 * Constructor.
	 *
	 * `$service` is nullable for exactly one caller: `Notifier::trigger()`
	 * when the module has not booted. The facade must still hand back a real
	 * builder — a null return, or a fatal, would explode a caller's fluent
	 * chain mid-statement — so the "not booted" state is carried here and
	 * surfaces at dispatch() as `Response::error( 'not_ready', … )`, in the
	 * same deferred-error style as an unparseable schedule() or an
	 * unclassifiable recipient. Every wired caller passes a real service.
	 *
	 * @param Notification_Service|null $service Service dispatch() hands off to; null when the module has not booted.
	 * @param string                    $event   Event key this notification is raised for.
	 */
	public function __construct(
		private ?Notification_Service $service,
		private string $event
	) {
	}

	/**
	 * Add one or more recipients, classified through `Recipient::from_mixed()`.
	 *
	 * FOOTGUN: `Recipient::from_mixed()` treats a whole numeric string
	 * (e.g. `"15551234567"`) as a user id (`TYPE_USER`), never as a phone
	 * number — even though it looks like one. A caller holding a raw phone
	 * number (Pro's OTP SMS path does) must call {@see self::to_phone()}
	 * instead of routing it through here.
	 *
	 * Never throws: a value `Recipient::from_mixed()` cannot classify (e.g.
	 * an object, an array, an empty string) is remembered instead, and
	 * surfaces as `invalid_notification` when dispatch() is finally called —
	 * same deferred-error pattern as schedule().
	 *
	 * @param Recipient|string|int|array<int,Recipient|string|int> $recipients One recipient, or a list of them.
	 * @return self
	 */
	public function to( $recipients ): self {
		foreach ( $this->as_list( $recipients ) as $item ) {
			try {
				$this->recipients[] = $item instanceof Recipient ? $item : Recipient::from_mixed( $item );
			} catch ( Throwable $e ) {
				$this->remember_recipient_error( $e->getMessage() );
			}
		}

		return $this;
	}

	/**
	 * Add one or more recipients as explicit phone numbers.
	 *
	 * This is the escape hatch for the `to()` footgun documented on that
	 * method: `Recipient::from_mixed()` would classify a bare digit-only
	 * string as a user id, not a phone number. Any caller holding a raw
	 * phone number must come through here instead.
	 *
	 * Never throws: an unusable value (not a string/int/float, or empty) is
	 * remembered and surfaces as `invalid_notification` at dispatch() —
	 * same deferred-error pattern as to()/schedule().
	 *
	 * @param string|array<int,string> $phones One phone number, or a list of them.
	 * @return self
	 */
	public function to_phone( $phones ): self {
		foreach ( $this->as_list( $phones ) as $item ) {
			try {
				$this->recipients[] = Recipient::phone( $this->stringify( $item ) );
			} catch ( Throwable $e ) {
				$this->remember_recipient_error( $e->getMessage() );
			}
		}

		return $this;
	}

	/**
	 * Add one or more recipients as explicit email addresses.
	 *
	 * Never throws: an unusable value (not a string/int/float, or empty) is
	 * remembered and surfaces as `invalid_notification` at dispatch() —
	 * same deferred-error pattern as to()/schedule().
	 *
	 * @param string|array<int,string> $emails One email address, or a list of them.
	 * @return self
	 */
	public function to_email( $emails ): self {
		foreach ( $this->as_list( $emails ) as $item ) {
			try {
				$this->recipients[] = Recipient::email( $this->stringify( $item ) );
			} catch ( Throwable $e ) {
				$this->remember_recipient_error( $e->getMessage() );
			}
		}

		return $this;
	}

	/**
	 * Use a registered template. Mutually exclusive with content() — the DTO
	 * enforces the XOR at dispatch(); this setter does not pre-empt it.
	 *
	 * @param string $template_id Registered template id.
	 * @return self
	 */
	public function template( string $template_id ): self {
		$this->template_id = $template_id;

		return $this;
	}

	/**
	 * Use literal content instead of a registered template. Mutually
	 * exclusive with template().
	 *
	 * @param string $content Literal content.
	 * @return self
	 */
	public function content( string $content ): self {
		$this->content = $content;

		return $this;
	}

	/**
	 * Subject line, for channels that use one.
	 *
	 * @param string $subject Subject line.
	 * @return self
	 */
	public function subject( string $subject ): self {
		$this->subject = $subject;

		return $this;
	}

	/**
	 * Merge in template/content variables.
	 *
	 * @param array<string,mixed> $variables Variables to merge in.
	 * @return self
	 */
	public function with( array $variables ): self {
		$this->data = array_merge( $this->data, $variables );

		return $this;
	}

	/**
	 * Set the target channel(s), replacing the `email`-only default.
	 *
	 * @param string|string[] $channels One channel id, or a list of them.
	 * @return self
	 */
	public function via( $channels ): self {
		$this->channels = $this->as_list( $channels );

		return $this;
	}

	/**
	 * Stop dispatch at the first channel that succeeds, instead of
	 * attempting every target channel.
	 *
	 * @return self
	 */
	public function first_success(): self {
		$this->delivery = Notification_Data::DELIVERY_FIRST_SUCCESS;

		return $this;
	}

	/**
	 * Fan this notification out through the queue in batches instead of
	 * sending every recipient inside the caller's request.
	 *
	 * Hand over the WHOLE recipient set — a hundred, ten thousand, however
	 * many — and nothing else. The module owns the chunking, the queue group,
	 * the Action Scheduler hook and the handler; a caller that finds itself
	 * writing an `array_chunk` loop or an `as_schedule_single_action()` call
	 * around this module is doing the module's job for it.
	 *
	 * `dispatch()` then answers `notification_batched` (every batch queued),
	 * `notification_batched_partial` (some queued, some refused) or
	 * `queue_unavailable` (nothing queued — nothing is sent inline as a
	 * consolation; see `Notification_Service::refuse_unavailable()`). The
	 * delivery-log rows are written exactly as the scheduled path writes
	 * them: one `queued` row per (recipient, channel), reconciled in place
	 * when the batch runs.
	 *
	 * Composes with `schedule()`: the batches then run from that instant
	 * onwards rather than immediately.
	 *
	 * @param int|null $size Preferred recipients per batch; null uses the module default. The `hubu/notification/batch_size` filter still has the last word, so a site can override a caller that asked for more than its host can chew.
	 * @return self
	 */
	public function batched( ?int $size = null ): self {
		$this->batched    = true;
		$this->batch_size = $size;

		return $this;
	}

	/**
	 * Schedule dispatch for later instead of sending immediately.
	 *
	 * An unparseable string is never thrown mid-chain — it is remembered and
	 * surfaces as `invalid_notification` when dispatch() is finally called.
	 *
	 * @param string|DateTimeInterface $when A DateTimeInterface, or a string parsed relative to the site's current time.
	 * @return self
	 */
	public function schedule( $when ): self {
		if ( $when instanceof DateTimeInterface ) {
			$this->scheduled_time = $when instanceof DateTimeImmutable ? $when : DateTimeImmutable::createFromInterface( $when );
			$this->schedule_error = null;

			return $this;
		}

		if ( is_string( $when ) ) {
			try {
				$this->scheduled_time = new DateTimeImmutable( $when );
				$this->schedule_error = null;
			} catch ( Exception $e ) {
				$this->scheduled_time = null;
				$this->schedule_error = $e->getMessage();
			}

			return $this;
		}

		$this->scheduled_time = null;
		$this->schedule_error = 'Notification schedule() expects a DateTimeInterface or a parseable date/time string.';

		return $this;
	}

	/**
	 * Acting/owning user id.
	 *
	 * @param int $user_id User id.
	 * @return self
	 */
	public function user( int $user_id ): self {
		$this->user_id = $user_id;

		return $this;
	}

	/**
	 * Per-recipient retry ceiling.
	 *
	 * @param int $max Maximum retries.
	 * @return self
	 */
	public function retries( int $max ): self {
		$this->max_retries = $max;

		return $this;
	}

	/**
	 * Build the notification and hand it off to Notification_Service::send().
	 *
	 * Never throws: every invariant violation — including an earlier
	 * unparseable schedule() string — becomes
	 * `Response::error( 'invalid_notification', … )`, and a builder handed a
	 * null service (module not booted) becomes
	 * `Response::error( 'not_ready', … )`.
	 *
	 * @return Response
	 */
	public function dispatch(): Response {
		if ( null === $this->service ) {
			return Response::error(
				'not_ready',
				esc_html__( 'Notifications Unavailable', 'hubu-panel' ),
				esc_html__( 'The notification module has not been loaded.', 'hubu-panel' ),
				array( 'event' => $this->event )
			);
		}

		if ( null !== $this->recipient_error ) {
			return $this->invalid_notification( $this->recipient_error );
		}

		if ( null !== $this->schedule_error ) {
			return $this->invalid_notification( $this->schedule_error );
		}

		try {
			$notification = Notification_Data::create(
				$this->event,
				$this->recipients,
				$this->template_id,
				$this->content,
				$this->data,
				$this->channels,
				$this->scheduled_time,
				$this->user_id,
				$this->delivery,
				$this->max_retries,
				$this->subject
			);
		} catch ( InvalidArgumentException $e ) {
			return $this->invalid_notification( $e->getMessage() );
		}

		if ( $this->batched ) {
			return $this->service->send_batched( $notification, $this->batch_size );
		}

		return $this->service->send( $notification );
	}

	/**
	 * The one shared invalid_notification Response shape.
	 *
	 * @param string $reason Developer-facing reason, carried in data.
	 * @return Response
	 */
	private function invalid_notification( string $reason ): Response {
		return Response::error(
			'invalid_notification',
			esc_html__( 'Invalid Notification', 'hubu-panel' ),
			esc_html__( 'The notification could not be built.', 'hubu-panel' ),
			array( 'reason' => $reason )
		);
	}

	/**
	 * Normalise a single-or-list argument into a plain list.
	 *
	 * @param mixed $value Single value, or an array of them.
	 * @return array<int,mixed>
	 */
	private function as_list( $value ): array {
		return is_array( $value ) ? array_values( $value ) : array( $value );
	}

	/**
	 * Coerce a to_phone()/to_email() item to a string, without ever letting
	 * PHP's own "Object/Array to string conversion" fatal escape — a bare
	 * `(string) $item` cast on an object with no `__toString()` throws a
	 * fatal \Error, which is exactly the kind of mid-chain explosion this
	 * class exists to prevent.
	 *
	 * @param mixed $value Candidate value.
	 * @return string
	 */
	private function stringify( $value ): string {
		if ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}

		throw new InvalidArgumentException(
			sprintf(
				'Notification recipient value must be a string, int, or float; got %s.',
				is_object( $value ) ? get_class( $value ) : gettype( $value )
			)
		);
	}

	/**
	 * Remember a recipient-construction failure. Only the first one is
	 * kept — enough to surface at dispatch(), and simplest to reason about
	 * when several bad items are given across one or more calls.
	 *
	 * @param string $message Developer-facing reason.
	 * @return void
	 */
	private function remember_recipient_error( string $message ): void {
		if ( null === $this->recipient_error ) {
			$this->recipient_error = $message;
		}
	}
}

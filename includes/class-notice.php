<?php
/**
 * Flash notices.
 *
 * Queues short-lived messages for the current visitor and hands them back once,
 * on this request or the next one — the usual "save, redirect, tell the user it
 * worked" pattern.
 *
 * WHY NOT $_SESSION (the previous implementation): the plugin never calls
 * session_start(), so `$_SESSION` was only ever an ordinary array that PHP
 * created on first write and threw away at the end of the request. Notices
 * therefore never survived the redirect they exist for — they silently worked
 * only when the same request both set and read them. Starting a session would
 * not have been the fix either: WordPress does not use sessions, many hosts
 * disable them, they defeat full-page caching, and WordPress.org's guidelines
 * discourage them.
 *
 * Storage now follows who is being addressed:
 *
 *   - Logged-in users get user meta. It is durable, per-user by construction,
 *     and unlike a transient it cannot be evicted by an external object cache
 *     before the notice has been read.
 *   - Visitors without an account keep a request-scoped queue. Anything longer
 *     would need a cookie, which would in turn make the page uncacheable, so
 *     guest notices deliberately live for one request only.
 *
 * Both paths expire on read: a notice nobody collected within self::TTL is
 * dropped rather than surfacing minutes later on an unrelated screen.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

defined( 'ABSPATH' ) || exit;

/**
 * Notice class.
 */
class Notice {


	/**
	 * Notification type.
	 *
	 * @var string
	 */
	const ERROR = 'error';

	/**
	 * Notification type.
	 *
	 * @var string
	 */
	const SUCCESS = 'success';

	/**
	 * Notification type.
	 *
	 * @var string
	 */
	const INFO = 'info';

	/**
	 * Notification type.
	 *
	 * @var string
	 */
	const WARNING = 'warning';

	/**
	 * Default queue key, matching set()/get()/show().
	 *
	 * @var string
	 */
	const DEFAULT_KEY = 'notice';

	/**
	 * User-meta key holding a logged-in user's queued notices, as JSON.
	 *
	 * Stored as a JSON string rather than an array on purpose: meta arrays go
	 * through WordPress' serialize()/unserialize() round-trip, and a scalar
	 * keeps the value predictable and free of any unserialize surprises.
	 *
	 * @var string
	 */
	private const META_KEY = '_hubu_notices';

	/**
	 * Seconds an unread notice stays in the queue. Five minutes: long enough
	 * for a redirect, short enough that a stale message never resurfaces.
	 *
	 * @var int
	 */
	private const TTL = 300;

	/**
	 * Most notices kept per key, oldest dropped first. A guard against a loop
	 * queueing without ever reading, which would otherwise grow user meta
	 * without bound.
	 *
	 * @var int
	 */
	private const MAX_PER_KEY = 20;

	/**
	 * Request-scoped queues for visitors with no user account.
	 *
	 * Static so the notice survives from wherever it was set to wherever it is
	 * rendered within the same request, which is all a guest can be offered
	 * without a cookie.
	 *
	 * @var array<string, array<int, array{message:string, type:string, time:int}>>
	 */
	private static $guest_queues = [];

	/**
	 * Queue a notice.
	 *
	 * @param string $key     Queue key, so unrelated screens do not read each
	 *                        other's messages.
	 * @param string $message Message to the user. Must already be translated by
	 *                        the caller — show() only escapes it, because
	 *                        translating a variable at output time makes the
	 *                        string invisible to translators.
	 * @param string $type    One of the self::ERROR/SUCCESS/INFO/WARNING types.
	 * @return void
	 */
	public function set( $key = self::DEFAULT_KEY, $message = '', $type = self::SUCCESS ) {
		$key     = $this->normalize_key( $key );
		$message = (string) $message;

		if ( '' === $message ) {
			return;
		}

		$queues = $this->read();

		$queues[ $key ][] = [
			'message' => $message,
			'type'    => $this->normalize_type( $type ),
			'time'    => time(),
		];

		if ( count( $queues[ $key ] ) > self::MAX_PER_KEY ) {
			$queues[ $key ] = array_slice( $queues[ $key ], -self::MAX_PER_KEY );
		}

		$this->write( $queues );
	}

	/**
	 * Take the notices queued under one key, clearing them.
	 *
	 * @param string|null $key Queue key.
	 * @return array<int, array{message:string, type:string, time:int}> Possibly empty.
	 */
	public function get( $key = self::DEFAULT_KEY ) {
		$key    = $this->normalize_key( $key );
		$queues = $this->read();

		if ( empty( $queues[ $key ] ) ) {
			return [];
		}

		$notices = $queues[ $key ];
		$this->clear( $key );

		return $notices;
	}

	/**
	 * Take every queued notice, keyed by queue, clearing them all.
	 *
	 * @return array<string, array<int, array{message:string, type:string, time:int}>> Possibly empty.
	 */
	public function get_all() {
		$queues = $this->read();

		if ( empty( $queues ) ) {
			return [];
		}

		$this->clear_all();

		return $queues;
	}

	/**
	 * Render the notices queued under one key, clearing them.
	 *
	 * @param string|null $key Queue key.
	 * @return void
	 */
	public function show( $key = self::DEFAULT_KEY ) {
		foreach ( $this->get( $key ) as $notice ) {
			$alert_class = $this->get_alert_type( $notice['type'] );
			?>
			<div class="notice is-dismissible <?php echo esc_attr( $alert_class ); ?>">
				<p><?php echo esc_html( $notice['message'] ); ?></p>
			</div>
			<?php
		}
	}

	/**
	 * Discard the notices queued under one key.
	 *
	 * @param string|null $key Queue key.
	 * @return void
	 */
	public function clear( $key = self::DEFAULT_KEY ) {
		$key    = $this->normalize_key( $key );
		$queues = $this->read();

		unset( $queues[ $key ] );

		$this->write( $queues );
	}

	/**
	 * Discard every queued notice.
	 *
	 * @return void
	 */
	public function clear_all() {
		$this->write( [] );
	}

	/**
	 * The WordPress notice class for a notice type.
	 *
	 * @param string $type Notice type.
	 * @return string
	 */
	private function get_alert_type( $type ) {
		$classes = [
			self::SUCCESS => 'notice-success',
			self::ERROR   => 'notice-error',
			self::WARNING => 'notice-warning',
			self::INFO    => 'notice-info',
		];

		return isset( $classes[ $type ] ) ? $classes[ $type ] : $classes[ self::SUCCESS ];
	}

	/**
	 * Read every queue for the current visitor, dropping expired notices.
	 *
	 * @return array<string, array<int, array{message:string, type:string, time:int}>>
	 */
	private function read() {
		$user_id = $this->user_id();

		if ( 0 === $user_id ) {
			return $this->prune( self::$guest_queues );
		}

		$stored = get_user_meta( $user_id, self::META_KEY, true );

		if ( ! is_string( $stored ) || '' === $stored ) {
			return [];
		}

		$decoded = json_decode( $stored, true );

		return is_array( $decoded ) ? $this->prune( $decoded ) : [];
	}

	/**
	 * Persist every queue for the current visitor.
	 *
	 * @param array<string, array> $queues Queues to store.
	 * @return void
	 */
	private function write( array $queues ) {
		$queues  = array_filter( $queues );
		$user_id = $this->user_id();

		if ( 0 === $user_id ) {
			self::$guest_queues = $queues;

			return;
		}

		// Deleting rather than storing "[]" keeps the meta table free of rows
		// that only say "nothing to show".
		if ( empty( $queues ) ) {
			delete_user_meta( $user_id, self::META_KEY );

			return;
		}

		update_user_meta( $user_id, self::META_KEY, wp_json_encode( $queues ) );
	}

	/**
	 * Drop malformed and expired entries, and any queue left empty by that.
	 *
	 * Notices are read back from storage a request later, so nothing here may
	 * assume the shape it wrote: a partial write, a stale row from an older
	 * plugin version, or hand-edited meta all arrive through this method.
	 *
	 * @param array $queues Raw queues.
	 * @return array<string, array<int, array{message:string, type:string, time:int}>>
	 */
	private function prune( array $queues ) {
		$cutoff = time() - self::TTL;
		$clean  = [];

		foreach ( $queues as $key => $notices ) {
			if ( ! is_string( $key ) || ! is_array( $notices ) ) {
				continue;
			}

			foreach ( $notices as $notice ) {
				if ( ! is_array( $notice ) || ! isset( $notice['message'], $notice['time'] ) ) {
					continue;
				}

				if ( ! is_string( $notice['message'] ) || (int) $notice['time'] < $cutoff ) {
					continue;
				}

				$clean[ $key ][] = [
					'message' => $notice['message'],
					'type'    => $this->normalize_type( $notice['type'] ?? self::SUCCESS ),
					'time'    => (int) $notice['time'],
				];
			}
		}

		return $clean;
	}

	/**
	 * The current user, or 0 for a visitor without an account.
	 *
	 * @return int
	 */
	private function user_id() {
		return function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
	}

	/**
	 * Coerce a queue key to a usable string.
	 *
	 * Guards the null that Helpers\Api::get_notice() used to pass, which landed
	 * under the "" key while set() had written to "notice" — so the caller read
	 * back an empty list and the message was never shown.
	 *
	 * @param string|null $key Queue key.
	 * @return string
	 */
	private function normalize_key( $key ) {
		$key = is_string( $key ) ? trim( $key ) : '';

		return '' === $key ? self::DEFAULT_KEY : $key;
	}

	/**
	 * Coerce a notice type to one this class knows.
	 *
	 * @param string $type Notice type.
	 * @return string
	 */
	private function normalize_type( $type ) {
		$known = [ self::SUCCESS, self::ERROR, self::WARNING, self::INFO ];

		return in_array( $type, $known, true ) ? $type : self::SUCCESS;
	}
}

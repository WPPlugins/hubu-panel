<?php
/**
 * Keeps a retried notification's payload out of Action Scheduler's arguments.
 *
 * A failed delivery is retried by an Action Scheduler action, and its
 * arguments used to carry the whole notification: subject, body and template
 * data, which for a password reset include the reset link. Those arguments
 * are stored in plain text in `actionscheduler_actions`, shown on Tools ▸
 * Scheduled Actions, and kept for a month after the action ran (security
 * audit FP-03).
 *
 * The action now carries only a random reference. The payload waits,
 * encrypted with `Data_Encryption`, in a non-autoloaded option, and is
 * deleted when the retry reads it. An option rather than a transient: an
 * object cache (Redis, Memcached) may evict a transient before the retry
 * runs, and the message would be lost. The record carries its own expiry, a
 * day after the retry was due; `sweep()`, run with the module's daily log
 * purge, removes the ones no retry came for.
 *
 * @since      1.3.1
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Data_Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * Retry_Payload_Vault class.
 */
final class Retry_Payload_Vault {

	/**
	 * The key a sealed payload's reference travels under.
	 */
	public const REF_KEY = '_hubu_payload_ref';

	/**
	 * Option name prefix.
	 */
	public const OPTION_PREFIX = 'hubu_ntf_retry_';

	/**
	 * Most expired records one sweep removes.
	 */
	private const SWEEP_LIMIT = 200;

	/**
	 * How long a payload outlives the time its retry was due: Action
	 * Scheduler may run late on a quiet site, but not by a day.
	 */
	private const GRACE_SECONDS = 86400;

	/**
	 * Put a payload away, and get the reference the action carries instead.
	 *
	 * @param array<string, mixed> $payload `Notification_Data::to_array()`.
	 * @param int                  $run_at  When the retry is due (Unix time).
	 * @return array<string, string> `[ REF_KEY => reference ]`.
	 */
	public function seal( array $payload, int $run_at ): array {
		$reference = bin2hex( random_bytes( 16 ) );

		add_option(
			self::OPTION_PREFIX . $reference,
			array(
				'expires' => max( $run_at, time() ) + self::GRACE_SECONDS,
				'payload' => Data_Encryption::encrypt( (string) wp_json_encode( $payload ) ),
			),
			'',
			false
		);

		return array( self::REF_KEY => $reference );
	}

	/**
	 * The payload an action's argument stands for, once.
	 *
	 * An argument without a reference is a whole payload, as actions
	 * scheduled before 1.3.1 carry, and is returned as it is.
	 *
	 * @param array<string, mixed> $argument What the action carried.
	 * @return array<string, mixed>|null The payload, or null when it expired or cannot be read.
	 */
	public function open( array $argument ): ?array {
		if ( ! array_key_exists( self::REF_KEY, $argument ) ) {
			return $argument;
		}

		$reference = $argument[ self::REF_KEY ];

		if ( ! is_string( $reference ) || 1 !== preg_match( '/^[a-f0-9]{32}$/', $reference ) ) {
			return null;
		}

		$record = get_option( self::OPTION_PREFIX . $reference );
		delete_option( self::OPTION_PREFIX . $reference );

		if ( ! is_array( $record ) || (int) ( $record['expires'] ?? 0 ) < time() || ! is_string( $record['payload'] ?? null ) ) {
			return null;
		}

		$json    = Data_Encryption::decrypt( $record['payload'] );
		$payload = is_string( $json ) ? json_decode( $json, true ) : null;

		return is_array( $payload ) ? $payload : null;
	}

	/**
	 * Remove records whose retry never came to read them.
	 *
	 * @return int How many were removed.
	 */
	public function sweep(): int {
		global $wpdb;

		if ( ! is_object( $wpdb ) || ! isset( $wpdb->options ) ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Finding options by prefix has no API; every row found is then read and deleted through the options API.
		$names = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb.
				$wpdb->esc_like( self::OPTION_PREFIX ) . '%',
				self::SWEEP_LIMIT
			)
		);

		$removed = 0;

		foreach ( (array) $names as $name ) {
			$record = get_option( (string) $name );

			if ( ! is_array( $record ) || (int) ( $record['expires'] ?? 0 ) < time() ) {
				delete_option( (string) $name );
				++$removed;
			}
		}

		return $removed;
	}
}

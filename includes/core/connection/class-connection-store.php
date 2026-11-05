<?php
/**
 * Connection_Store — what the site remembers about its connection.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\Connection
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core\Connection;

use Hubu\Data_Encryption;

defined( 'ABSPATH' ) || exit;

/**
 * The connection record and the consent that is still in flight.
 *
 * The record is one option, never autoloaded: nothing on an ordinary page view
 * needs it. Its token is encrypted with the plugin's own helper, so a database
 * copy does not hand out a working credential.
 */
final class Connection_Store {

	/**
	 * Option holding the connection.
	 */
	public const OPTION = 'hubu_connection';

	/**
	 * Minutes a started connection waits for the customer to confirm.
	 */
	private const PENDING_MINUTES = 15;

	/**
	 * The connection, token decrypted, or null when the site is not connected.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get(): ?array {
		$data = get_option( self::OPTION );

		if ( ! is_array( $data ) || empty( $data['id'] ) || empty( $data['token'] ) ) {
			return null;
		}

		$data['token'] = (string) Data_Encryption::decrypt( $data['token'] );

		return $data;
	}

	/**
	 * Keep a connection.
	 *
	 * @param array<string, mixed> $data Connection fields, token in clear.
	 * @return void
	 */
	public function save( array $data ): void {
		$data['token'] = (string) Data_Encryption::encrypt( $data['token'] );

		update_option( self::OPTION, $data, false );
	}

	/**
	 * Forget the connection.
	 *
	 * @return void
	 */
	public function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * Remember a started connection until the customer comes back.
	 *
	 * @param string $state    Random value that comes back with the code.
	 * @param string $verifier PKCE verifier, revealed only when the code is redeemed.
	 * @return void
	 */
	public function begin( string $state, string $verifier ): void {
		set_transient(
			$this->pending_key(),
			array(
				'state'    => $state,
				'verifier' => $verifier,
			),
			self::PENDING_MINUTES * MINUTE_IN_SECONDS
		);
	}

	/**
	 * The verifier for a returning customer, once; null if the state is not the one started.
	 *
	 * Consumed whether or not it matches: a state that was guessed wrongly is
	 * not worth keeping alive.
	 *
	 * @param string $state The state that came back.
	 * @return string|null
	 */
	public function take_verifier( string $state ): ?string {
		$pending = get_transient( $this->pending_key() );

		delete_transient( $this->pending_key() );

		if ( ! is_array( $pending ) || ! hash_equals( (string) ( $pending['state'] ?? '' ), $state ) ) {
			return null;
		}

		return (string) $pending['verifier'];
	}

	/**
	 * Per user, so two administrators connecting at once do not collide.
	 *
	 * @return string
	 */
	private function pending_key(): string {
		return 'hubu_connect_' . get_current_user_id();
	}
}

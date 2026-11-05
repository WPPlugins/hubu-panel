<?php
/**
 * Connection_Flow — connecting, reporting and disconnecting.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\Connection
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core\Connection;

defined( 'ABSPATH' ) || exit;

/*
 * HOW A SITE CONNECTS
 *
 * 1. authorize_url(): the plugin invents a random PKCE verifier and a random
 *    state, keeps both, and sends the browser to hubu.pro with only the SHA-256
 *    of the verifier. The customer signs in there, sees which site this is, and
 *    confirms once.
 * 2. The browser comes back to this site with a one-time code and the state.
 * 3. complete(): the state must be the one started (it is the CSRF check), and
 *    only then does the plugin send the code and the verifier server to server.
 *    The verifier proves the redeemer is the party that started the flow, so a
 *    code intercepted on the way back is worthless. The answer is a token the
 *    site keeps, and, if the customer agreed to use a licence, a licence code
 *    for Hubu Pro. This class never keeps or logs that code: it is handed on
 *    through an action and forgotten.
 *
 * Plain WordPress functions are used for HTTP and options on purpose; this is a
 * small, linear piece of code and a layer of ports over it would be longer
 * than it.
 */

/**
 * Connection_Flow class.
 */
final class Connection_Flow {

	/**
	 * What this plugin is called to the store. One product, free and Pro.
	 */
	public const PLUGIN = 'hubu';

	/**
	 * Connection record.
	 *
	 * @var Connection_Store
	 */
	private Connection_Store $store;

	/**
	 * The store's API.
	 *
	 * @var Store_Client
	 */
	private Store_Client $client;

	/**
	 * The store's address.
	 *
	 * @var string
	 */
	private string $store_url;

	/**
	 * Build the flow.
	 *
	 * @param Connection_Store $store     Connection record.
	 * @param Store_Client     $client    The store's API.
	 * @param string           $store_url The store's address.
	 */
	public function __construct( Connection_Store $store, Store_Client $client, string $store_url ) {
		$this->store     = $store;
		$this->client    = $client;
		$this->store_url = untrailingslashit( $store_url );
	}

	/**
	 * Start a connection: remember it, and say where the browser goes.
	 *
	 * @param string $return_url      Where the store sends the customer back, on this site.
	 * @param bool   $accepts_license Whether this site can use a licence (Hubu Pro is active).
	 * @return string
	 */
	public function authorize_url( string $return_url, bool $accepts_license ): string {
		$state    = bin2hex( random_bytes( 16 ) );
		$verifier = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );

		$this->store->begin( $state, $verifier );

		return add_query_arg(
			array(
				'site_url'        => rawurlencode( home_url() ),
				'return_url'      => rawurlencode( $return_url ),
				'plugin_slug'     => self::PLUGIN,
				'state'           => $state,
				'code_challenge'  => rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ),
				'accepts_license' => $accepts_license ? '1' : '0',
			),
			$this->store_url . '/license/authorize/'
		);
	}

	/**
	 * Finish a connection the customer confirmed.
	 *
	 * @param string $code  One-time code from the store.
	 * @param string $state State that came back with it.
	 * @return array{status: string, license: array<string, string>} `connected`, or why not.
	 */
	public function complete( string $code, string $state ): array {
		$none     = array();
		$verifier = $this->store->take_verifier( $state );

		if ( null === $verifier || 1 !== preg_match( '/^[a-f0-9]{64}$/', $code ) ) {
			return array(
				'status'  => 'invalid_return',
				'license' => $none,
			);
		}

		list( $status, $body ) = $this->client->exchange(
			array(
				'code'          => $code,
				'code_verifier' => $verifier,
				'site_url'      => home_url(),
				'site'          => Site_Report::collect(),
			)
		);

		$token = (string) ( $body['connection']['token'] ?? '' );
		$id    = (int) ( $body['connection']['id'] ?? 0 );

		if ( 200 !== $status || $id < 1 || 1 !== preg_match( '/^hbc_\d+_[a-f0-9]{64}$/', $token ) ) {
			return array(
				'status'  => $this->failure( $status, $body ),
				'license' => $none,
			);
		}

		$this->store->save(
			array(
				'id'           => $id,
				'token'        => $token,
				'name'         => sanitize_text_field( (string) ( $body['account']['name'] ?? '' ) ),
				'email'        => sanitize_email( (string) ( $body['account']['email'] ?? '' ) ),
				'site_url'     => home_url(),
				'connected_at' => time(),
				'last_sync'    => time(),
				'reconnect'    => false,
			)
		);

		$license = is_array( $body['license'] ?? null ) ? array_map( 'strval', array_filter( $body['license'], 'is_scalar' ) ) : $none;

		return array(
			'status'  => 'connected',
			'license' => $license,
		);
	}

	/**
	 * Report the site and refresh the account.
	 *
	 * @return string `ok`, `revoked`, `reconnect`, `throttled`, `unreachable` or `not_connected`.
	 */
	public function sync(): string {
		$connection = $this->store->get();

		if ( null === $connection ) {
			return 'not_connected';
		}

		list( $status, $body ) = $this->client->sync( $connection['token'], Site_Report::collect() );

		switch ( $status ) {
			case 200:
				$connection['name']      = sanitize_text_field( (string) ( $body['account']['name'] ?? $connection['name'] ) );
				$connection['email']     = sanitize_email( (string) ( $body['account']['email'] ?? $connection['email'] ) );
				$connection['last_sync'] = time();
				$connection['reconnect'] = false;
				$this->store->save( $connection );

				return 'ok';

			case 401:
				// The store no longer knows this connection: it was revoked from the account.
				$this->store->clear();

				return 'revoked';

			case 409:
				// The site's address changed; the connection belongs to the old one.
				$connection['reconnect'] = true;
				$this->store->save( $connection );

				return 'reconnect';

			case 429:
				return 'throttled';

			default:
				return 'unreachable';
		}
	}

	/**
	 * Leave: tell the store if it can be reached, and forget the connection either way.
	 *
	 * @return void
	 */
	public function disconnect(): void {
		$connection = $this->store->get();

		if ( null === $connection ) {
			return;
		}

		$this->client->disconnect( $connection['token'] );
		$this->store->clear();
	}

	/**
	 * Name why the store refused, in the words the notices use.
	 *
	 * @param int                  $status HTTP status; 0 when unreachable.
	 * @param array<string, mixed> $body   Decoded body.
	 * @return string
	 */
	private function failure( int $status, array $body ): string {
		if ( 0 === $status ) {
			return 'unreachable';
		}

		$error = (string) ( $body['error'] ?? '' );

		return in_array( $error, array( 'invalid_code', 'invalid_verifier', 'site_mismatch', 'connection_limit' ), true ) ? $error : 'invalid_response';
	}
}

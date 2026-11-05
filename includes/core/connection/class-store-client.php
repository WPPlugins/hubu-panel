<?php
/**
 * Store_Client — the HTTP calls to hubu.pro.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Connection
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * Three JSON calls and nothing else: exchange a code, report, disconnect.
 *
 * Every answer comes back as `[ status, body ]`, with status 0 when the store
 * could not be reached, so callers branch on one shape instead of on
 * `WP_Error`, response objects and decoded JSON.
 */
final class Store_Client {

	/**
	 * The store's address, without a trailing slash.
	 *
	 * @var string
	 */
	private string $base;

	/**
	 * Point the client at a store.
	 *
	 * @param string $base The store's address.
	 */
	public function __construct( string $base ) {
		$this->base = untrailingslashit( $base );
	}

	/**
	 * Redeem a one-time code for a connection.
	 *
	 * @param array<string, mixed> $body code, code_verifier, site_url and site.
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	public function exchange( array $body ): array {
		return $this->post( 'exchange', $body );
	}

	/**
	 * Report the site and learn the account.
	 *
	 * @param string               $token Bearer token.
	 * @param array<string, mixed> $site  The site report.
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	public function sync( string $token, array $site ): array {
		return $this->post( 'sync', array( 'site' => $site ), $token );
	}

	/**
	 * Tell the store this site is leaving.
	 *
	 * @param string $token Bearer token.
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	public function disconnect( string $token ): array {
		return $this->post( 'disconnect', array(), $token, 5 );
	}

	/**
	 * One POST.
	 *
	 * @param string               $route   Route under `hubu/v1/connect/`.
	 * @param array<string, mixed> $body    JSON body.
	 * @param string               $token   Bearer token, if the route needs one.
	 * @param int                  $timeout Seconds.
	 * @return array{0: int, 1: array<string, mixed>}
	 */
	private function post( string $route, array $body, string $token = '', int $timeout = 15 ): array {
		$headers = array(
			'Content-Type' => 'application/json',
			'Accept'       => 'application/json',
		);

		if ( '' !== $token ) {
			$headers['Authorization'] = 'Bearer ' . $token;
		}

		$response = wp_remote_post(
			$this->base . '/wp-json/hubu/v1/connect/' . $route,
			array(
				'timeout'     => $timeout,
				'redirection' => 0,
				'headers'     => $headers,
				'body'        => wp_json_encode( $body ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return array( 0, array() );
		}

		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );

		return array( (int) wp_remote_retrieve_response_code( $response ), is_array( $decoded ) ? $decoded : array() );
	}
}

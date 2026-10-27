<?php
/**
 * REST api helper.
 *
 * @since      1.0.15
 * @package    Hubu
 * @subpackage Hubu\Rest
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Rest;

use Hubu\Response;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Rest_Helper class.
 */
class Rest_Helper {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	const BASE = 'hubu/v1';

	/**
	 * Canonical `code` → HTTP status map (MODULE-ARCHITECTURE-GUIDE R3.30).
	 *
	 * One source of truth for every module: a `success:false` outcome must never
	 * ship as HTTP 200. Codes not listed here fall back to 400, except codes
	 * ending in `_exists`, which are conflicts.
	 *
	 * @var array<string,int>
	 */
	private const STATUS_MAP = [
		'invalid_request'   => 400,
		'validation_failed' => 400,
		'unauthenticated'   => 401,
		'forbidden'         => 403,
		'not_found'         => 404,
		'conflict'          => 409,
		'rate_limited'      => 429,
		'server_error'      => 500,
		'processing_failed' => 500,
		'storage_failed'    => 500,
	];

	/**
	 * Map an application outcome onto an HTTP status code.
	 *
	 * @param Response $response Application-layer outcome.
	 * @return int HTTP status code.
	 */
	public static function status_for( Response $response ): int {
		if ( $response->is_success() ) {
			return 200;
		}

		/*
		 * FINDING N-23, and the resolution turned out to be a deletion.
		 *
		 * This branch used to catch WARNINGS too, which put every one of them
		 * on HTTP 200 carrying `success: false` -- a direct violation of R3.30,
		 * and the reason a conformant client could not tell "it worked" from
		 * "it did not" without reading the body.
		 *
		 * The argument for keeping it was that a warning is a "delivered
		 * outcome". It is not: every warning this codebase produces is a
		 * request that DID NOT TAKE EFFECT and that the user can fix --
		 * `username_exists`, `email_exists`, `phone_exists`,
		 * `missing_required_fields`, `unique_field_required`, `field_error`, a
		 * password too weak, a confirmation that does not match. `success:
		 * false` is the honest flag for all of them; the 200 was the lie.
		 *
		 * And no new status policy was needed to fix it. The map below already
		 * knows `*_exists` is a 409 and everything else a 400 -- this branch
		 * was short-circuiting a mapping that was already correct, so removing
		 * it is what lets the intended statuses through.
		 *
		 * INFO stays on 200, because `Response::info()` carries
		 * `success: true` (N-22). A `success: true` body on a 200 is the one
		 * combination R3.30 has no complaint about.
		 */
		if ( $response->is_info() ) {
			return 200;
		}

		$code = $response->get_code();

		if ( isset( self::STATUS_MAP[ $code ] ) ) {
			return self::STATUS_MAP[ $code ];
		}

		return substr( $code, -7 ) === '_exists' ? 409 : 400;
	}

	/**
	 * Convert an application outcome into the canonical wire response
	 * (envelope from `Response::to_array()` + mapped HTTP status).
	 *
	 * The Rest/Admin edge is the only layer allowed to call this (R3.27).
	 *
	 * `$status` exists for the one case a module needs it: an edge that
	 * publishes its own status filter has to compute the status, offer it to
	 * listeners, and then use the answer. Without the parameter that edge
	 * would have to build the `WP_REST_Response` itself, which would make it a
	 * second place the envelope is assembled -- exactly what R3.29 forbids.
	 * Omit it and the canonical map decides.
	 *
	 * @param Response $response Application-layer outcome.
	 * @param int|null $status   Override for the mapped status. Null uses the map.
	 * @return WP_REST_Response
	 */
	public static function respond( Response $response, ?int $status = null ): WP_REST_Response {
		return new WP_REST_Response( $response->to_array(), $status ?? self::status_for( $response ) );
	}

	/**
	 * Determines if the current user can manage options.
	 *
	 * @return true
	 */
	public static function can_manage_options() {
		return current_user_can( 'manage_options' );
	}
}

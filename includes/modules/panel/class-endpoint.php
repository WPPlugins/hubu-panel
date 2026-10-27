<?php
/**
 * Backward-compatible reader for the panel endpoints.
 *
 * Canonical: Hubu\Panel\Application\Endpoint_Service (reads) and
 * Hubu\Panel\Infrastructure\Endpoint_Repository (writes).
 *
 * The old class mixed four concerns — option reading, the UPF admin page,
 * query-var registration and content rendering — which is the god-class the
 * guide names in §1.4. Those now live in their own layers; what survives here
 * is the pair of static readers other code calls, kept because Hubu Pro ships
 * on its own release cadence and third-party code may read the list too.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Application\Endpoint_Service.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

use Hubu\Panel\Application\Endpoint_Service;
use Hubu\Panel\Domain\Dto\Endpoint as Endpoint_Dto;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Application\Endpoint_Service.
 */
class Endpoint {

	/**
	 * The saved endpoints as raw rows, falling back to the defaults.
	 *
	 * @deprecated 3.3.0 Use Endpoint_Service::all().
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function raw_endpoints(): array {
		return Endpoint_Dto::to_rows( ( new Endpoint_Service() )->all() );
	}

	/**
	 * The endpoints every install starts with.
	 *
	 * @deprecated 3.3.0 Use Endpoint_Service::default_rows().
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function default_endpoints(): array {
		return Endpoint_Service::default_rows();
	}
}

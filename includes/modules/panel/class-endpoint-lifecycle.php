<?php
/**
 * Backward-compatible alias of the endpoint registration lifecycle.
 *
 * Canonical: Hubu\Panel\Application\Endpoint_Lifecycle (guide R1.3).
 *
 * Kept so `class_exists( '\Hubu\Panel\Endpoint_Lifecycle' )` guards in Hubu Pro
 * — which ships on its own release cadence — keep resolving.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Application\Endpoint_Lifecycle.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Application\Endpoint_Lifecycle.
 */
class Endpoint_Lifecycle extends Application\Endpoint_Lifecycle {
}

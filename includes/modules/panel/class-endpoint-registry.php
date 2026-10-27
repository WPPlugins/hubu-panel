<?php
/**
 * Backward-compatible alias of the endpoint provider registry.
 *
 * Canonical: Hubu\Panel\Application\Endpoint_Registry (guide R1.3).
 *
 * Kept because `Endpoint_Registry::FILTER` is published SPI — Hubu Pro's
 * announcement and private-message modules register their providers against it,
 * and Pro ships on its own release cadence.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Application\Endpoint_Registry.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Application\Endpoint_Registry.
 */
class Endpoint_Registry extends Application\Endpoint_Registry {
}

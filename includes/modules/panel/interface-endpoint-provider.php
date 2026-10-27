<?php
/**
 * Backward-compatible alias of the endpoint provider contract.
 *
 * Canonical: Hubu\Panel\Domain\Endpoint_Provider_Interface (guide R1.4, R3.3).
 *
 * Kept because this interface is published SPI: Hubu Pro and third-party plugins
 * `implements \Hubu\Panel\Endpoint_Provider`, and Pro ships on its own release
 * cadence — a Pro build older than this refactor must keep loading.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Domain\Endpoint_Provider_Interface.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

use Hubu\Panel\Domain\Endpoint_Provider_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Domain\Endpoint_Provider_Interface.
 */
interface Endpoint_Provider extends Endpoint_Provider_Interface {
}

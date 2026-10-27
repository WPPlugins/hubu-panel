<?php
/**
 * Backward-compatible alias of the options storage contract.
 *
 * Canonical: Hubu\Panel\Domain\Options_Store_Interface (guide R1.4, R3.3).
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Domain\Options_Store_Interface.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

use Hubu\Panel\Domain\Options_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Domain\Options_Store_Interface.
 */
interface Options_Store extends Options_Store_Interface {
}

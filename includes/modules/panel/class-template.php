<?php
/**
 * Backward-compatible alias of the panel template router.
 *
 * Canonical: Hubu\Panel\Application\Template_Router (guide R1.3).
 *
 * Kept because `Helper::get_module( 'panel' )->template` is published API: Hubu
 * Pro's announcement and private-message modules type-check the result against
 * this exact class name, and Pro ships on its own release cadence. The panel
 * container binds *this* subclass so those `instanceof` checks keep passing.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Application\Template_Router.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Application\Template_Router.
 */
class Template extends Application\Template_Router {
}

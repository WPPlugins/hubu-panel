<?php
/**
 * Backward-compatible alias of the WordPress-backed options store.
 *
 * Canonical: Hubu\Panel\Infrastructure\Wp_Options_Store (guide R1.3).
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Infrastructure\Wp_Options_Store.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Infrastructure\Wp_Options_Store.
 */
class Wp_Options_Store extends Infrastructure\Wp_Options_Store implements Options_Store {
}

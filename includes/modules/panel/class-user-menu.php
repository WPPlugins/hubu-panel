<?php
/**
 * Backward-compatible alias of the header user menu.
 *
 * Canonical: Hubu\Panel\Application\User_Menu (guide R1.3 — layer folders).
 *
 * Kept because `views/header.php` references this name, and the panel's views
 * are a theme-override surface (guide R2.5): a site may already have copied that
 * template into its theme.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Application\User_Menu.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Application\User_Menu.
 */
class User_Menu extends Application\User_Menu {
}

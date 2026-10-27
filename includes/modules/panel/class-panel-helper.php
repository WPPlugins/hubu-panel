<?php
/**
 * Backward-compatible alias of the panel helpers.
 *
 * Canonical: Hubu\Panel\Application\Panel_Helper (guide R3.1 — one class-naming
 * style, `Class_Name`).
 *
 * Kept because this name is published in two places that outlive a refactor:
 * Hubu Pro calls it from six modules and ships on its own release cadence, and
 * the panel's `views/` reference it — those templates are a theme-override
 * surface (guide R2.5), so a site may already have copied one into its theme.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Application\Panel_Helper.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Application\Panel_Helper.
 */
// phpcs:ignore PEAR.NamingConventions.ValidClassName.StartWithCapital -- Frozen legacy name; the canonical class is Panel_Helper.
class PanelHelper extends Application\Panel_Helper {
}

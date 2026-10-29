<?php
/**
 * The panel's own endpoints: dashboard and account settings.
 *
 * @since      1.0.2
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Panel\Domain\Endpoint_Provider_Interface;

defined( 'ABSPATH' ) || exit;

/*
 * WHY THE PANEL OWNS ITS ENDPOINTS LIKE ANY OTHER MODULE
 *
 * The dashboard and account endpoints used to have no owner. They were only a
 * stand-in, served by Endpoint_Service::all() while the endpoints option was
 * EMPTY. On a first activation the lifecycle's reconcile (`init` 8) writes the
 * other providers' rows — WooCommerce's account pages, Pro's announcements,
 * messages and tickets — into that empty option, the option stops being empty,
 * and the stand-in switches off for good: no menu item, no query var, no
 * rewrite endpoint, and nothing on the Endpoints screen either. Only a site
 * whose admin happened to save the Endpoints screen before any provider ran
 * ever kept them.
 *
 * Owned rows are written on the first reconcile like every other provider's,
 * and the sync that runs on every `init` puts back a row that goes missing, so
 * they cannot be deleted. They can still be switched off: `_enable` is the
 * administrator's, and the sync leaves rows it already finds untouched.
 */

/**
 * Core_Endpoint_Provider class.
 */
final class Core_Endpoint_Provider implements Endpoint_Provider_Interface {

	/**
	 * Owner id — the panel module's id, so turning the panel module off and on
	 * removes and restores these rows through `hubu/module_changed`.
	 */
	public const OWNER = 'panel';

	/**
	 * {@inheritDoc}
	 */
	public function get_owner(): string {
		return self::OWNER;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_endpoints(): array {
		return Endpoint_Service::default_rows();
	}
}

<?php
/**
 * Endpoint provider contract.
 *
 * Any module or third-party plugin that wants to contribute panel endpoints
 * implements this interface and registers an instance through the
 * `hubu/panel/endpoint_providers` filter. The lifecycle then owns the
 * register / deregister flow — providers never touch the option store directly.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Provider_Interface.
 */
interface Endpoint_Provider_Interface {

	/**
	 * Machine-readable owner id stamped onto every endpoint this provider owns.
	 *
	 * Must be stable and unique per provider (e.g. 'woocommerce'). It is the key
	 * used to register, deregister and reconcile this provider's endpoints, so it
	 * has to match the module id when the provider belongs to a hubu module.
	 *
	 * @return string
	 */
	public function get_owner(): string;

	/**
	 * The provider's default endpoint definitions.
	 *
	 * Returns a list of endpoint arrays in their default order. Each item MUST
	 * carry a `_key` (unique within the owner) and MUST set `_plugin` to
	 * {@see self::get_owner()}. User customizations are overlaid by the lifecycle,
	 * so this method only describes defaults.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function get_default_endpoints(): array;
}

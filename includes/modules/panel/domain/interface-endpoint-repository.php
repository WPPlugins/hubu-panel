<?php
/**
 * Endpoint storage contract.
 *
 * The application layer talks to this, never to the option API, so the endpoint
 * lifecycle can be unit-tested against an in-memory double (R3.10).
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Domain;

use Hubu\Panel\Domain\Dto\Endpoint;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Repository_Interface.
 */
interface Endpoint_Repository_Interface {

	/**
	 * Every stored endpoint, in order.
	 *
	 * @return array<int, Endpoint>
	 */
	public function all(): array;

	/**
	 * Distinct owner ids currently present in storage.
	 *
	 * @return array<int, string>
	 */
	public function present_owners(): array;

	/**
	 * Remove a single endpoint by its key.
	 *
	 * @param string $key Endpoint key.
	 *
	 * @return void
	 */
	public function remove( string $key ): void;

	/**
	 * Remove every endpoint owned by a given plugin/module.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	public function remove_by_owner( string $owner ): void;

	/**
	 * Replace all of an owner's endpoints with a new set, in one write.
	 *
	 * @param string               $owner     Owner id.
	 * @param array<int, Endpoint> $endpoints Replacement endpoints.
	 * @param bool                 $lead      Place them before every other row
	 *                                        instead of after.
	 *
	 * @return void
	 */
	public function replace_owner( string $owner, array $endpoints, bool $lead = false ): void;

	/**
	 * Record an owner on stored rows that carry its keys but no owner.
	 *
	 * @param string             $owner Owner id.
	 * @param array<int, string> $keys  The `_key`s the owner offers.
	 *
	 * @return bool True when storage changed.
	 */
	public function adopt( string $owner, array $keys ): bool;

	/**
	 * Bring an owner's stored endpoints in line with the set it now offers,
	 * without disturbing rows that are already there.
	 *
	 * @param string               $owner     Owner id.
	 * @param array<int, Endpoint> $endpoints The endpoints the owner now offers.
	 *
	 * @return bool True when storage changed.
	 */
	public function sync_owner( string $owner, array $endpoints ): bool;
}

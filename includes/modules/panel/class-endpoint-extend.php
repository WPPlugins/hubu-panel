<?php
/**
 * Backward-compatible adapter for the endpoints option writer.
 *
 * Canonical: Hubu\Panel\Infrastructure\Endpoint_Repository (guide R1.3, R3.10).
 *
 * Kept because Hubu Pro calls `( new \Hubu\Panel\Endpoint_Extend() )->remove( … )`
 * and ships on its own release cadence, so a Pro build older than this refactor
 * must keep working.
 *
 * This is a *wrapper*, deliberately not a subclass. The canonical repository now
 * speaks {@see \Hubu\Panel\Domain\Dto\Endpoint} rather than bare arrays (R3.12a);
 * subclassing would let a legacy instance be passed where the DTO contract is
 * expected and fail deep inside the lifecycle. Wrapping keeps the old array-in /
 * array-out surface honest and unreachable from the new one.
 *
 * @deprecated 3.3.0 Use Hubu\Panel\Infrastructure\Endpoint_Repository.
 * @package    Hubu
 * @subpackage Hubu\Panel
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel;

use Hubu\Panel\Domain\Dto\Endpoint;
use Hubu\Panel\Domain\Options_Store_Interface;
use Hubu\Panel\Infrastructure\Endpoint_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * @deprecated 3.3.0 Use \Hubu\Panel\Infrastructure\Endpoint_Repository.
 */
class Endpoint_Extend {

	/**
	 * Option name holding the panel endpoints.
	 *
	 * @deprecated 3.3.0 Use Endpoint_Repository::OPTION.
	 */
	public const OPTION = Endpoint_Repository::OPTION;

	/**
	 * The canonical repository this adapter delegates to.
	 *
	 * @var Endpoint_Repository
	 */
	private Endpoint_Repository $repository;

	/**
	 * @param Options_Store_Interface|null $store Storage backend (defaults to the WP option API).
	 */
	public function __construct( ?Options_Store_Interface $store = null ) {
		$this->repository = new Endpoint_Repository( $store );
	}

	/**
	 * All stored endpoints as raw rows, in order.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function all(): array {
		return Endpoint::to_rows( $this->repository->all() );
	}

	/**
	 * Distinct owner ids currently present in storage.
	 *
	 * @return array<int, string>
	 */
	public function present_owners(): array {
		return $this->repository->present_owners();
	}

	/**
	 * Append endpoints that are not already present (matched by `_key`).
	 *
	 * @param array<int, array<string, mixed>> $endpoints Endpoints to add.
	 *
	 * @return void
	 */
	public function add( array $endpoints ): void {
		$this->repository->add( Endpoint::from_rows( $endpoints ) );
	}

	/**
	 * Add new endpoints or update existing ones (matched by `_key`).
	 *
	 * @param array<int, array<string, mixed>> $endpoints Endpoints to upsert.
	 *
	 * @return void
	 */
	public function add_or_update( array $endpoints ): void {
		$this->repository->add_or_update( Endpoint::from_rows( $endpoints ) );
	}

	/**
	 * Remove a single endpoint by its `_key`.
	 *
	 * @param string $key Endpoint key.
	 *
	 * @return void
	 */
	public function remove( string $key ): void {
		$this->repository->remove( $key );
	}

	/**
	 * Remove every endpoint owned by a given plugin/module.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	public function remove_by_owner( string $owner ): void {
		$this->repository->remove_by_owner( $owner );
	}

	/**
	 * Replace all of an owner's endpoints with a new set, in one write.
	 *
	 * @param string                           $owner     Owner id.
	 * @param array<int, array<string, mixed>> $endpoints Replacement endpoints.
	 *
	 * @return void
	 */
	public function replace_owner( string $owner, array $endpoints ): void {
		$this->repository->replace_owner( $owner, Endpoint::from_rows( $endpoints ) );
	}

	/**
	 * Bring an owner's stored endpoints in line with the set it now offers.
	 *
	 * @param string                           $owner     Owner id.
	 * @param array<int, array<string, mixed>> $endpoints The endpoints the owner now offers.
	 *
	 * @return bool True when storage changed.
	 */
	public function sync_owner( string $owner, array $endpoints ): bool {
		return $this->repository->sync_owner( $owner, Endpoint::from_rows( $endpoints ) );
	}
}

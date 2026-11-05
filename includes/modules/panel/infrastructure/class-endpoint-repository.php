<?php
/**
 * Low-level writer for the panel endpoints option (`hubu_panel_endpoints`).
 *
 * This is the only class that mutates the endpoints option. It knows nothing
 * about module lifecycle or providers — {@see \Hubu\Panel\Application\Endpoint_Lifecycle}
 * orchestrates those and calls the owner-scoped methods here. Every operation
 * reads the option fresh and writes a re-indexed list, so callers can chain
 * operations safely and the stored array never develops gaps.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Infrastructure;

use Hubu\Panel\Domain\Dto\Endpoint;
use Hubu\Panel\Domain\Endpoint_Repository_Interface;
use Hubu\Panel\Domain\Options_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Repository class.
 *
 * Rows are mapped to {@see Endpoint} at the boundary and unwrapped again on the
 * way to storage, so no bare array crosses into the application layer (R3.12a).
 */
class Endpoint_Repository implements Endpoint_Repository_Interface {

	/**
	 * Option name holding the panel endpoints.
	 */
	public const OPTION = 'hubu_panel_endpoints';

	/**
	 * Storage backend.
	 *
	 * @var Options_Store_Interface
	 */
	private Options_Store_Interface $store;

	/**
	 * @param Options_Store_Interface|null $store Storage backend (defaults to the WP option API).
	 */
	public function __construct( ?Options_Store_Interface $store = null ) {
		$this->store = $store ?? new Wp_Options_Store();
	}

	/**
	 * All stored endpoints, in order.
	 *
	 * @return array<int, Endpoint>
	 */
	public function all(): array {
		return Endpoint::from_rows( $this->read()['endpoints'] );
	}

	/**
	 * Distinct owner ids (`_plugin`) currently present in storage.
	 *
	 * @return array<int, string>
	 */
	public function present_owners(): array {
		$owners = [];
		foreach ( $this->all() as $endpoint ) {
			$owner = $endpoint->owner();
			if ( '' !== $owner ) {
				$owners[ $owner ] = true;
			}
		}

		return array_keys( $owners );
	}

	/**
	 * Append endpoints that are not already present (matched by `_key`).
	 *
	 * Kept for backward compatibility; the lifecycle uses {@see self::replace_owner()}.
	 *
	 * @param array<int, Endpoint> $endpoints Endpoints to add.
	 *
	 * @return void
	 */
	public function add( array $endpoints ): void {
		$option        = $this->read();
		$existing_keys = array_column( $option['endpoints'], '_key' );

		$added = false;
		foreach ( $endpoints as $endpoint ) {
			$row = $endpoint->to_array();
			if ( isset( $row['_key'] ) && in_array( $row['_key'], $existing_keys, true ) ) {
				continue;
			}
			$option['endpoints'][] = $row;
			$existing_keys[]       = $row['_key'] ?? null;
			$added                 = true;
		}

		if ( $added ) {
			$this->write( $option );
		}
	}

	/**
	 * Add new endpoints or update existing ones (matched by `_key`).
	 *
	 * Preserves already-stored field values when the incoming value is empty.
	 *
	 * @param array<int, Endpoint> $endpoints Endpoints to upsert.
	 *
	 * @return void
	 */
	public function add_or_update( array $endpoints ): void {
		$option  = $this->read();
		$keys    = array_column( $option['endpoints'], '_key' );
		$changed = false;

		foreach ( $endpoints as $endpoint ) {
			$row = $endpoint->to_array();
			$pos = isset( $row['_key'] ) ? array_search( $row['_key'], $keys, true ) : false;

			if ( false === $pos ) {
				$option['endpoints'][] = $row;
				$keys[]                = $row['_key'] ?? null;
				$changed               = true;
				continue;
			}

			foreach ( $row as $field => $value ) {
				if ( '' === $value || null === $value ) {
					continue;
				}
				if ( ! isset( $option['endpoints'][ $pos ][ $field ] ) || $option['endpoints'][ $pos ][ $field ] !== $value ) {
					$option['endpoints'][ $pos ][ $field ] = $value;
					$changed                               = true;
				}
			}
		}

		if ( $changed ) {
			$this->write( $option );
		}
	}

	/**
	 * Remove a single endpoint by its `_key`.
	 *
	 * @param string $key Endpoint key.
	 *
	 * @return void
	 */
	public function remove( string $key ): void {
		$this->remove_where(
			static fn( array $endpoint ): bool => ( $endpoint['_key'] ?? null ) === $key
		);
	}

	/**
	 * Remove every endpoint owned by a given plugin/module (`_plugin`).
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	public function remove_by_owner( string $owner ): void {
		if ( '' === $owner ) {
			return;
		}
		$this->remove_where(
			static fn( array $endpoint ): bool => (string) ( $endpoint['_plugin'] ?? '' ) === $owner
		);
	}

	/**
	 * Replace all of an owner's endpoints with a new set, in one write.
	 *
	 * The owner's existing rows are dropped and the supplied endpoints appended in
	 * order, leaving every other owner's rows (and user-authored endpoints) intact.
	 * This is the deterministic building block the lifecycle uses to register.
	 *
	 * @param string               $owner     Owner id.
	 * @param array<int, Endpoint> $endpoints Replacement endpoints.
	 * @param bool                 $lead      Place them before every other row
	 *                                        instead of after.
	 *
	 * @return void
	 */
	public function replace_owner( string $owner, array $endpoints, bool $lead = false ): void {
		if ( '' === $owner ) {
			return;
		}

		$option = $this->read();
		$kept   = array_values(
			array_filter(
				$option['endpoints'],
				static fn( array $endpoint ): bool => (string) ( $endpoint['_plugin'] ?? '' ) !== $owner
			)
		);
		$rows   = Endpoint::to_rows( $endpoints );

		$option['endpoints'] = $lead ? array_merge( $rows, $kept ) : array_merge( $kept, $rows );
		$this->write( $option );
	}

	/**
	 * Record an owner on stored rows that carry its keys but no owner.
	 *
	 * Rows persisted before their owner was recorded — the built-in dashboard
	 * and account endpoints a save of the Endpoints screen wrote without
	 * `_plugin` — are claimed in place, keeping the administrator's order and
	 * edits. Registering the owner instead would add a second row per key.
	 *
	 * @param string             $owner Owner id.
	 * @param array<int, string> $keys  The `_key`s the owner offers.
	 *
	 * @return bool True when storage changed.
	 */
	public function adopt( string $owner, array $keys ): bool {
		if ( '' === $owner || [] === $keys ) {
			return false;
		}

		$option  = $this->read();
		$changed = false;

		foreach ( $option['endpoints'] as $index => $endpoint ) {
			if ( '' !== (string) ( $endpoint['_plugin'] ?? '' ) || ! in_array( (string) ( $endpoint['_key'] ?? '' ), $keys, true ) ) {
				continue;
			}

			$option['endpoints'][ $index ]['_plugin'] = $owner;
			$changed                                  = true;
		}

		if ( $changed ) {
			$this->write( $option );
		}

		return $changed;
	}

	/**
	 * Bring an owner's stored endpoints in line with the set it now offers,
	 * without disturbing the rows that are already there.
	 *
	 * Unlike {@see self::replace_owner()} this is additive/subtractive rather
	 * than destructive, which is what keeps a provider's *dynamic* endpoint list
	 * working: WooCommerce mirrors `wc_get_account_menu_items()`, so any plugin
	 * can introduce a new account menu item at any time. Such an item has to
	 * reach the panel even though its owner already has rows — and the admin's
	 * ordering and edits of the existing rows must survive that.
	 *
	 *  - a `_key` the owner offers but storage lacks is appended (last, the same
	 *    place a first registration puts it);
	 *  - a `_key` storage has but the owner no longer offers is dropped;
	 *  - a `_key` present in both is left exactly as stored.
	 *
	 * Nothing is written when storage already matches, so this is safe to run on
	 * every request.
	 *
	 * @param string               $owner     Owner id.
	 * @param array<int, Endpoint> $endpoints The endpoints the owner currently offers.
	 *
	 * @return bool True when storage changed.
	 */
	public function sync_owner( string $owner, array $endpoints ): bool {
		if ( '' === $owner ) {
			return false;
		}

		$option  = $this->read();
		$offered = array_map( static fn( Endpoint $endpoint ): string => $endpoint->key(), $endpoints );

		$kept   = [];
		$stored = [];
		foreach ( $option['endpoints'] as $endpoint ) {
			if ( (string) ( $endpoint['_plugin'] ?? '' ) !== $owner ) {
				$kept[] = $endpoint;
				continue;
			}

			$key = (string) ( $endpoint['_key'] ?? '' );
			if ( ! in_array( $key, $offered, true ) ) {
				continue; // No longer offered — drop it.
			}

			$kept[]   = $endpoint;
			$stored[] = $key;
		}

		$added = [];
		foreach ( $endpoints as $endpoint ) {
			if ( ! in_array( $endpoint->key(), $stored, true ) ) {
				$added[] = $endpoint->to_array();
			}
		}

		$next = array_merge( $kept, $added );
		if ( $next === $option['endpoints'] ) {
			return false;
		}

		$option['endpoints'] = $next;
		$this->write( $option );
		return true;
	}

	/**
	 * Remove every endpoint matching a predicate, writing only when something changed.
	 *
	 * @param callable(array<string, mixed>): bool $matches Predicate.
	 *
	 * @return void
	 */
	private function remove_where( callable $matches ): void {
		$option = $this->read();
		$kept   = array_values(
			array_filter(
				$option['endpoints'],
				static fn( array $endpoint ): bool => ! $matches( $endpoint )
			)
		);

		if ( count( $kept ) === count( $option['endpoints'] ) ) {
			return;
		}

		$option['endpoints'] = $kept;
		$this->write( $option );
	}

	/**
	 * Read the option and guarantee a well-formed `endpoints` list.
	 *
	 * @return array{endpoints: array<int, array<string, mixed>>}
	 */
	private function read(): array {
		$option = $this->store->get( self::OPTION, [] );
		if ( ! is_array( $option ) ) {
			$option = [];
		}
		if ( ! isset( $option['endpoints'] ) || ! is_array( $option['endpoints'] ) ) {
			$option['endpoints'] = [];
		}
		return $option;
	}

	/**
	 * Persist the option with a re-indexed `endpoints` list.
	 *
	 * @param array $option Option payload.
	 *
	 * @return void
	 */
	private function write( array $option ): void {
		$option['endpoints'] = array_values( $option['endpoints'] );
		$this->store->set( self::OPTION, $option );
	}
}

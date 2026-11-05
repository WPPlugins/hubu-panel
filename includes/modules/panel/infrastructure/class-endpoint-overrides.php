<?php
/**
 * User customizations for module-owned endpoints.
 *
 * Persisted independently of module state (in `hubu_panel_endpoint_overrides`) so that
 * edits a user made in the Endpoints admin survive a module's
 * deactivate → reactivate round-trip. On deactivation the owner's endpoints are
 * removed from `hubu_panel_endpoints`; this store keeps the user's tweaks and replays
 * them onto the provider defaults when the module is registered again.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Infrastructure;

use Hubu\Panel\Domain\Dto\Endpoint;
use Hubu\Panel\Domain\Options_Store_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Overrides class.
 *
 * Stored shape:
 *   [ owner => [ _key => [ 'fields' => [ field => value, ... ], 'position' => int ] ] ]
 */
class Endpoint_Overrides {

	/**
	 * Option name for the override store.
	 */
	public const OPTION = 'hubu_panel_endpoint_overrides';

	/**
	 * The retired placeholder icon: a Font Awesome class the panel never loads.
	 */
	public const LEGACY_PLACEHOLDER_ICON = 'fas fa-check';

	/**
	 * Fields a user may customize and that are therefore overlaid onto provider
	 * defaults. Identity / structural fields (_id, _key, _plugin, slug, ...) are
	 * intentionally excluded — they always come from the provider.
	 */
	public const CUSTOM_FIELDS = [
		'_enable',
		'label',
		'icon',
		'choose_icon',
		'upload_icon',
		'visibility',
		'content_for',
		'content_for_roles',
		'roles',
		'content',
		'content_position',
		'classes',
	];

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
	 * Snapshot the user-customizable fields of every owned endpoint in $endpoints.
	 *
	 * Endpoints without a `_plugin` owner (user-authored) are ignored. The relative
	 * position of each endpoint within its owner is recorded so ordering can be
	 * restored on the next registration.
	 *
	 * @param array<int, Endpoint> $endpoints Full endpoint list.
	 *
	 * @return void
	 */
	public function capture( array $endpoints ): void {
		$data      = $this->read();
		$positions = [];

		foreach ( $endpoints as $endpoint ) {
			$owner = $endpoint->owner();
			$key   = $endpoint->key();
			if ( '' === $owner || '' === $key ) {
				continue;
			}

			$positions[ $owner ] = ( $positions[ $owner ] ?? -1 ) + 1;

			$fields = [];
			foreach ( self::CUSTOM_FIELDS as $field ) {
				if ( $endpoint->has( $field ) ) {
					$fields[ $field ] = $endpoint->get( $field );
				}
			}

			$data[ $owner ][ $key ] = [
				'fields'   => $fields,
				'position' => $positions[ $owner ],
			];
		}

		$this->write( $data );
	}

	/**
	 * Overlay stored overrides onto a provider's default endpoints.
	 *
	 * Customizable fields are replaced by the stored values; identity fields are
	 * kept from the defaults. The result is ordered by the stored position, with
	 * endpoints that have no stored override kept in default order and placed last.
	 *
	 * @param string               $owner    Owner id.
	 * @param array<int, Endpoint> $defaults Provider default endpoints.
	 *
	 * @return array<int, Endpoint>
	 */
	public function apply( string $owner, array $defaults ): array {
		$overrides = $this->read()[ $owner ] ?? [];
		if ( empty( $overrides ) ) {
			return array_values( $defaults );
		}

		$decorated = [];
		foreach ( array_values( $defaults ) as $index => $endpoint ) {
			$key = $endpoint->key();
			if ( '' !== $key && isset( $overrides[ $key ]['fields'] ) && is_array( $overrides[ $key ]['fields'] ) ) {
				foreach ( $overrides[ $key ]['fields'] as $field => $value ) {
					// Snapshots may predate changes to CUSTOM_FIELDS (e.g. the
					// retired `user_roles` key); never overlay unknown fields.
					if ( ! in_array( $field, self::CUSTOM_FIELDS, true ) ) {
						continue;
					}

					/*
					 * `fas fa-check` was the placeholder icon for any endpoint a
					 * provider had no icon for, and saving the Endpoints screen
					 * froze it into the snapshot as if somebody had chosen it. The
					 * panel loads no Font Awesome, so it draws nothing, and the
					 * frozen value kept hiding the real default a provider later
					 * supplied. Nobody picks it on purpose: let the default win.
					 */
					if ( 'choose_icon' === $field && self::LEGACY_PLACEHOLDER_ICON === $value ) {
						continue;
					}

					$endpoint = $endpoint->with( $field, $value );
				}
				// Known overrides sort by their saved position.
				$order = (int) ( $overrides[ $key ]['position'] ?? PHP_INT_MAX );
			} else {
				// Unknown/new endpoints keep default order, after all known ones.
				$order = PHP_INT_MAX;
			}

			// Second key ($index) keeps the sort stable regardless of PHP version.
			$decorated[] = [ $order, $index, $endpoint ];
		}

		usort(
			$decorated,
			static function ( array $a, array $b ): int {
				return [ $a[0], $a[1] ] <=> [ $b[0], $b[1] ];
			}
		);

		return array_map( static fn( array $row ): Endpoint => $row[2], $decorated );
	}

	/**
	 * Forget every override for an owner (used on full uninstall/cleanup).
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	public function forget( string $owner ): void {
		$data = $this->read();
		if ( ! isset( $data[ $owner ] ) ) {
			return;
		}
		unset( $data[ $owner ] );
		$this->write( $data );
	}

	/**
	 * Read the raw override map.
	 *
	 * @return array<string, array<string, array{fields: array, position: int}>>
	 */
	private function read(): array {
		$data = $this->store->get( self::OPTION, [] );
		return is_array( $data ) ? $data : [];
	}

	/**
	 * Persist the override map.
	 *
	 * @param array $data Override map.
	 *
	 * @return void
	 */
	private function write( array $data ): void {
		$this->store->set( self::OPTION, $data );
	}
}

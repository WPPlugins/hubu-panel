<?php
/**
 * A single panel endpoint row.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain\Dto
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Domain\Dto;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint DTO.
 *
 * Immutable carrier for one row of the `hubu_panel_endpoints` option, so the
 * repository can stop leaking bare arrays into the application layer (R3.12a)
 * while the typed accessors below replace the `$row['_key'] ?? ''` casts that
 * were repeated at every call site.
 *
 * **Lossless by design.** Endpoint rows are not a fixed schema: the UPF
 * `group_extend` editor lets an administrator add arbitrary fields, providers
 * ship their own keys, and `views/` (a theme-override surface, R2.5) reads the
 * row verbatim. A DTO with fixed properties would silently drop those keys on
 * every read/write round-trip, so the whole row is kept and {@see self::to_array()}
 * returns it unchanged. The accessors are a typed *view* over the row, never a
 * filter of it.
 */
final class Endpoint {

	/**
	 * The complete stored row.
	 *
	 * @var array<string, mixed>
	 */
	private array $row;

	/**
	 * Use the named factories.
	 *
	 * @param array<string, mixed> $row Stored row.
	 */
	private function __construct( array $row ) {
		$this->row = $row;
	}

	/**
	 * Build from a stored option row.
	 *
	 * @param array<string, mixed> $row Stored row.
	 *
	 * @return self
	 */
	public static function from_row( array $row ): self {
		return new self( $row );
	}

	/**
	 * Build a list from stored option rows, skipping anything malformed.
	 *
	 * @param array<int, mixed> $rows Stored rows.
	 *
	 * @return array<int, self>
	 */
	public static function from_rows( array $rows ): array {
		$endpoints = [];
		foreach ( $rows as $row ) {
			if ( is_array( $row ) ) {
				$endpoints[] = self::from_row( $row );
			}
		}

		return $endpoints;
	}

	/**
	 * Unwrap a list of endpoints back into stored rows.
	 *
	 * @param array<int, self> $endpoints Endpoints.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function to_rows( array $endpoints ): array {
		return array_map( static fn( self $endpoint ): array => $endpoint->to_array(), array_values( $endpoints ) );
	}

	/**
	 * Row type: `endpoint`, `link`, `group`, …
	 *
	 * @return string
	 */
	public function type(): string {
		return (string) ( $this->row['_id'] ?? '' );
	}

	/**
	 * Stable key, unique within an owner.
	 *
	 * @return string
	 */
	public function key(): string {
		return (string) ( $this->row['_key'] ?? '' );
	}

	/**
	 * URL slug the endpoint answers on.
	 *
	 * @return string
	 */
	public function slug(): string {
		return (string) ( $this->row['slug'] ?? '' );
	}

	/**
	 * Owning module/plugin id (`_plugin`), empty for user-authored rows.
	 *
	 * @return string
	 */
	public function owner(): string {
		return (string) ( $this->row['_plugin'] ?? '' );
	}

	/**
	 * Human label.
	 *
	 * @return string
	 */
	public function label(): string {
		return (string) ( $this->row['label'] ?? '' );
	}

	/**
	 * Whether the administrator left this row switched on.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return ( $this->row['_enable'] ?? 'yes' ) === 'yes';
	}

	/**
	 * Whether this row nests under the one before it.
	 *
	 * @return bool
	 */
	public function is_nested(): bool {
		return ( $this->row['_depend'] ?? 'no' ) === 'yes';
	}

	/**
	 * Whether the administrator limited this row to specific roles.
	 *
	 * @since 1.0.4
	 *
	 * @return bool
	 */
	public function is_role_restricted(): bool {
		return ( $this->row['visibility'] ?? 'all' ) === 'specific';
	}

	/**
	 * Roles allowed to see this row when it is role-restricted.
	 *
	 * Option values may arrive as '' or a single role string, not an array.
	 *
	 * @since 1.0.4
	 *
	 * @return array<int, string>
	 */
	public function roles(): array {
		return array_values( array_filter( (array) ( $this->row['roles'] ?? [] ) ) );
	}

	/**
	 * Value equality: two DTOs built from the same row are the same endpoint.
	 *
	 * @since 1.0.4
	 *
	 * @param Endpoint $other Endpoint to compare with.
	 *
	 * @return bool
	 */
	public function equals( Endpoint $other ): bool {
		return $this->row === $other->row;
	}

	/**
	 * Where the admin-authored body renders: `before`, `after`, `override` or ''.
	 *
	 * @return string
	 */
	public function content_position(): string {
		return (string) ( $this->row['content_position'] ?? '' );
	}

	/**
	 * Raw admin-authored body.
	 *
	 * @return string
	 */
	public function content(): string {
		return (string) ( $this->row['content'] ?? '' );
	}

	/**
	 * Audience for the body: `all` or `specific`.
	 *
	 * @return string
	 */
	public function content_for(): string {
		return (string) ( $this->row['content_for'] ?? 'all' );
	}

	/**
	 * Per-role body variants, used when {@see self::content_for()} is `specific`.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function content_for_roles(): array {
		$roles = $this->row['content_for_roles'] ?? [];

		return is_array( $roles ) ? $roles : [];
	}

	/**
	 * Read an arbitrary field, for keys this DTO does not name.
	 *
	 * @param string $field         Field name.
	 * @param mixed  $default_value Value returned when the field is absent.
	 *
	 * @return mixed
	 */
	public function get( string $field, $default_value = null ) {
		return $this->row[ $field ] ?? $default_value;
	}

	/**
	 * Whether a field is present on the row.
	 *
	 * @param string $field Field name.
	 *
	 * @return bool
	 */
	public function has( string $field ): bool {
		return array_key_exists( $field, $this->row );
	}

	/**
	 * A copy carrying one changed field.
	 *
	 * Immutability is what lets the override store overlay user customizations
	 * without the caller worrying about aliasing a shared row.
	 *
	 * @param string $field Field name.
	 * @param mixed  $value New value.
	 *
	 * @return self
	 */
	public function with( string $field, $value ): self {
		$row           = $this->row;
		$row[ $field ] = $value;

		return new self( $row );
	}

	/**
	 * The complete stored row, unchanged.
	 *
	 * This is the boundary back out to `views/` and to the option store, both of
	 * which expect the verbatim UPF shape.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return $this->row;
	}
}

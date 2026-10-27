<?php
/**
 * Avatar policy value object.
 *
 * Immutable, fully clamped description of what the avatar subsystem is allowed
 * to do. Free builds it from conservative defaults; Pro widens (or narrows) it
 * through the `hubu/panel/avatar/policy` filter.
 *
 * This class is Domain: it holds no WordPress dependency and performs no I/O.
 * Clamping happens once, in the factory, so a hand-edited `hubu_options` row
 * can never widen the security envelope.
 *
 * @since      1.8.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Domain\Value_Objects
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Domain\Value_Objects;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Policy class.
 */
final class Avatar_Policy {

	/**
	 * Every image format the subsystem knows how to accept, mapped to the MIME
	 * type `finfo` must report and the file extensions that may carry it.
	 *
	 * Anything not listed here can never be enabled, whatever the settings say.
	 */
	public const KNOWN_FORMATS = [
		'jpg'  => [
			'mime' => 'image/jpeg',
			'ext'  => [ 'jpg', 'jpeg' ],
		],
		'png'  => [
			'mime' => 'image/png',
			'ext'  => [ 'png' ],
		],
		'webp' => [
			'mime' => 'image/webp',
			'ext'  => [ 'webp' ],
		],
		'gif'  => [
			'mime' => 'image/gif',
			'ext'  => [ 'gif' ],
		],
	];

	/** Formats that may be produced by the processor. GIF is accept-only. */
	public const OUTPUT_FORMATS = [ 'webp', 'jpg', 'png' ];

	/** Stored square sizes, in pixels. Fixed — not a user setting. */
	public const SIZES = [ 96, 192, 384 ];

	/** Fallback styles the resolver understands. */
	public const FALLBACK_STYLES = [ 'initials', 'mystery', 'identicon', 'blank' ];

	public const MIN_BYTES     = 32 * 1024;         // 32 KB.
	public const MAX_BYTES     = 10 * 1024 * 1024;  // 10 MB hard ceiling.
	public const DEFAULT_BYTES = 2 * 1024 * 1024;   // 2 MB.

	public const MIN_QUALITY     = 60;
	public const MAX_QUALITY     = 100;
	public const DEFAULT_QUALITY = 82;

	public const DIMENSION_FLOOR   = 32;
	public const DIMENSION_CEILING = 10000;

	/** Local copy of WordPress's DAY_IN_SECONDS — Domain must not depend on WP. */
	private const SECONDS_PER_DAY = 86400;

	/**
	 * Constructor. Private — build through `from_array()` so nothing can bypass
	 * clamping.
	 *
	 * @param bool     $enabled            Master switch.
	 * @param bool     $allow_upload       Users may upload their own image.
	 * @param string[] $allowed_roles      Roles allowed to upload; empty = every role.
	 * @param bool     $gravatar           Gravatar participates in the chain.
	 * @param string   $default_image      Admin-selected fallback image URL.
	 * @param string   $fallback_style     One of self::FALLBACK_STYLES.
	 * @param int      $max_bytes          Upload size ceiling in bytes.
	 * @param string[] $formats            Accepted format keys.
	 * @param int      $min_dimension      Minimum source edge, pixels.
	 * @param int      $max_dimension      Maximum source edge, pixels.
	 * @param int      $rate_limit         Uploads per hour per user; 0 = unlimited.
	 * @param string   $output_format      Stored format.
	 * @param int      $quality            Encoder quality.
	 * @param bool     $gravatar_cache     Mirror Gravatar locally.
	 * @param int      $gravatar_ttl_days  Mirror lifetime.
	 * @param bool     $override_wp        Replace WordPress avatars site-wide.
	 */
	private function __construct(
		private bool $enabled,
		private bool $allow_upload,
		private array $allowed_roles,
		private bool $gravatar,
		private string $default_image,
		private string $fallback_style,
		private int $max_bytes,
		private array $formats,
		private int $min_dimension,
		private int $max_dimension,
		private int $rate_limit,
		private string $output_format,
		private int $quality,
		private bool $gravatar_cache,
		private int $gravatar_ttl_days,
		private bool $override_wp
	) {
	}

	/**
	 * Free defaults. Deliberately conservative: this is what a site without Pro
	 * runs on, so it must be safe with nobody configuring anything.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return [
			'enabled'           => true,
			'allow_upload'      => true,
			'allowed_roles'     => [],
			'gravatar'          => false,
			'default_image'     => '',
			'fallback_style'    => 'mystery',
			'max_bytes'         => self::DEFAULT_BYTES,
			'formats'           => [ 'jpg', 'png' ],
			'min_dimension'     => 96,
			'max_dimension'     => 4000,
			'rate_limit'        => 10,
			'output_format'     => 'jpg',
			'quality'           => self::DEFAULT_QUALITY,
			'gravatar_cache'    => false,
			'gravatar_ttl_days' => 7,
			'override_wp'       => true,
		];
	}

	/**
	 * Build a clamped policy from a loose array.
	 *
	 * Unknown keys are ignored, missing keys fall back to the defaults, and
	 * every value is forced into its valid range or set.
	 *
	 * @param array<string,mixed> $args Raw policy arguments.
	 * @return self
	 */
	public static function from_array( array $args ): self {
		$args = array_merge( self::defaults(), $args );

		$formats = self::clamp_formats( $args['formats'] );

		return new self(
			(bool) $args['enabled'],
			(bool) $args['allow_upload'],
			self::clamp_roles( $args['allowed_roles'] ),
			(bool) $args['gravatar'],
			is_string( $args['default_image'] ) ? $args['default_image'] : '',
			in_array( $args['fallback_style'], self::FALLBACK_STYLES, true )
				? (string) $args['fallback_style']
				: 'mystery',
			self::clamp_int( $args['max_bytes'], self::MIN_BYTES, self::MAX_BYTES ),
			$formats,
			self::clamp_int( $args['min_dimension'], self::DIMENSION_FLOOR, self::DIMENSION_CEILING ),
			self::clamp_int( $args['max_dimension'], self::DIMENSION_FLOOR, self::DIMENSION_CEILING ),
			max( 0, (int) $args['rate_limit'] ),
			self::clamp_output_format( $args['output_format'], $formats ),
			self::clamp_int( $args['quality'], self::MIN_QUALITY, self::MAX_QUALITY ),
			(bool) $args['gravatar_cache'],
			self::clamp_int( $args['gravatar_ttl_days'], 1, 365 ),
			(bool) $args['override_wp']
		);
	}

	/**
	 * Copy of this policy with the output format forced to a different one.
	 *
	 * Used when the runtime image editor turns out not to support the configured
	 * format (typically WebP on an old GD build).
	 *
	 * @param string $format Replacement output format.
	 * @return self
	 */
	public function with_output_format( string $format ): self {
		$clone                = clone $this;
		$clone->output_format = in_array( $format, self::OUTPUT_FORMATS, true ) ? $format : 'jpg';

		return $clone;
	}

	/**
	 * Keep only formats this class knows about, preserving a stable order and
	 * guaranteeing at least one survivor.
	 *
	 * @param mixed $formats Raw format list.
	 * @return string[]
	 */
	private static function clamp_formats( $formats ): array {
		$formats = is_array( $formats ) ? $formats : [];
		$valid   = array_values(
			array_filter(
				array_keys( self::KNOWN_FORMATS ),
				static fn( string $key ): bool => in_array( $key, $formats, true )
			)
		);

		// Never end up with an empty allowlist — that would make upload silently
		// impossible rather than visibly disabled.
		return $valid ?: [ 'jpg', 'png' ];
	}

	/**
	 * Normalize the role allowlist to a list of non-empty strings.
	 *
	 * @param mixed $roles Raw role list.
	 * @return string[]
	 */
	private static function clamp_roles( $roles ): array {
		if ( ! is_array( $roles ) ) {
			return [];
		}

		return array_values(
			array_unique(
				array_filter(
					array_map(
						static fn( $role ): string => is_string( $role ) ? trim( $role ) : '',
						$roles
					),
					static fn( string $role ): bool => '' !== $role
				)
			)
		);
	}

	/**
	 * An output format must be producible; GIF never is.
	 *
	 * @param mixed    $format  Requested output format.
	 * @param string[] $formats Accepted input formats.
	 * @return string
	 */
	private static function clamp_output_format( $format, array $formats ): string {
		if ( in_array( $format, self::OUTPUT_FORMATS, true ) ) {
			return (string) $format;
		}

		// Fall back to something the site actually accepts.
		foreach ( self::OUTPUT_FORMATS as $candidate ) {
			if ( in_array( $candidate, $formats, true ) ) {
				return $candidate;
			}
		}

		return 'jpg';
	}

	/**
	 * Force a numeric value into an inclusive range.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $min   Lower bound.
	 * @param int   $max   Upper bound.
	 * @return int
	 */
	private static function clamp_int( $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) $value ) );
	}

	// -- Accessors ----------------------------------------------------------

	/**
	 * Whether the avatar subsystem is switched on at all.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return $this->enabled;
	}

	/**
	 * Whether users may upload their own image.
	 *
	 * @return bool
	 */
	public function allows_upload(): bool {
		return $this->enabled && $this->allow_upload;
	}

	/**
	 * Roles allowed to upload; empty means every role.
	 *
	 * @return string[]
	 */
	public function allowed_roles(): array {
		return $this->allowed_roles;
	}

	/**
	 * Whether any of the given roles may upload.
	 *
	 * @param string[] $roles Roles held by the user.
	 * @return bool
	 */
	public function permits_roles( array $roles ): bool {
		if ( ! $this->allowed_roles ) {
			return true;
		}

		return (bool) array_intersect( $roles, $this->allowed_roles );
	}

	/**
	 * Whether Gravatar participates in the resolution chain.
	 *
	 * @return bool
	 */
	public function uses_gravatar(): bool {
		return $this->enabled && $this->gravatar;
	}

	/**
	 * Admin-selected fallback image URL.
	 *
	 * @return string
	 */
	public function default_image(): string {
		return $this->default_image;
	}

	/**
	 * Fallback style used when there is no image at all.
	 *
	 * @return string
	 */
	public function fallback_style(): string {
		return $this->fallback_style;
	}

	/**
	 * Upload size ceiling, in bytes.
	 *
	 * @return int
	 */
	public function max_bytes(): int {
		return $this->max_bytes;
	}

	/**
	 * Accepted format keys.
	 *
	 * @return string[]
	 */
	public function formats(): array {
		return $this->formats;
	}

	/**
	 * MIME types `finfo` is allowed to report for an accepted upload.
	 *
	 * @return string[]
	 */
	public function allowed_mimes(): array {
		return array_values(
			array_unique(
				array_map(
					static fn( string $key ): string => self::KNOWN_FORMATS[ $key ]['mime'],
					$this->formats
				)
			)
		);
	}

	/**
	 * File extensions accepted for the configured formats. Used for the client
	 * hint only — never as a validation gate.
	 *
	 * @return string[]
	 */
	public function allowed_extensions(): array {
		$extensions = [];

		foreach ( $this->formats as $key ) {
			foreach ( self::KNOWN_FORMATS[ $key ]['ext'] as $ext ) {
				$extensions[] = $ext;
			}
		}

		return array_values( array_unique( $extensions ) );
	}

	/**
	 * Minimum accepted source edge, in pixels.
	 *
	 * @return int
	 */
	public function min_dimension(): int {
		return $this->min_dimension;
	}

	/**
	 * Maximum accepted source edge, in pixels.
	 *
	 * @return int
	 */
	public function max_dimension(): int {
		return max( $this->min_dimension, $this->max_dimension );
	}

	/**
	 * Uploads allowed per hour per user; 0 means unlimited.
	 *
	 * @return int
	 */
	public function rate_limit(): int {
		return $this->rate_limit;
	}

	/**
	 * Format the processor writes to disk.
	 *
	 * @return string
	 */
	public function output_format(): string {
		return $this->output_format;
	}

	/**
	 * MIME type the processor writes to disk.
	 *
	 * @return string
	 */
	public function output_mime(): string {
		return self::KNOWN_FORMATS[ $this->output_format ]['mime'];
	}

	/**
	 * Encoder quality.
	 *
	 * @return int
	 */
	public function quality(): int {
		return $this->quality;
	}

	/**
	 * Square sizes written for every avatar.
	 *
	 * @return int[]
	 */
	public function sizes(): array {
		return self::SIZES;
	}

	/**
	 * Largest stored size.
	 *
	 * @return int
	 */
	public function largest_size(): int {
		return max( self::SIZES );
	}

	/**
	 * Whether Gravatar images are mirrored locally.
	 *
	 * @return bool
	 */
	public function caches_gravatar(): bool {
		return $this->uses_gravatar() && $this->gravatar_cache;
	}

	/**
	 * Gravatar mirror lifetime, in seconds.
	 *
	 * Uses a local constant rather than WordPress's `DAY_IN_SECONDS` so the
	 * Domain layer stays free of WordPress (R3.8).
	 *
	 * @return int
	 */
	public function gravatar_ttl(): int {
		return $this->gravatar_ttl_days * self::SECONDS_PER_DAY;
	}

	/**
	 * Whether custom avatars replace WordPress avatars site-wide.
	 *
	 * @return bool
	 */
	public function overrides_wp(): bool {
		return $this->enabled && $this->override_wp;
	}
}

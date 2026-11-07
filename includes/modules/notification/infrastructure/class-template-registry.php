<?php
/**
 * Template registry (infrastructure implementation).
 *
 * Collects every `Template_Definition` a module declares, and resolves the
 * body/subject an admin has actually edited for it, falling back to the
 * definition's own default. Additive and dark: nothing instantiates this
 * yet.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Helper;
use Hubu\Notification\Domain\Template_Registry_Interface;
use Hubu\Notification\Domain\Value_Objects\Template_Definition;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Template_Registry class.
 *
 * Collection is lazy and memoised: the `notification/templates` filter
 * (real tag: `hubu/notification/templates`) only runs on first read. Every
 * module returns an array of Template_Definition objects; anything else in
 * that array, or a duplicate id, is skipped and logged via a
 * `registry_error` rather than aborting collection.
 */
final class Template_Registry implements Template_Registry_Interface {

	use Hooker;

	/**
	 * Template meta key: list of former default bodies (see body()).
	 *
	 * @var string
	 */
	public const META_LEGACY_BODIES = 'legacy_default_bodies';

	/**
	 * Collected definitions, keyed by id.
	 *
	 * @var array<string, Template_Definition>
	 */
	private array $templates = array();

	/**
	 * Re-entry guard: true only while collect() is actively running.
	 *
	 * @var bool
	 */
	private bool $collecting = false;

	/**
	 * Completed flag: true once a collection run has finished AND was
	 * allowed to latch (see collect()'s did_action( 'init' ) check).
	 *
	 * @var bool
	 */
	private bool $collected = false;

	/**
	 * Constructor. No collaborators.
	 */
	public function __construct() {
	}

	/**
	 * {@inheritDoc}
	 */
	public function get( string $template_id ): ?Template_Definition {
		$this->ensure_collected();

		return $this->templates[ $template_id ] ?? null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function all(): array {
		$this->ensure_collected();

		return $this->templates;
	}

	/**
	 * {@inheritDoc}
	 */
	public function for_channel( string $channel_id ): array {
		$this->ensure_collected();

		return array_filter(
			$this->templates,
			static function ( Template_Definition $definition ) use ( $channel_id ): bool {
				return $definition->applies_to_channel( $channel_id );
			}
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function body( string $template_id ): ?string {
		$definition = $this->get( $template_id );

		if ( null === $definition ) {
			return null;
		}

		$body = $this->resolve_stored_or_default(
			'general.' . $definition->body_setting_key(),
			$definition->default_body()
		);

		// A saved body that is still word-for-word a PREVIOUS developer
		// default was never customised: the settings screen writes every
		// field's default on its first save. Treat it as unset so the site
		// gets the current default instead of being frozen on the old one.
		if ( null !== $body && self::is_legacy_default( $body, $definition->meta( self::META_LEGACY_BODIES, array() ) ) ) {
			return $definition->default_body();
		}

		return $body;
	}

	/**
	 * Whether `$body` matches one of `$legacy`, ignoring markup, entities and
	 * whitespace (wp_editor may have wrapped or reflowed the saved copy).
	 *
	 * @param string $body   Stored body.
	 * @param mixed  $legacy Former defaults, as declared in template meta.
	 * @return bool
	 */
	private static function is_legacy_default( string $body, $legacy ): bool {
		if ( ! is_array( $legacy ) || array() === $legacy ) {
			return false;
		}

		$normalize = static function ( string $text ): string {
			// Tags become spaces, not nothing: "<p>Hey</p><p>You" is "Hey You".
			$text = html_entity_decode( (string) preg_replace( '/<[^>]*>/', ' ', $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
		};

		$needle = $normalize( $body );

		foreach ( $legacy as $candidate ) {
			if ( is_string( $candidate ) && '' !== $candidate && $normalize( $candidate ) === $needle ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * {@inheritDoc}
	 */
	public function subject( string $template_id ): ?string {
		$definition = $this->get( $template_id );

		if ( null === $definition ) {
			return null;
		}

		$setting_key = $definition->subject_setting_key();

		// A channel that declares no subject at all (e.g. SMS) has no
		// setting key to read — never fall through to default_subject()'s
		// own null in that case either; both paths agree it is null.
		if ( null === $setting_key ) {
			return null;
		}

		return $this->resolve_stored_or_default(
			'general.' . $setting_key,
			$definition->default_subject()
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function sections(): array {
		$this->ensure_collected();

		$defaults = array();

		foreach ( $this->templates as $definition ) {
			$section = $definition->section();

			if ( ! isset( $defaults[ $section ] ) ) {
				$defaults[ $section ] = $this->fallback_label( $section );
			}
		}

		$labels = $this->do_filter( 'notification/template_section_labels', $defaults ); // Real tag: hubu/notification/template_section_labels.

		if ( ! is_array( $labels ) ) {
			$labels = $defaults;
		}

		ksort( $labels );

		return $labels;
	}

	/**
	 * Whether the templates are being collected right now, or have not been
	 * fully collected yet. A caller asking during collection gets an
	 * incomplete set and must not remember it.
	 *
	 * @return bool
	 */
	public function is_collecting(): bool {
		return $this->collecting || ! $this->collected;
	}

	/**
	 * {@inheritDoc}
	 */
	public function refresh(): void {
		$this->templates = array();
		$this->collected = false;
	}

	/**
	 * Shared body()/subject() resolution: the admin-edited setting when one
	 * has genuinely been saved, otherwise the definition's own default.
	 *
	 * Reads through `Helper::get_settings_raw()`, NOT `Helper::get_settings()`.
	 * The coercing front door runs `Hubu\Settings::normalize_data()`, which
	 * turns a stored value that is exactly one of 'true'/'on'/'false'/'off'/
	 * '0'/'1' into a bool/int — so a body or subject whose entire
	 * admin-authored text happens to be one of those six literals arrived here
	 * as a bool/int rather than the string the admin typed. `'off'` and
	 * `'false'` in particular became `false`, cast to `''`, and were therefore
	 * indistinguishable from "nothing saved": the admin's whole template body
	 * was silently replaced by the developer default. That is the same shape as
	 * the write-only sender-settings bug this module was rebuilt to fix.
	 *
	 * The raw read fixes the class of problem rather than the two literals:
	 * every current and future long-text setting resolved here comes back
	 * byte-for-byte as stored. The coercion itself is deliberately left intact
	 * for its ~180 checkbox/switcher consumers — see
	 * `Hubu\Settings::normalize_data()`'s docblock.
	 *
	 * A `null` sentinel default is what keeps "nothing was ever saved"
	 * distinguishable from "the admin saved something falsy"
	 * (Helper::get_settings_raw()'s own default is `false`, which is also a
	 * legitimate stored value, so it cannot serve as the sentinel). A genuine
	 * empty string is treated the same as "nothing saved", preserving this
	 * class's original empty-string contract. The `(string)` cast survives as
	 * defence only: nothing can now coerce a stored string into a scalar of
	 * another type, but a filter or a hand-written option could still leave a
	 * non-string here, and a cast still beats a silent discard.
	 *
	 * @param string      $setting_key Dotted settings key, already including the `general.` prefix.
	 * @param string|null $default     Value to fall back to.
	 * @return string|null
	 */
	private function resolve_stored_or_default( string $setting_key, ?string $default ): ?string {
		$stored = Helper::get_settings_raw( $setting_key, null );

		if ( null === $stored || '' === $stored ) {
			return $default;
		}

		return is_scalar( $stored ) ? (string) $stored : $default;
	}

	/**
	 * Title-cased fallback label derived from a section id, e.g.
	 * `auth_otp` => `Auth Otp`.
	 *
	 * @param string $section Section id.
	 * @return string
	 */
	private function fallback_label( string $section ): string {
		return ucwords( str_replace( array( '_', '-' ), ' ', $section ) );
	}

	/**
	 * Run template collection: apply the `notification/templates` filter and
	 * register whatever every module contributed through it.
	 *
	 * Guarded against re-entry (collecting) and against re-running once
	 * fully latched (collected). See the did_action( 'init' ) check at the
	 * end for the (deliberate) exception to "fully latched" — the same
	 * ordering hazard the channel registry guards against: modules declare
	 * their templates on `init`, so collecting before it has fired must not
	 * freeze an incomplete set.
	 *
	 * @return void
	 */
	private function collect(): void {
		if ( $this->collected || $this->collecting ) {
			return;
		}

		$this->collecting = true;

		try {
			$definitions = $this->do_filter( 'notification/templates', array() ); // Real tag: hubu/notification/templates.

			// Guard a non-array return from a misbehaving filter callback.
			if ( ! is_array( $definitions ) ) {
				$definitions = array();
			}

			foreach ( $definitions as $definition ) {
				$this->register_definition( $definition );
			}
		} finally {
			$this->collecting = false;
		}

		// Same ordering-hazard fix as Channel_Registry::discover(): only
		// latch once `init` has actually fired. A read forced earlier still
		// serves whatever was collected so far, but a later call re-collects
		// from scratch instead of being frozen on an incomplete set.
		if ( did_action( 'init' ) ) {
			$this->collected = true;
		}
	}

	/**
	 * Validate and store one element from the `notification/templates`
	 * filter.
	 *
	 * @param mixed $definition Filter element.
	 * @return void
	 */
	private function register_definition( $definition ): void {
		if ( ! $definition instanceof Template_Definition ) {
			$type = is_object( $definition ) ? get_class( $definition ) : gettype( $definition );

			$this->do_action(
				'notification/registry_error', // Real tag: hubu/notification/registry_error.
				sprintf(
					'notification/templates filter element must be a Template_Definition instance, got %s.',
					$type
				),
				array( 'value' => $type )
			);

			return;
		}

		$id = $definition->id();

		if ( isset( $this->templates[ $id ] ) ) {
			// First declaration wins; both sources are logged so the
			// collision is diagnosable.
			$this->do_action(
				'notification/registry_error', // Real tag: hubu/notification/registry_error.
				sprintf( 'Duplicate template id "%s"; the first declaration wins.', $id ),
				array(
					'id'       => $id,
					'kept'     => $this->templates[ $id ],
					'rejected' => $definition,
				)
			);

			return;
		}

		$this->templates[ $id ] = $definition;
	}

	/**
	 * Trigger collection on first read; a no-op once collect() has latched.
	 *
	 * @return void
	 */
	private function ensure_collected(): void {
		$this->collect();
	}
}

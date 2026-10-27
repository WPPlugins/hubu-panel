<?php
/**
 * Template definition value object.
 *
 * Static, code-registered description of one notification template: which
 * event/channel it belongs to, its admin-editable settings-panel section, the
 * default body/subject a fresh install ships with, and the variables it
 * declares. The actual editable body/subject text lives in `hubu_options`
 * under the keys this class derives — this object never holds the
 * admin-edited copy, only the developer-authored default.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain\Value_Objects
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain\Value_Objects;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate internal values (a column
 * name, a class name, a version string) for whoever reads the log or the
 * stack trace. They are never echoed to a browser, so there is nothing to
 * escape against — and esc_html() is not available to reach for here: this
 * layer is deliberately WordPress-free, which is what lets tests/bootstrap.php
 * exercise it with no WordPress runtime loaded at all.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Template_Definition class.
 */
final class Template_Definition {

	public const FORMAT_HTML = 'html';
	public const FORMAT_TEXT = 'text';

	/** A template that applies to every channel rather than one specific one. */
	public const CHANNEL_ANY = '*';

	private const KNOWN_FORMATS = array( self::FORMAT_HTML, self::FORMAT_TEXT );

	/** Convention: `{module}_{event}_{channel}`. */
	private const ID_PATTERN = '/^[a-z0-9_]+$/';

	private const CHANNEL_PATTERN = '/^[a-z0-9_]+$/';

	/**
	 * Constructor. Private — build through `create()` so no invalid definition
	 * can ever be constructed.
	 *
	 * @param string              $id              Template id.
	 * @param string              $channel         Owning channel id, or CHANNEL_ANY.
	 * @param string              $label           Admin-facing label.
	 * @param string              $section         Settings-panel section this template groups under.
	 * @param string              $default_body    Developer-authored default body.
	 * @param Template_Variable[] $variables      Declared variables, unique by name.
	 * @param string|null         $default_subject Developer-authored default subject; null when the channel has none.
	 * @param string              $format          One of the FORMAT_* constants.
	 * @param array<string,mixed> $meta           Free-form extra metadata.
	 */
	private function __construct(
		private string $id,
		private string $channel,
		private string $label,
		private string $section,
		private string $default_body,
		private array $variables,
		private ?string $default_subject,
		private string $format,
		private array $meta
	) {
	}

	/**
	 * Build a validated template definition.
	 *
	 * @param string              $id              Template id, `{module}_{event}_{channel}`.
	 * @param string              $channel         Owning channel id, or CHANNEL_ANY.
	 * @param string              $label           Admin-facing label.
	 * @param string              $section         Settings-panel section this template groups under.
	 * @param string              $default_body    Developer-authored default body.
	 * @param Template_Variable[] $variables       Declared variables, unique by name.
	 * @param string|null         $default_subject Developer-authored default subject; null when the channel has none.
	 * @param string              $format          One of the FORMAT_* constants.
	 * @param array<string,mixed> $meta            Free-form extra metadata.
	 * @return self
	 */
	public static function create(
		string $id,
		string $channel,
		string $label,
		string $section,
		string $default_body,
		array $variables = array(),
		?string $default_subject = null,
		string $format = self::FORMAT_TEXT,
		array $meta = array()
	): self {
		if ( ! preg_match( self::ID_PATTERN, $id ) ) {
			throw new InvalidArgumentException( sprintf( 'Template id "%s" is not valid.', $id ) );
		}

		if ( self::CHANNEL_ANY !== $channel && ! preg_match( self::CHANNEL_PATTERN, $channel ) ) {
			throw new InvalidArgumentException( sprintf( 'Template channel "%s" is not valid.', $channel ) );
		}

		if ( '' === trim( $label ) ) {
			throw new InvalidArgumentException( 'Template label cannot be empty.' );
		}

		if ( '' === trim( $section ) ) {
			throw new InvalidArgumentException( 'Template section cannot be empty.' );
		}

		if ( '' === trim( $default_body ) ) {
			throw new InvalidArgumentException( 'Template default body cannot be empty.' );
		}

		if ( ! in_array( $format, self::KNOWN_FORMATS, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Template format "%s" is not known.', $format ) );
		}

		$seen = array();

		foreach ( $variables as $variable ) {
			if ( ! $variable instanceof Template_Variable ) {
				throw new InvalidArgumentException( 'Every template variable must be a Template_Variable instance.' );
			}

			if ( isset( $seen[ $variable->name() ] ) ) {
				throw new InvalidArgumentException( sprintf( 'Duplicate template variable "%s".', $variable->name() ) );
			}

			$seen[ $variable->name() ] = true;
		}

		return new self(
			$id,
			$channel,
			$label,
			$section,
			$default_body,
			array_values( $variables ),
			$default_subject,
			$format,
			$meta
		);
	}

	/**
	 * Template id.
	 *
	 * @return string
	 */
	public function id(): string {
		return $this->id;
	}

	/**
	 * Owning channel id, or CHANNEL_ANY.
	 *
	 * @return string
	 */
	public function channel(): string {
		return $this->channel;
	}

	/**
	 * Admin-facing label.
	 *
	 * @return string
	 */
	public function label(): string {
		return $this->label;
	}

	/**
	 * Settings-panel section this template groups under.
	 *
	 * @return string
	 */
	public function section(): string {
		return $this->section;
	}

	/**
	 * Developer-authored default body.
	 *
	 * @return string
	 */
	public function default_body(): string {
		return $this->default_body;
	}

	/**
	 * Developer-authored default subject; null when this channel has none.
	 *
	 * @return string|null
	 */
	public function default_subject(): ?string {
		return $this->default_subject;
	}

	/**
	 * One of the FORMAT_* constants.
	 *
	 * @return string
	 */
	public function format(): string {
		return $this->format;
	}

	/**
	 * Declared variables, unique by name.
	 *
	 * @return Template_Variable[]
	 */
	public function variables(): array {
		return $this->variables;
	}

	/**
	 * Names of the variables a render cannot proceed without.
	 *
	 * @return string[]
	 */
	public function required_variables(): array {
		return array_values(
			array_map(
				static fn( Template_Variable $variable ): string => $variable->name(),
				array_filter(
					$this->variables,
					static fn( Template_Variable $variable ): bool => $variable->is_required()
				)
			)
		);
	}

	/**
	 * One item of free-form extra metadata.
	 *
	 * @param string $key     Metadata key.
	 * @param mixed  $default Value to return when the key is absent.
	 * @return mixed
	 */
	public function meta( string $key, $default = null ) {
		return $this->meta[ $key ] ?? $default;
	}

	/**
	 * All free-form extra metadata.
	 *
	 * @return array<string,mixed>
	 */
	public function all_meta(): array {
		return $this->meta;
	}

	/**
	 * Whether this template applies to the given channel.
	 *
	 * @param string $channel_id Channel id to test.
	 * @return bool
	 */
	public function applies_to_channel( string $channel_id ): bool {
		return self::CHANNEL_ANY === $this->channel || $this->channel === $channel_id;
	}

	/**
	 * Settings-row key the editable body is stored under.
	 *
	 * @return string
	 */
	public function body_setting_key(): string {
		return 'notification_template_' . $this->id;
	}

	/**
	 * Settings-row key the editable subject is stored under, or null when this
	 * template has no subject at all (e.g. an SMS template).
	 *
	 * @return string|null
	 */
	public function subject_setting_key(): ?string {
		return null === $this->default_subject ? null : 'notification_template_' . $this->id . '_subject';
	}
}

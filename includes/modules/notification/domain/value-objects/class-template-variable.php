<?php
/**
 * Template variable value object.
 *
 * One placeholder a `Template_Definition` declares it accepts: its name, the
 * admin-facing label, whether it must be supplied, and its kind (plain text,
 * a URL, or rich/HTML content) so a renderer knows how to escape it.
 *
 * @since      1.0.0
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
 * Template_Variable class.
 */
final class Template_Variable {

	public const KIND_TEXT = 'text';
	public const KIND_URL  = 'url';
	public const KIND_RICH = 'rich';

	private const KNOWN_KINDS = array( self::KIND_TEXT, self::KIND_URL, self::KIND_RICH );

	/**
	 * Lowercase, digits, underscore; dot-separated segments allowed so a path
	 * like `user.display_name` is declarable.
	 */
	private const NAME_PATTERN = '/^[a-z0-9_]+(\.[a-z0-9_]+)*$/';

	/**
	 * Constructor. Private — build through `required()` or `optional()` so no
	 * invalid name or kind can ever be constructed.
	 *
	 * @param string $name     Variable name, e.g. `user.display_name`.
	 * @param string $label    Admin-facing label.
	 * @param string $kind     One of the KIND_* constants.
	 * @param bool   $required Whether rendering must fail when this is missing.
	 */
	private function __construct(
		private string $name,
		private string $label,
		private string $kind,
		private bool $required
	) {
	}

	/**
	 * A variable a template body cannot render without.
	 *
	 * @param string $name  Variable name.
	 * @param string $label Admin-facing label.
	 * @param string $kind  One of the KIND_* constants.
	 * @return self
	 */
	public static function required( string $name, string $label, string $kind = self::KIND_TEXT ): self {
		return self::make( $name, $label, $kind, true );
	}

	/**
	 * A variable a template body may render without, falling back to empty.
	 *
	 * @param string $name  Variable name.
	 * @param string $label Admin-facing label.
	 * @param string $kind  One of the KIND_* constants.
	 * @return self
	 */
	public static function optional( string $name, string $label, string $kind = self::KIND_TEXT ): self {
		return self::make( $name, $label, $kind, false );
	}

	/**
	 * Shared validation + construction for both factories.
	 *
	 * @param string $name     Variable name.
	 * @param string $label    Admin-facing label.
	 * @param string $kind     One of the KIND_* constants.
	 * @param bool   $required Whether the variable is required.
	 * @return self
	 */
	private static function make( string $name, string $label, string $kind, bool $required ): self {
		if ( ! preg_match( self::NAME_PATTERN, $name ) ) {
			throw new InvalidArgumentException( sprintf( 'Template variable name "%s" is not valid.', $name ) );
		}

		if ( ! in_array( $kind, self::KNOWN_KINDS, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Template variable kind "%s" is not known.', $kind ) );
		}

		return new self( $name, $label, $kind, $required );
	}

	/**
	 * Variable name, e.g. `user.display_name`.
	 *
	 * @return string
	 */
	public function name(): string {
		return $this->name;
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
	 * One of the KIND_* constants.
	 *
	 * @return string
	 */
	public function kind(): string {
		return $this->kind;
	}

	/**
	 * Whether rendering must fail when this variable is missing.
	 *
	 * @return bool
	 */
	public function is_required(): bool {
		return $this->required;
	}

	/**
	 * The placeholder token this variable's name expands from in a template
	 * body, e.g. `{{user.display_name}}`.
	 *
	 * @return string
	 */
	public function placeholder(): string {
		return '{{' . $this->name . '}}';
	}
}

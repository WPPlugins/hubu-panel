<?php
/**
 * Exception thrown when a notification template cannot be resolved or rendered.
 *
 * `Template_Registry_Interface` and `Template_Renderer_Interface` sit in the
 * Infrastructure/Application boundary. Looking up a template id that was never
 * registered, or rendering a template body that references a variable nobody
 * supplied, are infrastructure/programming faults — not a business outcome —
 * so they throw (R3.24) rather than returning a `Hubu\Response`.
 *
 * Messages on this exception are developer- and log-facing, so they are not
 * translated.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\Exceptions
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Template_Exception class.
 */
final class Template_Exception extends Hubu_Exception {

	/** No template is registered under the requested id. */
	public const TEMPLATE_NOT_FOUND = 'template_not_found';

	/** The body references a required variable nobody supplied. */
	public const MISSING_VARIABLES = 'missing_variables';

	/**
	 * ID of the template involved.
	 *
	 * @var string
	 */
	private string $template_id;

	/**
	 * Stable machine key the caller branches on.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * Required variable names that were not supplied.
	 *
	 * @var string[]
	 */
	private array $missing_variables;

	/**
	 * Use the named constructors below rather than `new`.
	 *
	 * @param string   $template_id        ID of the template involved.
	 * @param string   $error_code         One of the class constants.
	 * @param string   $message            Developer-facing, untranslated.
	 * @param string[] $missing_variables  Required variable names not supplied, if relevant.
	 */
	private function __construct(
		string $template_id,
		string $error_code,
		string $message,
		array $missing_variables = array()
	) {
		parent::__construct( $message );

		$this->template_id       = $template_id;
		$this->error_code        = $error_code;
		$this->missing_variables = $missing_variables;
	}

	/**
	 * No template is registered under the requested id.
	 *
	 * @param string $template_id Requested template id.
	 * @return self
	 */
	public static function not_found( string $template_id ): self {
		return new self(
			$template_id,
			self::TEMPLATE_NOT_FOUND,
			sprintf( 'Template "%s" is not registered.', $template_id )
		);
	}

	/**
	 * The body references required variables nobody supplied.
	 *
	 * @param string   $template_id Template id being rendered.
	 * @param string[] $names       Required variable names not supplied.
	 * @return self
	 */
	public static function missing_variables( string $template_id, array $names ): self {
		return new self(
			$template_id,
			self::MISSING_VARIABLES,
			sprintf( 'Template "%s" is missing required variables: %s.', $template_id, implode( ', ', $names ) ),
			$names
		);
	}

	/**
	 * ID of the template involved.
	 *
	 * @return string
	 */
	public function get_template_id(): string {
		return $this->template_id;
	}

	/**
	 * Required variable names that were not supplied.
	 *
	 * @return string[]
	 */
	public function get_missing_variables(): array {
		return $this->missing_variables;
	}

	/**
	 * Stable machine key. Branch on this, never on the message text.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}
}

<?php
/**
 * Service Response
 *
 * Standardized response structure for all services
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Services
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

defined( 'ABSPATH' ) || exit;

/**
 * ServiceResponse class.
 *
 * Provides a standardized response structure for all services.
 */
class Response {
	/**
	 * Response types.
	 */
	public const TYPE_SUCCESS = 'success';
	public const TYPE_ERROR   = 'error';
	public const TYPE_WARNING = 'warning';
	public const TYPE_INFO    = 'info';

	/**
	 * Response status.
	 *
	 * @var bool
	 */
	private bool $success;

	/**
	 * Response type.
	 *
	 * @var string
	 */
	private string $type;

	/**
	 * Response code.
	 *
	 * @var string
	 */
	private string $code;

	/**
	 * Response message.
	 *
	 * @var string
	 */
	private string $message;

	/**
	 * Response title.
	 *
	 * @var string
	 */
	private string $title;

	/**
	 * Response data.
	 *
	 * @var array
	 */
	private array $data;

	/**
	 * Constructor.
	 *
	 * @param bool   $success Whether the operation was successful.
	 * @param string $type    Response type (success, error, warning, info).
	 * @param string $code    Response code.
	 * @param string $title   Response title.
	 * @param string $message Response message.
	 * @param array  $data    Additional data.
	 */
	public function __construct(
		bool $success,
		string $type,
		string $code,
		string $title,
		string $message = '',
		array $data = []
	) {
		$this->success = $success;
		$this->type    = $type;
		$this->code    = $code;
		$this->title   = $title;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * Create a success response.
	 *
	 * @param string $code    Response code.
	 * @param string $title   Response title.
	 * @param string $message Response message.
	 * @param array  $data    Additional data.
	 * @return self
	 */
	public static function success( string $code, string $title, string $message = '', array $data = [] ): self {
		return new self( true, self::TYPE_SUCCESS, $code, $title, $message, $data );
	}

	/**
	 * Create an error response.
	 *
	 * @param string $code    Response code.
	 * @param string $title   Response title.
	 * @param string $message Response message.
	 * @param array  $data    Additional data.
	 * @return self
	 */
	public static function error( string $code, string $title, string $message = '', array $data = [] ): self {
		return new self( false, self::TYPE_ERROR, $code, $title, $message, $data );
	}

	/**
	 * Create a warning response.
	 *
	 * @param string $code    Response code.
	 * @param string $title   Response title.
	 * @param string $message Response message.
	 * @param array  $data    Additional data.
	 * @return self
	 */
	public static function warning( string $code, string $title, string $message = '', array $data = [] ): self {
		return new self( false, self::TYPE_WARNING, $code, $title, $message, $data );
	}

	/**
	 * Create an info response: the request succeeded, and something else has
	 * to happen next.
	 *
	 * `success` is TRUE, and it used to be false. That was a contradiction
	 * rather than a preference: R3.31 has `success` drive flow and `type`
	 * drive presentation, so an outcome that shipped `success: false` told
	 * every client its request had failed while `type: 'info'` told the
	 * toast to be blue. A caller branching on `success` -- which is what it
	 * is for -- took the error path on a step that had worked.
	 *
	 * It matters most for the multi-step flows R3.32 models this way: "a code
	 * has been sent, go and type it" is a successful outcome, and the client
	 * has to be able to tell it from "we could not send you a code".
	 *
	 * @param string $code    Response code.
	 * @param string $title   Response title.
	 * @param string $message Response message.
	 * @param array  $data    Additional data.
	 * @return self
	 */
	public static function info( string $code, string $title, string $message = '', array $data = [] ): self {
		return new self( true, self::TYPE_INFO, $code, $title, $message, $data );
	}

	/**
	 * Check if the response is successful.
	 *
	 * @return bool
	 */
	public function is_success(): bool {
		return $this->success;
	}

	/**
	 * Check if the response is an error.
	 *
	 * @return bool
	 */
	public function is_error(): bool {
		return $this->type === self::TYPE_ERROR;
	}

	/**
	 * Check if the response is a warning.
	 *
	 * @return bool
	 */
	public function is_warning(): bool {
		return $this->type === self::TYPE_WARNING;
	}

	/**
	 * Check if the response is an info.
	 *
	 * @return bool
	 */
	public function is_info(): bool {
		return $this->type === self::TYPE_INFO;
	}

	/**
	 * Get the response type.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return $this->type;
	}

	/**
	 * Get the response code.
	 *
	 * @return string
	 */
	public function get_code(): string {
		return $this->code;
	}

	/**
	 * Get the response title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return $this->title;
	}

	/**
	 * Get the response message.
	 *
	 * @return string
	 */
	public function get_message(): string {
		return $this->message;
	}

	/**
	 * Get the response data.
	 *
	 * @return array
	 */
	public function get_data(): array {
		return $this->data;
	}

	/**
	 * Convert to array.
	 *
	 * @return array
	 */
	public function to_array(): array {
		$response = [
			'success' => $this->success,
			'type'    => $this->type,
			'code'    => $this->code,
			'message' => [
				'title' => $this->title,
				'body'  => $this->message,
			],
		];

		if ( ! empty( $this->data ) ) {
			$response = array_merge( $response, $this->data );
		}

		return $response;
	}

	/**
	 * Convert to WP_Error.
	 *
	 * Useful for backward compatibility.
	 *
	 * @return \WP_Error
	 */
	public function to_wp_error(): \WP_Error {
		$error = new \WP_Error( $this->code, $this->message );
		$error->add_data(
			[
				'type'  => $this->type,
				'title' => $this->title,
				'data'  => $this->data,
			]
		);

		return $error;
	}

	/**
	 * Create ServiceResponse from WP_Error.
	 *
	 * @param \WP_Error $wp_error WordPress error object.
	 * @return self
	 */
	public static function from_wp_error( \WP_Error $wp_error ): self {
		$error_code    = $wp_error->get_error_code();
		$error_message = $wp_error->get_error_message();
		$error_data    = $wp_error->get_error_data();

		// Try to extract type and title from error data if available
		$type  = self::TYPE_ERROR;
		$title = ucfirst( str_replace( '_', ' ', $error_code ) );

		if ( is_array( $error_data ) ) {
			if ( isset( $error_data['type'] ) ) {
				$type = $error_data['type'];
			}

			if ( isset( $error_data['title'] ) ) {
				$title = $error_data['title'];
			}
		}

		return new self(
			false,
			$type,
			$error_code,
			$title,
			$error_message,
			is_array( $error_data ) ? $error_data : [ 'error_data' => $error_data ]
		);
	}
}

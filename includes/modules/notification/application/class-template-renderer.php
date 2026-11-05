<?php
/**
 * Template renderer.
 *
 * Turns a body containing `{{name}}` placeholders, plus a variable set, into
 * the string a channel actually sends. Two entry points share one
 * substitution core: `render()` for a bare literal body (no declared
 * variables, so every value is escaped as plain text — safe by default), and
 * `render_template()` for a registered `Template_Definition`, whose declared
 * `Template_Variable::kind()` drives per-placeholder escaping.
 *
 * Three defects this class fixes relative to the old (plural) module's
 * singleton renderer:
 * - H3: every substituted value now goes through the escaping matrix below —
 *   the old renderer interpolated raw values straight into HTML bodies.
 * - C6: `resolve_variables()` null-guards `get_userdata()` instead of
 *   dereferencing a false return, which used to fatal mid-send on a deleted
 *   user id.
 * - The frozen-date bug: system variables (`date`, `time`, `year`, …) are
 *   computed fresh on every call rather than cached on a singleton instance,
 *   which used to stamp an entire Action Scheduler batch with one frozen
 *   timestamp.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Application;

use Hubu\Core\Exceptions\Template_Exception;
use Hubu\Notification\Domain\Template_Renderer_Interface;
use Hubu\Notification\Domain\Value_Objects\Template_Definition;
use Hubu\Notification\Domain\Value_Objects\Template_Variable;
use Hubu\Traits\Hooker;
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
 * Template_Renderer class.
 */
final class Template_Renderer implements Template_Renderer_Interface {

	use Hooker;

	/** Matches `{{name}}`, where `name` may contain dot-separated segments. */
	private const PLACEHOLDER_PATTERN = '/\{\{([a-zA-Z0-9_.]+)\}\}/';

	/**
	 * Constructor. No required collaborators — deliberately, so this class can
	 * be constructed anywhere without wiring, unlike the singleton it replaces.
	 */
	public function __construct() {
	}

	/**
	 * {@inheritDoc}
	 */
	public function render( string $body, array $variables, string $format, ?int $user_id = null ): string {
		$this->assert_known_format( $format );

		$resolved = $this->resolve_variables( $variables, $user_id );

		// The literal-body path has no variable declarations, so it is
		// safe-by-default: every value renders as KIND_TEXT. A caller that
		// needs rich content must use a declared template with a KIND_RICH
		// variable instead.
		return $this->substitute_body( $body, $resolved, $format, array() );
	}

	/**
	 * {@inheritDoc}
	 */
	public function render_template( Template_Definition $template, string $body, array $variables, ?int $user_id = null, ?string $format_override = null ): string {
		$resolved = $this->resolve_variables( $variables, $user_id );

		$missing = array();

		foreach ( $template->required_variables() as $name ) {
			list( $found, $value ) = $this->resolve_path( $resolved, $name );

			if ( ! $found || null === $value || '' === $value ) {
				$missing[] = $name;
			}
		}

		if ( ! empty( $missing ) ) {
			throw Template_Exception::missing_variables( $template->id(), $missing );
		}

		$kind_map = array();

		foreach ( $template->variables() as $variable ) {
			$kind_map[ $variable->name() ] = $variable->kind();
		}

		// $format_override lets a caller escape for a different context than
		// the template's own declared format — e.g. Email_Channel renders a
		// declared subject as FORMAT_TEXT even though the template's body is
		// FORMAT_HTML, since a subject line is never HTML. Required-variable
		// checking above is unaffected: it never looked at format.
		if ( null !== $format_override ) {
			$this->assert_known_format( $format_override );
		}

		$format = $format_override ?? $template->format();

		return $this->substitute_body( $body, $resolved, $format, $kind_map );
	}

	/**
	 * {@inheritDoc}
	 */
	public function resolve_variables( array $variables, ?int $user_id = null ): array {
		// 1. System variables, computed fresh on every call — see class docblock.
		$merged = $this->system_variables();

		// 2. User variables, only for a positive user id, and only when the
		// user still exists. A deleted user id must never fatal here.
		if ( null !== $user_id && $user_id > 0 ) {
			$user = get_userdata( $user_id );

			if ( $user ) {
				$user_vars = array(
					'display_name'    => (string) ( $user->display_name ?? '' ),
					'user_login'      => (string) ( $user->user_login ?? '' ),
					'user_email'      => (string) ( $user->user_email ?? '' ),
					'user_nicename'   => (string) ( $user->user_nicename ?? '' ),
					'user_url'        => (string) ( $user->user_url ?? '' ),
					'user_registered' => (string) ( $user->user_registered ?? '' ),
					'ID'              => (int) ( $user->ID ?? 0 ),
				);

				// Real tag: hubu/notification/user_variables.
				$user_vars = (array) $this->do_filter( 'notification/user_variables', $user_vars, $user );

				// Exposed both flattened at the root ({{display_name}}) and
				// nested under `user` ({{user.display_name}}).
				$merged         = array_merge( $merged, $user_vars );
				$merged['user'] = $user_vars;
			}

			// $user falsy (deleted user id): skip user variables entirely and
			// fall through — never dereference a false WP_User.
		}

		// 3. Caller variables win over both system and user values.
		$merged = array_merge( $merged, $variables );

		// Real tag: hubu/notification/resolved_variables.
		return (array) $this->do_filter( 'notification/resolved_variables', $merged, $variables, $user_id );
	}

	/**
	 * {@inheritDoc}
	 */
	public function extract_placeholders( string $body ): array {
		if ( '' === $body || false === strpos( $body, '{{' ) ) {
			return array();
		}

		preg_match_all( self::PLACEHOLDER_PATTERN, $body, $matches );

		return array_values( array_unique( $matches[1] ) );
	}

	/**
	 * {@inheritDoc}
	 */
	public function missing_placeholders( string $body, array $variables ): array {
		$missing = array();

		// Deliberately checked against $variables as given — no system/user
		// resolution — so a preflight caller (Pro's SMS pattern check) sees
		// exactly what it still owes.
		foreach ( $this->extract_placeholders( $body ) as $name ) {
			list( $found, $value ) = $this->resolve_path( $variables, $name );

			if ( ! $found || null === $value || '' === $value ) {
				$missing[] = $name;
			}
		}

		return $missing;
	}

	/**
	 * Fresh system variable map. Never cached on the instance — see class
	 * docblock for why that mattered.
	 *
	 * @return array<string,string>
	 */
	private function system_variables(): array {
		$date_format = (string) get_option( 'date_format' );
		$time_format = (string) get_option( 'time_format' );

		$host            = wp_parse_url( home_url(), PHP_URL_HOST );
		$site_url_simple = ( is_string( $host ) && '' !== $host ) ? $host : home_url();

		$system = array(
			'site_name'        => (string) get_bloginfo( 'name' ),
			'site_description' => (string) get_bloginfo( 'description' ),
			'site_url'         => (string) home_url(),
			'site_url_simple'  => (string) $site_url_simple,
			'admin_email'      => (string) get_option( 'admin_email' ),
			'date'             => (string) date_i18n( $date_format ),
			'time'             => (string) date_i18n( $time_format ),
			'full_date'        => (string) date_i18n( $date_format . ' ' . $time_format ),
			'year'             => (string) date_i18n( 'Y' ),
			'month'            => (string) date_i18n( 'm' ),
			'day'              => (string) date_i18n( 'd' ),
		);

		// Real tag: hubu/notification/system_variables.
		return (array) $this->do_filter( 'notification/system_variables', $system );
	}

	/**
	 * Substitute every `{{name}}` placeholder in a body, escaping per the
	 * kind × format matrix (see class docblock, H3).
	 *
	 * @param string               $body      Body containing placeholders.
	 * @param array<string,mixed>  $resolved  Fully resolved variable map.
	 * @param string               $format    One of Template_Definition::FORMAT_*.
	 * @param array<string,string> $kind_map  Variable name => Template_Variable::KIND_* for declared variables.
	 * @return string
	 */
	private function substitute_body( string $body, array $resolved, string $format, array $kind_map ): string {
		// Real tag: hubu/notification/pre_render.
		$body = (string) $this->do_filter( 'notification/pre_render', $body, $resolved, $format );

		$output = preg_replace_callback(
			self::PLACEHOLDER_PATTERN,
			function ( array $matches ) use ( $resolved, $format, $kind_map ): string {
				$name = $matches[1];

				list( $found, $value ) = $this->resolve_path( $resolved, $name );

				if ( ! $found ) {
					// Real tag: hubu/notification/missing_placeholder.
					//
					// INTERNAL SPI (ITEM 4). A template-authoring diagnostic
					// fired once per unresolved `{{name}}` inside a
					// preg_replace_callback — it carries no notification,
					// template id or channel, so it cannot be attributed, and
					// its firing frequency is an implementation detail of the
					// substitution loop. Supply values through
					// `hubu/notification/resolved_variables` instead.
					$this->do_action( 'notification/missing_placeholder', $name );

					return '';
				}

				$kind = $kind_map[ $name ] ?? Template_Variable::KIND_TEXT;

				return $this->escape_value( $value, $kind, $format );
			},
			$body
		);

		$output = is_string( $output ) ? $output : '';

		// Real tag: hubu/notification/post_render.
		$output = (string) $this->do_filter( 'notification/post_render', $output, $resolved, $format );

		// THE WHOLE-BODY SANITISER, and it belongs HERE rather than in a view.
		// `escape_value()` above escapes the variables substituted into the
		// body; nothing was sanitising the body ITSELF — an admin-authored
		// template, plus anything `post_render` just added. That pass used to
		// live in `views/email/default.php`, which meant a third-party view
		// registered through `hubu/notification/email_views` received an
		// un-kses'd body and had to know to sanitise it. A safety pass a
		// consumer has to remember is not a safety pass.
		//
		// Deliberately after `post_render`, so it is genuinely the last word:
		// a filter cannot reintroduce markup that kses would have removed.
		//
		// HTML only. A FORMAT_TEXT body (an SMS, a subject line rendered
		// through the format override) is not markup, and running an HTML
		// allow-list over it would encode ordinary characters into entities
		// that a text channel would then send literally.
		if ( Template_Definition::FORMAT_HTML === $format ) {
			$output = (string) wp_kses_post( $output );
		}

		return $output;
	}

	/**
	 * Coerce a resolved value to a string, then escape it per the kind ×
	 * format matrix.
	 *
	 * | kind      | FORMAT_HTML     | FORMAT_TEXT           |
	 * |-----------|-----------------|------------------------|
	 * | KIND_TEXT | esc_html()      | sanitize_text_field() |
	 * | KIND_URL  | esc_url()       | esc_url_raw()          |
	 * | KIND_RICH | wp_kses_post()  | wp_strip_all_tags()    |
	 *
	 * @param mixed  $value  Raw resolved value.
	 * @param string $kind   One of Template_Variable::KIND_*.
	 * @param string $format One of Template_Definition::FORMAT_*.
	 * @return string
	 */
	private function escape_value( $value, string $kind, string $format ): string {
		$value = $this->coerce_scalar( $value );
		$html  = Template_Definition::FORMAT_HTML === $format;

		if ( Template_Variable::KIND_URL === $kind ) {
			return $html ? esc_url( $value ) : esc_url_raw( $value );
		}

		if ( Template_Variable::KIND_RICH === $kind ) {
			return $html ? wp_kses_post( $value ) : wp_strip_all_tags( $value );
		}

		// KIND_TEXT, and the fallback for any placeholder with no declared kind.
		return $html ? esc_html( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Coerce a resolved value to the string a WordPress escaping function
	 * accepts, before escaping runs.
	 *
	 * @param mixed $value Raw resolved value.
	 * @return string
	 */
	private function coerce_scalar( $value ): string {
		if ( is_string( $value ) ) {
			return $value;
		}

		if ( is_int( $value ) || is_float( $value ) ) {
			return (string) $value;
		}

		if ( is_bool( $value ) ) {
			return $value ? 'true' : 'false';
		}

		if ( null === $value ) {
			return '';
		}

		if ( is_array( $value ) || is_object( $value ) ) {
			$encoded = wp_json_encode( $value );

			return false === $encoded ? '' : $encoded;
		}

		return (string) $value;
	}

	/**
	 * Walk a dot-separated path into a nested array (`user.display_name`) or
	 * numeric index (`items.0.name`).
	 *
	 * @param array<string,mixed> $data Data to walk.
	 * @param string              $path Dot-separated path.
	 * @return array{0:bool,1:mixed} [found, value].
	 */
	private function resolve_path( array $data, string $path ): array {
		$current = $data;

		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $current ) || ! array_key_exists( $segment, $current ) ) {
				return array( false, null );
			}

			$current = $current[ $segment ];
		}

		return array( true, $current );
	}

	/**
	 * Reject a format neither render() nor render_template() know how to
	 * escape for.
	 *
	 * @param string $format Format to check.
	 * @return void
	 * @throws InvalidArgumentException When the format is not known.
	 */
	private function assert_known_format( string $format ): void {
		$known = array( Template_Definition::FORMAT_HTML, Template_Definition::FORMAT_TEXT );

		if ( ! in_array( $format, $known, true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown render format "%s".', $format ) );
		}
	}
}

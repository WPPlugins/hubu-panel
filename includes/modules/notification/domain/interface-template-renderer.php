<?php
/**
 * Template renderer contract.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain;

use Hubu\Notification\Domain\Value_Objects\Template_Definition;

defined( 'ABSPATH' ) || exit;

/**
 * Template_Renderer_Interface.
 *
 * Turns a template body plus a variable set into the string a channel
 * actually sends. Rendering is separated from registry lookup so a body
 * pulled from anywhere (a registered template, or a one-off literal
 * `Notification_Data::content()`) can be rendered through the same code path.
 */
interface Template_Renderer_Interface {

	/**
	 * Render a bare body string, without a known Template_Definition.
	 *
	 * Used for `Notification_Data::content()` — literal content that never
	 * went through the template registry.
	 *
	 * @param string              $body      Body containing `{{name}}` placeholders.
	 * @param array<string,mixed> $variables Resolved variable name => value.
	 * @param string              $format    One of Template_Definition::FORMAT_HTML|FORMAT_TEXT.
	 * @param int|null            $user_id   Acting user, when a variable needs to resolve against them.
	 * @return string
	 */
	public function render( string $body, array $variables, string $format, ?int $user_id = null ): string;

	/**
	 * Render a registered template's body.
	 *
	 * @param Template_Definition $template        Template definition being rendered.
	 * @param string              $body            Admin-edited (or default) body belonging to `$template`.
	 * @param array<string,mixed> $variables       Resolved variable name => value.
	 * @param int|null            $user_id         Acting user, when a variable needs to resolve against them.
	 * @param string|null         $format_override When set, one of Template_Definition::FORMAT_*, used instead of
	 *                                              `$template->format()` for escaping purposes only — e.g. rendering
	 *                                              an HTML template's declared subject as FORMAT_TEXT, since a
	 *                                              subject line is never HTML regardless of the body's own format.
	 *                                              Required-variable checking is unaffected: it still uses
	 *                                              `$template->required_variables()`/`$template->variables()`.
	 * @return string
	 * @throws \Hubu\Core\Exceptions\Template_Exception When a required variable is missing.
	 */
	public function render_template( Template_Definition $template, string $body, array $variables, ?int $user_id = null, ?string $format_override = null ): string;

	/**
	 * Resolve a raw variable set (which may contain lazy/callable values)
	 * into the final scalar values a render can substitute.
	 *
	 * IDEMPOTENT BY CONTRACT. A caller may legitimately resolve once and then
	 * pass the already-resolved array back in with `$user_id` as null — Pro's
	 * SMS channel does exactly that, resolving once per notification and then
	 * rendering per template, so the second pass does not repeat
	 * `get_userdata()` for values the array already carries. Caller variables
	 * are merged last, so re-resolving cannot displace them.
	 *
	 * THIS CONSTRAINS LISTENERS on `hubu/notification/resolved_variables`
	 * (fired at the end of every resolution, with `$user_id` passed through):
	 * a null `$user_id` does NOT mean "no user is involved, so unset the user
	 * values". A filter written as
	 * `if ( null === $user_id ) { unset( $vars['display_name'] ); }` would
	 * clobber real, correctly-resolved values on a caller's second pass.
	 * Treat a null `$user_id` as "no user context to ADD", never as a licence
	 * to remove what is already there.
	 *
	 * @param array<string,mixed> $variables Raw variable name => value|callable.
	 * @param int|null            $user_id   Acting user, when a variable needs to resolve against them.
	 * @return array<string,mixed>
	 */
	public function resolve_variables( array $variables, ?int $user_id = null ): array;

	/**
	 * Every `{{name}}` placeholder referenced by a body, in order of first
	 * appearance.
	 *
	 * @param string $body Body to scan.
	 * @return string[]
	 */
	public function extract_placeholders( string $body ): array;

	/**
	 * Placeholders a body references that are absent from the given variable
	 * set.
	 *
	 * @param string              $body      Body to scan.
	 * @param array<string,mixed> $variables Resolved variable name => value.
	 * @return string[]
	 */
	public function missing_placeholders( string $body, array $variables ): array;
}

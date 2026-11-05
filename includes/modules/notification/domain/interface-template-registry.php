<?php
/**
 * Template registry contract.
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
 * Template_Registry_Interface.
 *
 * Holds every `Template_Definition` a module has registered, and resolves the
 * body/subject an admin has actually edited for it — falling back to the
 * definition's own default when nothing has been saved yet.
 */
interface Template_Registry_Interface {

	/**
	 * Look up one template definition by id.
	 *
	 * @param string $template_id Template id.
	 * @return Template_Definition|null Null when nothing is registered under that id.
	 */
	public function get( string $template_id ): ?Template_Definition;

	/**
	 * Every registered template definition, keyed by id.
	 *
	 * @return array<string, Template_Definition>
	 */
	public function all(): array;

	/**
	 * Every registered template definition that applies to a given channel.
	 *
	 * @param string $channel_id Channel id.
	 * @return array<string, Template_Definition>
	 */
	public function for_channel( string $channel_id ): array;

	/**
	 * The body text to actually render for a template: the admin-edited
	 * setting when one has been saved, otherwise the definition's own
	 * default.
	 *
	 * @param string $template_id Template id.
	 * @return string|null Null when no template is registered under that id.
	 */
	public function body( string $template_id ): ?string;

	/**
	 * The subject text to actually render for a template, following the same
	 * admin-edited-or-default resolution as `body()`.
	 *
	 * @param string $template_id Template id.
	 * @return string|null Null when the template has no subject at all, or none is registered under that id.
	 */
	public function subject( string $template_id ): ?string;

	/**
	 * Every distinct settings-panel section that at least one registered
	 * template belongs to, section key => admin-facing label.
	 *
	 * @return array<string, string>
	 */
	public function sections(): array;
}

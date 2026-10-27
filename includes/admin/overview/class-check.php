<?php
/**
 * One configuration health check result.
 *
 * Pure value object — no WordPress calls, so it is unit-testable in
 * isolation. Strings are stored raw; escaping happens where the UPF
 * status_list field renders them.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin\Overview
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin\Overview;

defined( 'ABSPATH' ) || exit;

/**
 * Check class.
 */
final class Check {

	/**
	 * Severity order used by Registry::sort(): lower sorts first.
	 */
	public const WEIGHTS = array(
		'critical' => 0,
		'warning'  => 1,
		'ok'       => 2,
	);

	/**
	 * status_list tone per status.
	 */
	private const TONES = array(
		'critical' => 'danger',
		'warning'  => 'warning',
		'ok'       => 'success',
	);

	public string $id;
	public string $label;
	public string $status;
	public string $message;
	public string $action_label;
	public string $action_url;
	public int $priority;

	/**
	 * Settings section the button opens, when it opens one. See with_section().
	 *
	 * @var string
	 */
	public string $action_section = '';

	/**
	 * @param string $id           Stable identifier, unique per check.
	 * @param string $label        Human title.
	 * @param string $status       One of ok|warning|critical.
	 * @param string $message      Supporting sentence.
	 * @param string $action_label Button text; empty renders no button.
	 * @param string $action_url   Button target outside the settings page. For
	 *                             a settings section use with_section(): a
	 *                             written-out '#tab=' hash breaks in translation.
	 * @param int    $priority     Tie-breaker inside a severity band.
	 */
	private function __construct( string $id, string $label, string $status, string $message, string $action_label, string $action_url, int $priority ) {
		$this->id           = $id;
		$this->label        = $label;
		$this->status       = isset( self::WEIGHTS[ $status ] ) ? $status : 'ok';
		$this->message      = $message;
		$this->action_label = $action_label;
		$this->action_url   = $action_url;
		$this->priority     = $priority;
	}

	/**
	 * A passing check. Passing checks never carry an action.
	 */
	public static function ok( string $id, string $label, string $message = '' ): self {
		return new self( $id, $label, 'ok', $message, '', '', 10 );
	}

	/**
	 * Something works but is not what the admin probably wants.
	 */
	public static function warning( string $id, string $label, string $message = '', string $action_label = '', string $action_url = '', int $priority = 10 ): self {
		return new self( $id, $label, 'warning', $message, $action_label, $action_url, $priority );
	}

	/**
	 * Something is broken on the front end right now.
	 */
	public static function critical( string $id, string $label, string $message = '', string $action_label = '', string $action_url = '', int $priority = 10 ): self {
		return new self( $id, $label, 'critical', $message, $action_label, $action_url, $priority );
	}

	/**
	 * The same check, its button opening a settings section.
	 *
	 * The section's address cannot be known here: UPF names its tabs after the
	 * translated section titles, and checks run on `after_setup_theme` 125,
	 * before most sections are registered. So the id travels with the item,
	 * and Option_Center turns it into the address once every section is in.
	 *
	 * @param string $section_id Settings section id.
	 */
	public function with_section( string $section_id ): self {
		$check                 = clone $this;
		$check->action_section = $section_id;

		return $check;
	}

	/**
	 * Render into the UPF status_list item shape, plus `action_section` when
	 * the button opens a settings section (Registry::resolve_sections() turns
	 * it into `action_url`).
	 *
	 * @return array
	 */
	public function to_item(): array {
		$item = array(
			'tone'         => self::TONES[ $this->status ],
			'title'        => $this->label,
			'message'      => $this->message,
			'action_label' => $this->action_label,
			'action_url'   => $this->action_url,
		);

		if ( '' !== $this->action_section ) {
			$item['action_section'] = $this->action_section;
		}

		return $item;
	}
}

<?php
/**
 * Builds and renders the interactive Settings Graph shown on the Overview tab.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Settings_Graph class.
 */
class Settings_Graph {

	/**
	 * Fallback icon class used when a section has none.
	 */
	const DEFAULT_ICON = 'fas fa-circle-notch';

	/**
	 * Build a 2-level tree from a flat list of UPF section arrays.
	 *
	 * @param array $sections Flat list of UPF section arrays (as stored in
	 *                         UPF::$args['sections'][$option_prefix]).
	 * @param array $exclude  Section ids to drop from the tree entirely.
	 *
	 * @return array List of root nodes: { id, title, icon, priority, children }.
	 */
	public function build_tree( array $sections, array $exclude = array() ): array {
		$roots    = array();
		$children = array();

		foreach ( $sections as $section ) {
			if ( empty( $section['id'] ) || in_array( $section['id'], $exclude, true ) ) {
				continue;
			}

			$node = array(
				'id'       => $section['id'],
				'title'    => ! empty( $section['title'] ) ? $section['title'] : $section['id'],
				'icon'     => ! empty( $section['icon'] ) ? $section['icon'] : self::DEFAULT_ICON,
				'priority' => isset( $section['priority'] ) ? (int) $section['priority'] : 10,
			);

			if ( ! empty( $section['parent'] ) ) {
				$children[ $section['parent'] ][] = $node;
			} else {
				$roots[ $section['id'] ] = $node;
			}
		}

		uasort(
			$roots,
			static function ( array $a, array $b ): int {
				return $a['priority'] <=> $b['priority'];
			}
		);

		$tree = array();
		foreach ( $roots as $root ) {
			$subs = $children[ $root['id'] ] ?? array();
			usort(
				$subs,
				static function ( array $a, array $b ): int {
					return $a['priority'] <=> $b['priority'];
				}
			);
			$root['children'] = $subs;
			$tree[]            = $root;
		}

		return $tree;
	}
}

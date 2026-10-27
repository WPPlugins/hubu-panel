<?php
/**
 * Resolves the transitive dependency closure of protected asset handles so
 * the cleanup engine never removes something a protected asset needs.
 *
 * Pure logic — no WordPress calls.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\AssetCleanup
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\AssetCleanup;

defined( 'ABSPATH' ) || exit;

/**
 * Dependency_Guard class.
 */
class Dependency_Guard {

	/**
	 * Expand a protected-handle list with every transitive dependency.
	 *
	 * @param array $registered Map of handle => array of dependency handles.
	 * @param array $protected  Handles that must survive cleanup.
	 * @return array Unique list: protected handles + all their dependencies.
	 */
	public static function collect( array $registered, array $protected ): array {
		$seen  = array();
		$queue = array_values( $protected );
		while ( $queue ) {
			$handle = array_shift( $queue );
			if ( isset( $seen[ $handle ] ) ) {
				continue;
			}
			$seen[ $handle ] = true;
			foreach ( $registered[ $handle ] ?? array() as $dep ) {
				$queue[] = (string) $dep;
			}
		}
		return array_keys( $seen );
	}
}

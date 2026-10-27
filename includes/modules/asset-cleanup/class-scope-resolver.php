<?php
/**
 * Resolves the current front-end request to a hubu cleanup scope.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\AssetCleanup
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\AssetCleanup;

defined( 'ABSPATH' ) || exit;

/**
 * Scope_Resolver class.
 */
class Scope_Resolver {

	/**
	 * Detect the current cleanup scope.
	 *
	 * class_exists guards keep this safe when the panel/authentication
	 * modules are deactivated (their classes are classmap'd but their
	 * pages then never match).
	 *
	 * @return string|null 'panel', 'auth', or null when not a hubu surface.
	 */
	public static function resolve(): ?string {
		$scope = null;

		if ( class_exists( '\Hubu\Panel\Application\Panel_Helper' ) && \Hubu\Panel\Application\Panel_Helper::is_panel_page() ) {
			$scope = 'panel';
		} elseif ( class_exists( '\Hubu\Authentication\Auth_Common' ) && \Hubu\Authentication\Auth_Common::is_auth_page() ) {
			$scope = 'auth';
		} elseif ( apply_filters( 'hubu/is_endpoint_base_page', false ) ) {
			// Endpoint-base marker set by panel/auth modules; default to panel.
			$scope = 'panel';
		}

		/**
		 * Filters the resolved asset-cleanup scope for the current request.
		 *
		 * @param string|null $scope 'panel', 'auth', or null.
		 */
		return apply_filters( 'hubu/asset_cleanup/scope', $scope );
	}
}

<?php
/**
 * Asset cleanup engine: removes third-party CSS/JS from hubu surfaces.
 *
 * Runs on three late hooks so assets enqueued after the normal
 * wp_enqueue_scripts pass (late head prints, footer enqueues) are still
 * caught. Protected handles and their transitive dependencies always
 * survive, whatever the rules say.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\AssetCleanup
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\AssetCleanup;

use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Cleanup_Service class.
 */
class Cleanup_Service {

	/**
	 * Handles that must never be removed, before dependency expansion.
	 * wc-country-select / wc-address-i18n are enqueued by the panel's own
	 * address forms (Panel\Frontend), so a "remove WooCommerce" rule must
	 * not take them down. admin-bar is core UI rendered inside the panel
	 * template via wp_body_open() — stripping its stylesheet leaves an
	 * unstyled static #wpadminbar block that breaks the panel layout.
	 */
	private const PROTECTED = array(
		'jquery',
		'jquery-core',
		'jquery-migrate',
		'wc-country-select',
		'wc-address-i18n',
		'admin-bar',
	);

	/**
	 * Compiled rules per scope, so the three hook passes don't recompute.
	 *
	 * @var array
	 */
	private array $compiled = array();

	/**
	 * Attach the cleanup passes.
	 */
	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'clean' ), PHP_INT_MAX );
		add_action( 'wp_print_styles', array( $this, 'clean' ), PHP_INT_MAX );
		add_action( 'wp_print_footer_scripts', array( $this, 'clean' ), 0 );
	}

	/**
	 * One cleanup pass. Idempotent — safe to run on every hook.
	 */
	public function clean(): void {
		if ( is_admin() ) {
			return;
		}
		if ( ! Helper::get_settings( 'general.asset_cleanup_enabled', true ) ) {
			return;
		}
		$scope = Scope_Resolver::resolve();
		if ( null === $scope ) {
			return;
		}
		$rules = $this->compiled_rules( $scope );
		if ( ! $rules ) {
			return;
		}
		$this->apply( $rules, 'style', $scope, wp_styles() );
		$this->apply( $rules, 'script', $scope, wp_scripts() );
	}

	/**
	 * Collect and normalize every rule that applies to a scope.
	 *
	 * @param string $scope 'panel' or 'auth'.
	 * @return array Normalized rules.
	 */
	public function compiled_rules( string $scope ): array {
		if ( isset( $this->compiled[ $scope ] ) ) {
			return $this->compiled[ $scope ];
		}

		$rules = array_merge(
			$this->theme_rules(),
			Rules::parse_lines( (string) Helper::get_settings( 'general.asset_cleanup_custom_rules', '' ) ),
			$this->dev_blocklist(),
			$this->legacy_rules()
		);

		/**
		 * Filters the asset-cleanup rules. Pro providers (plugin toggles,
		 * scanner selections, advanced editor) append here.
		 *
		 * @param array  $rules Normalized-or-raw rules (normalized again after).
		 * @param string $scope Current scope.
		 */
		$rules = apply_filters( 'hubu/asset_cleanup/rules', $rules, $scope );

		$this->compiled[ $scope ] = Rules::normalize( $rules );
		return $this->compiled[ $scope ];
	}

	/**
	 * Theme-removal rules from the two settings toggles.
	 *
	 * @return array
	 */
	private function theme_rules(): array {
		$paths = array_filter(
			array_unique(
				array(
					$this->relative( get_template_directory_uri() ),
					$this->relative( get_stylesheet_directory_uri() ),
				)
			)
		);

		$out = array();
		foreach ( $paths as $path ) {
			if ( Helper::get_settings( 'general.asset_cleanup_theme_panel_enabled', true ) ) {
				$out[] = array(
					'match' => $path,
					'type'  => 'both',
					'scope' => 'panel',
					'mode'  => 'deregister',
				);
			}
			if ( Helper::get_settings( 'general.asset_cleanup_theme_auth_enabled', true ) ) {
				$out[] = array(
					'match' => $path,
					'type'  => 'both',
					'scope' => 'auth',
					'mode'  => 'deregister',
				);
			}
		}
		return $out;
	}

	/**
	 * Curated developer blocklist of known conflict sources.
	 * Grows over time as support reports come in.
	 *
	 * @return array
	 */
	private function dev_blocklist(): array {
		$blocklist = array();

		/**
		 * Filters the built-in blocklist of known-conflicting assets.
		 *
		 * @param array $blocklist Rule arrays.
		 */
		return (array) apply_filters( 'hubu/asset_cleanup/dev_blocklist', $blocklist );
	}

	/**
	 * Bridge for the pre-module filters `hubu/panel/clean_styles` and
	 * `hubu/panel/clean_scripts`. They used to receive a default of
	 * [ 'wp-content/themes' ] — that default is now the theme toggles, so
	 * only values third-party code appends survive, with the old
	 * dequeue-only behavior.
	 *
	 * @return array
	 */
	private function legacy_rules(): array {
		$out = array();
		foreach ( (array) apply_filters( 'hubu/panel/clean_styles', array() ) as $match ) {
			$out[] = array(
				'match' => (string) $match,
				'type'  => 'style',
				'scope' => 'panel',
				'mode'  => 'dequeue',
			);
		}
		foreach ( (array) apply_filters( 'hubu/panel/clean_scripts', array() ) as $match ) {
			$out[] = array(
				'match' => (string) $match,
				'type'  => 'script',
				'scope' => 'panel',
				'mode'  => 'dequeue',
			);
		}
		return $out;
	}

	/**
	 * Protected handles for a collection: static list + every `hubu*`
	 * handle + all transitive dependencies of both.
	 *
	 * @param \WP_Dependencies $collection wp_styles() or wp_scripts().
	 * @return array
	 */
	public function protected_handles( \WP_Dependencies $collection ): array {
		/**
		 * Filters the base protected-handle list.
		 *
		 * @param array $protected Handles that must survive cleanup.
		 */
		$base = (array) apply_filters( 'hubu/asset_cleanup/protected', self::PROTECTED );

		$registered = array();
		foreach ( $collection->registered as $handle => $dependency ) {
			$registered[ $handle ] = (array) $dependency->deps;
			if ( 0 === strpos( (string) $handle, 'hubu' ) ) {
				$base[] = $handle;
			}
		}

		return Dependency_Guard::collect( $registered, array_unique( $base ) );
	}

	/**
	 * Apply rules to one collection.
	 *
	 * @param array            $rules      Normalized rules.
	 * @param string           $type       'style' or 'script'.
	 * @param string           $scope      Current scope.
	 * @param \WP_Dependencies $collection wp_styles() or wp_scripts().
	 */
	private function apply( array $rules, string $type, string $scope, \WP_Dependencies $collection ): void {
		$protected = $this->protected_handles( $collection );

		foreach ( array_keys( $collection->registered ) as $handle ) {
			$handle = (string) $handle;
			if ( in_array( $handle, $protected, true ) ) {
				continue;
			}
			$src = $collection->registered[ $handle ]->src;
			$src = is_string( $src ) ? $this->relative( $src ) : null;

			foreach ( $rules as $rule ) {
				if ( ! Rules::matches( $rule, $handle, $src, $type, $scope ) ) {
					continue;
				}
				if ( 'style' === $type ) {
					wp_dequeue_style( $handle );
					if ( 'deregister' === $rule['mode'] ) {
						wp_deregister_style( $handle );
					}
				} else {
					wp_dequeue_script( $handle );
					if ( 'deregister' === $rule['mode'] ) {
						wp_deregister_script( $handle );
					}
				}
				break;
			}
		}
	}

	/**
	 * Strip the site URL so rule fragments match installs in any directory.
	 *
	 * @param string $url Absolute or relative URL.
	 * @return string
	 */
	public function relative( string $url ): string {
		return str_replace( site_url(), '', $url );
	}
}

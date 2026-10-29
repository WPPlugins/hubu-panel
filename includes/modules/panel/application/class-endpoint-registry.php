<?php
/**
 * Endpoint provider registry.
 *
 * @since      3.1.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Panel\Domain\Endpoint_Provider_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Registry class.
 *
 * Collects the endpoint providers contributed through the
 * `hubu/panel/endpoint_providers` filter. Because a provider only registers
 * while its owning module/plugin is loaded, the set of registered owners is the
 * single source of truth for which owners are *valid* at any moment — the
 * reconcile sweep treats every other owner in storage as an orphan.
 */
class Endpoint_Registry {

	/**
	 * Filter used to collect providers.
	 */
	public const FILTER = 'hubu/panel/endpoint_providers';

	/**
	 * Explicit provider list, injected for testing. Null means "pull from filter".
	 *
	 * @var array<int, Endpoint_Provider_Interface>|null
	 */
	private ?array $explicit;

	/**
	 * @param array<int, Endpoint_Provider_Interface>|null $providers Providers to use
	 *                                                                instead of the filter.
	 */
	public function __construct( ?array $providers = null ) {
		$this->explicit = $providers;
	}

	/**
	 * Registered providers keyed by owner id.
	 *
	 * @return array<string, Endpoint_Provider_Interface>
	 */
	public function providers(): array {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- self::FILTER is 'hubu/panel/endpoint_providers' — prefixed at its declaration; phpcs cannot resolve a class constant.
		// The panel's own provider seeds the filter rather than listening on it,
		// so it is first in line and present whenever the lifecycle runs.
		$raw = $this->explicit ?? apply_filters( self::FILTER, [ new Core_Endpoint_Provider() ] );

		$map = [];
		foreach ( (array) $raw as $provider ) {
			if ( $provider instanceof Endpoint_Provider_Interface ) {
				$map[ $provider->get_owner() ] = $provider;
			}
		}
		return $map;
	}

	/**
	 * Owner ids of every registered provider.
	 *
	 * @return array<int, string>
	 */
	public function owners(): array {
		return array_keys( $this->providers() );
	}

	/**
	 * Resolve a single provider by owner id.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return Endpoint_Provider_Interface|null
	 */
	public function get( string $owner ): ?Endpoint_Provider_Interface {
		return $this->providers()[ $owner ] ?? null;
	}
}

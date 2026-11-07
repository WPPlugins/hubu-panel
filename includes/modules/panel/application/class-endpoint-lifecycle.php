<?php
/**
 * Endpoint registration lifecycle.
 *
 * Owns the register / deregister / reconcile flow for every module- or
 * plugin-provided panel endpoint, so orphaned endpoints can no longer survive a
 * deactivation. Providers declare their endpoints (see
 * {@see \Hubu\Panel\Domain\Endpoint_Provider_Interface}); this class decides when
 * they land in — and leave — the `hubu_panel_endpoints` option, and preserves the
 * user's customizations across the round-trip.
 *
 * Three triggers keep storage in sync:
 *
 *  1. `init` reconcile — the universal safety net. Drops endpoints whose owner has
 *     no registered provider (covers module toggles, WooCommerce-plugin
 *     deactivation, a deleted plugin folder, a restored database) and
 *     first-registers active providers that have no rows yet. No-ops in steady
 *     state.
 *  2. `hubu/module_changed` — immediate register/deregister when an internal
 *     module is toggled, so the panel updates within the same request.
 *  3. `upf_hubu_endpoints_saved` — captures user edits to owned endpoints into the
 *     override store when the Endpoints admin page is saved.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Helper;
use Hubu\Panel\Domain\Dto\Endpoint;
use Hubu\Panel\Domain\Endpoint_Repository_Interface;
use Hubu\Panel\Infrastructure\Endpoint_Overrides;
use Hubu\Panel\Infrastructure\Endpoint_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint_Lifecycle class.
 */
class Endpoint_Lifecycle {

	/**
	 * Provider registry.
	 *
	 * @var Endpoint_Registry
	 */
	private Endpoint_Registry $registry;

	/**
	 * Endpoints option writer.
	 *
	 * @var Endpoint_Repository_Interface
	 */
	private Endpoint_Repository_Interface $store;

	/**
	 * User-customization store.
	 *
	 * @var Endpoint_Overrides
	 */
	private Endpoint_Overrides $overrides;

	/**
	 * Runs a callable in the site's default language, or null to run it as is.
	 *
	 * @var callable|null
	 */
	private $in_default_language;

	/**
	 * @param Endpoint_Registry|null             $registry            Provider registry.
	 * @param Endpoint_Repository_Interface|null $store               Endpoints option writer.
	 * @param Endpoint_Overrides|null            $overrides           User-customization store.
	 * @param callable|null                      $in_default_language `fn( callable $build ): mixed`, running `$build`
	 *                                                                in the site's default language (spec R1).
	 */
	public function __construct(
		?Endpoint_Registry $registry = null,
		?Endpoint_Repository_Interface $store = null,
		?Endpoint_Overrides $overrides = null,
		?callable $in_default_language = null
	) {
		$this->registry            = $registry ?? new Endpoint_Registry();
		$this->store               = $store ?? new Endpoint_Repository();
		$this->overrides           = $overrides ?? new Endpoint_Overrides();
		$this->in_default_language = $in_default_language;
	}

	/**
	 * Wire the WordPress hooks. Call once, from the panel bootstrap.
	 *
	 * Reconcile runs at `init` priority 8: after modules load their providers
	 * (priority 5) and before endpoints are turned into query vars / rewrite rules
	 * (priority 10).
	 *
	 * @return void
	 */
	public function hooks(): void {
		add_action( 'hubu/module_changed', [ $this, 'on_module_changed' ], 10, 2 );
		add_action( 'init', [ $this, 'reconcile' ], 8 );
		add_action( 'upf_' . Endpoint_Repository::OPTION . '_saved', [ $this, 'capture_overrides' ], 10, 1 );
	}

	/**
	 * Register (or restore) an owner's endpoints from its provider defaults plus
	 * any stored user customizations.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	public function register( string $owner ): void {
		$endpoints = $this->resolve( $owner );
		if ( null === $endpoints ) {
			return;
		}

		// The panel's own endpoints open the menu: on a site whose other
		// providers registered first, appending them would bury the dashboard
		// below the WooCommerce pages.
		$this->store->replace_owner( $owner, $endpoints, Core_Endpoint_Provider::OWNER === $owner );

		/**
		 * Fires after an owner's endpoints have been written to storage.
		 *
		 * @since 1.0.0
		 *
		 * @param string               $owner     Owner id.
		 * @param array<int, Endpoint> $endpoints The endpoints that were stored.
		 */
		$this->emit( 'hubu/panel/endpoints/registered', $owner, $endpoints );

		$this->schedule_flush();
	}

	/**
	 * Deregister an owner's endpoints.
	 *
	 * The user's customizations are intentionally NOT touched here: they are
	 * captured on every Endpoints-admin save ({@see self::capture_overrides()}),
	 * so the override store already holds the latest values and a later
	 * reactivation ({@see self::register()}) will replay them. Re-reading the live
	 * rows here would risk overwriting good overrides with whatever happens to be
	 * in storage, so deregistration is a pure removal.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	public function deregister( string $owner ): void {
		if ( ! in_array( $owner, $this->store->present_owners(), true ) ) {
			return;
		}

		$this->store->remove_by_owner( $owner );

		/**
		 * Fires after an owner's endpoints have been removed from storage.
		 *
		 * @since 1.0.0
		 *
		 * @param string $owner Owner id.
		 */
		$this->emit( 'hubu/panel/endpoints/deregistered', $owner );

		$this->schedule_flush();
	}

	/**
	 * Reconcile storage against the set of currently-registered providers.
	 *
	 * @return void
	 */
	public function reconcile(): void {
		$valid = $this->registry->owners();

		// Owners with no rows yet may still have rows stored without their
		// marker; claim those before registering would add a second copy.
		foreach ( array_diff( $valid, $this->store->present_owners() ) as $owner ) {
			$this->adopt( $owner );
		}

		$present = $this->store->present_owners();

		// Orphans: owners in storage with no active provider.
		foreach ( array_diff( $present, $valid ) as $orphan ) {
			$this->deregister( $orphan );
		}

		// First registration / restore: active providers with no rows yet.
		foreach ( array_diff( $valid, $present ) as $owner ) {
			$this->register( $owner );
		}

		// Already-registered owners: mirror endpoints they started or stopped
		// offering since the last sweep. A provider's list can change without any
		// module being toggled — WooCommerce's is `wc_get_account_menu_items()`,
		// which any plugin may extend — so this is what keeps a third-party
		// account menu item flowing through to the panel.
		foreach ( array_intersect( $valid, $present ) as $owner ) {
			$this->sync( $owner );
		}
	}

	/**
	 * Align an owner's stored endpoints with the set it currently offers,
	 * leaving the rows that exist in both untouched.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	public function sync( string $owner ): void {
		$endpoints = $this->resolve( $owner );
		if ( null === $endpoints ) {
			return;
		}

		if ( $this->store->sync_owner( $owner, $endpoints ) ) {
			/** This action is documented in this file, in register(). */
			$this->emit( 'hubu/panel/endpoints/registered', $owner, $endpoints );

			$this->schedule_flush();
		}
	}

	/**
	 * Claim the stored rows that carry an owner's keys but no owner.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return void
	 */
	private function adopt( string $owner ): void {
		$endpoints = $this->resolve( $owner );
		if ( null === $endpoints ) {
			return;
		}

		$keys = array_map( static fn( Endpoint $endpoint ): string => $endpoint->key(), $endpoints );

		if ( $this->store->adopt( $owner, $keys ) ) {
			$this->schedule_flush();
		}
	}

	/**
	 * The endpoints an owner currently contributes, with user overrides applied.
	 *
	 * @param string $owner Owner id.
	 *
	 * @return array<int, Endpoint>|null Null when the owner has no active provider.
	 */
	private function resolve( string $owner ): ?array {
		$provider = $this->registry->get( $owner );
		if ( null === $provider ) {
			return null;
		}

		// The sweep runs on whatever request comes first, `/en/` and cron
		// included, and new rows store their labels as text. Built in the
		// default language, the stored label is always the default-language
		// one (spec R1; Phase 0 found English labels on a Persian site).
		$build    = static fn(): array => $provider->get_default_endpoints();
		$rows     = null === $this->in_default_language ? $build() : ( $this->in_default_language )( $build );
		$defaults = Endpoint::from_rows( is_array( $rows ) ? $rows : array() );

		/**
		 * Filter the default endpoints an owner contributes, before user
		 * customizations are overlaid.
		 *
		 * Lets a site add to, reorder or drop a provider's endpoints without
		 * having to replace the provider itself.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, Endpoint> $defaults Provider defaults.
		 * @param string               $owner    Owner id.
		 */
		$defaults = $this->refine( 'hubu/panel/endpoints/owner_defaults', $defaults, $owner );

		return $this->overrides->apply( $owner, $defaults );
	}

	/**
	 * React to an internal module being toggled on or off.
	 *
	 * @param string $module Module id (used as the endpoint owner).
	 * @param string $state  New state; 'off' deactivates, anything else activates.
	 *
	 * @return void
	 */
	public function on_module_changed( $module, $state ): void {
		$owner = (string) $module;
		if ( 'off' === $state ) {
			$this->deregister( $owner );
			return;
		}
		$this->register( $owner );
	}

	/**
	 * Capture user customizations when the Endpoints admin page is saved.
	 *
	 * @param mixed $data Saved option payload from UPF.
	 *
	 * @return void
	 */
	public function capture_overrides( $data ): void {
		$rows = ( is_array( $data ) && isset( $data['endpoints'] ) && is_array( $data['endpoints'] ) )
			? $data['endpoints']
			: [];

		if ( [] !== $rows ) {
			$this->overrides->capture( Endpoint::from_rows( $rows ) );
		}
	}

	/**
	 * Fire one of this class's public actions.
	 *
	 * Wrapped so the WordPress dependency is declared in exactly one place: the
	 * lifecycle is covered by pure unit tests that run with no WordPress loaded
	 * (guide R5.1), where the hook functions simply do not exist.
	 *
	 * @param string $hook Fully-qualified hook name.
	 * @param mixed  ...$args Hook arguments.
	 *
	 * @return void
	 */
	private function emit( string $hook, ...$args ): void {
		if ( function_exists( 'do_action' ) ) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Callers pass literal 'hubu/panel/…' names, documented at each call site.
			do_action( $hook, ...$args );
		}
	}

	/**
	 * Run a list of endpoints through one of this class's public filters.
	 *
	 * Anything a filter returns that is not an {@see Endpoint} is dropped rather
	 * than trusted: the result feeds the override store and the option writer,
	 * both of which would fatal on a foreign type.
	 *
	 * @param string               $hook      Fully-qualified hook name.
	 * @param array<int, Endpoint> $endpoints Endpoints to filter.
	 * @param mixed                ...$args   Extra hook arguments.
	 *
	 * @return array<int, Endpoint>
	 */
	private function refine( string $hook, array $endpoints, ...$args ): array {
		if ( ! function_exists( 'apply_filters' ) ) {
			return $endpoints;
		}

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Callers pass literal 'hubu/panel/…' names, documented at each call site.
		$filtered = apply_filters( $hook, $endpoints, ...$args );

		return array_values(
			array_filter(
				is_array( $filtered ) ? $filtered : $endpoints,
				static fn( $endpoint ): bool => $endpoint instanceof Endpoint
			)
		);
	}

	/**
	 * Schedule a one-off rewrite flush so new/removed endpoint slugs resolve.
	 *
	 * @return void
	 */
	private function schedule_flush(): void {
		// function_exists() is checked first so it short-circuits under unit tests
		// (no WordPress loaded) before Helper is autoloaded or touched.
		if ( function_exists( 'update_option' ) && class_exists( Helper::class ) ) {
			Helper::schedule_flush_rewrite();
		}
	}
}

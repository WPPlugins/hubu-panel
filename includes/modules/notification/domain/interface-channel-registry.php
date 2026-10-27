<?php
/**
 * Notification channel registry contract.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Domain
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Channel_Registry_Interface.
 *
 * Holds every channel Free/Pro/third-party code has registered, keyed by its
 * own id. A module (dis)registers its channel(s) through this at boot, the
 * same lifecycle pattern the endpoint registry uses (R3.9): register on
 * activation/boot, unregister on deactivation, so nothing orphans.
 */
interface Channel_Registry_Interface {

	/**
	 * Register a channel. A second registration under the same id must not
	 * silently replace the first.
	 *
	 * @param Channel_Interface $channel Channel to register.
	 * @return bool True on success, false when the id is already taken.
	 */
	public function register( Channel_Interface $channel ): bool;

	/**
	 * Unregister a channel by id.
	 *
	 * @param string $id Channel id.
	 * @return bool True when a channel was removed, false when nothing was registered under that id.
	 */
	public function unregister( string $id ): bool;

	/**
	 * Look up one channel by id.
	 *
	 * @param string $id Channel id.
	 * @return Channel_Interface|null Null when nothing is registered under that id.
	 */
	public function get( string $id ): ?Channel_Interface;

	/**
	 * Every registered channel.
	 *
	 * @return array<string, Channel_Interface>
	 */
	public function all(): array;

	/**
	 * Every registered channel that reports itself as configured.
	 *
	 * @return array<string, Channel_Interface>
	 */
	public function configured(): array;

	/**
	 * Whether a channel is registered under the given id.
	 *
	 * @param string $id Channel id.
	 * @return bool
	 */
	public function has( string $id ): bool;

	/**
	 * Collect channels contributed through the discovery filter and register
	 * the ones that survive validation.
	 *
	 * Part of the published contract, not an implementation detail: the
	 * composition root resolves this service BY THIS INTERFACE ID and calls
	 * `discover()` on the result at `init` 20. Leaving it off the interface
	 * meant that call only worked because the container happened to return the
	 * concrete class — swap the binding and channel discovery fatals. Every
	 * implementation therefore has to answer it, even if only as a no-op (an
	 * in-memory registry that never discovers is a legitimate implementation).
	 *
	 * Must be idempotent and re-entry-safe: it is called on every request.
	 *
	 * @return void
	 */
	public function discover(): void;
}

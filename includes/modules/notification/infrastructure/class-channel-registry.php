<?php
/**
 * Channel registry (infrastructure implementation).
 *
 * Holds every notification channel Free/Pro/third-party code has registered,
 * keyed by its own id, and discovers filter-contributed channels on demand.
 * Built-in channels are registered by the composition root before discovery
 * runs; see {@see self::discover()}.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Notification\Domain\Channel_Interface;
use Hubu\Notification\Domain\Channel_Registry_Interface;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Channel_Registry class.
 *
 * Discovery is driven by the `notification/channels` filter (real tag:
 * `hubu/notification/channels`) — the published Free→Pro SPI a third-party
 * module contributes its channels through. Each element the filter returns
 * may take EITHER of two shapes, and both are published API:
 *
 * 1. A class-name string. The registry builds it with an argument-less
 *    `new $class()`. Only suitable for a channel with a no-argument
 *    constructor.
 * 2. An already-constructed {@see Channel_Interface} instance. Registered
 *    as-is, never instantiated by this class.
 *
 * Shape 2 exists so a channel with real dependencies (a renderer, a template
 * registry, a gateway service) can be built by its own module's container and
 * handed over finished, instead of being forced through an argument-less
 * `new` and compensating with a service-locator call inside its own
 * constructor — the dependency-inversion violation this shape was added to
 * let Pro's SMS channel delete.
 *
 * Anything that is neither a string nor a Channel_Interface instance is
 * skipped and logged via a `registry_error`.
 */
final class Channel_Registry implements Channel_Registry_Interface {

	use Hooker;

	/**
	 * Registered channels, keyed by id.
	 *
	 * @var array<string, Channel_Interface>
	 */
	private array $channels = array();

	/**
	 * Re-entry guard: true only while discover() is actively running.
	 *
	 * @var bool
	 */
	private bool $discovery_in_progress = false;

	/**
	 * Completed flag: true once a discovery run has finished AND was allowed
	 * to latch (see discover()'s did_action( 'init' ) check).
	 *
	 * @var bool
	 */
	private bool $discovered = false;

	/**
	 * Constructor. No collaborators — every dependency this class needs
	 * (WordPress hook functions) is injected implicitly through the Hooker
	 * trait.
	 */
	public function __construct() {
	}

	/**
	 * {@inheritDoc}
	 */
	public function register( Channel_Interface $channel ): bool {
		$id = $channel->get_id();

		if ( isset( $this->channels[ $id ] ) ) {
			// First registration wins; a second claim under the same id is
			// rejected rather than silently displacing the first (this is
			// what makes registering built-ins before filtered channels an
			// effective fix rather than just a reordering — see discover()).
			// INTERNAL SPI (ITEM 4): a diagnostic, not a contract. The message
			// is free-form and the severity boundary between this and
			// `registry_error` is the module's own judgement, which may move.
			$this->do_action(
				'notification/registry_warning', // Real tag: hubu/notification/registry_warning. INTERNAL SPI — see README.
				sprintf( 'Channel id "%s" is already registered; the second registration was ignored.', $id )
			);

			return false;
		}

		$this->channels[ $id ] = $channel;

		// INTERNAL SPI (ITEM 4): per-registration bookkeeping. Nothing outside
		// the module can act on an individual registration it did not cause;
		// `hubu/notification/channels_discovered` is the public "the registry
		// is complete, inspect it now" signal.
		$this->do_action( 'notification/channel_registered', $id, $channel ); // Real tag: hubu/notification/channel_registered. INTERNAL SPI — see README.

		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function unregister( string $id ): bool {
		if ( ! isset( $this->channels[ $id ] ) ) {
			return false;
		}

		unset( $this->channels[ $id ] );

		// INTERNAL SPI (ITEM 4): the counterpart to channel_registered, and
		// internal for the same reason.
		$this->do_action( 'notification/channel_unregistered', $id ); // Real tag: hubu/notification/channel_unregistered. INTERNAL SPI — see README.

		return true;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get( string $id ): ?Channel_Interface {
		$this->ensure_discovered();

		return $this->channels[ $id ] ?? null;
	}

	/**
	 * {@inheritDoc}
	 */
	public function all(): array {
		$this->ensure_discovered();

		return $this->channels;
	}

	/**
	 * {@inheritDoc}
	 */
	public function configured(): array {
		$this->ensure_discovered();

		$configured = array();

		foreach ( $this->channels as $id => $channel ) {
			try {
				if ( $channel->is_configured() ) {
					$configured[ $id ] = $channel;
				}
			} catch ( \Throwable $e ) {
				// A throwing is_configured() must never take the whole
				// listing down; skip that one channel and log it.
				$this->do_action(
					'notification/registry_error', // Real tag: hubu/notification/registry_error.
					$e->getMessage(),
					array( 'channel' => $id )
				);
			}
		}

		return $configured;
	}

	/**
	 * {@inheritDoc}
	 */
	public function has( string $id ): bool {
		$this->ensure_discovered();

		return isset( $this->channels[ $id ] );
	}

	/**
	 * Run channel discovery: apply the `notification/channels` filter and
	 * register whatever third-party modules contributed through it.
	 *
	 * BUILT-INS ARE NOT REGISTERED HERE. This registry can only ever build a
	 * channel through an argument-less `new $class()`, and every built-in
	 * channel has required constructor dependencies, so only the composition
	 * root (`Hubu\Notification\Notification::boot_channels()`) can assemble
	 * one. It registers the constructed instance immediately BEFORE calling
	 * this method — which also preserves the ordering fix this method used to
	 * carry: a built-in registered first wins, and a third-party class
	 * arriving through the filter and claiming the same id is rejected as the
	 * duplicate rather than silently displacing it.
	 *
	 * Guarded against re-entry (discovery_in_progress) and against re-running
	 * once fully latched (discovered). See the did_action( 'init' ) check at
	 * the end for the (deliberate) exception to "fully latched".
	 *
	 * @return void
	 */
	public function discover(): void {
		if ( $this->discovered || $this->discovery_in_progress ) {
			return;
		}

		$this->discovery_in_progress = true;

		try {
			$classes = $this->do_filter( 'notification/channels', array() ); // Real tag: hubu/notification/channels.

			// Guard a non-array return from a misbehaving filter callback.
			if ( ! is_array( $classes ) ) {
				$classes = array();
			}

			foreach ( $classes as $class ) {
				$this->register_filtered_channel( $class );
			}
		} finally {
			$this->discovery_in_progress = false;
		}

		// Ordering-hazard fix: the predecessor set the completed flag
		// unconditionally here, so any dispatch occurring before Pro's
		// module registered its filter (i.e. before `init` priority 5)
		// permanently latched "discovered" with the SMS channel missing —
		// with no path to ever re-run. This makes the latch conditional on
		// `init` having actually fired: an early forced dispatch still
		// serves whatever was found so far, but does NOT set $discovered, so
		// a later call re-discovers from scratch and can pick up channels
		// that only became available once `init` ran. Deliberate
		// correctness/idempotence trade-off, not an oversight.
		if ( did_action( 'init' ) ) {
			$this->discovered = true;
		}

		$this->do_action( 'notification/channels_discovered', $this ); // Real tag: hubu/notification/channels_discovered.
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_discovered(): bool {
		return $this->discovered;
	}

	/**
	 * Register one element from the `notification/channels` filter, which
	 * may be a class-name string or an already-constructed Channel_Interface
	 * instance (see class docblock — both are published API).
	 *
	 * @param mixed $item Filter element.
	 * @return void
	 */
	private function register_filtered_channel( $item ): void {
		if ( $item instanceof Channel_Interface ) {
			// Shape 2: already built by its own module's container. Never
			// instantiated here — this is what lets a channel with real
			// dependencies (no argument-less constructor) participate at
			// all, and what let Pro's SMS channel delete its
			// service-locator-in-constructor workaround.
			//
			// Still routed through safe_register(): an instance skips
			// instantiate_and_register()'s \Throwable guard entirely (there
			// is no `new` to wrap), so without its own guard here a
			// throwing get_id() inside register() would reopen the exact
			// "one malformed third-party channel white-screens init"
			// failure the string shape's \Throwable fix closed — just
			// reached through this shape instead.
			$this->safe_register( $item, get_class( $item ) );

			return;
		}

		if ( is_string( $item ) ) {
			// Shape 1: a class name, only suitable for a no-argument
			// constructor.
			$this->instantiate_and_register( $item );

			return;
		}

		$type = is_object( $item ) ? get_class( $item ) : gettype( $item );

		$this->do_action(
			'notification/registry_error', // Real tag: hubu/notification/registry_error.
			sprintf(
				'notification/channels filter element must be a class-name string or a Channel_Interface instance, got %s.',
				$type
			),
			array( 'value' => $type )
		);
	}

	/**
	 * Instantiate a channel class with an argument-less `new` and register
	 * it, logging and skipping on any failure instead of aborting discovery.
	 *
	 * @param string $class Channel class name.
	 * @return void
	 */
	private function instantiate_and_register( string $class ): void {
		if ( ! class_exists( $class ) ) {
			$this->do_action(
				'notification/registry_error', // Real tag: hubu/notification/registry_error.
				sprintf( 'Channel class "%s" does not exist.', $class ),
				array( 'class' => $class )
			);

			return;
		}

		try {
			// \Throwable, not \Exception: a channel class with a required
			// constructor argument raises ArgumentCountError, which extends
			// Error, not Exception. The predecessor caught only \Exception,
			// so a single malformed third-party channel could white-screen
			// the whole `init` hook. Catching \Throwable keeps one bad
			// class from ever taking discovery of every other channel down
			// with it.
			$channel = new $class();
		} catch ( \Throwable $e ) {
			$this->do_action(
				'notification/registry_error', // Real tag: hubu/notification/registry_error.
				$e->getMessage(),
				array( 'class' => $class )
			);

			return;
		}

		if ( ! $channel instanceof Channel_Interface ) {
			$this->do_action(
				'notification/registry_error', // Real tag: hubu/notification/registry_error.
				sprintf( 'Channel class "%s" does not implement Channel_Interface.', $class ),
				array( 'class' => $class )
			);

			return;
		}

		$this->safe_register( $channel, $class );
	}

	/**
	 * register() calls `$channel->get_id()`, which — like a constructor —
	 * is third-party code this registry does not control. A throwing
	 * get_id() (or anything else register() does) must not escape
	 * discover() and take every other channel down with it, any more than
	 * a throwing constructor does. instantiate_and_register()'s \Throwable
	 * guard only covers `new $class()`, which an already-constructed
	 * instance (shape 2) never goes through — so register() needed this
	 * guard of its own to close that gap for both shapes.
	 *
	 * @param Channel_Interface $channel    Channel to register.
	 * @param string            $identifier Safe-to-log identifier — the
	 *                                      class name already known to the
	 *                                      caller, never re-derived from
	 *                                      $channel itself (e.g. never a
	 *                                      fresh get_id() call), since that
	 *                                      could re-trigger the very throw
	 *                                      being caught.
	 * @return void
	 */
	private function safe_register( Channel_Interface $channel, string $identifier ): void {
		try {
			$this->register( $channel );
		} catch ( \Throwable $e ) {
			$this->do_action(
				'notification/registry_error', // Real tag: hubu/notification/registry_error.
				$e->getMessage(),
				array( 'class' => $identifier )
			);
		}
	}

	/**
	 * Trigger discovery on first read; a no-op once discover() has latched.
	 *
	 * @return void
	 */
	private function ensure_discovered(): void {
		$this->discover();
	}
}

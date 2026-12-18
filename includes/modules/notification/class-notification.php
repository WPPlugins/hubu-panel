<?php
/**
 * Notification module entry point (composition root).
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Notification;

use Hubu\Core\Container;
use Hubu\Notification\Admin\Admin;
use Hubu\Notification\Application\Channel_Dispatcher;
use Hubu\Notification\Application\Notification_Service;
use Hubu\Notification\Application\Recipient_Resolver;
use Hubu\Notification\Application\Template_Renderer;
use Hubu\Notification\Domain\Channel_Registry_Interface;
use Hubu\Notification\Domain\Delivery_Log_Repository_Interface;
use Hubu\Notification\Domain\Dto\Delivery_Record;
use Hubu\Notification\Domain\Queue_Interface;
use Hubu\Notification\Domain\Recipient_Language_Interface;
use Hubu\Notification\Domain\Template_Registry_Interface;
use Hubu\Notification\Domain\Template_Renderer_Interface;
use Hubu\Notification\Domain\Value_Objects\Template_Definition;
use Hubu\Notification\Infrastructure\Action_Scheduler_Queue;
use Hubu\Notification\Infrastructure\Channel_Registry;
use Hubu\Notification\Infrastructure\Delivery_Log_Repository;
use Hubu\Notification\Infrastructure\Email_Channel;
use Hubu\Notification\Infrastructure\I18n_Recipient_Language;
use Hubu\Notification\Infrastructure\Notification_Table_Manager;
use Hubu\Notification\Infrastructure\Retry_Payload_Vault;
use Hubu\Notification\Infrastructure\Template_Registry;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/*
 * The ONE class the module manager instantiates (guide R1.2). It builds the
 * DI container and registers every hook this module owns; `Admin` is the only
 * other class allowed to register hooks of its own, and it does so only when
 * this class hands it the go-ahead.
 *
 * Replaces both the old plural-named module class and the bootstrap
 * singleton it delegated to. Nothing here is a
 * singleton in the old sense: the container owns every instance, and
 * `instance()` exists solely so the static `Notifier` facade can reach the
 * container. It deliberately does NOT extend `Base` (guide R3.21).
 *
 * BOOT ORDER. The module manager instantiates this class on `init` priority 5
 * (`Hubu\Module\Manager::load_modules()`). Every factory below is therefore
 * lazy: the constructor must not touch the database, read an option, or call
 * any WordPress API beyond `add_action()`/`add_filter()`. A heavy constructor
 * at `init` 5 is both a per-request performance cost and a boot-order hazard.
 */

/**
 * Notification module composition root.
 */
final class Notification {

	use Hooker;

	/**
	 * Public contract version. Pro gates on the
	 * `HUBU_NOTIFICATION_API_VERSION` constant defined from this value.
	 */
	public const API_VERSION = '2.0.0';

	/**
	 * Default delivery-log retention, in days, before the recurring purge
	 * job deletes a row. Filterable through
	 * `hubu/notification/log_retention_days`.
	 */
	public const DEFAULT_LOG_RETENTION_DAYS = 60;

	/**
	 * The instantiated module, or null when the module never booted.
	 *
	 * Read ONLY by the `Notifier` facade. Nothing else may reach in here —
	 * consumers take their dependencies through the container or through
	 * `Notifier`.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Service container.
	 *
	 * @var Container
	 */
	private Container $container;

	/**
	 * True once the constructor finished wiring.
	 *
	 * @var bool
	 */
	private bool $ready = false;

	/**
	 * Constructor. Wiring only — see the class docblock on why nothing here
	 * may do real work.
	 */
	public function __construct() {
		defined( 'HUBU_NOTIFICATION_API_VERSION' ) || define( 'HUBU_NOTIFICATION_API_VERSION', self::API_VERSION );

		$this->container = new Container();

		// Published before hooks are registered so anything reacting to a
		// hook registered below can already resolve through Notifier.
		self::$instance = $this;

		$this->register_services();
		$this->register_hooks();

		$this->ready = true;

		$this->announce_initialized();
	}

	/**
	 * Fire the module's own "I am up" signal.
	 *
	 * Fired LAST in construction so a listener can safely call anything on
	 * the facade — `Notifier::is_ready()` is already true and every hook is
	 * already registered. Consumers that need to CONTRIBUTE at boot (a
	 * channel built from their own container, a template set) have
	 * `hubu/notification/channels` and `hubu/notification/templates`; this is
	 * for everything that just needs to know the module exists in this
	 * request.
	 *
	 * WRAPPED, and deliberately not relocated. This is the only action in the
	 * module that fires from a constructor, so a third-party listener that
	 * throws would otherwise abort the composition root mid-wiring. Two ways
	 * to fix that were on the table:
	 *
	 * - Move it to a hook callback. Rejected: it does not actually remove the
	 *   failure mode — an uncaught \Throwable in an `init` callback still
	 *   fatals the request, it just fatals it somewhere else — and moving it
	 *   onto `init` reintroduces the hazard this module has already been bitten
	 *   by twice (a callback registered on a hook that has already fired is
	 *   silently never called; see `register_schema_hook()`). Trading a
	 *   containable failure for a silent one is the wrong direction.
	 * - Wrap the dispatch. Taken: it removes the failure mode outright, keeps
	 *   the timing contract ("the module is up, right now, in this request"),
	 *   and is exactly the treatment `Channel_Registry::safe_register()`
	 *   already gives third-party code that misbehaves during boot.
	 *
	 * The swallow is never silent: it is reported on
	 * `hubu/notification/listener_error`, with the listener's message so
	 * whoever owns it can find it.
	 *
	 * ITEM 5: this used to be reported on `hubu/notification/registry_error`.
	 * Both cases are third-party misbehaviour, which is why they were merged —
	 * but they are not the same problem and a consumer cannot tell them apart
	 * from the payload. `registry_error` means "a contributed channel or
	 * template could not be registered", i.e. a capability is MISSING for the
	 * rest of the request; a boot listener that threw leaves the module fully
	 * assembled and every capability present. Someone watching for
	 * registration problems (to alert, to disable a channel, to fail a health
	 * check) was receiving boot-listener failures they cannot act on.
	 *
	 * PUBLIC SPI. See the module README's hook reference.
	 *
	 * @return void
	 */
	private function announce_initialized(): void {
		try {
			$this->do_action( 'notification/initialized', $this ); // Real tag: hubu/notification/initialized.
		} catch ( \Throwable $e ) {
			$this->do_action( // Real tag: hubu/notification/listener_error.
				'notification/listener_error',
				sprintf( 'A hubu/notification/initialized listener threw: %s', $e->getMessage() ),
				array(
					'hook'      => 'hubu/notification/initialized',
					'exception' => get_class( $e ),
				)
			);
		}
	}

	/**
	 * The booted module, or null when the module manager never loaded it.
	 *
	 * @return self|null
	 */
	public static function instance(): ?self {
		return self::$instance;
	}

	/**
	 * The module's service container.
	 *
	 * @return Container
	 */
	public function container(): Container {
		return $this->container;
	}

	/**
	 * Whether wiring completed.
	 *
	 * @return bool
	 */
	public function is_ready(): bool {
		return $this->ready;
	}

	// -----------------------------------------------------------------
	// Container.
	// -----------------------------------------------------------------

	/**
	 * Register every service factory. Services are registered under their
	 * INTERFACE id wherever one exists, so consumers depend on contracts;
	 * classes with no interface are registered under their concrete id.
	 *
	 * Every factory is lazy — `Container::get()` runs it once, on first use.
	 *
	 * @return void
	 */
	private function register_services(): void {
		// -- Domain-facing infrastructure, no collaborators. --

		$this->container->set(
			Template_Renderer_Interface::class,
			static fn (): Template_Renderer => new Template_Renderer()
		);

		$this->container->set(
			Template_Registry_Interface::class,
			static fn (): Template_Registry => new Template_Registry()
		);

		$this->container->set(
			Channel_Registry_Interface::class,
			static fn (): Channel_Registry => new Channel_Registry()
		);

		$this->container->set(
			Queue_Interface::class,
			// The optional callable argument is a TEST seam only (it resolves
			// whether \ActionScheduler is loaded); production passes nothing
			// so the real class_exists() check applies.
			static fn (): Action_Scheduler_Queue => new Action_Scheduler_Queue()
		);

		// No interface: concrete id.
		$this->container->set(
			Recipient_Resolver::class,
			static fn (): Recipient_Resolver => new Recipient_Resolver()
		);

		// No interface: concrete id. Its constructor reads $GLOBALS['wpdb'],
		// which is why it must stay behind a lazy factory rather than being
		// built in the composition root's constructor.
		$this->container->set(
			Notification_Table_Manager::class,
			static fn (): Notification_Table_Manager => new Notification_Table_Manager()
		);

		$this->container->set(
			Delivery_Log_Repository_Interface::class,
			static fn ( Container $c ): Delivery_Log_Repository => new Delivery_Log_Repository(
				$c->get( Notification_Table_Manager::class )
			)
		);

		// -- Built-in channel. --

		$this->container->set(
			Email_Channel::class,
			static fn ( Container $c ): Email_Channel => new Email_Channel(
				$c->get( Template_Renderer_Interface::class ),
				$c->get( Template_Registry_Interface::class ),
				$c->get( Recipient_Resolver::class )
			)
		);

		// -- Application. --

		// Each recipient's language (W-04). Dark on a single-language site.
		$this->container->set(
			Recipient_Language_Interface::class,
			static fn (): I18n_Recipient_Language => new I18n_Recipient_Language()
		);

		$this->container->set(
			Channel_Dispatcher::class,
			static fn ( Container $c ): Channel_Dispatcher => new Channel_Dispatcher(
				$c->get( Channel_Registry_Interface::class ),
				$c->get( Delivery_Log_Repository_Interface::class ),
				$c->get( Queue_Interface::class ),
				$c->get( Recipient_Language_Interface::class )
			)
		);

		$this->container->set(
			Notification_Service::class,
			static fn ( Container $c ): Notification_Service => new Notification_Service(
				$c->get( Channel_Dispatcher::class ),
				$c->get( Queue_Interface::class ),
				$c->get( Delivery_Log_Repository_Interface::class ),
				$c->get( Channel_Registry_Interface::class ),
				$c->get( Recipient_Language_Interface::class )
			)
		);

		// -- Admin. --

		$this->container->set(
			Admin::class,
			static fn ( Container $c ): Admin => new Admin(
				$c->get( Template_Registry_Interface::class )
			)
		);
	}

	// -----------------------------------------------------------------
	// Hooks. Every hook this module owns is registered here (Admin is the
	// single exception — it registers its own admin_init callback, and only
	// because this class calls register() on it).
	// -----------------------------------------------------------------

	/**
	 * Register all hooks.
	 *
	 * @return void
	 */
	private function register_hooks(): void {
		$this->register_schema_hook();

		// `init` 20, after Pro's modules contribute their channel filter at
		// `init` 5. Same priority, registration order preserved: channels
		// boot before the purge job is (re)scheduled.
		$this->action( 'init', 'boot_channels', 20 );
		$this->action( 'init', 'ensure_recurring_purge', 20 );

		// Multisite blog deletion (guide R3.17). Real WP tag — Hooker::filter()
		// does not prefix.
		$this->filter( 'wpmu_drop_tables', 'on_drop_tables' );

		// Real WP tag. Template defaults are gettext strings evaluated once per
		// collection, so a send wrapped in switch_to_locale() would otherwise
		// keep the first locale's subjects and bodies.
		$this->action( 'change_locale', 'refresh_templates' );

		// Under Polylang core's switch is a no-op (its locale filter already
		// claims the target), so change_locale never fires; the language layer
		// announces its own text-domain reload instead. Phase 0 test 0.4.
		$this->action( \Hubu\Core\I18n\I18n_Hooks::INTERNAL_RELOAD_TEXTDOMAINS, 'refresh_templates' );

		// Which of this module's settings are translatable texts (every
		// template's subject and body, the email view's brand, signature and
		// footer). Read lazily by the multilingual layer.
		$this->filter( \Hubu\Core\I18n\I18n_Hooks::SETTINGS, 'declare_translatables' );

		$this->register_queue_handlers();

		if ( is_admin() ) {
			// Admin registers its own `admin_init` → register_settings().
			$this->container->get( Admin::class )->register();
		}
	}

	/**
	 * Register the schema-version gate.
	 *
	 * The plan called for `plugins_loaded` 10. That hook has ALREADY FIRED by
	 * the time this class is constructed — the module manager builds modules
	 * on `init` 5, and `init` runs after `plugins_loaded` — so registering it
	 * unconditionally would produce a callback that is silently never called.
	 * That is precisely the bug class this refactor exists to remove, so the
	 * registration is conditional: `plugins_loaded` when it genuinely has not
	 * run yet (a future caller constructing this module earlier), otherwise
	 * `init` 15, which is still ahead of the `init` 20 callbacks that use the
	 * table.
	 *
	 * @return void
	 */
	private function register_schema_hook(): void {
		if ( did_action( 'plugins_loaded' ) ) {
			$this->action( 'init', 'maybe_install_schema', 15 );

			return;
		}

		$this->action( 'plugins_loaded', 'maybe_install_schema', 10 );
	}

	/**
	 * Register the Action Scheduler job handlers.
	 *
	 * These tags are FULLY-QUALIFIED literals — `Hooker::action()` passes the
	 * tag through to `add_action()` untouched (unlike `do_action()`/
	 * `do_filter()`, which prepend `hubu/`), so the constants below are the
	 * complete tag. They are read from `Action_Scheduler_Queue` rather than
	 * retyped: the queue schedules against those same constants, and a tag
	 * that drifts apart from the scheduler's produces a handler that is
	 * silently never called.
	 *
	 * @return void
	 */
	private function register_queue_handlers(): void {
		$this->action( Action_Scheduler_Queue::HOOK_PROCESS, 'handle_process_queued', 10, 1 );
		$this->action( Action_Scheduler_Queue::HOOK_BATCH, 'handle_process_batch', 10, 1 );
		$this->action( Action_Scheduler_Queue::HOOK_RETRY, 'handle_retry_delivery', 10, 5 );
		$this->action( Action_Scheduler_Queue::HOOK_PURGE, 'handle_purge_log', 10, 0 );
	}

	// -----------------------------------------------------------------
	// Hook callbacks. Thin — each resolves one service and delegates.
	// -----------------------------------------------------------------

	/**
	 * Install or upgrade the delivery-log table when the stored schema
	 * version is behind. Idempotent and self-gating.
	 *
	 * @return void
	 */
	public function maybe_install_schema(): void {
		$this->container->get( Notification_Table_Manager::class )->maybe_install();
	}

	/**
	 * Register the built-in channel(s), then run discovery.
	 *
	 * Built-ins are registered BY THE COMPOSITION ROOT, explicitly, before
	 * discovery — never by the registry itself. Two reasons:
	 *
	 * 1. `Email_Channel` has three required constructor arguments, so the
	 *    registry's argument-less `new $class()` discovery cannot build it.
	 *    Only the container knows how to assemble it.
	 * 2. Registering first means a third-party channel arriving through the
	 *    `hubu/notification/channels` filter and claiming the id `email`
	 *    loses to the built-in: `Channel_Registry::register()` rejects the
	 *    later duplicate rather than overwriting the earlier one.
	 *
	 * @return void
	 */
	public function boot_channels(): void {
		$channels = $this->container->get( Channel_Registry_Interface::class );

		$channels->register( $this->container->get( Email_Channel::class ) );
		$channels->discover();
	}

	/**
	 * `hubu/i18n/settings`: declare every template's subject and body, and
	 * the email view's own texts, as translatable.
	 *
	 * Defaults are read through the registry, which re-collects on every
	 * language switch, so an untouched default follows gettext into each
	 * language (spec R1).
	 *
	 * @param mixed $map Declarations so far.
	 * @return array
	 */
	public function declare_translatables( $map ): array {
		$map         = is_array( $map ) ? $map : array();
		$registry    = $this->container->get( Template_Registry_Interface::class );
		$definitions = $registry->all();

		// Asked while the templates are still being collected (a module read
		// a setting while declaring its template): this list is partial, so
		// the multilingual layer must not remember it.
		if ( method_exists( $registry, 'is_collecting' ) && $registry->is_collecting() ) {
			$map[ \Hubu\Core\I18n\Setting_Class_Registry::INCOMPLETE ] = true;
		}

		foreach ( $definitions as $definition ) {
			$id      = $definition->id();
			$section = 'notification_templates_' . $definition->section();

			$map['hubu_options'][ $definition->body_setting_key() ] = array(
				'class'   => 'varies',
				'section' => $section,
				'type'    => Template_Definition::FORMAT_HTML === $definition->format() ? 'html' : 'textarea',
				/* translators: %s: template name. */
				'label'   => sprintf( __( '%s · Body', 'hubu-panel' ), $definition->label() ),
				'default' => static function () use ( $registry, $id ): string {
					$current = $registry->get( $id );
					return null === $current ? '' : $current->default_body();
				},
				// Older releases' default bodies, which the settings screen
				// saved verbatim (see Template_Registry::body()).
				'legacy'  => (array) $definition->meta( Template_Registry::META_LEGACY_BODIES, array() ),
			);

			$subject_key = $definition->subject_setting_key();

			if ( null !== $subject_key ) {
				$map['hubu_options'][ $subject_key ] = array(
					'class'   => 'varies',
					'section' => $section,
					'type'    => 'text',
					/* translators: %s: template name. */
					'label'   => sprintf( __( '%s · Subject', 'hubu-panel' ), $definition->label() ),
					'default' => static function () use ( $registry, $id ): string {
						$current = $registry->get( $id );
						return null === $current ? '' : (string) $current->default_subject();
					},
				);
			}
		}

		foreach ( array(
			'notification_email_brand_name' => array( 'text', __( 'Brand name', 'hubu-panel' ) ),
			'notification_email_signature'  => array( 'html', __( 'Signature', 'hubu-panel' ) ),
			'notification_email_footer'     => array( 'html', __( 'Footer text', 'hubu-panel' ) ),
		) as $key => $spec ) {
			$map['hubu_options'][ $key ] = array(
				'class'   => 'varies',
				'section' => 'email_graphic',
				'type'    => $spec[0],
				'label'   => $spec[1],
			);
		}

		$map['hubu_options']['notification_sender_name'] = array(
			'class'   => 'varies',
			'section' => 'email_config',
			'type'    => 'text',
			'label'   => __( 'Sender name', 'hubu-panel' ),
		);

		foreach ( array(
			'notification_sender_email' => __( 'Sender email', 'hubu-panel' ),
			'notification_reply_to'     => __( 'Reply-to address', 'hubu-panel' ),
		) as $key => $label ) {
			$map['hubu_options'][ $key ] = array(
				'class'   => 'shared',
				'section' => 'email_config',
				'label'   => $label,
			);
		}

		return $map;
	}

	/**
	 * Drop the collected template definitions when the locale changes.
	 *
	 * Modules declare their templates with translated default subjects and
	 * bodies, and the registry latches that set once `init` has fired. A
	 * delivery rendered inside `switch_to_locale()` /
	 * `switch_to_user_locale()` (the recipient's language) would otherwise read
	 * the defaults in whichever locale first collected them. Refreshing makes
	 * the next read re-collect under the new locale; restoring the locale
	 * fires `change_locale` again, so the request's own locale comes back too.
	 *
	 * Only a registry that offers `refresh()` is reset: the interface does not
	 * declare it, and a replacement registry keeps its own behaviour. Resolving
	 * the built-in registry is cheap: it collects nothing until first read.
	 *
	 * @return void
	 */
	public function refresh_templates(): void {
		$registry = $this->container->get( Template_Registry_Interface::class );

		if ( method_exists( $registry, 'refresh' ) ) {
			$registry->refresh();
		}
	}

	/**
	 * Keep the daily delivery-log purge job scheduled. No-op when Action
	 * Scheduler is unavailable or a run is already pending.
	 *
	 * @return void
	 */
	public function ensure_recurring_purge(): void {
		$this->container->get( Queue_Interface::class )->ensure_recurring_purge();
	}

	/**
	 * Append the delivery-log table to the set dropped with a deleted
	 * multisite blog.
	 *
	 * @param array<int,string> $tables Tables already queued for deletion.
	 * @return array<int,string>
	 */
	public function on_drop_tables( $tables ): array {
		return $this->container->get( Notification_Table_Manager::class )->on_delete_blog( (array) $tables );
	}

	/**
	 * Action Scheduler: send one queued notification.
	 *
	 * @param array<string,mixed> $payload Serialized Notification_Data.
	 * @return void
	 */
	public function handle_process_queued( $payload ): void {
		$this->container->get( Notification_Service::class )->process_queued( (array) $payload );
	}

	/**
	 * Action Scheduler: send one batch of a queued fan-out.
	 *
	 * @param array<string,mixed> $payload Serialized Notification_Data for this batch's recipients.
	 * @return void
	 */
	public function handle_process_batch( $payload ): void {
		$this->container->get( Notification_Service::class )->process_batch( (array) $payload );
	}

	/**
	 * Action Scheduler: re-attempt one failed delivery.
	 *
	 * The action carries a reference to the payload, not the payload
	 * (`Retry_Payload_Vault`, security audit FP-03); one scheduled before
	 * 1.3.1 still carries the payload itself, and is sent as it was. A
	 * payload that expired before Action Scheduler ran the retry ends the
	 * delivery as failed rather than leaving it `retrying` for ever.
	 *
	 * @param int                 $log_id            Delivery-log row being retried.
	 * @param array<string,mixed> $payload           Payload reference (or, from before 1.3.1, the serialized Notification_Data).
	 * @param string              $channel_id        Channel to retry on.
	 * @param string              $recipient_storage Serialized recipient.
	 * @param int                 $attempt           Attempt number this retry represents.
	 * @return void
	 */
	public function handle_retry_delivery( $log_id, $payload, $channel_id, $recipient_storage, $attempt ): void {
		$opened = ( new Retry_Payload_Vault() )->open( (array) $payload );

		if ( null === $opened ) {
			$this->do_action( 'notification/log_error', 'A retry payload expired before the retry ran.', array( 'log_id' => (int) $log_id ) ); // Real tag: hubu/notification/log_error. INTERNAL SPI — see README.
			$this->container->get( Delivery_Log_Repository_Interface::class )->mark( (int) $log_id, Delivery_Record::STATUS_FAILED, array( 'error_code' => 'retry_payload_expired' ) );

			return;
		}

		$this->container->get( Notification_Service::class )->process_retry(
			(int) $log_id,
			$opened,
			(string) $channel_id,
			(string) $recipient_storage,
			(int) $attempt
		);
	}

	/**
	 * Action Scheduler: delete delivery-log rows past the retention window.
	 *
	 * A retention value below 1 is discarded rather than passed on —
	 * `purge_older_than()` rejects it with an InvalidArgumentException, and a
	 * misconfigured filter must not turn the recurring job into a permanently
	 * failing action.
	 *
	 * A storage failure IS allowed to propagate: Action Scheduler records the
	 * action as failed, which is the right place for that signal to surface.
	 *
	 * @return void
	 */
	public function handle_purge_log(): void {
		/**
		 * Filter how many days of delivery-log history to keep.
		 *
		 * @since 1.0.0
		 *
		 * @param int $days Retention window in days.
		 */
		$days = (int) apply_filters( 'hubu/notification/log_retention_days', self::DEFAULT_LOG_RETENTION_DAYS );

		if ( $days < 1 ) {
			$days = self::DEFAULT_LOG_RETENTION_DAYS;
		}

		$this->container->get( Delivery_Log_Repository_Interface::class )->purge_older_than( $days );

		// Retry payloads whose retry never ran (FP-03).
		( new Retry_Payload_Vault() )->sweep();
	}
}

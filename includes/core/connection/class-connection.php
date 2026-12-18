<?php
/**
 * Connection — linking this site to a hubu.pro account.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Connection
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core\Connection;

use Hubu\Helper;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * The hook layer and the small public API of the connection.
 *
 * Nothing here talks to hubu.pro until an administrator presses Connect; from
 * then on the site reports once a day, and stops the moment it is
 * disconnected. The work is in {@see Connection_Flow}.
 *
 * Hubu Pro takes part through three actions and two filters, all under
 * `hubu/connection/`, so this class never names it:
 *
 * - `connected`         (array $connection) a connection was made.
 * - `license_code`      (string $code, string $license_id) the customer agreed
 *                       to use a licence on this site and a one-time code is
 *                       ready. It is passed on, not kept.
 * - `disconnected`      () the connection ended, for any reason.
 * - `accepts_license`   (bool) filter: can this site use a licence?
 * - `plan`              (string) filter: the licence's plan, for display.
 */
final class Connection {

	use Hooker;

	/**
	 * Admin-post actions, which are also their nonce actions.
	 */
	public const START      = 'hubu_connect_start';
	public const DISCONNECT = 'hubu_connect_disconnect';
	public const SYNC       = 'hubu_connect_sync';

	/**
	 * The daily report.
	 */
	public const CRON = 'hubu/connection/sync';

	/**
	 * Query argument that marks the customer's return from hubu.pro.
	 */
	public const RETURN_ARG = 'hubu_connect_return';

	/**
	 * Connection record.
	 *
	 * @var Connection_Store
	 */
	private Connection_Store $store;

	/**
	 * Connect, report, disconnect. Built on first use, so the store's address is
	 * read after every plugin has had its say on it, not at boot.
	 *
	 * @var Connection_Flow|null
	 */
	private ?Connection_Flow $flow;

	/**
	 * Hook the connection into WordPress.
	 *
	 * @param Connection_Store|null $store Connection record.
	 * @param Connection_Flow|null  $flow  Connect, report, disconnect.
	 */
	public function __construct( ?Connection_Store $store = null, ?Connection_Flow $flow = null ) {
		$this->store = $store ?? new Connection_Store();
		$this->flow  = $flow;

		$this->action( 'admin_post_' . self::START, 'start' );
		$this->action( 'admin_post_' . self::DISCONNECT, 'leave' );
		$this->action( 'admin_post_' . self::SYNC, 'resync' );
		$this->action( 'admin_init', 'maybe_finish' );
		$this->action( self::CRON, 'report' );
	}

	/**
	 * The flow, built when first needed.
	 *
	 * @return Connection_Flow
	 */
	private function flow(): Connection_Flow {
		if ( null === $this->flow ) {
			$this->flow = new Connection_Flow( $this->store, new Store_Client( self::store_url() ), self::store_url() );
		}

		return $this->flow;
	}

	/**
	 * The store's address. Overridable for development and staging.
	 *
	 * Must be https: the connection token and the PKCE verifier travel to it.
	 * Plain http is accepted only on a site whose environment type is `local`
	 * or `development`; anything else falls back to the real store (security
	 * audit FA-19).
	 *
	 * @return string
	 */
	public static function store_url(): string {
		$default = 'https://hubu.pro';
		$url     = defined( 'HUBU_CONNECT_URL' ) ? (string) HUBU_CONNECT_URL : $default;

		/**
		 * Filter the address of the store this site connects to.
		 *
		 * @since 1.0.0
		 *
		 * @param string $url Address without a trailing slash.
		 */
		$url = untrailingslashit( (string) apply_filters( 'hubu/connection/store_url', $url ) );

		return self::is_allowed_store_url( $url ) ? $url : $default;
	}

	/**
	 * Whether a store address may be used: https, or http on a development site.
	 *
	 * @param string $url Store address.
	 * @return bool
	 */
	public static function is_allowed_store_url( string $url ): bool {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = (string) wp_parse_url( $url, PHP_URL_HOST );

		if ( '' === $host ) {
			return false;
		}

		if ( 'https' === $scheme ) {
			return true;
		}

		return 'http' === $scheme && in_array( wp_get_environment_type(), array( 'local', 'development' ), true );
	}

	/**
	 * Whether the site is connected.
	 *
	 * @return bool
	 */
	public function is_connected(): bool {
		return null !== $this->store->get();
	}

	/**
	 * The connection, without its token.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get(): ?array {
		$connection = $this->store->get();

		if ( null === $connection ) {
			return null;
		}

		unset( $connection['token'] );

		return $connection;
	}

	/**
	 * The bearer token, for the code that signs requests to hubu.pro.
	 *
	 * @return string Empty when not connected.
	 */
	public function token(): string {
		$connection = $this->store->get();

		return null === $connection ? '' : (string) $connection['token'];
	}

	/**
	 * The licence's plan, if a licence is active; empty otherwise.
	 *
	 * @return string
	 */
	public function plan(): string {
		return (string) apply_filters( 'hubu/connection/plan', '' );
	}

	/**
	 * Where the Connect button goes.
	 *
	 * @return string
	 */
	public function start_url(): string {
		return $this->action_url( self::START );
	}

	/**
	 * Where the Disconnect button goes.
	 *
	 * @return string
	 */
	public function disconnect_url(): string {
		return $this->action_url( self::DISCONNECT );
	}

	/**
	 * Where the Sync now button goes.
	 *
	 * @return string
	 */
	public function sync_url(): string {
		return $this->action_url( self::SYNC );
	}

	/**
	 * Leave, as the deactivation and the legacy account screens ask.
	 *
	 * @return void
	 */
	public function disconnect_site(): void {
		$was_connected = $this->is_connected();

		$this->flow()->disconnect();

		if ( $was_connected ) {
			$this->ended();
		}
	}

	/**
	 * Send the administrator to hubu.pro to confirm.
	 *
	 * @return void
	 */
	public function start(): void {
		$this->authorise( self::START );

		/**
		 * Filter whether this site can use a licence.
		 *
		 * Hubu Pro says yes. Without it the store offers no licence, so no seat
		 * is ever reserved for a plugin that cannot use it.
		 *
		 * @since 1.0.0
		 *
		 * @param bool $accepts Default false.
		 */
		$accepts = (bool) apply_filters( 'hubu/connection/accepts_license', false );
		$return  = add_query_arg( self::RETURN_ARG, '1', $this->screen_url() );

		// Leaving the site for hubu.pro's own screen, which wp_safe_redirect() would refuse. The
		// address is built from the store setting and this site's own URLs, never from the request.
		wp_redirect( $this->flow()->authorize_url( $return, $accepts ) ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- See above.
		exit;
	}

	/**
	 * Finish when the customer comes back from hubu.pro.
	 *
	 * @return void
	 */
	public function maybe_finish(): void {
		// The state that comes back with the code is the CSRF check, not a nonce: the request
		// is a redirect from another site. Connection_Flow::complete() refuses any other state.
		if ( ! isset( $_GET[ self::RETURN_ARG ] ) || ! current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above.
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- See above.
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$result = $this->flow()->complete( $code, $state );

		if ( 'connected' === $result['status'] ) {
			$this->connected( $result['license'] );
		} else {
			Helper::add_notification( $this->failure_message( $result['status'] ), array( 'type' => 'error' ) );
		}

		wp_safe_redirect( $this->screen_url() );
		exit;
	}

	/**
	 * Disconnect, from the button.
	 *
	 * @return void
	 */
	public function leave(): void {
		$this->authorise( self::DISCONNECT );
		$this->disconnect_site();

		Helper::add_notification( __( 'Your site was disconnected from Hubu.', 'hubu-panel' ), array( 'type' => 'success' ) );
		wp_safe_redirect( $this->screen_url() );
		exit;
	}

	/**
	 * Report now, from the button.
	 *
	 * @return void
	 */
	public function resync(): void {
		$this->authorise( self::SYNC );
		$this->notify_sync( $this->report() );

		wp_safe_redirect( $this->screen_url() );
		exit;
	}

	/**
	 * Report the site; also the daily event.
	 *
	 * @return string The outcome, see {@see Connection_Flow::sync()}.
	 */
	public function report(): string {
		$outcome = $this->flow()->sync();

		if ( 'revoked' === $outcome ) {
			$this->ended();
		}

		return $outcome;
	}

	/**
	 * Record a made connection and let Hubu Pro know.
	 *
	 * @param array<string, string> $license What the store said about the licence.
	 * @return void
	 */
	private function connected( array $license ): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::CRON );
		}

		/**
		 * Fires when the site has been connected.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, mixed> $connection The connection, without its token.
		 */
		do_action( 'hubu/connection/connected', $this->get() );

		Helper::add_notification(
			sprintf(
				/* translators: %s: the Hubu account's email address. */
				__( 'Your site is connected to the Hubu account %s.', 'hubu-panel' ),
				(string) ( $this->get()['email'] ?? '' )
			),
			array( 'type' => 'success' )
		);

		if ( 'ready' === ( $license['state'] ?? '' ) ) {
			/**
			 * Fires with a one-time licence code the customer agreed to use here.
			 *
			 * The code is short-lived and single-use. Whoever takes it must use
			 * it at once and must not store or log it.
			 *
			 * @since 1.0.0
			 *
			 * @param string $code       One-time code.
			 * @param string $license_id The licence it belongs to.
			 */
			do_action( 'hubu/connection/license_code', $license['code'] ?? '', $license['license_id'] ?? '' );
		} elseif ( 'error' === ( $license['state'] ?? '' ) ) {
			Helper::add_notification( $this->license_message( $license['error'] ?? '' ), array( 'type' => 'warning' ) );
		}
	}

	/**
	 * The connection is over, whoever ended it.
	 *
	 * @return void
	 */
	private function ended(): void {
		wp_clear_scheduled_hook( self::CRON );

		/**
		 * Fires when the connection has ended: disconnected, revoked or removed.
		 *
		 * @since 1.0.0
		 */
		do_action( 'hubu/connection/disconnected' );
	}

	/**
	 * Say what a manual report found.
	 *
	 * @param string $outcome See {@see Connection_Flow::sync()}.
	 * @return void
	 */
	private function notify_sync( string $outcome ): void {
		$messages = array(
			'ok'          => array( 'success', __( 'Your site was synced with Hubu.', 'hubu-panel' ) ),
			'revoked'     => array( 'warning', __( 'This site was disconnected from your Hubu account. Connect it again to continue.', 'hubu-panel' ) ),
			'reconnect'   => array( 'warning', __( 'This site\'s address changed since it was connected. Connect it again to update the account.', 'hubu-panel' ) ),
			'throttled'   => array( 'warning', __( 'Hubu was contacted a moment ago. Try again in a few seconds.', 'hubu-panel' ) ),
			'unreachable' => array( 'error', __( 'Hubu could not be reached. Try again later.', 'hubu-panel' ) ),
		);

		if ( isset( $messages[ $outcome ] ) ) {
			Helper::add_notification( $messages[ $outcome ][1], array( 'type' => $messages[ $outcome ][0] ) );
		}
	}

	/**
	 * Why a connection was refused, for the administrator.
	 *
	 * @param string $status Failure from {@see Connection_Flow::complete()}.
	 * @return string
	 */
	private function failure_message( string $status ): string {
		$messages = array(
			'unreachable'      => __( 'Hubu could not be reached, so the site was not connected. Try again later.', 'hubu-panel' ),
			'connection_limit' => __( 'Your Hubu account has reached its limit of connected sites. Disconnect one from your account first.', 'hubu-panel' ),
			'invalid_return'   => __( 'The connection did not start from this site, so it was refused. Please start again.', 'hubu-panel' ),
		);

		return $messages[ $status ] ?? __( 'The site could not be connected. Please try again.', 'hubu-panel' );
	}

	/**
	 * Why a licence was not activated, for the administrator.
	 *
	 * @param string $error Reason from the store.
	 * @return string
	 */
	private function license_message( string $error ): string {
		$messages = array(
			'site_limit_reached'  => __( 'Every site on that licence is already in use, so it was not activated. Free a site in your Hubu account and connect again.', 'hubu-panel' ),
			'license_not_active'  => __( 'That licence is not active, so it was not activated.', 'hubu-panel' ),
			'no_license'          => __( 'No active licence was found on your account, so none was activated.', 'hubu-panel' ),
			'rate_limited'        => __( 'Licences could not be checked just now. Connect again in a few minutes to activate one.', 'hubu-panel' ),
			'license_unavailable' => __( 'Licences could not be checked just now. Connect again in a few minutes to activate one.', 'hubu-panel' ),
		);

		return __( 'The site is connected, but', 'hubu-panel' ) . ' ' . lcfirst( $messages[ $error ] ?? $messages['license_unavailable'] );
	}

	/**
	 * Refuse anyone who may not do this: capability, then nonce.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	private function authorise( string $action ): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'hubu-panel' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( $action );
	}

	/**
	 * An admin-post URL with its nonce.
	 *
	 * @param string $action Admin-post action.
	 * @return string
	 */
	private function action_url( string $action ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . $action ), $action );
	}

	/**
	 * The screen the connection is managed from.
	 *
	 * @return string
	 */
	private function screen_url(): string {
		return Helper::get_admin_url( '', array( 'view' => 'activation' ) );
	}
}

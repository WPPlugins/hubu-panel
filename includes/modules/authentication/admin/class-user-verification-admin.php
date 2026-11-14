<?php
/**
 * User_Verification_Admin — whether an account's email and phone are
 * verified, shown and corrected on the wp-admin user screens.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Admin;

use Hubu\Core\Identity\Identity_Hooks;
use Hubu\Core\Identity\Identity_Verification;
use Hubu\Logger;
use Hubu\Traits\Hooker;
use WP_User;

defined( 'ABSPATH' ) || exit;

/*
 * Two screens, one rule set. On the profile and user-edit screens each
 * identifier gets a badge and, for someone allowed to vouch for it, one
 * checkbox; on the Users list a "Verified" column and three bulk actions.
 *
 * WHY A SECTION OF ITS OWN rather than badges injected into core's email row
 * by script: core prints that row and offers no hook inside it, so the only
 * way in is moving DOM nodes after load, which breaks without JavaScript and
 * whenever core changes its markup. A server-rendered section sits on the
 * hooks core does publish and reads the same with or without scripts.
 *
 * WHO MAY VOUCH. `edit_users` by default (filter
 * `hubu/identity/manage_capability`), plus `edit_user` for that account,
 * and NEVER for one's own account — the same line `account_status` draws.
 * An account verifying itself would make the record mean nothing.
 *
 * Nothing here writes meta. Every change goes through
 * `Identity_Verification`, so this screen cannot record a shape the service
 * would not, and value binding still applies: saving a CHANGED address
 * without ticking the box leaves it unverified with no code here to say so.
 */

/**
 * The verification section, column and bulk actions.
 */
class User_Verification_Admin {

	use Hooker;

	/**
	 * Request key the profile section posts under.
	 */
	private const INPUT = 'hubu_identity';

	/**
	 * Nonce action and field of the profile section. Separate from
	 * `User_Profile_Fields`' so neither gate can admit the other's payload.
	 */
	private const NONCE_ACTION = 'hubu_identity_verification';

	/**
	 * The nonce field name.
	 */
	private const NONCE_FIELD = '_hubu_identity_nonce';

	/**
	 * What the profile checkbox asks for.
	 */
	private const DO_VERIFY = 'verify';

	/**
	 * What the profile checkbox asks for when the identifier is verified.
	 */
	private const DO_REVOKE = 'revoke';

	/**
	 * The Users-list column id.
	 */
	public const COLUMN = 'hubu_verified';

	/**
	 * Bulk action: mark each account's email verified.
	 */
	public const BULK_VERIFY_EMAIL = 'hubu_verify_email';

	/**
	 * Bulk action: mark each account's phone verified.
	 */
	public const BULK_VERIFY_PHONE = 'hubu_verify_phone';

	/**
	 * Bulk action: remove both records.
	 */
	public const BULK_REVOKE = 'hubu_revoke_verification';

	/**
	 * Query args carrying a bulk result back to the list for its notice.
	 */
	private const RESULT_ARGS = array( 'hubu_identity_action', 'hubu_identity_done', 'hubu_identity_skipped' );

	/**
	 * Constructor.
	 *
	 * @param Identity_Verification $verification The one reader and writer of the records.
	 */
	public function __construct( private Identity_Verification $verification ) {
		$this->setup_hooks();
	}

	/**
	 * Register the hooks.
	 *
	 * The save runs on `profile_update` at 20, after `User_Profile_Fields`
	 * (10) has written a new phone number, so ticking "Mark as verified"
	 * beside a number just typed vouches for that number, not the old one.
	 *
	 * @return void
	 */
	private function setup_hooks(): void {
		$this->action( 'hubu/auth/profile_fields_rows', 'render_rows' );
		$this->action( 'profile_update', 'persist', 20 );

		$this->filter( 'manage_users_columns', 'add_column' );
		$this->filter( 'manage_users_custom_column', 'render_column', 10, 3 );
		$this->filter( 'bulk_actions-users', 'add_bulk_actions' );
		$this->filter( 'handle_bulk_actions-users', 'handle_bulk_action', 10, 3 );
		$this->filter( 'removable_query_args', 'removable_query_args' );
		$this->action( 'admin_notices', 'bulk_notice' );

		$this->action( 'admin_enqueue_scripts', 'enqueue' );
	}

	// -- Who ------------------------------------------------------------------

	/**
	 * Whether the current user may change this account's records.
	 *
	 * @param int $user_id The account.
	 * @return bool
	 */
	public function can_manage( int $user_id ): bool {
		return $user_id > 0
			&& get_current_user_id() !== $user_id
			&& current_user_can( $this->capability() )
			&& current_user_can( 'edit_user', $user_id );
	}

	/**
	 * The capability the controls require.
	 *
	 * @return string
	 */
	private function capability(): string {
		/**
		 * Filter the capability the verification controls require.
		 *
		 * @since 1.2.0
		 *
		 * @param string $capability Default `edit_users`.
		 */
		$capability = Identity_Hooks::filter( Identity_Hooks::MANAGE_CAPABILITY, 'edit_users' );

		return is_string( $capability ) && '' !== $capability ? $capability : 'edit_users';
	}

	// -- Profile screens ------------------------------------------------------

	/**
	 * Render the verification rows inside the Hubu section of the profile.
	 *
	 * Rows, not a section: the profile fields class owns the "Hubu" heading and
	 * table and fires `hubu/auth/profile_fields_rows` inside it.
	 *
	 * @param mixed $user_id The account being shown, 0 on the add-new-user screen.
	 * @return void
	 */
	public function render_rows( $user_id ): void {
		$user_id = (int) $user_id;

		// Anyone who reaches the screen may see the state of an account they
		// are looking at; only the controls are restricted.
		if ( $user_id <= 0 || ( get_current_user_id() !== $user_id && ! current_user_can( 'edit_user', $user_id ) ) ) {
			return;
		}

		$status = $this->verification->status( $user_id );
		$manage = $this->can_manage( $user_id );

		foreach ( $status as $channel => $state ) {
			printf( '<tr><th scope="row">%s</th><td>', esc_html( $this->verification_label( $channel ) ) );

			if ( $manage && 'email' === $channel ) {
				wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );
			}

			echo $this->badge( $channel, $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes every part.

			if ( $manage && null !== $state['value'] ) {
				$this->render_control( $channel, $state['verified'] );
			}

			echo '</td></tr>';
		}
	}

	/**
	 * Row label: names the thing being verified, so it reads on its own in a
	 * table whose other rows are unrelated Hubu fields.
	 *
	 * @param string $channel Channel.
	 * @return string
	 */
	private function verification_label( string $channel ): string {
		return sprintf(
			/* translators: %s: "Email" or "Phone number". */
			__( '%s verification', 'hubu-panel' ),
			$this->channel_label( $channel )
		);
	}

	/**
	 * The one checkbox per identifier: verify it, or remove the verification.
	 *
	 * @param string $channel  Channel.
	 * @param bool   $verified Whether it is verified now.
	 * @return void
	 */
	private function render_control( string $channel, bool $verified ): void {
		printf(
			'<label class="hubu-identity-control"><input type="checkbox" name="%s" value="%s" /> %s</label>',
			esc_attr( sprintf( '%s[%s]', self::INPUT, $channel ) ),
			esc_attr( $verified ? self::DO_REVOKE : self::DO_VERIFY ),
			esc_html( $verified ? __( 'Remove verification', 'hubu-panel' ) : __( 'Mark as verified', 'hubu-panel' ) )
		);
	}

	/**
	 * Apply the profile section's checkboxes.
	 *
	 * @param mixed $user_id The account.
	 * @return void
	 */
	public function persist( $user_id ): void {
		$user_id = (int) $user_id;

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified on the next line, before the payload is read.
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) || ! $this->can_manage( $user_id ) ) {
			return;
		}

		$requested = isset( $_POST[ self::INPUT ] ) && is_array( $_POST[ self::INPUT ] )
			? map_deep( wp_unslash( $_POST[ self::INPUT ] ), 'sanitize_key' )
			: array();

		foreach ( Identity_Verification::channels() as $channel ) {
			$wanted = $requested[ $channel ] ?? '';

			if ( self::DO_VERIFY === $wanted ) {
				$this->verify( $user_id, $channel );
			} elseif ( self::DO_REVOKE === $wanted ) {
				$this->revoke( $user_id, $channel );
			}
		}
	}

	// -- Users list -----------------------------------------------------------

	/**
	 * Add the "Verified" column.
	 *
	 * @param mixed $columns Column id => label.
	 * @return array<string, string>
	 */
	public function add_column( $columns ): array {
		$columns                 = is_array( $columns ) ? $columns : array();
		$columns[ self::COLUMN ] = __( 'Verified', 'hubu-panel' );

		return $columns;
	}

	/**
	 * Render the column: one compact badge per identifier.
	 *
	 * @param mixed $output  What earlier filters rendered.
	 * @param mixed $column  Column id.
	 * @param mixed $user_id The row's account.
	 * @return string
	 */
	public function render_column( $output, $column, $user_id ): string {
		if ( self::COLUMN !== $column ) {
			return (string) $output;
		}

		$badges = '';

		foreach ( $this->verification->status( (int) $user_id ) as $channel => $state ) {
			$badges .= $this->badge( $channel, $state, true );
		}

		return $badges;
	}

	/**
	 * Offer the three bulk actions to whoever may use them.
	 *
	 * @param mixed $actions Action id => label.
	 * @return array<string, string>
	 */
	public function add_bulk_actions( $actions ): array {
		$actions = is_array( $actions ) ? $actions : array();

		if ( ! current_user_can( $this->capability() ) ) {
			return $actions;
		}

		$actions[ self::BULK_VERIFY_EMAIL ] = __( 'Mark email verified', 'hubu-panel' );
		$actions[ self::BULK_VERIFY_PHONE ] = __( 'Mark phone verified', 'hubu-panel' );
		$actions[ self::BULK_REVOKE ]       = __( 'Remove verification', 'hubu-panel' );

		return $actions;
	}

	/**
	 * Apply a bulk action and carry the counts back to the list.
	 *
	 * An account is SKIPPED, not failed, when it lacks the identifier, is
	 * already in the requested state, or is not the current user's to change
	 * (their own account included). Already-verified accounts are skipped
	 * rather than re-marked so a bulk pass never overwrites how an address
	 * was proved — a code — with "administrator".
	 *
	 * @param mixed $sendback Where core redirects afterwards.
	 * @param mixed $action   The chosen action.
	 * @param mixed $user_ids The ticked accounts.
	 * @return string
	 */
	public function handle_bulk_action( $sendback, $action, $user_ids ): string {
		$sendback = (string) $sendback;

		if ( ! in_array( $action, array( self::BULK_VERIFY_EMAIL, self::BULK_VERIFY_PHONE, self::BULK_REVOKE ), true ) ) {
			return $sendback;
		}

		// The list table's own nonce. Core checks it for its built-in actions
		// only, so a custom one checks it itself.
		check_admin_referer( 'bulk-users' );

		if ( ! current_user_can( $this->capability() ) ) {
			return $sendback;
		}

		$done    = 0;
		$skipped = 0;

		foreach ( array_map( 'intval', (array) $user_ids ) as $user_id ) {
			if ( $this->can_manage( $user_id ) && $this->apply_bulk( (string) $action, $user_id ) ) {
				++$done;
			} else {
				++$skipped;
			}
		}

		return add_query_arg(
			array(
				'hubu_identity_action'  => $action,
				'hubu_identity_done'    => $done,
				'hubu_identity_skipped' => $skipped,
			),
			remove_query_arg( self::RESULT_ARGS, $sendback )
		);
	}

	/**
	 * One account's share of a bulk action.
	 *
	 * @param string $action  The bulk action.
	 * @param int    $user_id The account.
	 * @return bool Whether anything changed.
	 */
	private function apply_bulk( string $action, int $user_id ): bool {
		if ( self::BULK_REVOKE === $action ) {
			$changed = false;

			foreach ( Identity_Verification::channels() as $channel ) {
				$changed = $this->revoke( $user_id, $channel ) || $changed;
			}

			return $changed;
		}

		$channel = self::BULK_VERIFY_EMAIL === $action
			? Identity_Verification::CHANNEL_EMAIL
			: Identity_Verification::CHANNEL_PHONE;

		return ! $this->verification->is_verified( $user_id, $channel ) && $this->verify( $user_id, $channel );
	}

	/**
	 * Keep the result args out of the address bar after the notice shows.
	 *
	 * @param mixed $args Removable query args.
	 * @return array<int, string>
	 */
	public function removable_query_args( $args ): array {
		return array_merge( is_array( $args ) ? $args : array(), self::RESULT_ARGS );
	}

	/**
	 * Show a bulk action's counts on the Users list.
	 *
	 * @return void
	 */
	public function bulk_notice(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only: three counters this class put in the redirect, nothing is changed.
		if ( 'users.php' !== ( $GLOBALS['pagenow'] ?? '' ) || ! isset( $_GET['hubu_identity_action'], $_GET['hubu_identity_done'], $_GET['hubu_identity_skipped'] ) ) {
			return;
		}

		$action  = sanitize_key( wp_unslash( $_GET['hubu_identity_action'] ) );
		$done    = absint( $_GET['hubu_identity_done'] );
		$skipped = absint( $_GET['hubu_identity_skipped'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$messages = array(
			/* translators: %s: number of accounts. */
			self::BULK_VERIFY_EMAIL => _n( 'Email marked verified for %s account.', 'Email marked verified for %s accounts.', $done, 'hubu-panel' ),
			/* translators: %s: number of accounts. */
			self::BULK_VERIFY_PHONE => _n( 'Phone number marked verified for %s account.', 'Phone number marked verified for %s accounts.', $done, 'hubu-panel' ),
			/* translators: %s: number of accounts. */
			self::BULK_REVOKE       => _n( 'Verification removed from %s account.', 'Verification removed from %s accounts.', $done, 'hubu-panel' ),
		);

		if ( ! isset( $messages[ $action ] ) ) {
			return;
		}

		$text = sprintf( $messages[ $action ], number_format_i18n( $done ) );

		if ( $skipped > 0 ) {
			$text .= ' ' . sprintf(
				/* translators: %s: number of accounts. */
				_n(
					'%s skipped: already in that state, no address or number to verify, or not yours to change.',
					'%s skipped: already in that state, no address or number to verify, or not yours to change.',
					$skipped,
					'hubu-panel'
				),
				number_format_i18n( $skipped )
			);
		}

		printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( $text ) );
	}

	// -- Shared ---------------------------------------------------------------

	/**
	 * Load the user-screen styles — the badges, and the width of the phone
	 * field `User_Profile_Fields` upgrades — on the Users list and the user
	 * screens, and nowhere else.
	 *
	 * @param mixed $hook_suffix The admin page being loaded.
	 * @return void
	 */
	public function enqueue( $hook_suffix ): void {
		if ( 'users.php' !== $hook_suffix && ! in_array( $hook_suffix, User_Profile_Fields::SCREENS, true ) ) {
			return;
		}

		wp_enqueue_style( 'hubu-user-identity', hubu()->plugin_url() . 'assets/admin/css/user-identity.css', array(), hubu()->version );
	}

	/**
	 * Mark one identifier verified by hand, and log who did.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel Channel.
	 * @return bool Whether it was marked.
	 */
	private function verify( int $user_id, string $channel ): bool {
		if ( ! $this->verification->mark_verified( $user_id, $channel, Identity_Verification::SOURCE_ADMIN ) ) {
			return false;
		}

		$this->log( 'marked verified', $user_id, $channel );

		return true;
	}

	/**
	 * Remove one identifier's verification by hand, and log who did.
	 *
	 * @param int    $user_id The account.
	 * @param string $channel Channel.
	 * @return bool Whether there was a verification to remove.
	 */
	private function revoke( int $user_id, string $channel ): bool {
		if ( null === $this->verification->verified_at( $user_id, $channel ) ) {
			return false;
		}

		$this->verification->revoke( $user_id, $channel, Identity_Verification::REASON_ADMIN );
		$this->log( 'verification removed', $user_id, $channel );

		return true;
	}

	/**
	 * Log a manual change with its actor. Ids only: the address or number
	 * itself is personal data and stays out of the log.
	 *
	 * @param string $what    What happened.
	 * @param int    $user_id The account.
	 * @param string $channel Channel.
	 * @return void
	 */
	private function log( string $what, int $user_id, string $channel ): void {
		Logger::log(
			sprintf( 'User #%d %s %s by user #%d.', $user_id, $channel, $what, get_current_user_id() ),
			Logger::INFO,
			'identity'
		);
	}

	/**
	 * One identifier's state, as a badge.
	 *
	 * @param string                                                                       $channel Channel.
	 * @param array{verified: bool, at: int|null, source: string|null, value: string|null} $state   From `status()`.
	 * @param bool                                                                         $compact The Users-list form: the channel name, coloured.
	 * @return string Escaped HTML.
	 */
	private function badge( string $channel, array $state, bool $compact = false ): string {
		if ( null === $state['value'] ) {
			$class = 'is-none';
			$text  = Identity_Verification::CHANNEL_EMAIL === $channel
				? __( 'No email address', 'hubu-panel' )
				: __( 'No phone number', 'hubu-panel' );
		} elseif ( $state['verified'] ) {
			$class = 'is-verified';
			$text  = $this->verified_text( $state );
		} else {
			$class = 'is-unverified';
			$text  = __( 'Not verified', 'hubu-panel' );
		}

		if ( $compact ) {
			return sprintf(
				'<span class="hubu-identity-badge %1$s" title="%2$s">%3$s<span class="screen-reader-text">: %2$s</span></span>',
				esc_attr( $class ),
				esc_attr( $text ),
				esc_html( $this->channel_label( $channel ) )
			);
		}

		return sprintf( '<span class="hubu-identity-badge %s">%s</span>', esc_attr( $class ), esc_html( $text ) );
	}

	/**
	 * "Verified 14 November 2026 · one-time code", or plain "Verified" when a
	 * site filter vouches for an identifier that has no record.
	 *
	 * @param array{at: int|null, source: string|null} $state From `status()`.
	 * @return string
	 */
	private function verified_text( array $state ): string {
		if ( null === $state['at'] ) {
			return __( 'Verified', 'hubu-panel' );
		}

		return sprintf(
			/* translators: 1: the date it was verified, 2: how it was verified, e.g. "one-time code". */
			__( 'Verified %1$s · %2$s', 'hubu-panel' ),
			wp_date( (string) get_option( 'date_format' ), $state['at'] ),
			$this->source_label( (string) $state['source'] )
		);
	}

	/**
	 * A record's source, for people.
	 *
	 * @param string $source One of `Identity_Verification::SOURCE_*`.
	 * @return string
	 */
	private function source_label( string $source ): string {
		$labels = array(
			Identity_Verification::SOURCE_OTP        => __( 'one-time code', 'hubu-panel' ),
			Identity_Verification::SOURCE_ADMIN      => __( 'administrator', 'hubu-panel' ),
			Identity_Verification::SOURCE_RESET_LINK => __( 'password-reset link', 'hubu-panel' ),
			Identity_Verification::SOURCE_IMPORT     => __( 'import', 'hubu-panel' ),
		);

		return $labels[ $source ] ?? $source;
	}

	/**
	 * A channel's name, for people.
	 *
	 * @param string $channel Channel.
	 * @return string
	 */
	private function channel_label( string $channel ): string {
		return Identity_Verification::CHANNEL_EMAIL === $channel
			? __( 'Email', 'hubu-panel' )
			: __( 'Phone number', 'hubu-panel' );
	}
}

<?php
/**
 * Ask the site owner to review Hubu on WordPress.org, after two weeks of use.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;
use Hubu\Traits\Ajax;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Ask_Review class.
 *
 * The notice appears on the Hubu dashboard only, never across wp-admin
 * (WordPress.org guideline 11), and links to the full reviews page rather
 * than a filtered view of it.
 */
class Ask_Review {

	use Hooker;
	use Ajax;

	/**
	 * Notification id, shared with the notification center.
	 */
	const NOTICE_ID = 'hubu_review_plugin_notice';

	/**
	 * The only screen the notice appears on: the Hubu dashboard.
	 */
	const SCREEN = 'toplevel_page_hubu';

	/**
	 * This plugin's slug on WordPress.org.
	 *
	 * The WordPress.org slug is fixed at submission and never changes, so it is
	 * a constant rather than the installed directory's name. The two differ on
	 * purpose: WordPress.org installs into `hubu-panel/`, while a ZIP install
	 * or a development checkout may keep the plugin in `hubu/`, and a review
	 * link built from that folder would 404. The slug is not `hubu` because
	 * WordPress.org rejects slugs shorter than five characters.
	 *
	 * @return string Plugin slug on WordPress.org.
	 */
	private static function wporg_slug() {
		return 'hubu-panel';
	}

	/**
	 * Now.
	 *
	 * @var string
	 */
	public $current_time = '';

	/**
	 * Date of release of version 1.0.57. Turned into a timestamp in the constructor.
	 *
	 * @var string
	 */
	public $record_date = '2022-04-00 15:00';

	/**
	 * Hubu plugin install date.
	 *
	 * @var string
	 */
	public $install_date = '';

	/**
	 * Constructor method.
	 */
	public function __construct() {
		$this->current_time = time();
		$this->record_date  = strtotime( $this->record_date );
		$this->install_date = get_option( 'hubu_install_date' );
		if ( false === $this->install_date ) {
			$this->install_date = $this->current_time;
		}
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		$this->ajax( 'already_reviewed', 'already_reviewed' );

		// Not here: this runs on plugins_loaded, and the notice text is
		// translated, which before init makes WordPress 6.7+ load the text
		// domain just in time and log a notice.
		$this->action( 'admin_init', 'maybe_add_notice' );
		$this->action( 'admin_enqueue_scripts', 'enqueue_assets' );
	}

	/**
	 * Add the notice once it is due, and wire its dismiss button.
	 *
	 * @return void
	 */
	public function maybe_add_notice() {
		if ( $this->current_time <= $this->get_review_notice_date() ) {
			return;
		}

		if ( false === get_option( 'hubu_review_notice_added' ) ) {
			$this->add_notice();
		}

		// Make dismiss button work like the "Maybe later" link.
		$this->action( 'wp_helpers_notification_dismissed', 'review_notice_after_dismiss' );
	}

	/**
	 * Load the notice's stylesheet and script, where and while it shows.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		$screen = get_current_screen();

		if ( ! $screen || self::SCREEN !== $screen->id || ! Helper::has_notification( self::NOTICE_ID ) ) {
			return;
		}

		$url = hubu()->plugin_url() . 'assets/admin/';

		wp_enqueue_style( 'hubu-review-notice', $url . 'css/review-notice.css', [], hubu()->version );
		wp_enqueue_script( 'hubu-review-notice', $url . 'js/review-notice.js', [ 'jquery' ], hubu()->version, true );
		wp_localize_script(
			'hubu-review-notice',
			'hubuReviewNotice',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'hubu-ajax-nonce' ),
			]
		);
	}

	/**
	 * Add admin notice.
	 *
	 * @return void
	 */
	public function add_notice() {
		$plugin_name = '<strong>' . esc_html_x( 'Hubu Panel', 'plugin name inside the review notice', 'hubu-panel' ) . '</strong>';
		// Translators: placeholder is the plugin name.
		$title = sprintf( esc_html__( 'Hey, we noticed you\'ve been using %s for more than a week now – that\'s awesome!', 'hubu-panel' ), $plugin_name );

		$message = '<div class="hubu-review-card">
			<div class="hubu-review-icon" aria-hidden="true">
				<svg viewBox="0 0 24 24" focusable="false" aria-hidden="true">
					<path d="M12 2.75l2.9 5.88 6.49.94-4.7 4.58 1.11 6.46L12 17.56l-5.8 3.05 1.11-6.46-4.7-4.58 6.49-.94L12 2.75z"/>
				</svg>
			</div>
			<div class="hubu-review-content">
				<p class="hubu-review-title">' . wp_kses_post( $title ) . '</p>
				<p class="hubu-review-text">' . esc_html__( 'Could you please do us a BIG favor and give it a rating on WordPress.org to help us spread the word and boost our motivation?', 'hubu-panel' ) . '</p>
				<div class="hubu-review-author">
					<span class="hubu-review-avatar" aria-hidden="true">BM</span>
					<span><strong>Behnam Moradi</strong><span>' . esc_html__( 'Co-founder of Hubu', 'hubu-panel' ) . '</span></span>
				</div>
				<div class="hubu-review-actions">
					<a href="' . esc_url( 'https://wordpress.org/support/plugin/' . rawurlencode( self::wporg_slug() ) . '/reviews/#new-post' ) . '" class="hubu-dismiss-review-notice hubu-review-action hubu-review-out hubu-review-primary-action" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Yes, you deserve it', 'hubu-panel' ) . '</a>
					<a href="#" class="hubu-dismiss-review-notice hubu-maybe-later-action hubu-review-secondary-action">' . esc_html__( 'No, maybe later', 'hubu-panel' ) . '</a>
					<a href="#" class="hubu-dismiss-review-notice hubu-already-reviewed-action hubu-review-secondary-action">' . esc_html__( 'I already did', 'hubu-panel' ) . '</a>
				</div>
			</div>
		</div>';

		Helper::add_notification(
			$message,
			[
				'type'       => 'info',
				'id'         => self::NOTICE_ID,
				'classes'    => 'hubu-review-notice',
				'capability' => 'install_plugins',
				'screen'     => self::SCREEN,
			]
		);

		update_option( 'hubu_review_notice_added', '1', false );
	}

	/**
	 * Set "already reviewed" flag after the user dismisses the notice.
	 *
	 * @param string $notification_id Dismissed notice ID.
	 * @return void
	 */
	public function review_notice_after_dismiss( $notification_id ) {
		if ( self::NOTICE_ID !== $notification_id ) {
			return;
		}

		delete_option( 'hubu_review_notice_date' );
		delete_option( 'hubu_review_notice_added' );
		update_option( 'hubu_review_notice_delayed', true, false );
	}

	/**
	 * Get stored notice start date.
	 *
	 * @return int
	 */
	public function get_review_notice_date() {
		$review_notice_date = get_option( 'hubu_review_notice_date' );
		if ( false !== $review_notice_date ) {
			return $review_notice_date;
		}

		$delay_days = 14;
		if ( $this->install_date < $this->record_date && ! get_option( 'hubu_review_notice_delayed' ) ) {
			$delay_days = wp_rand( 7, 30 );
		}

		$review_notice_date = $this->current_time + ( $delay_days * DAY_IN_SECONDS );
		update_option( 'hubu_review_notice_date', $review_notice_date, false );

		return $review_notice_date;
	}

	/**
	 * Set "already reviewed" flag.
	 */
	public function already_reviewed() {
		check_ajax_referer( 'hubu-ajax-nonce', 'security' );

		if ( ! current_user_can( 'install_plugins' ) ) {
			$this->error( esc_html__( 'You are not authorized to perform this action.', 'hubu-panel' ) );
		}

		update_option( 'hubu_already_reviewed', time() );
		$this->success( 'success' );
	}
}

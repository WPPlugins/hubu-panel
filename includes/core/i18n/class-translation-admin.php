<?php
/**
 * The one admin entry point of the multilingual layer (unified plan
 * 2026-11-07, U2): the editing-language switcher in the Hubu header.
 *
 * - The switcher lists Hubu's languages with their progress and opens the
 *   "Manage languages" dialog. It shows on every Hubu screen, also with one
 *   language, so the first language can be added from there.
 * - In a language other than the default, the screen's own fields are
 *   decorated in place (assets/admin/js/hubu-languages.js): a varying field
 *   inherits the default until edited, a shared field is locked. No other
 *   menu, bar or card exists.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Translation_Admin class.
 */
final class Translation_Admin {

	/** Script and style handle. */
	public const HANDLE = 'hubu-languages';

	/**
	 * Constructor.
	 *
	 * @param Translation_Layer $layer The translation layer.
	 */
	public function __construct( private Translation_Layer $layer ) {
	}

	/**
	 * Wire WordPress hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'hubu/admin/header_actions', array( $this, 'render_switcher' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * The switcher's mount point; the script fills it.
	 *
	 * @return void
	 */
	public function render_switcher(): void {
		if ( ! current_user_can( 'manage_options' ) || ! $this->layer->context()->is_enabled() ) {
			return;
		}

		$editing = Translation_Rest::editing_language( $this->layer->context() );

		printf(
			'<div class="hubu-lang" data-hubu-lang><button type="button" class="hubu-lang__button" aria-haspopup="menu" aria-expanded="false"><span class="hubu-lang__caption">%1$s</span> <span class="hubu-lang__current">%2$s</span></button></div>',
			esc_html__( 'Editing language:', 'hubu-panel' ),
			esc_html( $editing->native_name() )
		);
	}

	/**
	 * Load the script on Hubu screens.
	 *
	 * @param string $hook Admin page hook suffix.
	 * @return void
	 */
	public function enqueue( $hook ): void {
		if ( false === strpos( (string) $hook, 'hubu' ) || ! current_user_can( 'manage_options' ) || ! $this->layer->context()->is_enabled() ) {
			return;
		}

		$base    = hubu()->plugin_url() . 'assets/admin/';
		$version = hubu()->version;
		$rest    = new Translation_Rest( $this->layer );

		wp_enqueue_style( self::HANDLE, $base . 'css/hubu-languages.css', array(), $version );
		wp_enqueue_script( self::HANDLE, $base . 'js/hubu-languages.js', array(), $version, true );

		wp_localize_script(
			self::HANDLE,
			'hubuLanguages',
			array(
				'rest'    => esc_url_raw( rest_url( Translation_Rest::NAMESPACE . '/i18n/' ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'screen'  => Setting_Class_Registry::ALL,
				'state'   => $rest->languages_payload( false ),
				'strings' => self::strings(),
			)
		);
	}

	/**
	 * The script's strings.
	 *
	 * @return array<string, string>
	 */
	private static function strings(): array {
		return array(
			'caption'        => __( 'Editing language:', 'hubu-panel' ),
			'main'           => __( 'Main', 'hubu-panel' ),
			'draft'          => __( 'Draft', 'hubu-panel' ),
			'manage'         => __( 'Manage languages…', 'hubu-panel' ),
			/* translators: 1: the language being edited, 2: the main language. */
			'banner'         => __( 'You are editing %1$s. Anything you do not change comes from %2$s.', 'hubu-panel' ),
			/* translators: 1: done, 2: total. */
			'progress'       => __( '%1$s of %2$s', 'hubu-panel' ),
			'onlyTodo'       => __( 'Only untranslated', 'hubu-panel' ),
			'fromDefault'    => __( 'From the main language', 'hubu-panel' ),
			/* translators: %s: language name. */
			'differentIn'    => __( 'Different in %s', 'hubu-panel' ),
			'reset'          => __( 'Back to the main language', 'hubu-panel' ),
			'copy'           => __( 'Copy the main text to translate', 'hubu-panel' ),
			/* translators: %s: the main language's text. */
			'mainIs'         => __( 'Main: %s', 'hubu-panel' ),
			'stale'          => __( 'Main text changed', 'hubu-panel' ),
			'shared'         => __( 'Shared by all languages', 'hubu-panel' ),
			/* translators: %s: language name. */
			'editIn'         => __( 'Edit in %s', 'hubu-panel' ),
			'save'           => __( 'Save', 'hubu-panel' ),
			/* translators: %s: language name. */
			'saveIn'         => __( 'Save %s', 'hubu-panel' ),
			'saving'         => __( 'Saving…', 'hubu-panel' ),
			'saved'          => __( 'Saved.', 'hubu-panel' ),
			'loadFailed'     => __( 'The languages could not be loaded. Reload the page and try again.', 'hubu-panel' ),
			'saveFailed'     => __( 'Saving failed. Your changes are still on the page; try again.', 'hubu-panel' ),
			'on'             => __( 'On', 'hubu-panel' ),
			'off'            => __( 'Off', 'hubu-panel' ),
			'dialogTitle'    => __( 'Site languages', 'hubu-panel' ),
			'close'          => __( 'Close', 'hubu-panel' ),
			'rtl'            => __( 'Right to left', 'hubu-panel' ),
			'ltr'            => __( 'Left to right', 'hubu-panel' ),
			'forMembers'     => __( 'For members', 'hubu-panel' ),
			'remove'         => __( 'Remove', 'hubu-panel' ),
			'moveUp'         => __( 'Move up', 'hubu-panel' ),
			'moveDown'       => __( 'Move down', 'hubu-panel' ),
			'addPlaceholder' => __( 'Add a language…', 'hubu-panel' ),
			'add'            => __( 'Add', 'hubu-panel' ),
			'draftHelp'      => __( 'A language with "For members" off can be prepared by admins; members do not get it yet. Removing a language keeps its translations in case it comes back.', 'hubu-panel' ),
			/* translators: 1: plugin name, 2: language names. */
			'suggest'        => __( '%1$s has languages Hubu does not: %2$s.', 'hubu-panel' ),
			'addThem'        => __( 'Add them', 'hubu-panel' ),
			'saveLanguages'  => __( 'Save languages', 'hubu-panel' ),
			'cancel'         => __( 'Cancel', 'hubu-panel' ),
			'unsaved'        => __( 'You have unsaved changes in this language. Leave anyway?', 'hubu-panel' ),
		);
	}
}

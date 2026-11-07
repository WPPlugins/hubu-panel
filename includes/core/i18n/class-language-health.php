<?php
/**
 * The multilingual layer on Settings ▸ Overview (spec 2026-11-06 §6.1, R3, R11).
 *
 * - A "Languages" tile: which provider and how many languages.
 * - Danger: the site's default language is no longer the one the stored
 *   texts are in (R3), with a one-click swap that keeps a 30-day backup.
 * - Warning: translations stored for a language the site no longer has
 *   (R11). Kept, never deleted silently.
 *
 * Checks are built at `after_setup_theme`, before modules boot, so they read
 * only the store and the provider, never the key registry.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

use Hubu\Admin\Overview\Check;

defined( 'ABSPATH' ) || exit;

/**
 * Language_Health class.
 */
final class Language_Health {

	/** The admin-post action of the swap tool. */
	public const SWAP_ACTION = 'hubu_i18n_swap';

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
		add_filter( 'hubu/overview/checks', array( $this, 'checks' ) );
		add_filter( 'hubu/overview/tiles', array( $this, 'tiles' ) );
		add_action( 'admin_post_' . self::SWAP_ACTION, array( $this, 'handle_swap' ) );
	}

	/**
	 * Overview checks.
	 *
	 * @param mixed $checks Checks so far.
	 * @return mixed
	 */
	public function checks( $checks ) {
		if ( ! is_array( $checks ) || ! class_exists( Check::class ) ) {
			return $checks;
		}

		$context = $this->layer->context();

		if ( ! $context->is_active() ) {
			return $checks;
		}

		$stamped = Translation_Store::sanitize_code( (string) ( $this->layer->store()->meta()['canonical_language'] ?? '' ) );
		$default = $context->default();

		if ( '' !== $stamped && $stamped !== $default->code() ) {
			$checks[] = Check::critical(
				'i18n_default_changed',
				esc_html__( 'Default language changed', 'hubu-panel' ),
				sprintf(
					/* translators: 1: language code the texts are in, 2: new default language. */
					esc_html__( 'Your settings texts are written in "%1$s", but the site\'s default language is now %2$s. Hubu keeps showing them unchanged until you swap: the current texts then become the "%1$s" translation, and the %2$s translations become the main texts. A backup is kept for 30 days.', 'hubu-panel' ),
					esc_html( $stamped ),
					esc_html( $default->native_name() )
				),
				esc_html__( 'Swap languages', 'hubu-panel' ),
				wp_nonce_url( admin_url( 'admin-post.php?action=' . self::SWAP_ACTION ), self::SWAP_ACTION ),
				5
			);
		}

		$active = array_map( static fn( Language $language ): string => $language->code(), $context->languages() );
		$orphan = array_values( array_diff( $this->layer->store()->stored_codes(), $active ) );

		if ( array() !== $orphan ) {
			$checks[] = Check::warning(
				'i18n_orphan_languages',
				esc_html__( 'Translations for removed languages', 'hubu-panel' ),
				sprintf(
					/* translators: %s: comma-separated language codes. */
					esc_html__( 'Hubu still keeps translations for languages the site no longer has: %s. They are not used, and are kept in case the language comes back.', 'hubu-panel' ),
					esc_html( implode( ', ', $orphan ) )
				)
			);
		}

		return $checks;
	}

	/**
	 * The "Languages" tile.
	 *
	 * @param mixed $tiles Tiles so far.
	 * @return mixed
	 */
	public function tiles( $tiles ) {
		$context = $this->layer->context();

		if ( ! is_array( $tiles ) || ! $context->is_active() ) {
			return $tiles;
		}

		$names = array_map( static fn( Language $language ): string => $language->native_name(), $context->languages() );

		$tiles[] = array(
			'label' => esc_html__( 'Languages', 'hubu-panel' ),
			'value' => implode( ' · ', $names ),
			'icon'  => 'fas fa-language',
			'tone'  => 'info',
		);

		return $tiles;
	}

	/**
	 * The swap tool.
	 *
	 * @return void
	 */
	public function handle_swap(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'hubu-panel' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::SWAP_ACTION );

		$this->layer->swap_canonical();

		wp_safe_redirect( admin_url( 'admin.php?page=hubu-options' ) );
		exit;
	}
}

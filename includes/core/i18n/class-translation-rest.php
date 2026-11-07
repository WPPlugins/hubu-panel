<?php
/**
 * REST behind the editing-language switcher (unified plan 2026-11-07, U2).
 *
 *     GET  hubu/v1/i18n/screen?screen=auth_graphic&language=en
 *     POST hubu/v1/i18n/screen     { screen, language, values: { "option:path": value|null } }
 *     GET  hubu/v1/i18n/languages
 *     POST hubu/v1/i18n/languages  { languages: [ { locale, public }, … ] }
 *     POST hubu/v1/i18n/editing    { language }
 *
 * The screen route writes ONLY the language's store; the canonical option is
 * never touched, so a language other than the main one can never change a shared value.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

use Hubu\Response;
use Hubu\Rest\Rest_Helper;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Translation_Rest class.
 */
final class Translation_Rest {

	/** REST namespace. */
	public const NAMESPACE = 'hubu/v1';

	/** User meta: the admin's editing language. */
	public const EDITING_META = 'hubu_editing_language';

	/**
	 * Constructor.
	 *
	 * @param Translation_Layer $layer The translation layer.
	 */
	public function __construct( private Translation_Layer $layer ) {
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$key = array(
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_key',
		);

		register_rest_route(
			self::NAMESPACE,
			'/i18n/screen',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'read_screen' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'screen'   => $key,
						'language' => $key,
					),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_screen' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'screen'   => $key,
						'language' => $key,
						'values'   => array(
							'type'     => 'object',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/i18n/languages',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( $this, 'read_languages' ),
					'permission_callback' => array( $this, 'can_manage' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'save_languages' ),
					'permission_callback' => array( $this, 'can_manage' ),
					'args'                => array(
						'languages' => array(
							'type'     => 'array',
							'required' => true,
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/i18n/editing',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'save_editing' ),
				'permission_callback' => array( $this, 'can_manage' ),
				'args'                => array( 'language' => $key ),
			)
		);
	}

	/**
	 * Settings are edited by whoever may manage options.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * One screen's fields in one language.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function read_screen( WP_REST_Request $request ) {
		$language = $this->layer->context()->language( (string) $request->get_param( 'language' ) );

		if ( null === $language || ! $this->layer->context()->is_active() ) {
			return $this->unknown_language();
		}

		return Rest_Helper::respond(
			Response::success(
				'i18n_screen',
				esc_html__( 'Languages', 'hubu-panel' ),
				'',
				$this->layer->screen_view( (string) $request->get_param( 'screen' ), $language )
			)
		);
	}

	/**
	 * Save what one language sets differently on a screen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_screen( WP_REST_Request $request ) {
		$language = $this->layer->context()->language( (string) $request->get_param( 'language' ) );

		if ( null === $language || $language->is_default() || ! $this->layer->context()->is_active() ) {
			return $this->unknown_language();
		}

		$values = $request->get_param( 'values' );

		if ( ! is_array( $values ) ) {
			return Rest_Helper::respond(
				Response::error( 'i18n_invalid_values', esc_html__( 'Nothing to save', 'hubu-panel' ), esc_html__( 'The texts were not sent in the expected shape.', 'hubu-panel' ) )
			);
		}

		$screen = (string) $request->get_param( 'screen' );
		$saved  = $this->layer->save_screen( $screen, $language, $values );

		return Rest_Helper::respond(
			Response::success(
				'i18n_saved',
				/* translators: %s: language name, e.g. "English". */
				sprintf( esc_html__( '%s saved', 'hubu-panel' ), $language->native_name() ),
				'',
				array( 'saved' => $saved ) + $this->layer->screen_view( $screen, $language )
			)
		);
	}

	/**
	 * The language list for the switcher and the manage dialog.
	 *
	 * @return \WP_REST_Response
	 */
	public function read_languages() {
		return Rest_Helper::respond(
			Response::success( 'i18n_languages', esc_html__( 'Languages', 'hubu-panel' ), '', $this->languages_payload( true ) )
		);
	}

	/**
	 * Replace the added languages (the default always stays first).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_languages( WP_REST_Request $request ) {
		$context   = $this->layer->context();
		$site      = $context->default()->locale();
		$available = self::available_translations();
		$known     = array();
		$rows      = array();

		foreach ( $context->registry()->rows() as $row ) {
			$known[ $row['locale'] ] = $row;
		}

		foreach ( (array) $request->get_param( 'languages' ) as $item ) {
			$locale = is_array( $item ) ? preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $item['locale'] ?? '' ) ) : '';

			if ( '' === $locale || $locale === $site || ( ! isset( $known[ $locale ] ) && ! isset( $available[ $locale ] ) ) ) {
				continue;
			}

			$rows[] = array(
				'locale'      => $locale,
				'name'        => $known[ $locale ]['name'] ?? $available[ $locale ]['english_name'] ?? $locale,
				'native_name' => $known[ $locale ]['native_name'] ?? $available[ $locale ]['native_name'] ?? $locale,
				'is_rtl'      => Language::is_rtl_locale( $locale ),
				'public'      => ! empty( $item['public'] ),
			);
		}

		$rows = Language_Registry::normalise( $rows );

		update_option( Language_Registry::OPTION, $rows, true );
		$context->flush();
		$this->layer->overlay()->flush();

		// WordPress's own strings for each language, where the pack is missing.
		foreach ( $rows as $row ) {
			self::install_language_pack( $row['locale'] );
		}

		return Rest_Helper::respond(
			Response::success( 'i18n_languages_saved', esc_html__( 'Languages saved', 'hubu-panel' ), '', $this->languages_payload( false ) )
		);
	}

	/**
	 * Remember the admin's editing language.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function save_editing( WP_REST_Request $request ) {
		$language = $this->layer->context()->language( (string) $request->get_param( 'language' ) );

		if ( null === $language ) {
			return $this->unknown_language();
		}

		update_user_meta( get_current_user_id(), self::EDITING_META, $language->code() );

		return Rest_Helper::respond(
			Response::success( 'i18n_editing', esc_html__( 'Languages', 'hubu-panel' ), '', array( 'language' => $language->code() ) )
		);
	}

	/**
	 * The editing language of the current admin: their saved choice when it
	 * is still a site language, else the default.
	 *
	 * @param Language_Context $context Context.
	 * @return Language
	 */
	public static function editing_language( Language_Context $context ): Language {
		$saved = (string) get_user_meta( get_current_user_id(), self::EDITING_META, true );

		return ( '' !== $saved ? $context->language( $saved ) : null ) ?? $context->default();
	}

	/**
	 * Languages, progress and suggestions for the client.
	 *
	 * @param bool $with_available Whether to include every WordPress locale (for "Add language").
	 * @return array
	 */
	public function languages_payload( bool $with_available ): array {
		$context  = $this->layer->context();
		$progress = $this->layer->progress();
		$list     = array();

		foreach ( $context->languages() as $language ) {
			$list[] = Translation_Layer::language_array( $language ) + array(
				'public'   => $context->is_public( $language ),
				'progress' => $progress[ $language->code() ] ?? array(
					'done'  => 0,
					'total' => 0,
				),
			);
		}

		$payload = array(
			'languages'   => $list,
			'editing'     => self::editing_language( $context )->code(),
			'suggestions' => array_map( array( Translation_Layer::class, 'language_array' ), $context->suggested_languages() ),
			'plugin'      => $context->has_page_signal() ? $context->provider()->id() : '',
		);

		if ( $with_available ) {
			$taken     = array_map( static fn( Language $l ): string => $l->locale(), $context->languages() );
			$available = array();

			foreach ( self::available_translations() as $locale => $info ) {
				if ( ! in_array( $locale, $taken, true ) ) {
					$available[] = array(
						'locale'      => $locale,
						'name'        => (string) $info['english_name'],
						'native_name' => (string) $info['native_name'],
						'dir'         => Language::is_rtl_locale( $locale ) ? 'rtl' : 'ltr',
					);
				}
			}

			$payload['available'] = $available;
		}

		return $payload;
	}

	/**
	 * Every locale WordPress has a translation for, plus English (US).
	 *
	 * @return array<string, array{english_name: string, native_name: string}>
	 */
	private static function available_translations(): array {
		require_once ABSPATH . 'wp-admin/includes/translation-install.php';

		$out = array(
			'en_US' => array(
				'english_name' => 'English (United States)',
				'native_name'  => 'English (United States)',
			),
		);

		foreach ( (array) wp_get_available_translations() as $locale => $info ) {
			$out[ (string) $locale ] = array(
				'english_name' => (string) ( $info['english_name'] ?? $locale ),
				'native_name'  => (string) ( $info['native_name'] ?? $locale ),
			);
		}

		return $out;
	}

	/**
	 * Install WordPress's language pack for a locale when it is missing and
	 * the site allows it. Failure is silent: Hubu's own strings do not need it.
	 *
	 * @param string $locale Locale.
	 * @return void
	 */
	private static function install_language_pack( string $locale ): void {
		if ( 'en_US' === $locale || in_array( $locale, get_available_languages(), true ) || ! current_user_can( 'install_languages' ) ) {
			return;
		}

		require_once ABSPATH . 'wp-admin/includes/translation-install.php';

		if ( wp_can_install_language_pack() ) {
			wp_download_language_pack( $locale );
		}
	}

	/**
	 * The response for a language Hubu does not have.
	 *
	 * @return \WP_REST_Response
	 */
	private function unknown_language() {
		return Rest_Helper::respond(
			Response::error(
				'i18n_unknown_language',
				esc_html__( 'Unknown language', 'hubu-panel' ),
				esc_html__( 'This language is not one of the site\'s languages.', 'hubu-panel' )
			),
			400
		);
	}
}

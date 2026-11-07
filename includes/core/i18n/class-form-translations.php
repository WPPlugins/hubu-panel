<?php
/**
 * The registration and account forms in every language (unified plan
 * 2026-11-07, U3).
 *
 * One form, the same fields, order and rules in every language. Per
 * language, on the form builder itself (editing-language switcher):
 * - each field's label and placeholder vary (keyed by the row's `_type` for
 *   built-ins or `meta_key` for custom fields, never by position, spec R15);
 * - each field can be hidden in a language ("Show in this language's form").
 *
 * Applied where the forms read their rows (`hubu/auth/form_rows`,
 * `hubu/panel/account_form_rows`), so what is shown and what is validated
 * are always the same list: a field hidden in a language is neither shown
 * nor required there.
 *
 * Replaces the 2026-11-06 "a different form per language" copies; those are
 * folded into field values once ({@see self::migrate()}).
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
 * Form_Translations class.
 */
final class Form_Translations {

	/** The registration form's option. */
	public const AUTH_OPTION = 'hubu_auth_form';

	/** The account form's option. */
	public const ACCOUNT_OPTION = 'hubu_panel_account_form';

	/** Screen sections. */
	public const AUTH_SECTION    = 'form_registration';
	public const ACCOUNT_SECTION = 'form_account';

	/** The 2026-11-06 per-language copy of the registration form. */
	private const COPY_PREFIX = 'hubu_auth_form__';

	/**
	 * Option => [ section, rows key inside the option ].
	 */
	private const FORMS = array(
		self::AUTH_OPTION    => array( self::AUTH_SECTION, 'auth_form' ),
		self::ACCOUNT_OPTION => array( self::ACCOUNT_SECTION, 'account' ),
	);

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
		add_filter( 'hubu/i18n/settings', array( $this, 'declare_translatables' ) );
		add_filter( 'hubu/i18n/canonical/' . self::AUTH_OPTION, array( $this, 'canonical_auth' ) );
		add_filter( 'hubu/i18n/canonical/' . self::ACCOUNT_OPTION, array( $this, 'canonical_account' ) );
		add_filter( 'hubu/auth/form_rows', array( $this, 'auth_rows' ) );
		add_filter( 'hubu/panel/account_form_rows', array( $this, 'account_rows' ) );
	}

	/**
	 * Declarations: each field's label, placeholder and visibility.
	 *
	 * @param mixed $map Declarations so far.
	 * @return array
	 */
	public function declare_translatables( $map ): array {
		$map = is_array( $map ) ? $map : array();

		foreach ( self::FORMS as $option => $spec ) {
			foreach ( self::rows_of( $option, $spec[1] ) as $id => $row ) {
				$name = self::builtin_labels()[ $id ] ?? ( '' !== $row['label'] ? $row['label'] : $id );
				$dom  = static fn( string $field, string $mode = 'replace' ): array => array(
					'list'      => $option . '[' . $spec[1] . ']',
					'key_field' => $row['key_field'],
					'key'       => (string) $id,
					'field'     => $field,
					'mode'      => $mode,
				);

				$label = array(
					'class'   => 'varies',
					'section' => $spec[0],
					'type'    => 'text',
					/* translators: %s: field name. */
					'label'   => sprintf( __( '%s · Label', 'hubu-panel' ), $name ),
					'dom'     => $dom( 'label' ),
				);

				// A built-in field's label still as the form builder shipped it
				// follows gettext (spec R1).
				if ( isset( self::builtin_labels()[ $id ] ) ) {
					$label['default'] = static fn(): string => self::builtin_labels()[ $id ];
				}

				$map[ $option ][ $id . '.label' ] = $label;

				$map[ $option ][ $id . '.placeholder' ] = array(
					'class'   => 'varies',
					'section' => $spec[0],
					'type'    => 'text',
					/* translators: %s: field name. */
					'label'   => sprintf( __( '%s · Placeholder', 'hubu-panel' ), $name ),
					'dom'     => $dom( 'placeholder' ),
				);

				$map[ $option ][ $id . '.show' ] = array(
					'class'   => 'varies',
					'section' => $spec[0],
					'control' => 'switch',
					'label'   => __( 'Show in this language\'s form', 'hubu-panel' ),
					'dom'     => $dom( 'label', 'append' ),
				);
			}
		}

		return $map;
	}

	/**
	 * Registration rows keyed by identity, for the screen.
	 *
	 * @return array
	 */
	public function canonical_auth(): array {
		return self::canonical( self::AUTH_OPTION );
	}

	/**
	 * Account rows keyed by identity, for the screen.
	 *
	 * @return array
	 */
	public function canonical_account(): array {
		return self::canonical( self::ACCOUNT_OPTION );
	}

	/**
	 * `hubu/auth/form_rows`: the registration form in the request's language.
	 *
	 * @param mixed $rows Stored rows.
	 * @return mixed
	 */
	public function auth_rows( $rows ) {
		return $this->localise( $rows, self::AUTH_OPTION );
	}

	/**
	 * `hubu/panel/account_form_rows`: the account form in the request's language.
	 *
	 * @param mixed $rows Stored rows.
	 * @return mixed
	 */
	public function account_rows( $rows ) {
		return $this->localise( $rows, self::ACCOUNT_OPTION );
	}

	/**
	 * Fold the 2026-11-06 per-language form copies into field values: a
	 * label or placeholder the copy changed becomes that language's own, a
	 * field the copy removed is hidden in that language. Then the copy is
	 * deleted.
	 *
	 * @return int How many copies were folded in.
	 */
	public function migrate(): int {
		global $wpdb;

		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::COPY_PREFIX ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration over our own option names.
		$main  = self::rows_of( self::AUTH_OPTION, 'auth_form' );
		$count = 0;

		foreach ( (array) $names as $name ) {
			$code = Translation_Store::sanitize_code( substr( (string) $name, strlen( self::COPY_PREFIX ) ) );
			$copy = get_option( (string) $name, array() );

			if ( '' !== $code && is_array( $copy ) && isset( $copy['auth_form'] ) && is_array( $copy['auth_form'] ) ) {
				$theirs = self::rows_from( $copy['auth_form'] );
				$texts  = array();
				$set    = array();

				foreach ( $main as $id => $row ) {
					if ( ! isset( $theirs[ $id ] ) ) {
						$set[ $id . '.show' ] = false;
						continue;
					}

					foreach ( array( 'label', 'placeholder' ) as $part ) {
						if ( '' !== $theirs[ $id ][ $part ] && $theirs[ $id ][ $part ] !== $row[ $part ] ) {
							$texts[ $id . '.' . $part ] = $theirs[ $id ][ $part ];
						}
					}
				}

				$store = $this->layer->store();
				if ( array() !== $texts ) {
					$store->save_texts( $code, self::AUTH_OPTION, $texts, array() );
				}
				// The old "own form" mode setting goes with the copy.
				$store->save_overrides( $code, self::AUTH_OPTION, $set, array( 'mode' ) );
			}

			delete_option( (string) $name );
			++$count;
		}

		return $count;
	}

	/**
	 * Rows in the request's language: labels and placeholders through the
	 * layer's rules, hidden rows dropped.
	 *
	 * @param mixed  $rows   Stored rows.
	 * @param string $option Option name.
	 * @return mixed
	 */
	private function localise( $rows, string $option ) {
		if ( ! is_array( $rows ) || ! $this->layer->overlay()->is_on() ) {
			return $rows;
		}

		$entries = $this->layer->registry()->entries()[ $option ] ?? array();

		if ( array() === $entries ) {
			return $rows;
		}

		$language = $this->layer->context()->current();
		$values   = $language->is_default() ? array() : $this->layer->store()->values( $language->code(), $option );
		$out      = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = self::identity( $row );

			if ( '' !== $id && array_key_exists( $id . '.show', $values ) && ! $values[ $id . '.show' ] ) {
				continue;
			}

			foreach ( array( 'label', 'placeholder' ) as $part ) {
				$path = $id . '.' . $part;

				if ( '' === $id || ! isset( $entries[ $path ] ) ) {
					continue;
				}

				$stored = isset( $row[ $part ] ) && is_scalar( $row[ $part ] ) ? (string) $row[ $part ] : '';
				$value  = $this->layer->overlay()->resolve( $language, $option, $path, $entries[ $path ], $stored );

				if ( null !== $value ) {
					$row[ $part ] = $value;
				}
			}

			$out[] = $row;
		}

		return $out;
	}

	/**
	 * A form's rows keyed by identity, in the shape declared paths use.
	 *
	 * @param string $option Option name.
	 * @return array
	 */
	private static function canonical( string $option ): array {
		$out = array();

		foreach ( self::rows_of( $option, self::FORMS[ $option ][1] ) as $id => $row ) {
			$out[ $id ] = array(
				'label'       => $row['label'],
				'placeholder' => $row['placeholder'],
				'show'        => true,
			);
		}

		return $out;
	}

	/**
	 * A form's stored rows keyed by identity.
	 *
	 * @param string $option Option name.
	 * @param string $key    Rows key inside the option.
	 * @return array<string, array{label: string, placeholder: string, key_field: string}>
	 */
	private static function rows_of( string $option, string $key ): array {
		$stored = get_option( $option, array() );

		return self::rows_from( is_array( $stored ) && isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ? $stored[ $key ] : array() );
	}

	/**
	 * Rows keyed by identity. A second row with the same identity cannot be
	 * told apart (spec R15): the first one wins.
	 *
	 * @param array $rows Rows.
	 * @return array<string, array{label: string, placeholder: string, key_field: string}>
	 */
	private static function rows_from( array $rows ): array {
		$out = array();

		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}

			$id = self::identity( $row );

			if ( '' === $id || isset( $out[ $id ] ) ) {
				continue;
			}

			$out[ $id ] = array(
				'label'       => is_scalar( $row['label'] ?? '' ) ? (string) ( $row['label'] ?? '' ) : '',
				'placeholder' => is_scalar( $row['placeholder'] ?? '' ) ? (string) ( $row['placeholder'] ?? '' ) : '',
				'key_field'   => ! empty( $row['meta_key'] ) ? 'meta_key' : '_type',
			);
		}

		return $out;
	}

	/**
	 * A row's identity: `meta_key` for custom fields, `_type` for built-ins.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private static function identity( array $row ): string {
		return ! empty( $row['meta_key'] ) ? (string) $row['meta_key'] : (string) ( $row['_type'] ?? '' );
	}

	/**
	 * The form builder's default labels for built-in fields, in the current
	 * language (the same strings as the registration and account form views).
	 *
	 * @return array<string, string>
	 */
	public static function builtin_labels(): array {
		return array(
			'firstname' => esc_html__( 'First Name', 'hubu-panel' ),
			'lastname'  => esc_html__( 'Last Name', 'hubu-panel' ),
			'username'  => esc_html__( 'Username', 'hubu-panel' ),
			'email'     => esc_html__( 'Email', 'hubu-panel' ),
			'password'  => esc_html__( 'Password', 'hubu-panel' ),
			'phone'     => esc_html__( 'Phone number', 'hubu-panel' ),
		);
	}
}

<?php
/**
 * Phone field configuration bridge.
 *
 * Reads the phone element settings saved by the Auth Form / Account Form
 * builders, resolves the visitor country when automatic detection is enabled,
 * and hands a normalized intl-tel-input option set to the front-end script.
 *
 * The payload is attached to the already enqueued `hubu-hubu` handle, so it is
 * only ever printed on the Hubu authentication and panel pages — never site
 * wide.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Phone_Config class.
 */
class Phone_Config {

	/**
	 * Authentication form builder context.
	 */
	public const CONTEXT_AUTH = 'auth';

	/**
	 * Account form builder context.
	 */
	public const CONTEXT_ACCOUNT = 'account';

	/**
	 * The JS global the payload is exposed as.
	 */
	public const JS_OBJECT = 'hubuPhoneSettings';

	/**
	 * Where each context stores its form builder value.
	 *
	 * @var array<string,array{option:string,key:string}>
	 */
	private const STORES = [
		self::CONTEXT_AUTH    => [
			'option' => 'hubu_auth_form',
			'key'    => 'auth_form',
		],
		self::CONTEXT_ACCOUNT => [
			'option' => 'hubu_panel_account_form',
			'key'    => 'account',
		],
	];

	/**
	 * Detection modes for the "auto" country strategy.
	 */
	private const GEO_SOURCES = [ 'auto', 'server', 'browser' ];

	/**
	 * Memoized server side country lookup for the current request.
	 *
	 * @var string|null
	 */
	private static ?string $detected = null;

	/**
	 * Memoized per context settings.
	 *
	 * @var array<string,array>
	 */
	private static array $settings_cache = [];

	/**
	 * Guards against printing the payload twice on the same page.
	 *
	 * @var bool
	 */
	private static bool $localized = false;

	/**
	 * Default values for every phone setting.
	 *
	 * The country is detected by IP out of the box, but only on the server
	 * (CDN headers, WooCommerce's GeoIP database). The browser lookup sends the
	 * visitor's IP address to a third-party service, ipapi.co, so it is off
	 * until an administrator picks a source that includes it (see the readme's
	 * External services section).
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return [
			'country_mode'       => 'auto',
			'initial_country'    => 'us',
			'geo_source'         => 'server',
			'geo_fallback'       => 'us',
			'country_order'      => [],
			'only_countries'     => [],
			'exclude_countries'  => [],
			'separate_dial_code' => true,
			'national_mode'      => true,
			'allow_dropdown'     => true,
			'country_search'     => true,
			'show_flags'         => true,
			'format_on_display'  => false,
			'format_as_you_type' => true,
			'strict_mode'        => false,

			/*
			 * NULL means "the admin has never set one", and that is the whole
			 * point of these two being here.
			 *
			 * They were already rendered by `builder_fields()` and already
			 * saved into the form option -- and then dropped, because
			 * `get_settings()` copies only keys this array declares. So two
			 * admin fields reached nothing at all, which is the same shape of
			 * defect as the six OTP settings (A-12).
			 *
			 * They cannot have numeric defaults. A number here is a LENGTH
			 * POLICY, and a plugin that supports every country has no business
			 * inventing one: E.164 numbers run from about seven digits to
			 * fifteen depending on the country, and intl-tel-input already
			 * knows which is which per country. Absent an explicit policy the
			 * library's own answer is the better one.
			 */
			'minlength'          => null,
			'maxlength'          => null,
		];
	}

	/**
	 * Drop the memoized settings and country detection.
	 *
	 * The memo is per-request and the settings screen redirects after saving,
	 * so a stale read is not something a visitor can hit. It is something a
	 * TEST hits constantly, though: the first test to construct anything that
	 * reads these settings would fix them for every test after it, which is a
	 * shared-state bug that reads as a mysteriously passing assertion.
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$settings_cache = [];
		self::$detected       = null;
		self::$localized      = false;
	}

	/**
	 * The site's phone length policy, or nothing when it has none.
	 *
	 * The ONE place these two are interpreted. Both are measured in
	 * CHARACTERS OF THE SUBMITTED NUMBER -- the full international form,
	 * country code included -- because that is the string the server receives
	 * and the string the login lookup matches on.
	 *
	 * Deliberately NOT rendered as the input's `maxlength` attribute, unlike
	 * the email/password/textarea partials. With `separate_dial_code` on, the
	 * visible input holds only the national part while the submitted value is
	 * the full E.164 number, so one number would mean two different lengths
	 * depending on an unrelated setting. That units mismatch is exactly the
	 * defect this method exists to end (N-36): a rule measuring the raw string
	 * against a limit meant for digits.
	 *
	 * @param string $context Auth or account context.
	 * @return array{min: int|null, max: int|null} Null where the site has no policy.
	 */
	public static function length_limits( string $context ): array {
		$settings = self::get_settings( $context );

		return array(
			'min' => self::length( $settings['minlength'] ?? null ),
			'max' => self::length( $settings['maxlength'] ?? null ),
		);
	}

	/**
	 * One length setting, or null when it was never given a usable value.
	 *
	 * An untouched UPF number field saves `''`, and zero is not a length a
	 * form can enforce, so both mean "no policy" rather than "a policy of
	 * nothing" -- which would refuse every number ever submitted.
	 *
	 * @param mixed $value Saved value.
	 * @return int|null
	 */
	private static function length( $value ): ?int {
		if ( null === $value || '' === $value || ! is_numeric( $value ) ) {
			return null;
		}

		$length = (int) $value;

		return $length > 0 ? $length : null;
	}

	/**
	 * UPF field definitions for the phone element of a form builder.
	 *
	 * Shared by the Auth Form and Account Form option views so both builders
	 * always expose an identical phone configuration.
	 *
	 * @param array $extra_basic Extra fields appended to the "Basic Settings" group.
	 * @return array
	 */
	public static function builder_fields( array $extra_basic = [] ): array {
		$countries = Phone_Countries::for_select();
		$defaults  = self::defaults();

		$basic = [
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Basic Settings', 'hubu-panel' ),
			],
			[
				'id'      => 'label',
				'type'    => 'text',
				'title'   => esc_html__( 'Phone label', 'hubu-panel' ),
				'default' => esc_html__( 'Phone number', 'hubu-panel' ),
			],
			[
				'id'    => 'placeholder',
				'type'  => 'text',
				'title' => esc_html__( 'Placeholder', 'hubu-panel' ),
			],
			[
				'id'      => 'required',
				'type'    => 'button_set',
				'title'   => esc_html__( 'Required', 'hubu-panel' ),
				'options' => [
					'required' => esc_html__( 'Required', 'hubu-panel' ),
					'optional' => esc_html__( 'Optional', 'hubu-panel' ),
				],
				'default' => 'required',
			],
		];

		$country = [
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Country Settings', 'hubu-panel' ),
			],
			[
				'id'      => 'country_mode',
				'type'    => 'button_set',
				'title'   => esc_html__( 'Default country', 'hubu-panel' ),
				'desc'    => esc_html__( 'Detect the visitor country automatically, or always start from a fixed country.', 'hubu-panel' ),
				'options' => [
					'auto'   => esc_html__( 'Detect by IP', 'hubu-panel' ),
					'manual' => esc_html__( 'Choose manually', 'hubu-panel' ),
				],
				'default' => $defaults['country_mode'],
			],
			[
				'id'         => 'initial_country',
				'type'       => 'select',
				'title'      => esc_html__( 'Country', 'hubu-panel' ),
				'options'    => $countries,
				'chosen'     => true,
				'default'    => $defaults['initial_country'],
				'dependency' => [ 'country_mode', '==', 'manual' ],
			],
			[
				'id'         => 'geo_source',
				'type'       => 'select',
				'title'      => esc_html__( 'Detection source', 'hubu-panel' ),
				'desc'       => esc_html__( 'Server: resolved from CDN/GeoIP headers before the page renders, with nothing sent to anyone. Browser: the visitor\'s browser asks the third-party service ipapi.co, which receives the visitor\'s IP address; the answer is cached locally for a week. Pick a browser option only if your privacy policy covers it, for example when full page caching serves the form to logged-out visitors.', 'hubu-panel' ),
				'options'    => [
					'server'  => esc_html__( 'Server only', 'hubu-panel' ),
					'auto'    => esc_html__( 'Server first, then the browser via ipapi.co', 'hubu-panel' ),
					'browser' => esc_html__( 'Browser only, via ipapi.co', 'hubu-panel' ),
				],
				'default'    => $defaults['geo_source'],
				'dependency' => [ 'country_mode', '==', 'auto' ],
			],
			[
				'id'         => 'geo_fallback',
				'type'       => 'select',
				'title'      => esc_html__( 'Fallback country', 'hubu-panel' ),
				'desc'       => esc_html__( 'Used when the visitor country cannot be detected.', 'hubu-panel' ),
				'options'    => $countries,
				'chosen'     => true,
				'default'    => $defaults['geo_fallback'],
				'dependency' => [ 'country_mode', '==', 'auto' ],
			],
			[
				'id'          => 'country_order',
				'type'        => 'select',
				'title'       => esc_html__( 'Priority countries', 'hubu-panel' ),
				'desc'        => esc_html__( 'Pinned to the top of the dropdown, in the order selected.', 'hubu-panel' ),
				'options'     => $countries,
				'chosen'      => true,
				'multiple'    => true,
				'sortable'    => true,
				'placeholder' => esc_html__( 'Select countries', 'hubu-panel' ),
			],
			[
				'id'          => 'only_countries',
				'type'        => 'select',
				'title'       => esc_html__( 'Allowed countries', 'hubu-panel' ),
				'desc'        => esc_html__( 'Leave empty to allow every country. When set, only these countries can be selected.', 'hubu-panel' ),
				'options'     => $countries,
				'chosen'      => true,
				'multiple'    => true,
				'placeholder' => esc_html__( 'Select countries', 'hubu-panel' ),
			],
			[
				'id'          => 'exclude_countries',
				'type'        => 'select',
				'title'       => esc_html__( 'Excluded countries', 'hubu-panel' ),
				'desc'        => esc_html__( 'Removed from the dropdown. Ignored when "Allowed countries" is set.', 'hubu-panel' ),
				'options'     => $countries,
				'chosen'      => true,
				'multiple'    => true,
				'placeholder' => esc_html__( 'Select countries', 'hubu-panel' ),
			],
		];

		$behaviour = [
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Input Behaviour', 'hubu-panel' ),
			],
			[
				'id'      => 'separate_dial_code',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Show dial code separately', 'hubu-panel' ),
				'desc'    => esc_html__( 'Displays the dial code next to the flag instead of inside the input.', 'hubu-panel' ),
				'default' => $defaults['separate_dial_code'],
			],
			[
				'id'      => 'national_mode',
				'type'    => 'switcher',
				'title'   => esc_html__( 'National mode', 'hubu-panel' ),
				'desc'    => esc_html__( 'Lets the visitor type the national number without the country prefix. Always off while the dial code is shown separately.', 'hubu-panel' ),
				'default' => $defaults['national_mode'],
			],
			[
				'id'      => 'allow_dropdown',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Allow country dropdown', 'hubu-panel' ),
				'desc'    => esc_html__( 'Turn off to lock the field to the default country.', 'hubu-panel' ),
				'default' => $defaults['allow_dropdown'],
			],
			[
				'id'         => 'country_search',
				'type'       => 'switcher',
				'title'      => esc_html__( 'Searchable country list', 'hubu-panel' ),
				'default'    => $defaults['country_search'],
				'dependency' => [ 'allow_dropdown', '==', 'true' ],
			],
			[
				'id'      => 'show_flags',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Show flags', 'hubu-panel' ),
				'default' => $defaults['show_flags'],
			],
			[
				'id'      => 'format_as_you_type',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Format while typing', 'hubu-panel' ),
				'default' => $defaults['format_as_you_type'],
			],
			[
				'id'      => 'format_on_display',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Format the stored value on load', 'hubu-panel' ),
				'desc'    => esc_html__( 'Reformats an existing number when the field is initialised.', 'hubu-panel' ),
				'default' => $defaults['format_on_display'],
			],
			[
				'id'      => 'strict_mode',
				'type'    => 'switcher',
				'title'   => esc_html__( 'Strict mode', 'hubu-panel' ),
				'desc'    => esc_html__( 'Blocks invalid characters and stops input past the maximum length of the selected country.', 'hubu-panel' ),
				'default' => $defaults['strict_mode'],
			],
		];

		$advanced = [
			[
				'type'    => 'subheading',
				'content' => esc_html__( 'Advanced Settings', 'hubu-panel' ),
			],
			[
				'id'    => 'minlength',
				'type'  => 'number',
				'title' => esc_html__( 'Minimum number length', 'hubu-panel' ),
				'desc'  => esc_html__( 'Characters in the submitted number, country code included. Leave it empty and the phone library decides, which it does per country — that is almost always the better answer, because valid numbers are as short as seven characters in some countries and as long as sixteen in others.', 'hubu-panel' ),
			],
			[
				'id'    => 'maxlength',
				'type'  => 'number',
				'title' => esc_html__( 'Maximum number length', 'hubu-panel' ),
				'desc'  => esc_html__( 'Characters in the submitted number, country code included. Leave it empty for the phone library\'s own per-country limits. Setting it below 16 will refuse valid numbers from some countries.', 'hubu-panel' ),
			],
			[
				'id'    => 'class',
				'type'  => 'text',
				'title' => esc_html__( 'CSS class', 'hubu-panel' ),
			],
		];

		$fields = array_merge( $basic, $extra_basic, $country, $behaviour, $advanced );

		/**
		 * Filters the phone element settings shown in the form builders.
		 *
		 * @since 1.0.0
		 * @param array $fields UPF field definitions.
		 */
		return (array) apply_filters( 'hubu/phone/builder_fields', $fields );
	}

	/**
	 * Reads the saved phone element settings for a form builder context.
	 *
	 * @param string $context Auth or account context.
	 * @return array<string,mixed> Raw settings merged over the defaults.
	 */
	public static function get_settings( string $context ): array {
		if ( isset( self::$settings_cache[ $context ] ) ) {
			return self::$settings_cache[ $context ];
		}

		$settings = self::defaults();

		if ( isset( self::STORES[ $context ] ) ) {
			$store = self::STORES[ $context ];
			// A language may have its own copy of the registration form
			// (multilingual layer); its phone field then configures this.
			$name   = self::CONTEXT_AUTH === $context ? (string) apply_filters( 'hubu/auth/form_option', $store['option'] ) : $store['option'];
			$option = get_option( '' !== $name ? $name : $store['option'] );
			$form   = ( is_array( $option ) && ! empty( $option[ $store['key'] ] ) ) ? $option[ $store['key'] ] : [];

			if ( is_array( $form ) ) {
				foreach ( $form as $element ) {
					if ( ! is_array( $element ) || ( $element['_type'] ?? '' ) !== 'phone' ) {
						continue;
					}
					// Only keys we know about, so stray builder data never leaks to JS.
					foreach ( array_keys( $settings ) as $key ) {
						if ( array_key_exists( $key, $element ) ) {
							$settings[ $key ] = $element[ $key ];
						}
					}
					break;
				}
			}
		}

		/**
		 * Filters the raw phone settings before they are normalized.
		 *
		 * @since 1.0.0
		 * @param array  $settings Raw settings.
		 * @param string $context  Form builder context.
		 */
		$settings = (array) apply_filters( 'hubu/phone/settings', $settings, $context );

		self::$settings_cache[ $context ] = $settings;

		return $settings;
	}

	/**
	 * Builds the payload handed to the front-end script.
	 *
	 * @param string $context Auth or account context.
	 * @return array
	 */
	public static function build( string $context ): array {
		$settings = self::get_settings( $context );
		$defaults = self::defaults();

		$only    = Phone_Countries::sanitize_list( $settings['only_countries'] );
		$exclude = Phone_Countries::sanitize_list( $settings['exclude_countries'] );
		$order   = Phone_Countries::sanitize_list( $settings['country_order'] );

		// intl-tel-input ignores excludeCountries when onlyCountries is set;
		// resolve it here so the admin sees the list they configured.
		if ( ! empty( $only ) ) {
			$exclude = [];
			$order   = array_values( array_intersect( $order, $only ) );
		} elseif ( ! empty( $exclude ) ) {
			$order = array_values( array_diff( $order, $exclude ) );
		}

		$fallback = Phone_Countries::sanitize( $settings['geo_fallback'] ) ?: $defaults['geo_fallback'];
		$manual   = Phone_Countries::sanitize( $settings['initial_country'] );
		$is_auto  = ( $settings['country_mode'] ?? $defaults['country_mode'] ) !== 'manual';

		// A manual mode with no valid country left is meaningless — fall back
		// to automatic detection rather than rendering an empty selector.
		if ( ! $is_auto && $manual === '' ) {
			$is_auto = true;
		}

		$source = in_array( $settings['geo_source'] ?? '', self::GEO_SOURCES, true )
			? $settings['geo_source']
			: $defaults['geo_source'];

		$resolved = ( $is_auto && $source !== 'browser' ) ? self::detect_country() : '';

		// Never hand back a country the form is not allowed to use.
		$resolved = self::restrict( $resolved, $only, $exclude );
		$manual   = self::restrict( $manual, $only, $exclude );
		$fallback = self::restrict( $fallback, $only, $exclude );

		// Whether the browser is still allowed to resolve the country itself.
		$browser_lookup = $is_auto && $resolved === '' && $source !== 'server';

		if ( ! $is_auto ) {
			$initial = $manual !== '' ? $manual : ( $fallback !== '' ? $fallback : 'us' );
		} elseif ( $resolved !== '' ) {
			$initial = $resolved;
		} elseif ( $browser_lookup ) {
			// "auto" makes the browser script resolve the country (initialCountryLookup).
			$initial = 'auto';
		} else {
			// Server only detection that came back empty: nothing will resolve
			// it later, so start from the fallback instead of hanging on auto.
			$initial = $fallback !== '' ? $fallback : 'us';
		}

		$options = [
			'initialCountry'   => $initial,
			'onlyCountries'    => $only,
			'excludeCountries' => $exclude,
			'countryOrder'     => ! empty( $order ) ? $order : null,
			'separateDialCode' => self::to_bool( $settings['separate_dial_code'], $defaults['separate_dial_code'] ),
			'nationalMode'     => self::to_bool( $settings['national_mode'], $defaults['national_mode'] ),
			'allowDropdown'    => self::to_bool( $settings['allow_dropdown'], $defaults['allow_dropdown'] ),
			'countrySearch'    => self::to_bool( $settings['country_search'], $defaults['country_search'] ),
			'showFlags'        => self::to_bool( $settings['show_flags'], $defaults['show_flags'] ),
			'formatOnDisplay'  => self::to_bool( $settings['format_on_display'], $defaults['format_on_display'] ),
			'formatAsYouType'  => self::to_bool( $settings['format_as_you_type'], $defaults['format_as_you_type'] ),
			'strictMode'       => self::to_bool( $settings['strict_mode'], $defaults['strict_mode'] ),
			'autoPlaceholder'  => 'polite',
		];

		/**
		 * Filters the extra i18n strings handed to intl-tel-input.
		 *
		 * Use it to ship translated country names, e.g. on a Persian site.
		 *
		 * @since 1.0.0
		 * @param array  $i18n    Country code / UI string => translation.
		 * @param string $context Form builder context.
		 */
		$i18n = (array) apply_filters( 'hubu/phone/i18n', [], $context );
		if ( ! empty( $i18n ) ) {
			$options['i18n'] = $i18n;
		}

		$payload = [
			'context' => $context,
			'options' => $options,
			'geo'     => [
				// Only ask the browser to look the country up when the server
				// could not, and the admin did not opt out of client lookups.
				'enabled'  => $browser_lookup,
				'resolved' => $resolved,
				'fallback' => $fallback !== '' ? $fallback : 'us',
				/**
				 * Filters the browser side geolocation endpoint.
				 *
				 * The response must be JSON; `field` names the country code key.
				 *
				 * @since 1.0.0
				 * @param string $endpoint Lookup URL.
				 */
				'endpoint' => (string) apply_filters( 'hubu/phone/geo_endpoint', 'https://ipapi.co/json' ),
				'field'    => (string) apply_filters( 'hubu/phone/geo_field', 'country_code' ),
				// Cached in localStorage so a visitor is looked up once a week
				// at most, instead of on every single page view.
				'cacheTtl' => (int) apply_filters( 'hubu/phone/geo_cache_ttl', WEEK_IN_SECONDS ),
			],
		];

		/**
		 * Filters the complete phone payload sent to the front end.
		 *
		 * @since 1.0.0
		 * @param array  $payload Payload.
		 * @param string $context Form builder context.
		 */
		return (array) apply_filters( 'hubu/phone/config', $payload, $context );
	}

	/**
	 * Attaches the payload to an enqueued script handle.
	 *
	 * @param string $handle  Registered script handle.
	 * @param string $context Auth or account context.
	 */
	public static function localize( string $handle, string $context ): void {
		if ( self::$localized || ! wp_script_is( $handle, 'registered' ) ) {
			return;
		}

		// Every top level key is an array, so wp_localize_script leaves the
		// nested booleans and nulls intact instead of casting them to strings.
		wp_localize_script( $handle, self::JS_OBJECT, self::build( $context ) );

		self::$localized = true;
	}

	/**
	 * Resolves the visitor country server side.
	 *
	 * Only sources that are already available on the request are used — CDN and
	 * GeoIP headers, then the local WooCommerce MaxMind database. No outbound
	 * HTTP request is ever made here, so page rendering is never blocked.
	 *
	 * @return string Lowercase country code, or an empty string.
	 */
	public static function detect_country(): string {
		if ( self::$detected !== null ) {
			return self::$detected;
		}

		/**
		 * Short circuits server side country detection.
		 *
		 * @since 1.0.0
		 * @param string|null $country Country code, or null to keep detecting.
		 */
		$country = apply_filters( 'hubu/phone/pre_detect_country', null );
		$country = is_string( $country ) ? Phone_Countries::sanitize( $country ) : '';

		if ( $country === '' ) {
			$country = self::country_from_headers();
		}

		if ( $country === '' ) {
			$country = self::country_from_woocommerce();
		}

		/**
		 * Filters the detected visitor country.
		 *
		 * @since 1.0.0
		 * @param string $country Lowercase country code, or an empty string.
		 */
		self::$detected = Phone_Countries::sanitize( apply_filters( 'hubu/phone/detected_country', $country ) );

		return self::$detected;
	}

	/**
	 * Reads the country from CDN and GeoIP request headers.
	 *
	 * @return string
	 */
	private static function country_from_headers(): string {
		$keys = [
			'HTTP_CF_IPCOUNTRY',              // Cloudflare.
			'HTTP_CLOUDFRONT_VIEWER_COUNTRY', // AWS CloudFront.
			'HTTP_X_APPENGINE_COUNTRY',       // Google App Engine.
			'HTTP_X_COUNTRY_CODE',            // Common reverse proxies.
			'HTTP_X_GEOIP_COUNTRY',
			'GEOIP_COUNTRY_CODE',             // Apache / Nginx GeoIP module.
			'HTTP_GEOIP_COUNTRY_CODE',
		];

		// Cloudflare returns XX for unknown and T1 for Tor traffic.
		$invalid = [ 'xx', 't1', 'zz', 'eu', 'ap' ];

		foreach ( $keys as $key ) {
			if ( empty( $_SERVER[ $key ] ) ) {
				continue;
			}

			$value = strtolower( substr( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ), 0, 2 ) );

			if ( in_array( $value, $invalid, true ) ) {
				continue;
			}

			if ( Phone_Countries::exists( $value ) ) {
				return $value;
			}
		}

		return '';
	}

	/**
	 * Falls back to the WooCommerce geolocation database when available.
	 *
	 * @return string
	 */
	private static function country_from_woocommerce(): string {
		if ( ! class_exists( '\WC_Geolocation' ) ) {
			return '';
		}

		// Local MaxMind database only: no base country fallback (that would
		// pin every visitor to the store country) and no outbound API call
		// (that would block rendering on a third party request).
		$geo = \WC_Geolocation::geolocate_ip( '', false, false );

		return Phone_Countries::sanitize( $geo['country'] ?? '' );
	}

	/**
	 * Drops a country code that the configured allow/deny lists forbid.
	 *
	 * @param string   $code    Country code.
	 * @param string[] $only    Allowed countries.
	 * @param string[] $exclude Excluded countries.
	 * @return string
	 */
	private static function restrict( string $code, array $only, array $exclude ): string {
		if ( $code === '' ) {
			return '';
		}

		if ( ! empty( $only ) && ! in_array( $code, $only, true ) ) {
			return '';
		}

		if ( ! empty( $exclude ) && in_array( $code, $exclude, true ) ) {
			return '';
		}

		return $code;
	}

	/**
	 * Normalizes a UPF switcher value.
	 *
	 * A switcher that was saved in the off position is stored as an empty
	 * string, so only a null is treated as "never configured" — otherwise
	 * turning off a switch that defaults to on would be silently ignored.
	 * Settings that were never saved still hold the boolean default, because
	 * get_settings() merges the saved element over defaults().
	 *
	 * @param mixed $value   Saved value.
	 * @param bool  $default Value used when nothing was saved.
	 * @return bool
	 */
	private static function to_bool( $value, bool $default ): bool {
		if ( $value === null ) {
			return $default;
		}

		return filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE ) ?? $default;
	}
}

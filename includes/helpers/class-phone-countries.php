<?php
/**
 * ISO 3166-1 alpha-2 country data for the phone field.
 *
 * The list mirrors the country set shipped with the bundled intl-tel-input
 * build (assets/vendor/libs/intl-tel-input), so every code offered in the
 * admin selectors is guaranteed to resolve on the front end.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Phone_Countries class.
 */
class Phone_Countries {

	/**
	 * Memoized country list.
	 *
	 * @var array<string,string>|null
	 */
	private static ?array $list = null;

	/**
	 * Country codes (ISO 3166-1 alpha-2) mapped to their English display name.
	 *
	 * @return array<string,string>
	 */
	public static function all(): array {
		if ( self::$list !== null ) {
			return self::$list;
		}

		$countries = [
			'ac' => 'Ascension Island',
			'ad' => 'Andorra',
			'ae' => 'United Arab Emirates',
			'af' => 'Afghanistan',
			'ag' => 'Antigua & Barbuda',
			'ai' => 'Anguilla',
			'al' => 'Albania',
			'am' => 'Armenia',
			'ao' => 'Angola',
			'ar' => 'Argentina',
			'as' => 'American Samoa',
			'at' => 'Austria',
			'au' => 'Australia',
			'aw' => 'Aruba',
			'ax' => 'Åland Islands',
			'az' => 'Azerbaijan',
			'ba' => 'Bosnia & Herzegovina',
			'bb' => 'Barbados',
			'bd' => 'Bangladesh',
			'be' => 'Belgium',
			'bf' => 'Burkina Faso',
			'bg' => 'Bulgaria',
			'bh' => 'Bahrain',
			'bi' => 'Burundi',
			'bj' => 'Benin',
			'bl' => 'St. Barthélemy',
			'bm' => 'Bermuda',
			'bn' => 'Brunei',
			'bo' => 'Bolivia',
			'bq' => 'Caribbean Netherlands',
			'br' => 'Brazil',
			'bs' => 'Bahamas',
			'bt' => 'Bhutan',
			'bw' => 'Botswana',
			'by' => 'Belarus',
			'bz' => 'Belize',
			'ca' => 'Canada',
			'cc' => 'Cocos (Keeling) Islands',
			'cd' => 'Congo - Kinshasa',
			'cf' => 'Central African Republic',
			'cg' => 'Congo - Brazzaville',
			'ch' => 'Switzerland',
			'ci' => 'Côte d’Ivoire',
			'ck' => 'Cook Islands',
			'cl' => 'Chile',
			'cm' => 'Cameroon',
			'cn' => 'China',
			'co' => 'Colombia',
			'cr' => 'Costa Rica',
			'cu' => 'Cuba',
			'cv' => 'Cape Verde',
			'cw' => 'Curaçao',
			'cx' => 'Christmas Island',
			'cy' => 'Cyprus',
			'cz' => 'Czechia',
			'de' => 'Germany',
			'dj' => 'Djibouti',
			'dk' => 'Denmark',
			'dm' => 'Dominica',
			'do' => 'Dominican Republic',
			'dz' => 'Algeria',
			'ec' => 'Ecuador',
			'ee' => 'Estonia',
			'eg' => 'Egypt',
			'eh' => 'Western Sahara',
			'er' => 'Eritrea',
			'es' => 'Spain',
			'et' => 'Ethiopia',
			'fi' => 'Finland',
			'fj' => 'Fiji',
			'fk' => 'Falkland Islands',
			'fm' => 'Micronesia',
			'fo' => 'Faroe Islands',
			'fr' => 'France',
			'ga' => 'Gabon',
			'gb' => 'United Kingdom',
			'gd' => 'Grenada',
			'ge' => 'Georgia',
			'gf' => 'French Guiana',
			'gg' => 'Guernsey',
			'gh' => 'Ghana',
			'gi' => 'Gibraltar',
			'gl' => 'Greenland',
			'gm' => 'Gambia',
			'gn' => 'Guinea',
			'gp' => 'Guadeloupe',
			'gq' => 'Equatorial Guinea',
			'gr' => 'Greece',
			'gt' => 'Guatemala',
			'gu' => 'Guam',
			'gw' => 'Guinea-Bissau',
			'gy' => 'Guyana',
			'hk' => 'Hong Kong SAR China',
			'hn' => 'Honduras',
			'hr' => 'Croatia',
			'ht' => 'Haiti',
			'hu' => 'Hungary',
			'id' => 'Indonesia',
			'ie' => 'Ireland',
			'il' => 'Israel',
			'im' => 'Isle of Man',
			'in' => 'India',
			'io' => 'British Indian Ocean Territory',
			'iq' => 'Iraq',
			'ir' => 'Iran',
			'is' => 'Iceland',
			'it' => 'Italy',
			'je' => 'Jersey',
			'jm' => 'Jamaica',
			'jo' => 'Jordan',
			'jp' => 'Japan',
			'ke' => 'Kenya',
			'kg' => 'Kyrgyzstan',
			'kh' => 'Cambodia',
			'ki' => 'Kiribati',
			'km' => 'Comoros',
			'kn' => 'St. Kitts & Nevis',
			'kp' => 'North Korea',
			'kr' => 'South Korea',
			'kw' => 'Kuwait',
			'ky' => 'Cayman Islands',
			'kz' => 'Kazakhstan',
			'la' => 'Laos',
			'lb' => 'Lebanon',
			'lc' => 'St. Lucia',
			'li' => 'Liechtenstein',
			'lk' => 'Sri Lanka',
			'lr' => 'Liberia',
			'ls' => 'Lesotho',
			'lt' => 'Lithuania',
			'lu' => 'Luxembourg',
			'lv' => 'Latvia',
			'ly' => 'Libya',
			'ma' => 'Morocco',
			'mc' => 'Monaco',
			'md' => 'Moldova',
			'me' => 'Montenegro',
			'mf' => 'St. Martin',
			'mg' => 'Madagascar',
			'mh' => 'Marshall Islands',
			'mk' => 'North Macedonia',
			'ml' => 'Mali',
			'mm' => 'Myanmar (Burma)',
			'mn' => 'Mongolia',
			'mo' => 'Macao SAR China',
			'mp' => 'Northern Mariana Islands',
			'mq' => 'Martinique',
			'mr' => 'Mauritania',
			'ms' => 'Montserrat',
			'mt' => 'Malta',
			'mu' => 'Mauritius',
			'mv' => 'Maldives',
			'mw' => 'Malawi',
			'mx' => 'Mexico',
			'my' => 'Malaysia',
			'mz' => 'Mozambique',
			'na' => 'Namibia',
			'nc' => 'New Caledonia',
			'ne' => 'Niger',
			'nf' => 'Norfolk Island',
			'ng' => 'Nigeria',
			'ni' => 'Nicaragua',
			'nl' => 'Netherlands',
			'no' => 'Norway',
			'np' => 'Nepal',
			'nr' => 'Nauru',
			'nu' => 'Niue',
			'nz' => 'New Zealand',
			'om' => 'Oman',
			'pa' => 'Panama',
			'pe' => 'Peru',
			'pf' => 'French Polynesia',
			'pg' => 'Papua New Guinea',
			'ph' => 'Philippines',
			'pk' => 'Pakistan',
			'pl' => 'Poland',
			'pm' => 'St. Pierre & Miquelon',
			'pr' => 'Puerto Rico',
			'ps' => 'Palestinian Territories',
			'pt' => 'Portugal',
			'pw' => 'Palau',
			'py' => 'Paraguay',
			'qa' => 'Qatar',
			're' => 'Réunion',
			'ro' => 'Romania',
			'rs' => 'Serbia',
			'ru' => 'Russia',
			'rw' => 'Rwanda',
			'sa' => 'Saudi Arabia',
			'sb' => 'Solomon Islands',
			'sc' => 'Seychelles',
			'sd' => 'Sudan',
			'se' => 'Sweden',
			'sg' => 'Singapore',
			'sh' => 'St. Helena',
			'si' => 'Slovenia',
			'sj' => 'Svalbard & Jan Mayen',
			'sk' => 'Slovakia',
			'sl' => 'Sierra Leone',
			'sm' => 'San Marino',
			'sn' => 'Senegal',
			'so' => 'Somalia',
			'sr' => 'Suriname',
			'ss' => 'South Sudan',
			'st' => 'São Tomé & Príncipe',
			'sv' => 'El Salvador',
			'sx' => 'Sint Maarten',
			'sy' => 'Syria',
			'sz' => 'Eswatini',
			'tc' => 'Turks & Caicos Islands',
			'td' => 'Chad',
			'tg' => 'Togo',
			'th' => 'Thailand',
			'tj' => 'Tajikistan',
			'tk' => 'Tokelau',
			'tl' => 'Timor-Leste',
			'tm' => 'Turkmenistan',
			'tn' => 'Tunisia',
			'to' => 'Tonga',
			'tr' => 'Turkey',
			'tt' => 'Trinidad & Tobago',
			'tv' => 'Tuvalu',
			'tw' => 'Taiwan',
			'tz' => 'Tanzania',
			'ua' => 'Ukraine',
			'ug' => 'Uganda',
			'us' => 'United States',
			'uy' => 'Uruguay',
			'uz' => 'Uzbekistan',
			'va' => 'Vatican City',
			'vc' => 'St. Vincent & Grenadines',
			've' => 'Venezuela',
			'vg' => 'British Virgin Islands',
			'vi' => 'U.S. Virgin Islands',
			'vn' => 'Vietnam',
			'vu' => 'Vanuatu',
			'wf' => 'Wallis & Futuna',
			'ws' => 'Samoa',
			'xk' => 'Kosovo',
			'ye' => 'Yemen',
			'yt' => 'Mayotte',
			'za' => 'South Africa',
			'zm' => 'Zambia',
			'zw' => 'Zimbabwe',
		];

		/**
		 * Filters the country list used by the phone field selectors.
		 *
		 * Keys must be lowercase ISO 3166-1 alpha-2 codes supported by
		 * intl-tel-input; unknown codes are silently ignored by the library.
		 *
		 * @since 1.0.0
		 * @param array<string,string> $countries Country code => display name.
		 */
		self::$list = (array) apply_filters( 'hubu/phone/countries', $countries );

		return self::$list;
	}

	/**
	 * Country list formatted for a UPF select field, with the code appended.
	 *
	 * @return array<string,string>
	 */
	public static function for_select(): array {
		$options = [];
		foreach ( self::all() as $code => $name ) {
			$options[ $code ] = $name . ' (' . strtoupper( $code ) . ')';
		}

		return $options;
	}

	/**
	 * Checks whether a country code exists in the list.
	 *
	 * @param string $code Country code.
	 * @return bool
	 */
	public static function exists( string $code ): bool {
		return isset( self::all()[ strtolower( $code ) ] );
	}

	/**
	 * Normalizes an arbitrary value into a known lowercase country code.
	 *
	 * @param mixed $code Raw value.
	 * @return string Empty string when the code is unknown.
	 */
	public static function sanitize( $code ): string {
		if ( ! is_string( $code ) && ! is_numeric( $code ) ) {
			return '';
		}

		$code = strtolower( trim( (string) $code ) );

		return self::exists( $code ) ? $code : '';
	}

	/**
	 * Normalizes a list of country codes, dropping unknown and duplicate entries.
	 *
	 * @param mixed $codes Raw value.
	 * @return string[]
	 */
	public static function sanitize_list( $codes ): array {
		if ( empty( $codes ) ) {
			return [];
		}

		if ( is_string( $codes ) ) {
			$codes = preg_split( '/[\s,]+/', $codes ) ?: [];
		}

		if ( ! is_array( $codes ) ) {
			return [];
		}

		$clean = [];
		foreach ( $codes as $code ) {
			$code = self::sanitize( $code );
			if ( $code !== '' && ! in_array( $code, $clean, true ) ) {
				$clean[] = $code;
			}
		}

		return $clean;
	}
}

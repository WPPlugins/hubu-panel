<?php
/**
 * The naming rules every settings key has to satisfy.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Setting_Key class.
 *
 * `hubu_options` is one flat array shared by every module in both plugins, so a
 * key's name is the only thing keeping it apart from every other key. Nothing
 * enforced that: the guide's R3.6 says where settings live, never what to call
 * them, and 63 of the 136 keys drifted — seven different shapes for a boolean,
 * one of them negated, three names for the password-reset flow, five words for
 * "a length of time", and vendor keys like `twilio_from_number` sitting at the
 * top level of an array shared with the panel's colours.
 *
 * This class is the rule. It is pure — no WordPress, no state — so the audit
 * runs three ways off one definition:
 *
 *  - `Admin_Settings::add_section()` calls it under WP_DEBUG, which catches
 *    keys built at runtime (gateway credentials, SMS patterns, notification
 *    templates) that no static inventory can see;
 *  - `bin/audit-setting-keys.php` boots a real WordPress and audits everything
 *    both plugins actually registered;
 *  - the unit suite tests the rules themselves.
 *
 * BASELINE holds the keys that are already wrong. It exists so the rules can be
 * enforced today instead of after the rename, and it may only ever shrink:
 * `Setting_Key_Baseline_Test` fails both on a new violation and on a stale
 * entry, so a rename that lands without pruning the baseline is a red suite.
 *
 * @see docs/reviews/settings-key-naming-audit.md
 */
final class Setting_Key {

	/**
	 * Field types that render UI and store nothing.
	 *
	 * A field of one of these types must not carry an `id`: UPF persists any
	 * field that has one, so a subheading with an id becomes a row in
	 * `hubu_options` that no code ever reads.
	 */
	public const PRESENTATIONAL_TYPES = array(
		'subheading',
		'content',
		'submessage',
		'notice',
		'heading',
		'callback',
	);

	/**
	 * Field types whose value is a boolean.
	 */
	public const BOOLEAN_TYPES = array(
		'switcher',
	);

	/**
	 * Field types whose value is a number, and therefore has a unit.
	 */
	public const NUMERIC_TYPES = array(
		'number',
		'spinner',
		'slider',
	);

	/**
	 * Endings that state a number's unit unambiguously.
	 *
	 * A numeric key has to end in one of these. `_size`, `_time` and friends
	 * are exactly what this is here to stop: `otp_code_expiration` was minutes
	 * and `otp_code_resend_time` seconds, side by side in one tab, with neither
	 * saying so.
	 */
	public const UNIT_SUFFIXES = array(
		'bytes',
		'kb',
		'mb',
		'gb',
		'seconds',
		'minutes',
		'hours',
		'days',
		'px',
		'percent',
		'count',
		'length',
		'limit',
		'attempts',
		'per_ip',
		'per_minute',
		'per_hour',
		'per_day',
	);

	/**
	 * Tokens that are shortenings of a word rather than names in their own right.
	 *
	 * Real acronyms (otp, sms, url, ip, ttl, sid, css, wp) are fine and are
	 * deliberately absent.
	 */
	public const BANNED_ABBREVIATIONS = array(
		'addr',
		'attr',
		'btn',
		'ca',
		'cfg',
		'grav',
		'img',
		'msg',
		'pa',
		'pwd',
		'qty',
		'rl',
		'tpl',
		'usr',
	);

	/**
	 * One word per concept: token => the word to use instead.
	 *
	 * `forgot` and `pass` are the password-reset flow's two other names;
	 * `register` is the noun form of `registration`; `enable`/`disable` are the
	 * verb forms of the `_enabled` state a boolean key describes.
	 */
	public const PREFERRED_TERMS = array(
		'disable'  => 'enabled (never negate a boolean)',
		'enable'   => 'enabled',
		'forgot'   => 'password_reset',
		'pass'     => 'password',
		'register' => 'registration',
		'tpl'      => 'template',
	);

	/**
	 * Control names a key may not end in.
	 *
	 * `panel_typography_select` is named after the widget that edits it, not
	 * the thing it stores. Swap the select for a radio group and the key is a
	 * lie; every settings key could equally be called `_select`. The value is a
	 * typeface, so the key is `appearance_typography`.
	 */
	public const CONTROL_NAME_SUFFIXES = array(
		'button_set',
		'checkbox',
		'image_select',
		'radio',
		'select',
		'slider',
		'spinner',
		'switcher',
		'textarea',
	);

	/**
	 * Tokens that turn a key's meaning upside down.
	 */
	public const NEGATION_TOKENS = array(
		'disable',
		'disabled',
		'no',
		'not',
		'off',
		'without',
	);

	/**
	 * Module slugs a key may be prefixed with.
	 *
	 * `appearance` is a core concern rather than a module — it spans the panel
	 * and the auth screens, which is why neither owns it (see
	 * HubuPro\Core\Appearance).
	 */
	private const MODULE_SLUGS = array(
		'announcement',
		'appearance',
		'asset_cleanup',
		'auth',
		'multilingual',
		'notification',
		'panel',
		'private_message',
		'sms',
		'ticket',
		'woocommerce',
	);

	/**
	 * Keys that predate these rules and are exempt from them.
	 *
	 * EMPTY, AND IT STAYS EMPTY. It held 136 names while the rename ran; every
	 * one of them has been fixed. There is no longer such a thing as a settings
	 * key this project tolerates breaking the rules, so a violation is a
	 * mistake to correct rather than an entry to add.
	 *
	 * The migration that emptied it is recorded in
	 * docs/reviews/settings-key-naming-audit.md §7.
	 *
	 * @var array<int, string>
	 */
	public const BASELINE = array();

	/**
	 * The module slugs a key may start with.
	 *
	 * @return array<int, string>
	 */
	public static function module_slugs(): array {
		/**
		 * Filters the module slugs a settings key may be prefixed with.
		 *
		 * A third-party module that registers settings through
		 * `Admin_Settings::add_section()` adds its own slug here, so its keys
		 * are held to the same rule as Hubu's own rather than exempted from it.
		 *
		 * @since 1.0.0
		 *
		 * @param array<int, string> $slugs Module slugs.
		 */
		$slugs = apply_filters( 'hubu/settings/key_module_slugs', self::MODULE_SLUGS );

		return is_array( $slugs ) ? $slugs : self::MODULE_SLUGS;
	}

	/**
	 * Is this key on the list of known, scheduled-for-rename violations?
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	public static function is_baselined( string $key ): bool {
		return in_array( $key, self::BASELINE, true );
	}

	/**
	 * Everything wrong with one key, as sentences a developer can act on.
	 *
	 * An empty array means the key is fine. The baseline is NOT consulted here:
	 * this reports what is true, and callers decide what to do about the known
	 * ones. That is what lets the baseline test detect a stale entry.
	 *
	 * @param string $key  Setting key.
	 * @param string $type UPF field type, when known. Some rules need it.
	 * @return array<int, string>
	 */
	public static function violations( string $key, string $type = '' ): array {
		$out = array();

		if ( '' === $key ) {
			return array( 'A settings field has an empty id.' );
		}

		// K7 — presentation is not data.
		if ( in_array( $type, self::PRESENTATIONAL_TYPES, true ) ) {
			return array(
				sprintf(
					'"%1$s" is a %2$s field, which renders UI and stores nothing, but it carries an id — so UPF persists it as a row in hubu_options that nothing reads. Drop the id.',
					$key,
					$type
				),
			);
		}

		// K2 — shape.
		if ( ! (bool) preg_match( '/^[a-z0-9]+(_[a-z0-9]+)*$/', $key ) ) {
			$out[] = sprintf(
				'"%s" is not lowercase words joined by single underscores. No hyphens, no capitals, no leading or trailing underscore.',
				$key
			);
		}

		$tokens = explode( '_', $key );

		// K1 — module prefix. Two-word slugs have to be matched before the
		// single-word ones, hence a prefix match on the whole string.
		if ( ! self::has_module_prefix( $key ) ) {
			$out[] = sprintf(
				'"%1$s" does not start with the slug of the module that owns it. One of: %2$s. The prefix follows ownership, not the tab the field is displayed in.',
				$key,
				implode( ', ', self::module_slugs() )
			);
		}

		// K2 — invented shortenings.
		foreach ( $tokens as $token ) {
			if ( in_array( $token, self::BANNED_ABBREVIATIONS, true ) ) {
				$out[] = sprintf(
					'"%1$s" contains the abbreviation "%2$s". Spell the word out; only real acronyms (otp, sms, url, ip, ttl, sid, css, wp) stay short.',
					$key,
					$token
				);
			}
		}

		// K6 — one word per concept.
		foreach ( $tokens as $token ) {
			if ( isset( self::PREFERRED_TERMS[ $token ] ) ) {
				$out[] = sprintf(
					'"%1$s" uses "%2$s"; the project word is "%3$s".',
					$key,
					$token,
					self::PREFERRED_TERMS[ $token ]
				);
			}
		}

		// K2 — the key names the value, not the widget that edits it.
		foreach ( self::CONTROL_NAME_SUFFIXES as $control ) {
			if ( str_ends_with( $key, '_' . $control ) ) {
				$out[] = sprintf(
					'"%1$s" is named after its control ("%2$s"). Name it after what it stores — the control can change without the value changing.',
					$key,
					$control
				);
			}
		}

		// K3 — booleans are positive assertions and say so.
		if ( in_array( $type, self::BOOLEAN_TYPES, true ) && ! str_ends_with( $key, '_enabled' ) ) {
			$out[] = sprintf(
				'"%s" is a boolean and must end in _enabled, so that true always means the feature is on.',
				$key
			);
		}

		foreach ( $tokens as $token ) {
			if ( in_array( $token, self::NEGATION_TOKENS, true ) ) {
				$out[] = sprintf(
					'"%1$s" is negated by "%2$s". A key whose true means "off" reads backwards everywhere it is used.',
					$key,
					$token
				);
			}
		}

		// K5 — a number states its unit.
		if ( in_array( $type, self::NUMERIC_TYPES, true ) && ! self::states_a_unit( $key ) ) {
			$out[] = sprintf(
				'"%1$s" holds a number and must end in its unit. One of: %2$s.',
				$key,
				implode( ', ', self::UNIT_SUFFIXES )
			);
		}

		return array_values( array_unique( $out ) );
	}

	/**
	 * Audit the top-level fields of one section.
	 *
	 * Deliberately does not recurse. A container field — repeater, fieldset,
	 * tabbed, group, group_extend — stores its children INSIDE its own value,
	 * so `auth_basic_tabs` is one row of `hubu_options` holding `login_title`,
	 * `register_title` and the rest. Those short names are already scoped by
	 * the parent key, cannot collide with anything, and are not settings keys
	 * in the sense these rules are about. Auditing them produced a page of
	 * complaints about `label`, `icon` and `url` — names that are exactly right
	 * where they live.
	 *
	 * @param array<int, mixed> $fields UPF field definitions for one section.
	 * @return array<string, array<int, string>> Key => violations, for keys that have any.
	 */
	public static function audit_fields( array $fields ): array {
		$out = array();

		foreach ( $fields as $field ) {
			if ( ! is_array( $field ) || empty( $field['id'] ) ) {
				continue;
			}

			$id    = (string) $field['id'];
			$found = self::violations( $id, isset( $field['type'] ) ? (string) $field['type'] : '' );

			if ( array() !== $found ) {
				$out[ $id ] = $found;
			}
		}

		return $out;
	}

	/**
	 * Does the key start with a known module slug followed by an underscore?
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	private static function has_module_prefix( string $key ): bool {
		foreach ( self::module_slugs() as $slug ) {
			if ( str_starts_with( $key, $slug . '_' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Does the key end in one of the unit suffixes?
	 *
	 * Matched on whole tokens so `panel_avatar_max_kb` passes and a key that
	 * merely happens to end in the letters of a unit does not.
	 *
	 * @param string $key Setting key.
	 * @return bool
	 */
	private static function states_a_unit( string $key ): bool {
		foreach ( self::UNIT_SUFFIXES as $suffix ) {
			if ( str_ends_with( $key, '_' . $suffix ) ) {
				return true;
			}
		}

		return false;
	}
}

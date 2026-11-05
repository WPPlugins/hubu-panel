<?php
/**
 * The settings pages of the plugin.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use Hubu\Helper;

use Hubu\Traits\Hooker;

use UPF;

defined( 'ABSPATH' ) || exit;

/**
 * Admin_Settings class.
 *
 * @codeCoverageIgnore
 */
class Admin_Settings {

	use Hooker;

	public static string $prefix = 'hubu_options';

	/**
	 * Registers a settings section.
	 *
	 * `title` and `description` must already be translated by the caller. They
	 * are only escaped here: running a variable through esc_html__() would hide
	 * the string from the .pot scanner, so it could never actually be translated.
	 *
	 * A section that does not declare a `priority` gets the one `Section_Map`
	 * holds for its id. That is what keeps Free and Pro in the same order:
	 * both plugins register through here, so both read the same table instead
	 * of falling back to UPF's "whatever loaded first" counter.
	 *
	 * @param array $section Section definition.
	 */
	public static function add_section( array $section ) {
		$id       = sanitize_key( strtolower( $section['id'] ) );
		$priority = $section['priority'] ?? Section_Map::priority( $id );
		$fields   = isset( $section['fields'] ) ? apply_filters( 'hubu/settings/section/' . $id, $section['fields'] ) : [];

		self::audit_key_names( $id, (array) $fields );

		UPF::createSection(
			self::$prefix,
			array(
				'id'          => $id,
				'parent'      => isset( $section['parent'] ) ? sanitize_key( strtolower( $section['parent'] ) ) : null,
				'priority'    => null !== $priority ? esc_html( $priority ) : null,
				'title'       => isset( $section['title'] ) ? esc_html( $section['title'] ) : null,
				'description' => isset( $section['description'] ) ? esc_html( $section['description'] ) : null,
				'class'       => isset( $section['class'] ) ? sanitize_html_class( $section['class'] ) : null,
				'icon'        => isset( $section['icon'] ) ? esc_html( $section['icon'] ) : null,
				// Pill shown on the nav item and the section heading, for a
				// section that belongs to a paid tier. Already translated by
				// the caller; only escaped here, as with `title` above.
				'badge'       => isset( $section['badge'] ) ? esc_html( $section['badge'] ) : null,
				'fields'      => $fields,
			)
		);
	}

	/**
	 * The settings page, opened at one section.
	 *
	 * UPF names its tabs after the section titles as translated, never after
	 * their ids: `#tab=setup/pages` in English is a Persian slug on a Persian
	 * site, and an id such as `asset_cleanup` matches no tab in any language.
	 * So the hash is built the way UPF builds its `data-tab-id` — the parent's
	 * sanitized title, a slash, then the section's own — from the sections as
	 * registered.
	 *
	 * Sections are registered from `after_setup_theme` 125 up to `init` 9, so
	 * call this once they are all in, when a screen is drawn. Called earlier it
	 * finds few of them, and answers the bare settings page.
	 *
	 * @param string $id Section id.
	 *
	 * @return string The settings page, with that section's tab when it is registered.
	 */
	public static function section_url( string $id ): string {
		$page = Helper::get_admin_url( 'options' );
		$tab  = self::tab_id( sanitize_key( $id ) );

		return null === $tab ? $page : $page . '#tab=' . $tab;
	}

	/**
	 * A registered section's UPF tab id, or null when UPF draws no tab for it.
	 *
	 * UPF draws two levels only: a section whose parent is not registered, or
	 * is itself a sub-section, is dropped from the screen, so it has no tab.
	 *
	 * @param string $id Section id, as registered.
	 *
	 * @return string|null
	 */
	private static function tab_id( string $id ): ?string {
		$sections = class_exists( 'UPF', false ) ? ( UPF::$args['sections'][ self::$prefix ] ?? [] ) : [];
		$by_id    = [];
		foreach ( (array) $sections as $section ) {
			if ( is_array( $section ) && isset( $section['id'] ) ) {
				$by_id[ (string) $section['id'] ] = $section;
			}
		}

		$section = $by_id[ $id ] ?? null;
		$tab     = sanitize_title( (string) ( $section['title'] ?? '' ) );
		if ( null === $section || '' === $tab ) {
			return null;
		}

		$parent = (string) ( $section['parent'] ?? '' );
		if ( '' === $parent ) {
			return $tab;
		}

		$top     = $by_id[ $parent ] ?? null;
		$top_tab = sanitize_title( (string) ( $top['title'] ?? '' ) );
		if ( null === $top || ! empty( $top['parent'] ) || '' === $top_tab ) {
			return null;
		}

		return $top_tab . '/' . $tab;
	}

	/**
	 * Complain, in development only, about a field id that breaks the naming rules.
	 *
	 * Runs here because this is the one funnel every settings field in both
	 * plugins passes through, and because it is the only place that sees the
	 * keys built at runtime — the SMS gateway credentials, the pattern rows and
	 * the notification templates are all assembled from ids that no static
	 * inventory could enumerate.
	 *
	 * Silent outside WP_DEBUG: a naming problem is a developer's to fix, and a
	 * notice on a production admin screen helps nobody who can act on it.
	 * Silent for the known violations too — those are tracked in
	 * `Setting_Key::BASELINE` and enforced by the unit suite, so repeating them
	 * on every page load would only train people to ignore the notice.
	 *
	 * @param string            $section_id Section the fields belong to.
	 * @param array<int, mixed> $fields     Field definitions, post-filter.
	 *
	 * @return void
	 */
	private static function audit_key_names( string $section_id, array $fields ): void {
		if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG || ! function_exists( '_doing_it_wrong' ) ) {
			return;
		}

		foreach ( Setting_Key::audit_fields( $fields ) as $key => $problems ) {
			if ( Setting_Key::is_baselined( (string) $key ) ) {
				continue;
			}

			_doing_it_wrong(
				__METHOD__,
				esc_html(
					sprintf(
						/* translators: 1: settings section id, 2: the naming problems found, joined. */
						__( 'Settings section "%1$s" registers a badly named field. %2$s', 'hubu-panel' ),
						$section_id,
						implode( ' ', (array) $problems )
					)
				),
				'1.1.0'
			);
		}
	}
}

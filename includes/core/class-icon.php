<?php
/**
 * Icon -- the one place a stored icon becomes a class the panel can draw.
 *
 * @since      1.0.4
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core;

defined( 'ABSPATH' ) || exit;

/*
 * HUBU DRAWS ITS ICONS WITH TABLER, AND ONLY TABLER.
 *
 * The admin icon picker (UPF `icon` field) offers Tabler icons and stores them
 * as `ti ti-{name}`: the class of the Tabler WEBFONT that wp-admin loads. The
 * panel and the sign-in pages draw Tabler from `iconify-icons.css` instead,
 * which has no `.ti-{name}` rules at all and answers only to `tabler-{name}`.
 * A stored value therefore has to be translated before it is printed, and until
 * now four classes each did it their own way while three views did not do it at
 * all -- so a sub-menu icon, the mobile menu toggle and the avatar buttons drew
 * an empty box.
 *
 * `tabler()` is that translation, once. It also refuses to print anything that
 * is not Tabler: Font Awesome is loaded in wp-admin for the framework's own
 * chrome and nowhere else, so a stored `fas fa-check` -- a placeholder that
 * older versions saved over a real default -- would draw nothing. A known Font
 * Awesome name is mapped to its Tabler twin; an unknown one gets the fallback.
 */

/**
 * Icon class.
 */
final class Icon {

	/**
	 * What a missing, unknown or unsupported icon is drawn as.
	 */
	public const FALLBACK = 'point';

	/**
	 * Picker names the panel stylesheet has no glyph for.
	 *
	 * The picker is Tabler 3.49 and `iconify-icons.css` was built from an older
	 * set, so these exist in wp-admin and are blank in the panel. They are kept
	 * out of the picker and, if one was already saved, drawn as {@see FALLBACK}.
	 * A test compares this list with the two files, so it cannot go stale.
	 *
	 * @var string[]
	 */
	public const UNSUPPORTED = array(
		'12-hours',
		'123',
		'24-hours',
		'2fa',
		'360',
		'360-view',
		'3d-cube-sphere',
		'3d-cube-sphere-off',
		'3d-rotate',
		'circle-0',
		'circle-1',
		'circle-2',
		'circle-3',
		'circle-4',
		'circle-5',
		'circle-6',
		'circle-7',
		'circle-8',
		'circle-9',
		'circle-dashed-letter-letter-v',
		'code-asterix',
		'discount-2',
		'discount-2-off',
		'discount-check',
		'hand-rock',
		'hexagon-0',
		'hexagon-1',
		'hexagon-2',
		'hexagon-3',
		'hexagon-4',
		'hexagon-5',
		'hexagon-6',
		'hexagon-7',
		'hexagon-8',
		'hexagon-9',
		'kering',
		'mood-suprised',
		'seeding',
		'seeding-filled',
		'seeding-off',
		'shi-jumping',
		'sort-deacending-small-big',
		'square-0',
		'square-1',
		'square-2',
		'square-3',
		'square-4',
		'square-5',
		'square-6',
		'square-7',
		'square-8',
		'square-9',
	);

	/**
	 * Tabler renamed these; the old name is what may already be saved.
	 *
	 * @var array<string,string>
	 */
	public const RENAMED = array(
		'12-hours' => 'hours-12',
		'24-hours' => 'hours-24',
	);

	/**
	 * Font Awesome name (without `fa-`) => Tabler name, for icons saved before
	 * the picker was Tabler-only or left behind by a placeholder default.
	 *
	 * @var array<string,string>
	 */
	public const FONT_AWESOME = array(
		'check'              => 'check',
		'external-link-alt'  => 'external-link',
		'external-link'      => 'external-link',
		'envelope'           => 'mail',
		'times'              => 'x',
		'star'               => 'star',
		'life-ring'          => 'lifebuoy',
		'id-badge'           => 'id-badge',
		'bell'               => 'bell',
		'comment-dots'       => 'message-dots',
		'shopping-cart'      => 'shopping-cart',
		'cart-shopping'      => 'shopping-cart',
		'plus-circle'        => 'circle-plus',
		'list'               => 'list',
		'globe'              => 'world',
		'file-image'         => 'photo',
		'bullhorn'           => 'speakerphone',
		'palette'            => 'palette',
		'key'                => 'key',
		'user'               => 'user',
		'users'              => 'users',
		'tag'                => 'tag',
		'home'               => 'home',
		'cog'                => 'settings',
		'check-circle'       => 'circle-check',
		'question-circle'    => 'help-circle',
		'sign-in-alt'        => 'login',
		'sign-out-alt'       => 'logout',
		'lock'               => 'lock',
		'file'               => 'file',
		'link'               => 'link',
		'heart'              => 'heart',
		'info-circle'        => 'info-circle',
		'exclamation-circle' => 'alert-circle',
		'calendar-alt'       => 'calendar',
		'download'           => 'download',
		'upload'             => 'upload',
		'trash'              => 'trash',
		'edit'               => 'edit',
		'search'             => 'search',
		'phone'              => 'phone',
		'bars'               => 'menu-2',
		'credit-card'        => 'credit-card',
		'receipt'            => 'receipt',
		'newspaper'          => 'news',
		'chart-pie'          => 'chart-pie',
		'sitemap'            => 'sitemap',
		'arrows-alt'         => 'arrows-move',
		'file-alt'           => 'file-text',
		'sticky-note'        => 'note',
		'clone'              => 'copy',
		'id-card'            => 'id',
		'id-card-alt'        => 'id',
		'birthday-cake'      => 'cake',
		'user-shield'        => 'shield',
		'toggle-off'         => 'toggle-left',
		'plus'               => 'plus',
		'minus'              => 'minus',
		'times-circle'       => 'circle-x',
		'angle-right'        => 'chevron-right',
		'angle-left'         => 'chevron-left',
		'chevron-down'       => 'chevron-down',
		'comment'            => 'message',
		'comments'           => 'messages',
		'headset'            => 'headset',
		'paperclip'          => 'paperclip',
		'print'              => 'printer',
		'eye'                => 'eye',
		'image'              => 'photo',
		'camera'             => 'camera',
		'folder'             => 'folder',
		'shield-alt'         => 'shield',
		'user-circle'        => 'user-circle',
		'dashboard'          => 'dashboard',
		'tachometer-alt'     => 'dashboard',
	);

	/**
	 * Turn a stored icon into the classes the panel stylesheet understands.
	 *
	 * Accepts `ti ti-{name}` (the picker), `ti tabler-{name}` (already panel
	 * ready), a bare `tabler-{name}`, or a Font Awesome class. Anything else is
	 * drawn as the fallback.
	 *
	 * @param string|null $stored   The stored value.
	 * @param string      $fallback Tabler name to use when nothing usable is stored.
	 * @return string `ti tabler-{name}`; empty only when nothing is stored and no fallback was given.
	 */
	public static function tabler( ?string $stored, string $fallback = self::FALLBACK ): string {
		$name = self::name( (string) $stored );

		if ( '' === $name ) {
			$name = self::clean( $fallback );
		}

		return '' === $name ? '' : 'ti tabler-' . $name;
	}

	/**
	 * The Tabler name behind a stored value, or `''` when there is none to draw.
	 *
	 * @param string $stored The stored value.
	 * @return string
	 */
	public static function name( string $stored ): string {
		$stored = strtolower( trim( $stored ) );

		if ( '' === $stored ) {
			return '';
		}

		if ( 1 === preg_match( '/(?:^|\s)tabler-([a-z0-9-]+)/', $stored, $match )
			|| 1 === preg_match( '/(?:^|\s)ti-([a-z0-9-]+)/', $stored, $match ) ) {
			return self::supported( $match[1] );
		}

		if ( 1 === preg_match( '/(?:^|\s)fa-([a-z0-9-]+)/', $stored, $match ) ) {
			return self::FONT_AWESOME[ $match[1] ] ?? self::FALLBACK;
		}

		return '';
	}

	/**
	 * Whether the panel stylesheet can draw this Tabler name.
	 *
	 * @param string $name Tabler name.
	 * @return bool
	 */
	public static function is_supported( string $name ): bool {
		return ! in_array( $name, self::UNSUPPORTED, true );
	}

	/**
	 * Drop the icons the panel cannot draw from the picker's list.
	 *
	 * Hooked on `upf_field_icon_add_icons`.
	 *
	 * @param mixed $lists The picker's icon lists.
	 * @return mixed
	 */
	public static function filter_picker( $lists ) {
		if ( ! is_array( $lists ) ) {
			return $lists;
		}

		foreach ( $lists as $index => $list ) {
			if ( ! is_array( $list ) || ! isset( $list['icons'] ) || ! is_array( $list['icons'] ) ) {
				continue;
			}

			$lists[ $index ]['icons'] = array_values(
				array_filter(
					$list['icons'],
					static function ( $icon ): bool {
						return 1 !== preg_match( '/(?:^|\s)ti-([a-z0-9-]+)$/', (string) $icon, $match )
							|| self::is_supported( $match[1] );
					}
				)
			);
		}

		return $lists;
	}

	/**
	 * A supported name: renamed where Tabler renamed it, fallback where blank.
	 *
	 * @param string $name Tabler name.
	 * @return string
	 */
	private static function supported( string $name ): string {
		if ( isset( self::RENAMED[ $name ] ) ) {
			return self::RENAMED[ $name ];
		}

		return self::is_supported( $name ) ? $name : self::FALLBACK;
	}

	/**
	 * A caller-supplied Tabler name, reduced to what a class may contain.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function clean( string $name ): string {
		return strtolower( (string) preg_replace( '/[^a-z0-9-]/i', '', $name ) );
	}
}

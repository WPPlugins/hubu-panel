<?php
/**
 * Kses allow-lists for HTML that Hubu prints but did not write itself.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Kses class.
 */
final class Kses {

	/**
	 * Attributes WordPress allows on every post tag (see
	 * _wp_add_global_attributes()), repeated for the tags added below.
	 */
	private const GLOBAL_ATTRIBUTES = [
		'aria-describedby' => true,
		'aria-details'     => true,
		'aria-hidden'      => true,
		'aria-label'       => true,
		'aria-labelledby'  => true,
		'class'            => true,
		'data-*'           => true,
		'dir'              => true,
		'hidden'           => true,
		'id'               => true,
		'lang'             => true,
		'role'             => true,
		'style'            => true,
		'title'            => true,
	];

	/**
	 * Allowed HTML for a panel endpoint's rendered body.
	 *
	 * The body is admin-authored content run through wpautop, shortcodes and
	 * oEmbed, like post content, so it starts from WordPress's post allow-list
	 * and adds what that list strips from such output: oEmbed iframes and the
	 * form controls shortcodes render. Inline scripts stay out; a site that
	 * embeds a shortcode relying on one can allow it through the filter.
	 *
	 * @return array<string, array<string, bool>> Allowed tags and attributes, in wp_kses() format.
	 */
	public static function endpoint_content(): array {
		$additions = [
			'form'     => [
				'action'       => true,
				'autocomplete' => true,
				'enctype'      => true,
				'method'       => true,
				'name'         => true,
				'novalidate'   => true,
				'target'       => true,
			],
			'input'    => [
				'accept'       => true,
				'autocomplete' => true,
				'checked'      => true,
				'disabled'     => true,
				'form'         => true,
				'max'          => true,
				'maxlength'    => true,
				'min'          => true,
				'minlength'    => true,
				'multiple'     => true,
				'name'         => true,
				'pattern'      => true,
				'placeholder'  => true,
				'readonly'     => true,
				'required'     => true,
				'size'         => true,
				'step'         => true,
				'type'         => true,
				'value'        => true,
			],
			'select'   => [
				'autocomplete' => true,
				'disabled'     => true,
				'form'         => true,
				'multiple'     => true,
				'name'         => true,
				'required'     => true,
				'size'         => true,
			],
			'option'   => [
				'disabled' => true,
				'label'    => true,
				'selected' => true,
				'value'    => true,
			],
			'optgroup' => [
				'disabled' => true,
				'label'    => true,
			],
			'iframe'   => [
				'allow'           => true,
				'allowfullscreen' => true,
				'frameborder'     => true,
				'height'          => true,
				'loading'         => true,
				'referrerpolicy'  => true,
				'sandbox'         => true,
				'src'             => true,
				'width'           => true,
			],
		];

		$allowed = wp_kses_allowed_html( 'post' );

		foreach ( $additions as $tag => $attributes ) {
			$allowed[ $tag ] = array_merge( $allowed[ $tag ] ?? [], self::GLOBAL_ATTRIBUTES, $attributes );
		}

		/**
		 * Filters the HTML allowed in a panel endpoint's rendered body.
		 *
		 * @since 1.0.0
		 *
		 * @param array $allowed Allowed tags and attributes, in wp_kses() format.
		 */
		return (array) apply_filters( 'hubu/panel/endpoint_content_allowed_html', $allowed );
	}
}

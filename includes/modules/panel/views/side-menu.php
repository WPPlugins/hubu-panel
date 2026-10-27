<?php
/**
 * Side Menu
 *
 * Shows Endpoints on the panel page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/side-menu.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 3.4.0
 */

use Hubu\Panel\PanelHelper;

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * loaded through Hubu\Template_Loader (Gamajo) which ends at WordPress' load_template(),
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound


/**
 * Filter the attributes rendered on the vertical menu element.
 *
 * @param array $attributes Attribute name => value map (e.g. data-bs-theme for semi-dark).
 */
$menu_attributes = apply_filters( 'hubu/panel/menu_attributes', [] );

/**
 * The sidebar brand: mark, name and the link they point at. Fixed defaults in
 * the free plugin, admin-managed once Hubu Pro filters it — same seam the
 * header user menu uses.
 *
 * @param array $brand {
 *     @type string $name   Brand name shown next to the mark.
 *     @type string $logo   Absolute URL of the brand mark.
 *     @type string $alt    Alt text for the mark.
 *     @type int    $width  Mark width in pixels.
 *     @type int    $height Mark height in pixels.
 *     @type string $url    Where the brand links to.
 * }
 */
$brand_url = PanelHelper::get_panel_url();
$brand     = apply_filters(
	'hubu/panel/brand',
	[
		'name'   => 'Hubu',
		'logo'   => HUBU_URL . 'assets/img/hubu-mark.svg',
		'alt'    => 'Hubu',
		'width'  => 32,
		'height' => 32,
		'url'    => $brand_url ? $brand_url : home_url( '/' ),
	]
);
?>
<aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme"
<?php
foreach ( $menu_attributes as $attribute => $value ) {
	printf( ' %s="%s"', esc_attr( $attribute ), esc_attr( $value ) );
}
?>
>
<div class="app-brand demo">
			<a href="<?php echo esc_url( $brand['url'] ); ?>" class="app-brand-link">
				<?php if ( ! empty( $brand['logo'] ) ) : ?>
				<span class="app-brand-logo demo">
					<img src="<?php echo esc_url( $brand['logo'] ); ?>"
						alt="<?php echo esc_attr( $brand['alt'] ); ?>"
						width="<?php echo esc_attr( $brand['width'] ); ?>"
						height="<?php echo esc_attr( $brand['height'] ); ?>">
				</span>
				<?php endif; ?>
				<span class="app-brand-text demo menu-text fw-bold ms-3"><?php echo esc_html( $brand['name'] ); ?></span>
			</a>

			<a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto">
				<i class="icon-base ti menu-toggle-icon d-none d-xl-block"></i>
				<i class="icon-base ti tabler-x d-block d-xl-none"></i>
			</a>
			</div>

	<div class="menu-inner-shadow"></div>

	<ul class="menu-inner py-1">
		<?php
		$endpoints = $panel->endpoints;
		foreach ( $endpoints as $endpoint ) :
			?>
			<?php
			if ( isset( $endpoint['choose_icon'] ) && strpos( $endpoint['choose_icon'], 'ti ti-' ) === 0 ) {
				$endpoint['choose_icon'] = str_replace( 'ti ti-', 'ti tabler-', $endpoint['choose_icon'] );
			}
			?>
			<?php if ( $endpoint['_enable'] === 'yes' ) : ?>
				<?php if ( $endpoint['_id'] === 'link' ) : ?>
					<?php $panel->template->set_template_data( $endpoint, 'endpoint' )->get_template_part( 'side-link' ); ?>
					<?php continue; ?>
				<?php endif; ?>
				<?php if ( $endpoint['_id'] === 'group' && ! empty( $endpoint['_subitems'] ) ) : ?>
					<?php $panel->template->set_template_data( $endpoint, 'endpoint' )->get_template_part( 'side-group' ); ?>
					<?php continue; ?>
				<?php endif; ?>
				<?php if ( $endpoint['_id'] === 'endpoint' ) : ?>
					<?php $panel->template->set_template_data( $endpoint, 'endpoint' )->get_template_part( 'side-endpoint' ); ?>
				<?php endif; ?>
			<?php endif; ?>
		<?php endforeach; ?>
	</ul>
</aside>

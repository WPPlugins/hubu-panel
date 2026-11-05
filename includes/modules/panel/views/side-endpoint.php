<?php
/**
 * Side Menu Endpoint
 *
 * Show endpoints on the panel page side section.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/side-group.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * 3.3.0 — prints an optional count badge. A module sets `badge` (and optionally
 * `badge_color`, a Bootstrap colour name, default `danger`) on the row through
 * the `hubu/panel/endpoints/tree` filter; an empty badge prints nothing.
 *
 * @package Hubu\Templates
 * @version 3.3.0
 */

use Hubu\Panel\PanelHelper;

defined( 'ABSPATH' ) || exit;
?>
<?php if ( $endpoint->visibility === 'all' || PanelHelper::user_can( $panel->user->ID, $endpoint->roles ?? array() ) ) : ?>
<li class="menu-item <?php echo sanitize_html_class( $endpoint->classes ); ?> <?php echo $panel->current_endpoint['slug'] == $endpoint->slug ? 'active' : ''; ?>">
	<a class="menu-link" href="<?php echo esc_url( PanelHelper::get_endpoint_url( $endpoint->slug ) ); ?>">
		<?php if ( $endpoint->icon !== 'none' ) : ?>
			<?php if ( $endpoint->icon === 'default' ) : ?>
				<i class="menu-icon <?php echo esc_attr( \Hubu\Core\Icon::tabler( (string) $endpoint->choose_icon ) ); ?>"></i>
			<?php endif; ?>
			<?php if ( $endpoint->icon === 'upload' ) : ?>
				<i class="<?php echo esc_attr( $endpoint->upload_icon ); ?>"></i>
			<?php endif; ?>
		<?php endif; ?>
		<div data-i18n="<?php echo esc_attr( $endpoint->label ); ?>"><?php echo esc_html( $endpoint->label ); ?></div>
		<?php if ( isset( $endpoint->badge ) && '' !== (string) $endpoint->badge ) : ?>
			<div class="badge rounded-pill bg-<?php echo esc_attr( sanitize_html_class( $endpoint->badge_color ?? 'danger', 'danger' ) ); ?> ms-auto"><?php echo esc_html( (string) $endpoint->badge ); ?></div>
		<?php endif; ?>
</a>
</li>
<?php endif; ?>

<?php
/**
 * Side Menu Links
 *
 * Show Links on the panel page side menu section.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/side-links.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 0.9.0
 */

use Hubu\Panel\PanelHelper;

defined( 'ABSPATH' ) || exit;
?>
<?php if ( ( $endpoint->visibility ?? 'all' ) === 'all' || PanelHelper::user_can( $panel->user->ID, $endpoint->roles ?? array() ) ) : ?>
	<li class="menu-item <?php echo sanitize_html_class( $endpoint->classes ?? '' ); ?>">
		<a class="menu-link" href="<?php echo esc_url( $endpoint->url ?? '' ); ?>"
			target="<?php echo empty( $endpoint->new_tab ) ? '_self' : '_blank'; ?>"
			<?php echo empty( $endpoint->new_tab ) ? '' : 'rel="noopener noreferrer"'; ?>>
			<?php if ( ( $endpoint->icon ?? 'none' ) !== 'none' ) : ?>
				<?php if ( $endpoint->icon === 'default' ) : ?>
					<i class="<?php echo esc_attr( \Hubu\Core\Icon::tabler( (string) ( $endpoint->choose_icon ?? '' ), '' ) ); ?>"></i>
				<?php endif; ?>
				<?php if ( $endpoint->icon === 'upload' ) : ?>
					<i class="<?php echo esc_attr( $endpoint->upload_icon ?? '' ); ?>"></i>
				<?php endif; ?>
			<?php endif; ?>
			<div data-i18n="<?php echo esc_attr( $endpoint->label ?? '' ); ?>"><?php echo esc_html( $endpoint->label ?? '' ); ?></div>
		</a>
	</li>
<?php endif; ?>

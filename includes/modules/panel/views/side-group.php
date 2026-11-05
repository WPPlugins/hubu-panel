<?php
/**
 * Side Menu Groups
 *
 * Show groups Endpoint on the panel page side section.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/side-group.php.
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

/*
 * The variables below are file-scope, not global: this file is only ever
 * loaded through Hubu\Template_Loader (Gamajo) which ends at WordPress' load_template(),
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

?>

<?php if ( ( $endpoint->visibility ?? 'all' ) === 'all' || PanelHelper::user_can( $panel->user->ID, $endpoint->roles ?? array() ) ) : ?>
	<li class="menu-item <?php echo empty( $endpoint->show_open ) ? '' : 'open'; ?> <?php echo sanitize_html_class( $endpoint->classes ?? '' ); ?>">
		<a class="menu-link menu-toggle" href="#">
			<?php if ( ( $endpoint->icon ?? 'none' ) !== 'none' ) : ?>
				<?php if ( $endpoint->icon === 'default' ) : ?>
					<i class="<?php echo esc_attr( \Hubu\Core\Icon::tabler( (string) ( $endpoint->choose_icon ?? '' ), '' ) ); ?>"></i>
				<?php endif; ?>
				<?php if ( $endpoint->icon === 'upload' ) : ?>
					<i class="<?php echo esc_attr( $endpoint->upload_icon ?? '' ); ?>"></i>
				<?php endif; ?>
			<?php endif; ?>
			<div data-i18n="<?php echo esc_attr( $endpoint->label ); ?>">
				<?php echo esc_html( $endpoint->label ); ?>
			</div>
		</a>
		<ul class="menu-sub">
			<?php foreach ( $endpoint->_subitems as $subitem ) : ?>
				<?php if ( ( $subitem['_enable'] ?? 'yes' ) !== 'yes' ) : ?>
					<?php continue; ?>
				<?php endif; ?>
				<?php if ( $subitem['_id'] === 'link' ) : ?>
					<?php $panel->template->set_template_data( $subitem, 'endpoint' )->get_template_part( 'side-link' ); ?>
					<?php continue; ?>
				<?php endif; ?>
				<?php if ( $subitem['_id'] === 'endpoint' ) : ?>
					<?php $panel->template->set_template_data( $subitem, 'endpoint' )->get_template_part( 'side-endpoint' ); ?>
				<?php endif; ?>
			<?php endforeach; ?>
		</ul>
	</li>
<?php endif; ?>

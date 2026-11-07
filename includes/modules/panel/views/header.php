<?php

/**
 * Header
 *
 * Header section of the panel page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/header.php.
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

use Hubu\Helper;
use Hubu\Panel\PanelHelper;
use Hubu\Panel\User_Menu;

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
 * The avatar dropdown. Items come from Hubu\Panel\User_Menu — a fixed list in
 * the free plugin, admin-managed once Hubu Pro filters it. The card, the logout
 * button and the role line are chrome around that list, not items in it.
 */
$role_slug  = $panel->user->roles[0] ?? '';
$role_names = wp_roles()->get_names();

$user_menu = [
	'items'       => User_Menu::items(),
	'avatar'      => \Hubu\Panel\Avatar::get()->resolver()->resolve( $panel->user->ID, 96 ),
	'role'        => isset( $role_names[ $role_slug ] ) ? translate_user_role( $role_names[ $role_slug ] ) : esc_html__( 'Member', 'hubu-panel' ),
	'card_url'    => PanelHelper::get_endpoint_url( 'account' ),
	'logout_url'  => wp_logout_url( home_url( '/' ) ),
	'show_card'   => (bool) Helper::get_settings( 'general.panel_header_user_card_enabled', true ),
	'show_logout' => (bool) Helper::get_settings( 'general.panel_header_logout_enabled', true ),
]; ?>

<?php do_action( 'hubu/panel/before_header' ); ?>
<nav
	class="layout-navbar <?php echo esc_attr( apply_filters( 'hubu/panel/container_class', 'container-fluid' ) ); ?> navbar-detached navbar navbar-expand-xl align-items-center bg-navbar-theme"
	id="layout-navbar">
	<div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
		<a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0)">
			<i class="ti tabler-menu-2 ti-sm"></i>
		</a>
	</div>

	<div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">
		<?php do_action( 'hubu/panel/before_header_bookmarks' ); ?>
		<?php do_action( 'hubu/panel/after_header_bookmarks' ); ?>
		<ul class="navbar-nav flex-row align-items-center ms-auto">
			<?php do_action( 'hubu/panel/before_header_items' ); ?>
			<!-- Style Switcher -->
			<li class="nav-item dropdown me-3 me-xl-2">
				<a
					class="nav-link dropdown-toggle hide-arrow btn btn-icon btn-text-secondary rounded-pill"
					id="nav-theme"
					href="javascript:void(0);"
					data-bs-toggle="dropdown">
					<i class="icon-base ti tabler-sun icon-22px theme-icon-active text-heading"></i>
					<span class="d-none ms-2" id="nav-theme-text"><?php esc_html_e( 'Toggle theme', 'hubu-panel' ); ?></span>
				</a>
				<ul class="dropdown-menu dropdown-menu-end" aria-labelledby="nav-theme-text">
					<li>
						<button
							type="button"
							class="dropdown-item align-items-center active"
							data-bs-theme-value="light"
							aria-pressed="false">
							<span><i class="icon-base ti tabler-sun icon-22px me-3" data-icon="sun"></i><?php echo esc_html_x( 'Light', 'theme mode', 'hubu-panel' ); ?></span>
						</button>
					</li>
					<li>
						<button
							type="button"
							class="dropdown-item align-items-center"
							data-bs-theme-value="dark"
							aria-pressed="true">
							<span><i class="icon-base ti tabler-moon-stars icon-22px me-3" data-icon="moon-stars"></i><?php echo esc_html_x( 'Dark', 'theme mode', 'hubu-panel' ); ?></span>
						</button>
					</li>
					<li>
						<button
							type="button"
							class="dropdown-item align-items-center"
							data-bs-theme-value="system"
							aria-pressed="false">
							<span><i
									class="icon-base ti tabler-device-desktop-analytics icon-22px me-3"
									data-icon="device-desktop-analytics"></i><?php echo esc_html_x( 'System', 'theme mode', 'hubu-panel' ); ?></span>
						</button>
					</li>
				</ul>
			</li>
			<!-- / Style Switcher-->

			<!-- User -->
			<li class="nav-item navbar-dropdown dropdown-user dropdown">
				<a
					class="nav-link dropdown-toggle hide-arrow p-0"
					href="javascript:void(0);"
					data-bs-toggle="dropdown">
					<div class="avatar avatar-online">
						<?php if ( $user_menu['avatar']->is_renderable_url() ) : ?>
							<img src="<?php echo esc_url( $user_menu['avatar']->url() ); ?>"
							<?php
							if ( $user_menu['avatar']->srcset() ) :
								?>
								srcset="<?php echo esc_attr( $user_menu['avatar']->srcset() ); ?>" sizes="40px"<?php endif; ?> alt="<?php echo esc_attr( $panel->user->display_name ); ?>" width="40" height="40" class="rounded-circle" />
						<?php else : ?>
							<?php
							/*
							 * The generated fallback is an inline SVG data URI and
							 * esc_url() strips the `data:` scheme, so an <img> here
							 * would have an empty src. Draw the theme's own initials
							 * badge instead.
							 */
							?>
							<span
								class="avatar-initial rounded-circle"
								style="background-color: hsl(<?php echo esc_attr( (string) $user_menu['avatar']->hue() ); ?> 62% 46%)"
								role="img"
								aria-label="<?php echo esc_attr( $panel->user->display_name ); ?>">
								<?php echo esc_html( $user_menu['avatar']->initials() ); ?>
							</span>
						<?php endif; ?>
					</div>
				</a>
				<ul class="dropdown-menu dropdown-menu-end">
					<?php if ( $user_menu['show_card'] ) : ?>
						<li>
							<a class="dropdown-item mt-0" href="<?php echo esc_url( $user_menu['card_url'] ); ?>">
								<div class="d-flex align-items-center">
									<div class="flex-shrink-0 me-2">
										<div class="avatar avatar-online">
											<?php if ( $user_menu['avatar']->is_renderable_url() ) : ?>
												<img src="<?php echo esc_url( $user_menu['avatar']->url() ); ?>"
												<?php
												if ( $user_menu['avatar']->srcset() ) :
													?>
													srcset="<?php echo esc_attr( $user_menu['avatar']->srcset() ); ?>" sizes="40px"<?php endif; ?> alt="<?php echo esc_attr( $panel->user->display_name ); ?>" width="40" height="40" class="rounded-circle" />
											<?php else : ?>
												<?php /* Inline fallback — see the navbar avatar above. */ ?>
												<span
													class="avatar-initial rounded-circle"
													style="background-color: hsl(<?php echo esc_attr( (string) $user_menu['avatar']->hue() ); ?> 62% 46%)"
													aria-hidden="true">
													<?php echo esc_html( $user_menu['avatar']->initials() ); ?>
												</span>
											<?php endif; ?>
										</div>
									</div>
									<div class="flex-grow-1">
										<h6 class="mb-0"><?php echo esc_html( $panel->user->display_name ); ?></h6>
										<small class="text-body-secondary"><?php echo esc_html( $user_menu['role'] ); ?></small>
									</div>
								</div>
							</a>
						</li>
						<li>
							<div class="dropdown-divider my-1 mx-n2"></div>
						</li>
					<?php endif; ?>

					<?php foreach ( $user_menu['items'] as $item ) : ?>
						<?php if ( 'divider' === $item['type'] ) : ?>
							<li>
								<div class="dropdown-divider my-1 mx-n2"></div>
							</li>
							<?php continue; ?>
						<?php endif; ?>
						<li>
							<a class="dropdown-item <?php echo esc_attr( $item['classes'] ); ?>"
								href="<?php echo esc_url( $item['url'] ); ?>"
								<?php echo $item['new_tab'] ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
								<span class="d-flex align-items-center align-middle">
									<?php if ( $item['icon'] ) : ?>
										<i class="flex-shrink-0 icon-base <?php echo esc_attr( $item['icon'] ); ?> me-3 icon-md"></i>
									<?php endif; ?>
									<span class="flex-grow-1 align-middle"><?php echo esc_html( $item['label'] ); ?></span>
									<?php if ( '' !== $item['badge'] ) : ?>
										<span class="flex-shrink-0 badge bg-<?php echo esc_attr( $item['badge_color'] ); ?> d-flex align-items-center justify-content-center"><?php echo esc_html( $item['badge'] ); ?></span>
									<?php endif; ?>
								</span>
							</a>
						</li>
					<?php endforeach; ?>

					<?php if ( $user_menu['show_logout'] ) : ?>
						<li>
							<div class="d-grid px-2 pt-2 pb-1">
								<a class="btn btn-sm btn-danger d-flex" href="<?php echo esc_url( $user_menu['logout_url'] ); ?>">
									<small class="align-middle"><?php esc_html_e( 'Log Out', 'hubu-panel' ); ?></small>
									<i class="icon-base ti tabler-logout ms-2 icon-14px"></i>
								</a>
							</div>
						</li>
					<?php endif; ?>
				</ul>
			</li>
			<!--/ User -->
			<?php do_action( 'hubu/panel/after_header_items' ); ?>
		</ul>
	</div>
</nav>
<!--<nav class="header-navbar navbar navbar-expand-lg align-items-center floating-nav navbar-light navbar-shadow">
	<div class="navbar-container d-flex content">
		<div class="bookmark-wrapper d-flex align-items-center">
			<ul class="nav navbar-nav d-xl-none">
				<li class="nav-item"><a class="nav-link menu-toggle" href="#"><i class="ficon" data-feather="menu"></i></a></li>
			</ul>
			<?php /*do_action( 'hubu/panel/before_header_bookmarks' ); */ ?>
			<ul class="nav navbar-nav">
				<li class="nav-item d-none d-lg-block" data-bs-toggle="tooltip" data-bs-placement="bottom" data-bs-original-title="<?php /*esc_attr_e('Dark mode', 'hubu') */ ?>"><a class="nav-link nav-link-style"><i class="ficon" data-feather="moon"></i></a></li>
				<li class="nav-item d-none d-md-block" data-bs-toggle="tooltip" data-bs-placement="bottom" data-bs-original-title="<?php /*esc_attr_e('Go to home', 'hubu') */ ?>"><a href="<?php /*echo site_url(); */ ?>" class="nav-link"><i class="ficon" data-feather="home"></i></a></li>
			</ul>
			<?php /*do_action( 'hubu/panel/after_header_bookmarks' ); */ ?>
		</div>
		<ul class="nav navbar-nav align-items-center ms-auto">
			<?php /*do_action( 'hubu/panel/before_header_items' ); */ ?>
			<li class="nav-item dropdown dropdown-user"><a class="nav-link dropdown-toggle dropdown-user-link" id="dropdown-user" href="#" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
					<div class="user-nav d-sm-flex d-none"><span class="user-name fw-bolder"><?php /*echo $panel->user->display_name */ ?></span><span class="user-status"><?php /*echo translate_user_role(wp_roles()->get_names()[$panel->user->roles[0]]); */ ?></span></div><span class="avatar"><img class="round" src="<?php /*echo get_avatar_url($panel->user->ID)  */ ?>" alt="avatar" height="40" width="40"><span class="avatar-status-online"></span></span>
				</a>
				<div class="dropdown-menu dropdown-menu-end" aria-labelledby="dropdown-user">
					<?php /*$dropdown = Helper::get_settings('general.panel_header_user_dropdown', []); */ ?>
					<?php /*foreach ($dropdown as $item) :*/ ?>
					<a class="dropdown-item" href="<?php /*echo esc_url($item['link']) */ ?>"><i class="me-50" data-feather="<?php /*esc_attr_e($item['icon']); */ ?>"></i><?php /*esc_html_e($item['label']); */ ?></a>
					<?php /*endforeach; */ ?>
					<div class="dropdown-divider"></div>
					<a class="dropdown-item" href="<?php /*echo wp_logout_url(); */ ?>"><i class="me-50" data-feather="power"></i><?php /*esc_html_e('Logout', 'hubu'); */ ?></a>
				</div>
			</li>
			<?php /*do_action( 'hubu/panel/after_header_items' ); */ ?>
		</ul>
	</div>
</nav>
-->
<?php do_action( 'hubu/panel/after_header' ); ?>
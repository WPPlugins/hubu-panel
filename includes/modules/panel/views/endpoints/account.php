<?php
/**
 * Profile endpoint content
 *
 * Show content of Account settings endpoint on the panel page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/panel/endpoints/account.php.
 *
 * HOWEVER, on occasion Hubu will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @package Hubu\Templates
 * @version 3.2.0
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

<div class="row">
	<div class="col-md-12">
		<ul class="nav nav-pills flex-column flex-md-row mb-4">
			<?php foreach ( $account->tabs as $tab => $detail ) : ?>
				<?php $slug = array_key_first( $account->tabs ) !== $tab ? $tab : ''; ?>
				<li class="nav-item">
					<a class="nav-link <?php echo esc_attr( $account->current_tab == $tab ? 'active' : '' ); ?>"
						href="<?php echo esc_url( PanelHelper::get_endpoint_url( $panel->current_endpoint['slug'], $slug ) ); ?>">
						<i class="icon-base ti <?php echo esc_attr( $detail['icon'] ); ?> icon-sm me-1_5"></i>
						<?php echo esc_html( $detail['title'] ); ?>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php if ( $account->current_tab == 'account' ) : ?>
			<div class="card mb-4">
				<h5 class="card-header"><?php esc_html_e( 'Profile Details', 'hubu-panel' ); ?></h5>
				<?php if ( $account->avatar_upload['enabled'] ) : ?>
				<div class="card-body">
					<div class="d-flex align-items-start align-items-sm-center gap-4"
						id="hubu-avatar-uploader"
						data-max-bytes="<?php echo esc_attr( $account->avatar_upload['max_bytes'] ); ?>"
						data-mimes="<?php echo esc_attr( implode( ',', $account->avatar_upload['mimes'] ) ); ?>"
						data-min-edge="<?php echo esc_attr( $account->avatar_upload['min_edge'] ); ?>">
						<img
								src="<?php echo esc_url( $account->avatar->url() ); ?>"
								<?php if ( $account->avatar->srcset() ) : ?>
								srcset="<?php echo esc_attr( $account->avatar->srcset() ); ?>" sizes="100px"
								<?php endif; ?>
								alt="<?php esc_attr_e( 'Your profile picture', 'hubu-panel' ); ?>"
								width="100" height="100"
								class="d-block w-px-100 h-px-100 rounded"
								id="uploadedAvatar"/>
						<div class="button-wrapper">
							<label for="upload" class="btn btn-primary me-2 mb-3" tabindex="0">
								<span class="d-none d-sm-block"><?php esc_html_e( 'Upload new photo', 'hubu-panel' ); ?></span>
								<i class="ti tabler-upload d-block d-sm-none"></i>
								<input
										type="file"
										id="upload"
										class="account-file-input"
										hidden
										accept="<?php echo esc_attr( implode( ',', $account->avatar_upload['mimes'] ) ); ?>"/>
							</label>
							<button type="button"
									class="btn btn-label-secondary account-image-reset mb-3"
									<?php disabled( false, $account->avatar_upload['has_upload'] ); ?>>
								<i class="ti tabler-trash d-block d-sm-none"></i>
								<span class="d-none d-sm-block"><?php esc_html_e( 'Remove', 'hubu-panel' ); ?></span>
							</button>

							<div class="text-muted">
								<?php
								printf(
									/* translators: 1: allowed formats, e.g. "JPG, PNG". 2: maximum file size, e.g. "2 MB". 3: minimum edge in pixels. */
									esc_html__( 'Allowed %1$s. Maximum size %2$s, at least %3$dpx on each side.', 'hubu-panel' ),
									esc_html( strtoupper( implode( ', ', $account->avatar_upload['formats'] ) ) ),
									esc_html( size_format( $account->avatar_upload['max_bytes'] ) ),
									(int) $account->avatar_upload['min_edge']
								);
								?>
							</div>
						</div>
					</div>
				</div>
				<?php endif; ?>
				<!-- form -->
				<hr class="my-0"/>
				<div class="card-body">
					<form class="validate-form" id="hubu-account-settings" method="POST">
						<div class="row">
							<?php
							$autofocus = 1;
							foreach ( $account->form as $field ) :
								/*
								 * A field with no type is skipped BEFORE the
								 * column wrapper is opened.
								 *
								 * `Account_Form_Service::fields()` no longer
								 * produces one, so this is here for the other
								 * source: `panel/account_form_fields` is a
								 * published filter, and a site adding a row
								 * through it has no obligation to get the
								 * shape right.
								 *
								 * Guarding here rather than inside the wrapper
								 * matters -- reading the type first is what
								 * used to print "Undefined array key" into the
								 * middle of the user's profile form, and the
								 * empty `col-md-6` left behind pushed
								 * everything after it half a row sideways.
								 */
								if ( empty( $field['type'] ) || ! \Hubu\Panel\Application\Account_Form_Service::is_valid_type( $field['type'] ) ) {
									// The type names a template file, so it is never a path (FP-10).
									continue;
								}
								?>
								<?php $field['autofocus'] = $autofocus; ?>
								<div class="mb-3 col-md-6">
									<?php $panel->template->set_template_data( $field, 'field' )->get_template_part( 'fields/' . $field['type'] ); ?>
								</div>
								<?php ++$autofocus; ?>
							<?php endforeach; ?>
							<?php
							/*
							 * Changing the email address or phone number without
							 * a code needs the current password (security audit
							 * FP-02), so the form offers the box whenever one of
							 * them can be edited. It is left empty for any other
							 * change.
							 */
							$identity_fields = array_values(
								array_filter(
									(array) $account->form,
									static fn( $row ): bool => is_array( $row ) && in_array( $row['type'] ?? '', [ 'email', 'phone' ], true ) && empty( $row['disable'] )
								)
							);
							if ( $identity_fields && \Hubu\Panel\Application\Profile_Service::asks_password_for_identity_change( get_current_user_id(), array_column( $identity_fields, 'type' ) ) ) :
								?>
								<div class="mb-3 col-md-6">
									<?php
									$panel->template->set_template_data(
										[
											'type'        => 'password',
											'name'        => 'current_password',
											'label'       => esc_html__( 'Current Password', 'hubu-panel' ),
											'placeholder' => esc_html__( '············', 'hubu-panel' ),
											'required'    => '',
											'class'       => '',
											'forgot'      => false,
										],
										'field'
									)->get_template_part( 'fields/password' );
									?>
									<div class="form-text"><?php esc_html_e( 'Needed only to change your email address or phone number.', 'hubu-panel' ); ?></div>
								</div>
							<?php endif; ?>
							<div class="col-12">
								<button type="submit" class="btn btn-primary mt-1 me-1">Save changes</button>
							</div>
					</form>
				</div>
				<!--/ form -->
			</div>
		<?php endif; ?>
		<!-- security -->
		<?php if ( $account->current_tab == 'security' ) : ?>
			<!-- Change Password -->
			<div class="card mb-4">
				<h5 class="card-header">Change Password</h5>
				<div class="card-body">
					<form id="hubu-account-security" action="" method="POST">
						<div class="row">
						<div class="col-md-6">
								<?php
								$confirm_password_field = [
									'type'        => 'password',
									'name'        => 'current_password',
									'label'       => esc_html__( 'Current Password', 'hubu-panel' ),
									'placeholder' => esc_html__( '············', 'hubu-panel' ),
									'required'    => 'required',
									'class'       => '',
									'forgot'      => false,
									'tabindex'    => 1,
									'autofocus'   => true,
								];
								$panel->template->set_template_data( $confirm_password_field, 'field' )->get_template_part( 'fields/password' );
								?>
							</div>
						</div>
						<div class="row">
							<div class="col-md-6">
								<?php
								$new_password_field = [
									'type'                => 'password',
									'name'                => 'new_password',
									'label'               => esc_html__( 'New Password', 'hubu-panel' ),
									'placeholder'         => esc_html__( '············', 'hubu-panel' ),
									'required'            => 'required',
									'class'               => '',
									'forgot'              => false,
									'confirm'             => true,
									'confirm_label'       => esc_html__( 'Confirm New Password', 'hubu-panel' ),
									'confirm_placeholder' => esc_html__( '············', 'hubu-panel' ),
									'tabindex'            => 2,
									'autofocus'           => true,
								];
								$panel->template->set_template_data( $new_password_field, 'field' )->get_template_part( 'fields/password' );
								?>
							</div>
							<div class="col-12 mb-4">
								<h6>Password Requirements:</h6>
								<ul class="ps-3 mb-0">
									<li class="mb-1">Minimum 8 characters long - the more, the better</li>
									<li class="mb-1">At least one lowercase character</li>
									<li>At least one number, symbol, or whitespace character</li>
								</ul>
							</div>
							<div>
								<button type="submit" class="btn btn-primary me-2">Save changes</button>
								<button type="reset" class="btn btn-label-secondary">Cancel</button>
							</div>
						</div>
					</form>
				</div>
			</div>
			<!--/ Change Password -->
		<?php endif; ?>
		<!--/ security -->
	</div>
</div>
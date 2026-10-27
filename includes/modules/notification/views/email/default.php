<?php
/**
 * Default HTML email view.
 *
 * Included by `Email_Channel::render_view()`
 * (`includes/modules/notification/infrastructure/class-email-channel.php`)
 * with exactly one variable in scope: `$vars`. That is the whole contract —
 * an earlier version of this file documented ten top-level variables it
 * never actually received, because the code that would have built them was
 * commented out and the include had no variable array at all (H6). Read only
 * from `$vars`, with `??` defaults, so a missing key degrades instead of
 * warning.
 *
 * `$vars` keys:
 *
 * - string       content      Already-rendered, escaped AND wp_kses_post()'d
 *                              body HTML. The sanitising pass lives in
 *                              `Template_Renderer::substitute_body()`, which
 *                              is what makes it apply to EVERY view including
 *                              third-party ones registered through
 *                              `hubu/notification/email_views`. This view
 *                              still escapes at output, as every view must;
 *                              kses over kses'd HTML changes nothing.
 *
 * - string       subject      Already-rendered email subject.
 * - string       site_name    get_bloginfo( 'name' ).
 * - string       site_url     home_url().
 * - string       logo         Attachment URL (or empty string) from the
 *                              `notification_email_logo` setting.
 * - string       signature    HTML from the `notification_email_signature` setting.
 * - string       footer_text  HTML from the `notification_email_footer` setting.
 * - WP_User|null user         The acting user, when the notification has one
 *                              AND it still resolves to a real WP_User.
 * - bool         is_rtl       is_rtl() at render time.
 *
 * No external assets: this file deliberately links no stylesheet or font —
 * most email clients strip a linked stylesheet anyway, and the previous
 * version's `fonts.googleapis.com` link leaked the recipient's IP to a third
 * party every time the message was opened. Web-safe font stacks only.
 *
 * @package Hubu\Notification
 */

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * included by Notification\Email_Channel via `include $view` inside a method,
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound


$content     = (string) ( $vars['content'] ?? '' ); // Already wp_kses_post()'d by the renderer — see the docblock above.
$subject     = (string) ( $vars['subject'] ?? '' );
$site_name   = (string) ( $vars['site_name'] ?? '' );
$site_url    = (string) ( $vars['site_url'] ?? '' );
$logo        = (string) ( $vars['logo'] ?? '' );
$signature   = (string) ( $vars['signature'] ?? '' );
$footer_text = (string) ( $vars['footer_text'] ?? '' );
$user        = $vars['user'] ?? null;
$is_rtl      = (bool) ( $vars['is_rtl'] ?? false );

$direction  = $is_rtl ? 'rtl' : 'ltr';
$text_align = $is_rtl ? 'right' : 'left';

$user_name = '';

if ( $user instanceof WP_User ) {
	$user_name = (string) $user->display_name;
}
?>
<!DOCTYPE html>
<html dir="<?php echo esc_attr( $direction ); ?>" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office">

<head>
	<meta charset="utf-8">
	<meta name="x-apple-disable-message-reformatting">
	<meta http-equiv="x-ua-compatible" content="ie=edge">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta name="format-detection" content="telephone=no, date=no, address=no, email=no">
	<!--[if mso]>
	<xml><o:officedocumentsettings><o:pixelsperinch>96</o:pixelsperinch></o:officedocumentsettings></xml>
	<![endif]-->
	<title><?php echo esc_html( $subject ); ?></title>
	<style>
		.hover-underline:hover {
			text-decoration: underline !important;
		}

		@media (max-width: 600px) {
			.sm-w-full {
				width: 100% !important;
			}

			.sm-px-24 {
				padding-left: 24px !important;
				padding-right: 24px !important;
			}

			.sm-py-32 {
				padding-top: 32px !important;
				padding-bottom: 32px !important;
			}
		}
	</style>
</head>

<body style="margin: 0; width: 100%; padding: 0; word-break: break-word; -webkit-font-smoothing: antialiased; background-color: #eceff1;">
	<div style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; display: none;"><?php echo esc_html( wp_strip_all_tags( $content, true ) ); ?></div>
	<div role="article" aria-roledescription="email" aria-label="<?php echo esc_attr( $site_name ); ?>" style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly;">
		<table style="width: 100%; font-family: Arial, Helvetica, sans-serif;" cellpadding="0" cellspacing="0" role="presentation">
			<tr>
				<td align="center" style="mso-line-height-rule: exactly; background-color: #eceff1; font-family: Arial, Helvetica, sans-serif;">
					<table class="sm-w-full" style="width: 600px; max-width: 600px;" cellpadding="0" cellspacing="0" role="presentation">
						<tr>
							<td class="sm-py-32 sm-px-24" style="mso-line-height-rule: exactly; padding: 48px; text-align: center; font-family: Arial, Helvetica, sans-serif;">
								<?php if ( '' !== $logo ) : ?>
									<a href="<?php echo esc_url( $site_url ); ?>" style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly;">
										<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $site_name ); ?>" style="max-height: 48px; border: 0;">
									</a>
								<?php else : ?>
									<a href="<?php echo esc_url( $site_url ); ?>" style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; color: #263238; text-decoration: none; font-size: 18px; font-weight: 700;">
										<?php echo esc_html( $site_name ); ?>
									</a>
								<?php endif; ?>
							</td>
						</tr>
						<tr>
							<td align="center" class="sm-px-24" style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly;">
								<table style="width: 100%;" cellpadding="0" cellspacing="0" role="presentation">
									<tr>
										<td class="sm-px-24" style="mso-line-height-rule: exactly; border-radius: 4px; background-color: #ffffff; padding: 48px; text-align: <?php echo esc_attr( $text_align ); ?>; font-family: Arial, Helvetica, sans-serif; font-size: 16px; line-height: 24px; color: #626262;">
											<?php if ( '' !== $user_name ) : ?>
												<p style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; margin-bottom: 0; font-size: 20px; font-weight: 600;"><?php esc_html_e( 'Hello', 'hubu-panel' ); ?></p>
												<p style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; margin-top: 0; font-size: 24px; font-weight: 700; color: #ff5850;"><?php echo esc_html( $user_name ); ?>!</p>
											<?php endif; ?>

											<div style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; margin: 0; margin-bottom: 24px; font-size: 16px; line-height: 24px; color: #626262;">
												<?php echo wp_kses_post( $content ); ?>
											</div>

											<?php if ( '' !== $signature ) : ?>
												<div style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; margin: 0; margin-top: 24px; font-size: 16px; line-height: 24px; color: #626262;">
													<?php echo wp_kses_post( $signature ); ?>
												</div>
											<?php endif; ?>
										</td>
									</tr>
									<tr>
										<td style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; height: 20px;"></td>
									</tr>
									<tr>
										<td style="mso-line-height-rule: exactly; padding-left: 48px; padding-right: 48px; font-family: Arial, Helvetica, sans-serif; font-size: 14px; color: #eceff1;">
											<?php if ( '' !== $footer_text ) : ?>
												<div style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; color: #263238; text-align: center;">
													<?php echo wp_kses_post( $footer_text ); ?>
												</div>
											<?php endif; ?>
											<p style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; color: #263238; text-align: center;">
												&copy; <?php echo esc_html( date_i18n( 'Y' ) ); ?> <?php echo esc_html( $site_name ); ?>
											</p>
											<p style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; color: #263238; text-align: center;">
												<?php echo esc_html( $site_url ); ?>
											</p>
										</td>
									</tr>
									<tr>
										<td style="font-family: Arial, Helvetica, sans-serif; mso-line-height-rule: exactly; height: 16px;"></td>
									</tr>
								</table>
							</td>
						</tr>
					</table>
				</td>
			</tr>
		</table>
	</div>
</body>

</html>

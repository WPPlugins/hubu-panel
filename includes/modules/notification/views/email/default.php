<?php
/**
 * Default HTML email view.
 *
 * Included by `Email_Channel::render_view()`
 * (`includes/modules/notification/infrastructure/class-email-channel.php`)
 * with exactly one variable in scope: `$vars`. That is the whole contract.
 * Read only from `$vars`, with `??` defaults, so a missing key degrades
 * instead of warning (a third-party caller may pass only the original keys).
 *
 * Full contract and client-engineering notes below the guard.
 *
 * @package Hubu\Notification
 */

defined( 'ABSPATH' ) || exit;

/*
 * `$vars` keys — original contract:
 *
 * - string       content      Already-rendered, escaped AND wp_kses_post()'d
 *                              body HTML (sanitised in
 *                              `Template_Renderer::substitute_body()`). Still
 *                              escaped at output here, as every view must.
 * - string       subject      Already-rendered email subject.
 * - string       site_name    Site title, entity-decoded.
 * - string       site_url     home_url().
 * - string       logo         Logo URL, or ''.
 * - string       signature    Signature HTML (brand-derived default when unset).
 * - string       footer_text  Footer HTML from `notification_email_footer`.
 * - WP_User|null user         The acting user, when there is one.
 * - bool         is_rtl       is_rtl() at render time.
 *
 * Added with this view (all optional):
 *
 * - string       brand_name    Brand name setting, falling back to site_name.
 * - string       site_host     Domain of site_url, e.g. example.com.
 * - string       lang          Site language tag (get_bloginfo( 'language' )).
 * - int          logo_width    Logo width in px (bounded by the channel).
 * - array        palette       Email_Palette::from_accent() tokens, all `#rrggbb`.
 * - bool         dark_mode     Emit prefers-color-scheme: dark rules.
 * - string       heading       Card heading ('' to hide).
 * - string       greeting_name Name to greet ('' to hide).
 * - string       preheader     Inbox preview text.
 * - bool         show_notice   Print the "why you got this" footer line.
 * - string       code          Highlighted code ('' to hide the code box).
 * - string       code_note     Caption under the code.
 * - string       action_url    Button URL ('' to hide the button).
 * - string       action_label  Button label.
 * - string       note          Small print under the code / button ('' to hide).
 *
 * Email-client engineering, in one place:
 *
 * - Table layout, every visual style inline. The <style> block is progressive
 *   enhancement only (mobile, dark mode, hover) — a client that strips it
 *   still renders the full light design.
 * - No external assets: no linked stylesheet, no web font (a font request
 *   leaks the recipient's IP to a third party on every open), no tracking
 *   pixel. Images are optional; with a blocked logo the alt text is the brand.
 * - Outlook (Word engine): MSO conditionals for the fixed-width wrapper,
 *   fonts, and a VML button; `width` attributes on images.
 * - Dark mode: `color-scheme` meta + `prefers-color-scheme` rules (Apple Mail,
 *   iOS, Outlook macOS) and `[data-ogsc]/[data-ogsb]` rules (Outlook.com).
 *   Colours are pre-checked for contrast by Email_Palette, so clients that
 *   force-invert (Gmail apps) still produce readable output.
 * - RTL: `dir` on <html>, the article and every layout table; alignment is
 *   computed, never assumed left.
 */

/*
 * The variables below are file-scope, not global: this file is only ever
 * included by Notification\Email_Channel via `include $view` inside a method,
 * so every name here lives in that function's scope and is discarded with it.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$content      = (string) ( $vars['content'] ?? '' );
$content      = function_exists( 'wpautop' ) ? wpautop( $content ) : $content; // wp_editor stores text without <p>.
$subject      = (string) ( $vars['subject'] ?? '' );
$site_name    = (string) ( $vars['site_name'] ?? '' );
$site_url     = (string) ( $vars['site_url'] ?? '' );
$logo         = (string) ( $vars['logo'] ?? '' );
$signature    = (string) ( $vars['signature'] ?? '' );
$footer_text  = (string) ( $vars['footer_text'] ?? '' );
$footer_text  = function_exists( 'wpautop' ) ? wpautop( $footer_text ) : $footer_text;
$is_rtl       = (bool) ( $vars['is_rtl'] ?? false );
$brand_name   = (string) ( $vars['brand_name'] ?? $site_name );
$site_host    = (string) ( $vars['site_host'] ?? $site_url );
$lang         = (string) ( $vars['lang'] ?? '' );
$logo_width   = max( 40, min( 280, (int) ( $vars['logo_width'] ?? 140 ) ) );
$dark_mode    = (bool) ( $vars['dark_mode'] ?? true );
$heading      = (string) ( $vars['heading'] ?? '' );
$preheader    = (string) ( $vars['preheader'] ?? '' );
$show_notice  = (bool) ( $vars['show_notice'] ?? true );
$code         = (string) ( $vars['code'] ?? '' );
$code_note    = (string) ( $vars['code_note'] ?? '' );
$action_url   = (string) ( $vars['action_url'] ?? '' );
$action_label = (string) ( $vars['action_label'] ?? '' );
$note         = (string) ( $vars['note'] ?? '' );

// Palette: every token is a validated #rrggbb (the channel re-validates
// filtered values); a caller that passes none gets the default brand palette.
$palette = \Hubu\Notification\Infrastructure\Email_Palette::from_accent( \Hubu\Notification\Infrastructure\Email_Palette::DEFAULT_ACCENT );

if ( isset( $vars['palette'] ) && is_array( $vars['palette'] ) ) {
	foreach ( array_keys( $palette ) as $token ) {
		$palette[ $token ] = \Hubu\Notification\Infrastructure\Email_Palette::normalize_hex( $vars['palette'][ $token ] ?? null ) ?? $palette[ $token ];
	}
}

$c = static function ( string $token ) use ( $palette ): string {
	return esc_attr( $palette[ $token ] );
};

$greeting_name = (string) ( $vars['greeting_name'] ?? '' );

if ( ! array_key_exists( 'greeting_name', $vars ) && ( $vars['user'] ?? null ) instanceof WP_User ) {
	$greeting_name = (string) $vars['user']->display_name;
}

$dir   = $is_rtl ? 'rtl' : 'ltr';
$align = $is_rtl ? 'right' : 'left';

// System fonts only, chosen by direction, never by language. RTL leads with
// Tahoma, which ships with Windows and macOS and carries Arabic-script glyphs
// (WordPress's admin makes the same choice); LTR uses each platform's UI font.
// Multi-word family names are left unquoted on purpose (valid CSS): quotes
// would be entity-encoded by esc_attr() inside the style attributes.
$font     = $is_rtl
	? 'Tahoma, Segoe UI, -apple-system, BlinkMacSystemFont, Arial, sans-serif'
	: '-apple-system, BlinkMacSystemFont, Segoe UI, Roboto, Helvetica Neue, Arial, sans-serif';
$mso_font = $is_rtl ? 'Tahoma, Arial, sans-serif' : 'Arial, sans-serif';
$mono     = 'ui-monospace, SFMono-Regular, Menlo, Consolas, Liberation Mono, Courier New, monospace';

// VML buttons have a fixed width; size it from the label.
$vml_width = max( 200, min( 520, (int) ( mb_strlen( $action_label ) * 9 + 64 ) ) );

$preheader_spacer = str_repeat( '&#847;&zwnj;&nbsp;', 60 );
?>
<!DOCTYPE html>
<html<?php echo '' !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : ''; ?> dir="<?php echo esc_attr( $dir ); ?>" xmlns="http://www.w3.org/1999/xhtml" xmlns:v="urn:schemas-microsoft-com:vml" xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:w="urn:schemas-microsoft-com:office:word">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<meta http-equiv="x-ua-compatible" content="ie=edge">
	<meta name="x-apple-disable-message-reformatting">
	<meta name="format-detection" content="telephone=no, date=no, address=no, email=no, url=no">
	<?php if ( $dark_mode ) : ?>
	<meta name="color-scheme" content="light dark">
	<meta name="supported-color-schemes" content="light dark">
	<?php else : ?>
	<meta name="color-scheme" content="light only">
	<meta name="supported-color-schemes" content="light">
	<?php endif; ?>
	<title><?php echo esc_html( $subject ); ?></title>
	<!--[if mso]>
	<noscript><xml><o:OfficeDocumentSettings><o:AllowPNG/><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml></noscript>
	<style>td,th,div,p,a,h1,h2,h3,span{font-family:<?php echo esc_attr( $mso_font ); ?> !important;}</style>
	<![endif]-->
	<style>
		:root { color-scheme: <?php echo $dark_mode ? 'light dark' : 'light only'; ?>; supported-color-schemes: <?php echo $dark_mode ? 'light dark' : 'light'; ?>; }
		body { margin: 0 !important; padding: 0 !important; width: 100% !important; -webkit-text-size-adjust: 100%; -ms-text-size-adjust: 100%; }
		table, td { border-collapse: collapse; mso-table-lspace: 0pt; mso-table-rspace: 0pt; }
		img { border: 0; outline: none; text-decoration: none; -ms-interpolation-mode: bicubic; }
		a[x-apple-data-detectors] { color: inherit !important; text-decoration: none !important; font-size: inherit !important; font-family: inherit !important; font-weight: inherit !important; line-height: inherit !important; }
		u + #body a { color: inherit; text-decoration: none; font-size: inherit; font-family: inherit; font-weight: inherit; line-height: inherit; }
		#MessageViewBody a { color: inherit; text-decoration: none; font-size: inherit; font-family: inherit; font-weight: inherit; line-height: inherit; }

		/* Admin-authored body copy (wp_editor output). */
		.hb-content p { margin: 0 0 16px; }
		.hb-content p:last-child { margin-bottom: 0; }
		.hb-content a { color: <?php echo $c( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $c() returns esc_attr()'d, hex-validated tokens. ?>; text-decoration: underline; }
		.hb-content h1, .hb-content h2, .hb-content h3 { margin: 0 0 12px; color: <?php echo $c( 'heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; line-height: 1.4; }
		.hb-content ul, .hb-content ol { margin: 0 0 16px; padding-<?php echo esc_attr( $align ); ?>: 22px; }
		.hb-content li { margin: 0 0 6px; }
		.hb-content img { max-width: 100%; height: auto; }
		.hb-content blockquote { margin: 0 0 16px; padding-<?php echo esc_attr( $align ); ?>: 14px; border-<?php echo esc_attr( $align ); ?>: 3px solid <?php echo $c( 'soft_border' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; }
		.hb-btn:hover { opacity: .92; }
		.hb-code { -webkit-user-select: all; user-select: all; }

		@media only screen and (max-width: 620px) {
			.hb-container { width: 100% !important; max-width: 100% !important; }
			.hb-outer { padding: 24px 12px !important; }
			.hb-pad { padding: 28px 22px !important; }
			.hb-h1 { font-size: 20px !important; }
			.hb-code { font-size: 28px !important; letter-spacing: 6px !important; }
			.hb-btn-table { width: 100% !important; }
			.hb-btn { display: block !important; }
		}
		<?php if ( $dark_mode ) : ?>

		@media (prefers-color-scheme: dark) {
			.hb-bg { background-color: <?php echo $c( 'dark_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-card { background-color: <?php echo $c( 'dark_surface' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; border-color: <?php echo $c( 'dark_border' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-accent-bar { background-color: <?php echo $c( 'accent' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-heading, .hb-content h1, .hb-content h2, .hb-content h3 { color: <?php echo $c( 'dark_heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-text, .hb-content { color: <?php echo $c( 'dark_text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-muted { color: <?php echo $c( 'dark_muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-faint { color: <?php echo $c( 'dark_faint' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-rule { border-color: <?php echo $c( 'dark_rule' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-link, .hb-content a { color: <?php echo $c( 'dark_link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-footer-link { color: <?php echo $c( 'dark_footer_link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-code-box { background-color: <?php echo $c( 'dark_soft_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; border-color: <?php echo $c( 'dark_soft_border' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
			.hb-code { color: <?php echo $c( 'dark_code' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		}
	</style>
	<style>
		/*
		 * Outlook.com / Outlook apps: [data-ogsc] = text colour, [data-ogsb] =
		 * background. Kept in its own block: clients that reject attribute
		 * selectors drop this block, never the one above.
		 */
		[data-ogsb] .hb-bg { background-color: <?php echo $c( 'dark_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		[data-ogsb] .hb-card { background-color: <?php echo $c( 'dark_surface' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		[data-ogsb] .hb-code-box { background-color: <?php echo $c( 'dark_soft_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		[data-ogsc] .hb-heading { color: <?php echo $c( 'dark_heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		[data-ogsc] .hb-text, [data-ogsc] .hb-content { color: <?php echo $c( 'dark_text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		[data-ogsc] .hb-muted { color: <?php echo $c( 'dark_muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		[data-ogsc] .hb-link, [data-ogsc] .hb-content a { color: <?php echo $c( 'dark_link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
		[data-ogsc] .hb-code { color: <?php echo $c( 'dark_code' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> !important; }
	</style>
	<?php else : ?>
	</style>
	<?php endif; ?>
</head>

<body id="body" class="hb-bg" style="margin: 0; padding: 0; width: 100%; background-color: <?php echo $c( 'bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; word-break: break-word; -webkit-font-smoothing: antialiased;">
	<?php if ( '' !== $preheader ) : ?>
	<div style="display: none; max-height: 0; max-width: 0; overflow: hidden; opacity: 0; mso-hide: all; font-size: 1px; line-height: 1px; color: <?php echo $c( 'bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;"><?php echo esc_html( $preheader ); ?><?php echo $preheader_spacer; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static entity string built above. ?></div>
	<?php endif; ?>

	<div role="article" aria-roledescription="email" aria-label="<?php echo esc_attr( $subject ); ?>"<?php echo '' !== $lang ? ' lang="' . esc_attr( $lang ) . '"' : ''; ?> dir="<?php echo esc_attr( $dir ); ?>" style="font-family: <?php echo esc_attr( $font ); ?>;">
		<table role="presentation" class="hb-bg" width="100%" cellpadding="0" cellspacing="0" border="0" style="width: 100%; background-color: <?php echo $c( 'bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;">
			<tr>
				<td align="center" class="hb-outer" style="padding: 40px 16px;">
					<!--[if mso]><table role="presentation" width="560" cellpadding="0" cellspacing="0" border="0" align="center" dir="<?php echo esc_attr( $dir ); ?>"><tr><td><![endif]-->
					<table role="presentation" class="hb-container" width="560" cellpadding="0" cellspacing="0" border="0" dir="<?php echo esc_attr( $dir ); ?>" style="width: 560px; max-width: 560px; margin: 0 auto;">

						<!-- Brand -->
						<tr>
							<td style="padding: 0 4px 20px; text-align: <?php echo esc_attr( $align ); ?>;">
								<a href="<?php echo esc_url( $site_url ); ?>" target="_blank" style="text-decoration: none;">
									<?php if ( '' !== $logo ) : ?>
										<img src="<?php echo esc_url( $logo ); ?>" width="<?php echo esc_attr( (string) $logo_width ); ?>" alt="<?php echo esc_attr( $brand_name ); ?>" style="display: inline-block; width: <?php echo esc_attr( (string) $logo_width ); ?>px; max-width: 100%; height: auto; border: 0; font-family: <?php echo esc_attr( $font ); ?>; font-size: 18px; font-weight: 700; color: <?php echo $c( 'heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;">
									<?php else : ?>
										<span style="display: inline-block; width: 10px; height: 10px; border-radius: 3px; background-color: <?php echo $c( 'accent' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; vertical-align: middle; font-size: 0; line-height: 0;">&nbsp;</span>&nbsp;
										<span class="hb-heading" style="font-family: <?php echo esc_attr( $font ); ?>; font-size: 18px; line-height: 24px; font-weight: 700; color: <?php echo $c( 'heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; vertical-align: middle; mso-line-height-rule: exactly;"><?php echo esc_html( $brand_name ); ?></span>
									<?php endif; ?>
								</a>
							</td>
						</tr>

						<!-- Card -->
						<tr>
							<td class="hb-card" style="background-color: <?php echo $c( 'surface' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; border: 1px solid <?php echo $c( 'border' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; border-radius: 12px; overflow: hidden;">
								<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" dir="<?php echo esc_attr( $dir ); ?>">
									<tr>
										<td class="hb-accent-bar" height="4" style="height: 4px; background-color: <?php echo $c( 'accent' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; border-radius: 11px 11px 0 0; font-size: 0; line-height: 0; mso-line-height-rule: exactly;">&nbsp;</td>
									</tr>
									<tr>
										<td class="hb-pad" style="padding: 36px 40px 34px; text-align: <?php echo esc_attr( $align ); ?>; font-family: <?php echo esc_attr( $font ); ?>;">

											<?php if ( '' !== $heading ) : ?>
												<h1 class="hb-heading hb-h1" style="margin: 0 0 10px; font-family: <?php echo esc_attr( $font ); ?>; font-size: 22px; line-height: 32px; font-weight: 700; color: <?php echo $c( 'heading' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;"><?php echo esc_html( $heading ); ?></h1>
											<?php endif; ?>

											<?php if ( '' !== $greeting_name ) : ?>
												<p class="hb-text" style="margin: 0 0 20px; font-family: <?php echo esc_attr( $font ); ?>; font-size: 15px; line-height: 28px; color: <?php echo $c( 'text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;">
													<?php
													/* translators: %s: recipient's display name. */
													echo esc_html( sprintf( __( 'Hello %s,', 'hubu-panel' ), $greeting_name ) );
													?>
												</p>
											<?php endif; ?>

											<?php if ( '' !== trim( $content ) ) : ?>
												<div class="hb-content hb-text" style="font-family: <?php echo esc_attr( $font ); ?>; font-size: 15px; line-height: 28px; color: <?php echo $c( 'text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;">
													<?php echo wp_kses_post( $content ); ?>
												</div>
											<?php endif; ?>

											<?php if ( '' !== $code ) : ?>
												<!-- Code -->
												<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin: 24px 0 4px;">
													<tr>
														<td align="center" class="hb-code-box" style="padding: 22px 12px; background-color: <?php echo $c( 'soft_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; border: 1px dashed <?php echo $c( 'soft_border' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; border-radius: 10px;">
															<div class="hb-code" dir="ltr" style="font-family: <?php echo esc_attr( $mono ); ?>; font-size: 34px; line-height: 40px; font-weight: 700; letter-spacing: 10px; color: <?php echo $c( 'code' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;"><?php echo esc_html( $code ); ?></div>
															<?php if ( '' !== $code_note ) : ?>
																<div class="hb-muted" style="margin-top: 8px; font-family: <?php echo esc_attr( $font ); ?>; font-size: 13px; line-height: 20px; color: <?php echo $c( 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;"><?php echo esc_html( $code_note ); ?></div>
															<?php endif; ?>
														</td>
													</tr>
												</table>
											<?php endif; ?>

											<?php if ( '' !== $action_url && '' !== $action_label ) : ?>
												<!-- Button (VML for Outlook desktop, HTML elsewhere) -->
												<table role="presentation" class="hb-btn-table" cellpadding="0" cellspacing="0" border="0" style="margin: 28px 0 4px;">
													<tr>
														<td align="center" style="border-radius: 8px; background-color: <?php echo $c( 'button_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;">
															<!--[if mso]>
															<v:roundrect xmlns:v="urn:schemas-microsoft-com:vml" xmlns:w="urn:schemas-microsoft-com:office:word" href="<?php echo esc_url( $action_url ); ?>" style="height:46px;v-text-anchor:middle;width:<?php echo esc_attr( (string) $vml_width ); ?>px;" arcsize="18%" stroke="f" fillcolor="<?php echo $c( 'button_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">
																<w:anchorlock/>
																<center style="color:<?php echo $c( 'button_text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>;font-family:<?php echo esc_attr( $mso_font ); ?>;font-size:15px;font-weight:bold;"><?php echo esc_html( $action_label ); ?></center>
															</v:roundrect>
															<![endif]-->
															<!--[if !mso]><!-->
															<a href="<?php echo esc_url( $action_url ); ?>" class="hb-btn" target="_blank" style="display: inline-block; padding: 13px 28px; font-family: <?php echo esc_attr( $font ); ?>; font-size: 15px; line-height: 20px; font-weight: 700; color: <?php echo $c( 'button_text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; text-decoration: none; text-align: center; border-radius: 8px; background-color: <?php echo $c( 'button_bg' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;"><?php echo esc_html( $action_label ); ?></a>
															<!--<![endif]-->
														</td>
													</tr>
												</table>
												<p class="hb-muted" style="margin: 16px 0 0; font-family: <?php echo esc_attr( $font ); ?>; font-size: 12px; line-height: 20px; color: <?php echo $c( 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; word-break: break-all; mso-line-height-rule: exactly;">
													<?php echo esc_html__( 'If the button does not work, copy this link into your browser:', 'hubu-panel' ); ?><br>
													<a href="<?php echo esc_url( $action_url ); ?>" class="hb-link" dir="ltr" target="_blank" style="color: <?php echo $c( 'link' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; text-decoration: underline;"><?php echo esc_html( $action_url ); ?></a>
												</p>
											<?php endif; ?>

											<?php if ( '' !== $note ) : ?>
												<p class="hb-muted" style="margin: 24px 0 0; font-family: <?php echo esc_attr( $font ); ?>; font-size: 13px; line-height: 24px; color: <?php echo $c( 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;"><?php echo esc_html( $note ); ?></p>
											<?php endif; ?>

											<?php if ( '' !== trim( $signature ) ) : ?>
												<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top: 28px;">
													<tr>
														<td class="hb-rule" style="border-top: 1px solid <?php echo $c( 'rule' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; font-size: 0; line-height: 0; height: 1px; mso-line-height-rule: exactly;">&nbsp;</td>
													</tr>
												</table>
												<div class="hb-text" style="margin-top: 20px; font-family: <?php echo esc_attr( $font ); ?>; font-size: 14px; line-height: 26px; color: <?php echo $c( 'text' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;">
													<?php echo wp_kses_post( $signature ); ?>
												</div>
											<?php endif; ?>

										</td>
									</tr>
								</table>
							</td>
						</tr>

						<!-- Footer -->
						<tr>
							<td style="padding: 24px 24px 0; text-align: center; font-family: <?php echo esc_attr( $font ); ?>;">
								<?php if ( '' !== trim( $footer_text ) ) : ?>
									<div class="hb-muted" style="margin: 0 0 10px; font-family: <?php echo esc_attr( $font ); ?>; font-size: 12px; line-height: 20px; color: <?php echo $c( 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;">
										<?php echo wp_kses_post( $footer_text ); ?>
									</div>
								<?php endif; ?>

								<?php if ( $show_notice ) : ?>
									<p class="hb-muted" style="margin: 0 0 8px; font-family: <?php echo esc_attr( $font ); ?>; font-size: 12px; line-height: 20px; color: <?php echo $c( 'muted' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;">
										<?php
										printf(
											/* translators: %s: the site's domain name, e.g. example.com. */
											esc_html__( 'You are receiving this email because of activity involving your email address on %s.', 'hubu-panel' ),
											'<a href="' . esc_url( $site_url ) . '" class="hb-footer-link" target="_blank" style="color: ' . $c( 'footer_link' ) . '; text-decoration: underline;">' . esc_html( $site_host ) . '</a>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped inline.
										);
										?>
									</p>
								<?php endif; ?>

								<p class="hb-faint" style="margin: 0; font-family: <?php echo esc_attr( $font ); ?>; font-size: 12px; line-height: 20px; color: <?php echo $c( 'faint' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>; mso-line-height-rule: exactly;">
									&copy; <?php echo esc_html( date_i18n( 'Y' ) ); ?> <?php echo esc_html( $brand_name ); ?>
								</p>
							</td>
						</tr>

					</table>
					<!--[if mso]></td></tr></table><![endif]-->
				</td>
			</tr>
		</table>
	</div>
</body>
</html>

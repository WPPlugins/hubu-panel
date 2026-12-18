=== Hubu Panel ===
Contributors: hubupro
Tags: user dashboard, login, registration, user profile, woocommerce my account
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.3.1
License: GPLv3 or later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

A front-end dashboard for your members, with branded login and registration and a WooCommerce My Account area that finally matches your design.

== Description ==

Hubu gives the logged-in half of your site the same care as the public half. Instead of dropping members into the WordPress admin, it builds a front-end dashboard on your own pages, with login and registration screens that look like they belong to your brand.

Everything is organised into modules you switch on from one screen, so a site that only needs a nicer login page never loads the rest.

= User Panel =

A complete front-end dashboard for your members: profile editing, activity and security widgets, all styled to match your brand.

The panel menu is yours to arrange. Rename, reorder or switch off its endpoints, choose who sees each one by role, pick an icon, and add your own content to an endpoint — no template editing required.

= Authentication =

Branded login, registration and password-recovery flows with strong-password rules, rate limiting, an international phone field, and a form builder to choose, order and label the registration fields.

= WooCommerce =

Merges the WooCommerce My Account area into the user panel: orders, downloads and addresses become native endpoints with matching icons and styling. WooCommerce's own hooks keep firing, so extensions that add to My Account keep working.

This module only appears when WooCommerce is active.

= Asset Cleanup =

Blocks theme and plugin CSS/JS from the panel and login pages, so your layout stays pixel-perfect on any theme and loads noticeably faster.

= Multilingual =

Show the member panel, the sign-in pages and emails in more than one language. Each member gets their own language: the one they chose, the one they were browsing your site in, or their browser's. You translate texts, menu labels and form fields on the screens you already use, by picking a language at the top of the page. The panel keeps one simple address in every language.

It is off by default, so a single-language site stays exactly as it is. Turn it on under **Settings → Setup → Languages**, or let it switch on by itself when WPML, Polylang or TranslatePress is active.

= Built to be extended =

Every module exposes filters under the `hubu/` prefix — dashboard boxes, panel menus, endpoint providers, notification templates and email views are all filterable. Notifications are delivered through a queue rather than during the request that triggered them.

= Translation ready =

Every string ships translatable in the `hubu-panel` text domain, with translations loaded from `/languages`. Bundled translations: Arabic, Dutch, French, German, Italian, Persian, Brazilian Portuguese, Spanish and Turkish. A regional locale such as es_MX, de_AT or pt_PT reads the translation of its language.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install it through **Plugins → Add New**.
2. Activate **Hubu Panel** through the **Plugins** screen.
3. Open **Hubu** in the admin menu and enable the modules you want.
4. Under **Hubu → Settings → Pages**, choose which page hosts the user panel and which hosts login and registration.

Hubu creates those pages for you on activation if they do not exist yet.

== Frequently Asked Questions ==

= Does it work with my theme? =

Yes. The panel and authentication screens render on ordinary pages and bring their own styles. If a theme's CSS still interferes, enable the Asset Cleanup module, which stops theme and plugin stylesheets from loading on those screens.

= Do I need WooCommerce? =

No. WooCommerce is optional. When it is active, the WooCommerce module folds My Account into the panel; when it is not, that module stays hidden.

= My site is behind Cloudflare and rate limiting behaves oddly. What do I do? =

By default Hubu identifies visitors only by `REMOTE_ADDR`, because headers like `X-Forwarded-For` can be set by anyone and trusting them would let a caller walk past per-IP limits. Behind a reverse proxy that means every visitor looks like the proxy, so they share one bucket.

Tell Hubu which header your proxy sets, and only then is it trusted:

`add_filter( 'hubu/trusted_proxy_headers', function () { return array( 'HTTP_CF_CONNECTING_IP' ); } );`

= Does uninstalling delete my data? =

No. Deleting the plugin removes its files and cancels its scheduled jobs, but leaves your settings, user data and tables in place, so reinstalling picks up where you left off.

If you do want a clean removal, opt in from a must-use plugin — ordinary plugins are not loaded while WordPress runs an uninstall:

`add_filter( 'hubu_clear_data_on_uninstall', '__return_true' );`

= Can I translate it? =

Yes. All strings use the `hubu-panel` text domain. Name your files `hubu-panel-{locale}.po` / `.mo` (for example `hubu-panel-fa_IR.mo`) and drop them in `/wp-content/languages/plugins/` so they survive plugin updates.

= Where is the source code of the minified scripts? =

It ships with the plugin. The minified bundles are built with webpack from the readable sources in `assets/admin/src`, `assets/front/src` and each module's `assets/src` folder. To rebuild them, run `npm install` and then `npm run build` in the plugin folder. The plugin's own stylesheets and other scripts ship unminified.

= Which third-party libraries does it include? =

[Bootstrap](https://github.com/twbs/bootstrap), [Popper](https://github.com/floating-ui/floating-ui/tree/v2.x), [Hammer.js](https://github.com/hammerjs/hammer.js), [Node Waves](https://github.com/fians/Waves), [Algolia Autocomplete](https://github.com/algolia/autocomplete), [Pickr](https://github.com/simonwep/pickr), [perfect-scrollbar](https://github.com/mdbootstrap/perfect-scrollbar), [toastr](https://github.com/CodeSeven/toastr) and [intl-tel-input](https://github.com/jackocnr/intl-tel-input), all MIT; [jQuery BlockUI](https://github.com/malsup/blockui) (MIT or GPL); [Font Awesome Free](https://github.com/FortAwesome/Font-Awesome) (MIT code, SIL OFL 1.1 fonts, CC BY 4.0 icons); [Tabler Icons](https://github.com/tabler/tabler-icons) (MIT); [Leaflet](https://github.com/Leaflet/Leaflet) (BSD-2-Clause); and [Web Font Loader](https://github.com/typekit/webfontloader) (Apache-2.0).

= Does Hubu add a credit link to my site? =

Not unless you ask for one. A "Powered by Hubu" link in the panel footer appears only after you turn it on under Settings › Panel › Footer.

= Where do I get support? =

Use the support forum on this plugin's WordPress.org page, or visit [hubu.pro](https://hubu.pro/).

== External services ==

Hubu Panel works on its own. It contacts the services below only in the situations described. It performs no license checks and gets its updates from WordPress.org.

= hubu.pro: optional account connection =

Hubu's own service, used only if you connect your site to a hubu.pro account. Connecting is optional and needs no paid licence.

* **Connecting:** when an administrator clicks Connect in the Hubu admin screens, the browser goes to hubu.pro (`https://hubu.pro/license/authorize/`) to sign in or register and approve the site. The address carries your site URL, a random one-time value and a hash used to verify the return; no password or key is sent. When you come back, the plugin sends the one-time code and your site's details to `https://hubu.pro/wp-json/hubu/v1/connect/` to complete the connection.
* **What is shared:** the site URL, site name, language, and the WordPress, PHP and Hubu (and Hubu Pro, if installed) versions. Nothing about your visitors, users or content. The same details are sent once a day while the site is connected, and you can see and trim them with the `hubu/connection/site_report` filter.
* **Disconnecting:** when you click Disconnect, the account owner disconnects the site on hubu.pro, or you deactivate the plugin while connected, the plugin tells hubu.pro and stops reporting. Nothing is sent after that.

Nothing is sent to hubu.pro unless an administrator connected the site. The service is provided by Hubu: [terms of service](https://hubu.pro/licence-terms/), [privacy policy](https://hubu.pro/privacy-policy/).

= Gravatar: profile pictures =

The panel header and the account page show each member's profile picture through WordPress's own avatar functions. Unless another plugin supplies local avatars, WordPress serves those pictures from Gravatar: the visitor's browser loads the image from gravatar.com, which receives a hash of the member's email address and the usual request data, such as the visitor's IP address. This happens whenever a panel page with a profile picture is displayed. The service is provided by Automattic: [terms of service](https://gravatar.com/tos), [privacy policy](https://automattic.com/privacy/).

= ipapi.co: country detection for phone fields (off by default) =

Phone fields preselect the visitor's country. By default the country is detected on your server only, and nothing is sent anywhere. If you choose a "Detection source" that uses the browser (in a phone field's options, in the registration or account form builder), the visitor's browser asks ipapi.co for its country when a form with a phone field is shown; ipapi.co receives the visitor's IP address. The answer is cached in the browser for a week. The service is provided by ipapi.co: [terms of service](https://ipapi.co/terms/), [privacy policy](https://ipapi.co/privacy/).

== Changelog ==

= 1.3.1 =
* Security: this release fixes several security issues and hardens the plugin. We recommend updating as soon as possible.
* Fix: no PHP warning on the panel's security tab when debugging is on.

= 1.3.0 =
* New: Brazilian Portuguese, Italian and Dutch translations.
* New: a "Back to login" link on the one-time-code page that keeps the page the visitor was heading for.
* Improved: the one-time code is checked as soon as the last digit is typed, and a wrong code turns the boxes red.
* Improved: Hubu's admin screens use WordPress's own admin font in every language.
* Improved: icons on the Auth Form and Account Form tabs, and links that leave your site open in a new tab.
* Fix: on right-to-left sites the first digit of the code now goes in the left box.
* Fix: Hubu keeps a language when another plugin empties the WordPress locale.

= 1.2.1 =
* Fix: sign-up no longer fails with "User creation failed" when the form has no username field or it is left empty.
* New: choose how a missing username is created (email, phone number, or a unique system ID) under Settings → Setup → Access.

= 1.2.0 =
* New: each account now shows whether its email address and phone number are verified, with Mark as verified and Remove verification for administrators, a Verified column and bulk actions on Users.
* New: Verify before saving a change option for the email and phone fields of the Account Form (needs Hubu Pro to send the codes).
* Improved: the phone number on a user's profile uses the same country-picker field as the sign-in pages.
* Improved: a phone number can belong to only one account, however it is written, including when two people register it at the same moment.

= 1.1.1 =
* Improved: the Hubu Pro preview of the header menu now lists Announcements, Private Messages and Tickets as destinations.
* Improved: the translation template (.pot) matches the plugin's current texts.

= 1.1.0 =
* New: show your member panel, sign-in pages and emails in more than one language. Off by default; turn it on under Settings → Setup → Languages, or it switches on by itself when WPML, Polylang or TranslatePress is active.
* New: translate texts, menu labels and form fields right on the screens you already use, by choosing a language at the top of the page.
* New: every member gets the panel in their own language, and can change it from their account or the language picker.
* New: emails go out in each recipient's language.
* New: the panel and sign-in pages keep one simple address in every language.
* Fix: drop-down fields in the account form now show the saved choice.

= 1.0.6 =
* Fix: a large SVG logo no longer overflows the sign-in and registration screens.
* Fix: emails rendered in the recipient's language now use that language's default text.
* New: a "Logo height" setting for the sign-in screens (16 to 80 px).

= 1.0.5 =
* Fix: an endpoint you switch off in the Endpoints settings can no longer be opened by typing its address. It now shows a "page not found" screen, just like the menu no longer lists it.
* Fix: endpoints limited to specific user roles are now also closed to everyone else, not only hidden from the menu.
* Fix: menu items you switch off inside a menu group are now hidden too.

= 1.0.4 =
* Fix: icons in the panel's side menu now always appear, including Payment methods and Licences.
* Improved: searching for an icon is much faster and no longer slows down or freezes the page.
* Improved: every icon in the panel now comes from one consistent set, so icons look uniform across menus, buttons and the mobile navigation.
* Improved: the default email has a fresh, polished design. It follows your brand colour, adapts to dark mode and right-to-left languages, and includes a plain-text version.
* Improved: the Modules screen gives a clearer overview of what Hubu Pro adds.

= 1.0.3 =
* Improved: Hubu now connects to Hubu Pro more reliably.
* Improved: a lighter plugin download.

= 1.0.2 =
* Fix: on a first activation with WooCommerce or other modules active, the Dashboard and Account settings endpoints were missing from the user panel menu and the Endpoints screen. They are now always registered, shown first, cannot be deleted and can still be switched off. Sites that already lost them get them back on update.
* Fix: a visitor who is not signed in and opens a panel page is now sent to the plugin's login page and, after signing in, returns to the exact page they asked for, including its endpoint and query string. Moving between the login, registration and password-recovery pages keeps that destination.
* Fix: a signed-in user who opens the login or registration page is sent to the user panel (or the page they asked for) instead of seeing the form again. The reset-password page stays available.

= 1.0.1 =
* Fix: the screen shown right after the first activation ended on a "Sorry, you are not allowed to access this page" error. It now opens the Hubu dashboard.
* Fix: login, registration and password-recovery validation, OTP code entry and the registration consent checkbox.

= 1.0.0 =
* First public release.
* User Panel: front-end dashboard with configurable widgets, an arrangeable menu and role-based visibility.
* Authentication: branded login, registration and password recovery, with a registration form builder.
* WooCommerce: My Account endpoints rendered inside the user panel.
* Asset Cleanup: stops theme and plugin assets from loading on panel and authentication screens.
* Queued notifications with filterable email templates.
* Translations: German, French, Spanish, Arabic, Turkish and Persian. A regional locale such as es_MX, de_AT or fr_CA reads the translation of its language.

== Upgrade Notice ==

= 1.3.1 =
Security release: fixes several security issues. Please update as soon as possible.

= 1.3.0 =
Faster one-time-code entry with a Back to login link, Brazilian Portuguese, Italian and Dutch translations, and admin screens in WordPress's own font.

= 1.2.1 =
Fixes sign-up failing when the form has no username, and adds a setting for how the username is created.

= 1.2.0 =
Adds email and phone verification records and makes every phone number unique to one account. Update Hubu Panel Pro too if you use it.

= 1.1.1 =
A small update: the Hubu Pro previews match Hubu Panel Pro, and the translation template is refreshed. Nothing else changes.

= 1.1.0 =
Adds multilingual support: the panel, sign-in pages and emails can follow each member's language. Nothing changes until you turn it on or a multilingual plugin is active.

= 1.0.6 =
Large logos stay inside the sign-in card, and emails use the recipient's language.

= 1.0.5 =
Security-minded fix: switched-off and role-restricted panel pages can no longer be opened by their direct address.

= 1.0.4 =
Fixes missing side-menu icons, speeds up icon search and gives the default email a new look.

= 1.0.3 =
Makes the connection to Hubu Pro more reliable and the download lighter.

= 1.0.2 =
Restores the Dashboard and Account endpoints missing after a first activation, and returns visitors to the page they asked for after signing in.

= 1.0.1 =
Fixes an error on the first screen after activating the plugin.

= 1.0.0 =
First public release.

<?php
/**
 * Email channel (infrastructure implementation).
 *
 * @since      1.9.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Core\Exceptions\Channel_Exception;
use Hubu\Core\Exceptions\Template_Exception;
use Hubu\Helper;
use Hubu\Notification\Application\Recipient_Resolver;
use Hubu\Notification\Domain\Channel_Interface;
use Hubu\Notification\Domain\Template_Registry_Interface;
use Hubu\Notification\Domain\Template_Renderer_Interface;
use Hubu\Notification\Domain\Dto\Delivery_Receipt;
use Hubu\Notification\Domain\Dto\Notification_Data;
use Hubu\Notification\Domain\Value_Objects\Delivery;
use Hubu\Notification\Domain\Value_Objects\Recipient;
use Hubu\Notification\Domain\Value_Objects\Template_Definition;
use Hubu\Traits\Hooker;
use Throwable;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate internal values (a column
 * name, a class name, a version string) for whoever reads the log or the
 * stack trace. They are never echoed to a browser, so there is nothing to
 * escape against — and esc_html() is not available to reach for here: this
 * layer is deliberately WordPress-free, which is what lets tests/bootstrap.php
 * exercise it with no WordPress runtime loaded at all.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Email_Channel class.
 * **This constructor takes required arguments, on purpose.** Do not add
 * defaults to make `new $class()` work. `Channel_Registry::discover()`
 * instantiates filter/class-name-string-contributed channels with an
 * argument-less `new $class()` — this class is deliberately NOT discovered
 * that way. Instead, `Channel_Registry::register_builtin_channels()` only
 * `class_exists()`-checks this class and leaves construction to the
 * composition root, which builds it with its real dependencies and hands the
 * finished instance to `Channel_Registry::register()` directly (the registry
 * accepts an already-constructed `Channel_Interface`, not just a class-name
 * string — see that class's docblock, "shape 2"). Giving this constructor
 * optional defaults "to make discovery work" would silently construct a
 * channel with the WRONG collaborators (or none) the moment someone forgets
 * that wiring, so resist that urge.
 *
 * The built-in `email` channel: renders a notification's subject/body through
 * the shared Template_Renderer, wraps the body in an HTML view, and hands the
 * result to `wp_mail()`. Additive and dark: nothing constructs this yet.
 *
 * Task 3e fixes four defects inherited from the old (plural) module's
 * `EmailChannel`:
 * - C2/C3 (settings-vocabulary bug): the predecessor registered admin fields
 *   named `sender_email_address`/`sender_email_name`/`reply_to_email` but read
 *   `from_email`/`from_name`/`reply_to` — two disjoint vocabularies in one
 *   file, so the admin fields were write-only and every outgoing email used
 *   `admin_email` regardless of configuration. `build_headers()` below and
 *   `Admin::register_settings()` (`includes/modules/notification/admin/class-admin.php`)
 *   now agree on exactly one vocabulary: `notification_sender_email`,
 *   `notification_sender_name`, `notification_reply_to`.
 * - H4 (header injection): sender values were concatenated straight into raw
 *   header strings with no CRLF stripping. `build_headers()` sanitizes every
 *   value before interpolating.
 * - H5 (path traversal): the view name came from caller-supplied notification
 *   data (`$notification->data()['email_template']`) and was concatenated
 *   into an `include` path with no sanitization — `../../../../wp-config`
 *   escaped the views directory. `resolve_view()` below takes the view name
 *   from a *setting* instead, behind a strict allow-list.
 * - H6 (dead view contract): the old template's header documented ten
 *   variables it never received, because the method that built them was
 *   commented out and `apply_template()` used a bare `include` with no
 *   variable array. `render_view()` below passes exactly one prepared `$vars`
 *   array, and `views/email/default.php` documents every key it consumes.
 */
/**
 * Email_Channel class.
 *
 * **This constructor takes required arguments, on purpose.** Do not add
 * defaults to make `new $class()` work. `Channel_Registry::discover()`
 * instantiates filter/class-name-string-contributed channels with an
 * argument-less `new $class()` — this class is deliberately NOT discovered
 * that way. Instead, `Channel_Registry::register_builtin_channels()` only
 * `class_exists()`-checks this class and leaves construction to the
 * composition root, which builds it with its real dependencies and hands the
 * finished instance to `Channel_Registry::register()` directly (the registry
 * accepts an already-constructed `Channel_Interface`, not just a class-name
 * string — see that class's docblock, "shape 2"). Giving this constructor
 * optional defaults "to make discovery work" would silently construct a
 * channel with the WRONG collaborators (or none) the moment someone forgets
 * that wiring, so resist that urge.
 */
final class Email_Channel implements Channel_Interface {

	use Hooker;

	public const ID = 'email';

	/** Allow-listed view-name shape: lowercase letters, digits, hyphens only (H5). */
	private const VIEW_NAME_PATTERN = '/^[a-z0-9-]+$/';

	/**
	 * Absolute path to this module's own views directory. `resolve_view()`
	 * confines its module-default branch to inside this directory (H5) —
	 * never derived from a request-controlled value.
	 *
	 * @var string
	 */
	private const VIEWS_DIR = __DIR__ . '/../views';

	/**
	 * Constructor. See the class docblock for why every argument is required.
	 *
	 * @param Template_Renderer_Interface $renderer   Renders a body/subject plus variables into the final string.
	 * @param Template_Registry_Interface $templates  Resolves a registered template's admin-edited (or default) body/subject.
	 * @param Recipient_Resolver          $recipients Resolves a Recipient value object to the email address to send to.
	 */
	public function __construct(
		private Template_Renderer_Interface $renderer,
		private Template_Registry_Interface $templates,
		private Recipient_Resolver $recipients
	) {
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_id(): string {
		return self::ID;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name(): string {
		return __( 'Email', 'hubu-panel' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_content_format(): string {
		return Template_Definition::FORMAT_HTML;
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_configured(): bool {
		return function_exists( 'wp_mail' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function send( Notification_Data $notification ): Delivery_Receipt {
		if ( ! function_exists( 'wp_mail' ) ) {
			// Channel-wide: nothing about a specific recipient could fix this.
			throw Channel_Exception::not_configured( self::ID );
		}

		$deliveries = array();

		foreach ( $notification->recipients() as $recipient ) {
			$deliveries[] = $this->attempt( $recipient, $notification );
		}

		// An empty recipient list yields an empty receipt — Delivery_Receipt::of()
		// accepts that and has_any_success() correctly reports false for it.
		return Delivery_Receipt::of( self::ID, $deliveries );
	}

	/**
	 * Attempt delivery to a single recipient. Every failure mode here becomes
	 * a `Delivery` entry, never a thrown exception — see interface docblock.
	 *
	 * @param Recipient         $recipient    Recipient to attempt.
	 * @param Notification_Data $notification Notification being sent.
	 * @return Delivery
	 */
	private function attempt( Recipient $recipient, Notification_Data $notification ): Delivery {
		$email = $this->recipients->email_for( $recipient );

		if ( null === $email || '' === $email ) {
			// Never guess: e.g. a TYPE_PHONE recipient has nothing to mail
			// here, and is skipped rather than silently dropped or mailed to
			// the wrong place.
			return Delivery::skipped( $recipient, 'no_email_address' );
		}

		$vars    = $notification->data();
		$user_id = $notification->user_id();

		try {
			$subject = $this->build_subject( $notification, $vars, $user_id );
			$body    = $this->build_body( $notification, $vars, $user_id );
		} catch ( Template_Exception $e ) {
			// A missing required variable will never fix itself on retry.
			return Delivery::failed( $recipient, 'template_error', $e->getMessage(), false );
		}

		$html = $this->wrap_body( $body, $subject, $user_id );

		// Real tag: hubu/notification/email_message.
		$html = (string) $this->do_filter( 'notification/email_message', $html, $body, $notification );

		$headers = $this->build_headers( $notification );

		$sent = wp_mail( $email, $subject, $html, $headers );

		if ( ! $sent ) {
			// A transient MTA failure deserves a retry.
			return Delivery::failed(
				$recipient,
				'wp_mail_failed',
				sprintf( 'wp_mail() reported failure sending to "%s".', $email ),
				true
			);
		}

		return Delivery::sent( $recipient );
	}

	/**
	 * Build the final email subject: template path, literal path, then the
	 * site/event fallback — see class docblock and Task 3e brief for the full
	 * decision table.
	 *
	 * @param Notification_Data   $notification Notification being sent.
	 * @param array<string,mixed> $vars         `$notification->data()`.
	 * @param int|null            $user_id      Acting user, when relevant.
	 * @return string
	 * @throws Template_Exception When the template path is missing a required variable.
	 */
	private function build_subject( Notification_Data $notification, array $vars, ?int $user_id ): string {
		$subject = null;

		if ( $notification->uses_template() ) {
			$template_id  = (string) $notification->template_id();
			$definition   = $this->templates->get( $template_id );
			$subject_body = $this->templates->subject( $template_id );

			if ( null !== $definition && null !== $subject_body ) {
				// Fix round 1, Finding 1: FORMAT_TEXT override — a subject
				// line is never HTML, even though the template's own
				// declared format() (used for its BODY) is FORMAT_HTML. Left
				// to $template->format(), a KIND_TEXT variable resolving to
				// e.g. "O'Brien & Sons" would arrive esc_html()'d as
				// "O&#039;Brien &amp; Sons" — visible entities in the
				// recipient's inbox, not real HTML rendering. All three
				// subject paths (template, literal below, and the fallback)
				// now agree on FORMAT_TEXT.
				$subject = $this->renderer->render_template( $definition, $subject_body, $vars, $user_id, Template_Definition::FORMAT_TEXT );
			}
		}

		if ( null === $subject ) {
			// No template subject (the template declares none, or this
			// notification uses literal content): fall back to the
			// notification's own subject, rendered as FORMAT_TEXT — a
			// subject line is never HTML.
			$literal = $notification->subject();

			$subject = ( null !== $literal && '' !== $literal )
				? $this->renderer->render( $literal, $vars, Template_Definition::FORMAT_TEXT, $user_id )
				: sprintf(
					'[%s] %s',
					get_bloginfo( 'name' ),
					ucwords( str_replace( '_', ' ', $notification->event() ) )
				);
		}

		// Real tag: hubu/notification/email_subject.
		return (string) $this->do_filter( 'notification/email_subject', $subject, $notification );
	}

	/**
	 * Build the final email body: registered template, or literal content.
	 *
	 * @param Notification_Data   $notification Notification being sent.
	 * @param array<string,mixed> $vars         `$notification->data()`.
	 * @param int|null            $user_id      Acting user, when relevant.
	 * @return string
	 * @throws Template_Exception When the template path is missing a required variable, or the template id no longer resolves.
	 */
	private function build_body( Notification_Data $notification, array $vars, ?int $user_id ): string {
		if ( ! $notification->uses_template() ) {
			return $this->renderer->render( (string) $notification->content(), $vars, Template_Definition::FORMAT_HTML, $user_id );
		}

		$template_id = (string) $notification->template_id();
		$definition  = $this->templates->get( $template_id );
		$body        = $this->templates->body( $template_id );

		if ( null === $definition || null === $body ) {
			// Registered at build time, but no longer resolvable (deleted
			// from the registry, a Pro module deactivated, …): a per-recipient
			// template_error, not a channel-wide crash.
			throw Template_Exception::not_found( $template_id );
		}

		return $this->renderer->render_template( $definition, $body, $vars, $user_id );
	}

	/**
	 * Sender/Reply-To headers. Closes the H4 injection vector: every value is
	 * sanitized before it is interpolated into a raw header string.
	 *
	 * @param Notification_Data $notification Notification being sent.
	 * @return string[]
	 */
	private function build_headers( Notification_Data $notification ): array {
		// C2/C3: the exact same three setting ids Admin::register_settings()
		// registers — see that class and this file's docblock.
		$email = (string) Helper::get_settings( 'general.notification_sender_email', get_option( 'admin_email' ) );
		$name  = (string) Helper::get_settings( 'general.notification_sender_name', get_bloginfo( 'name' ) );
		$reply = (string) Helper::get_settings( 'general.notification_reply_to', '' );

		// H4 lock: sanitize_email() strips anything a CR/LF-bearing value
		// would need to inject an extra header, then validates what remains;
		// an address that fails validation falls back to admin_email rather
		// than ever reaching wp_mail() unsanitized.
		$email = sanitize_email( $email );

		if ( '' === $email ) {
			$email = (string) get_option( 'admin_email' );
		}

		// H4 lock: strip CR/LF (and collapse any other control/whitespace)
		// from the display name before it goes into "From: {name} <{email}>" —
		// this is the field the H4 regression test injects
		// "Evil\r\nBcc: attacker@example.com" into.
		//
		// Fix round 1, Finding 2: also strip literal `<`/`>`. CR/LF alone
		// blocks real header injection, but a name like "Evil <attacker@evil.com"
		// left un-stripped would produce
		// "From: Evil <attacker@evil.com <sender@example.test>" — no injected
		// header, but a naive MIME parser matching the first "<...>" pair
		// would show the attacker's address as the sender (display-name
		// spoofing). Stripped here rather than escaped, since a display name
		// never legitimately needs an angle bracket.
		$name = str_replace( array( '<', '>' ), '', $name );
		$name = sanitize_text_field( preg_replace( '/[\r\n]+/', ' ', $name ) );

		$headers   = array();
		$headers[] = 'Content-Type: text/html; charset=UTF-8';
		$headers[] = sprintf( 'From: %s <%s>', $name, $email );

		$reply = sanitize_email( preg_replace( '/[\r\n]+/', ' ', $reply ) );

		// Omit the Reply-To line entirely rather than emit a header with an
		// empty value.
		if ( '' !== $reply ) {
			$headers[] = 'Reply-To: ' . $reply;
		}

		// Real tag: hubu/notification/email_headers.
		$headers = $this->do_filter( 'notification/email_headers', $headers, $notification );

		return is_array( $headers ) ? array_values( $headers ) : array();
	}

	/**
	 * Wrap a rendered body in the configured view, degrading to the bare body
	 * when no view can be resolved.
	 *
	 * @param string   $body_html Already-rendered body HTML.
	 * @param string   $subject   Already-rendered subject.
	 * @param int|null $user_id   Acting user, when relevant.
	 * @return string
	 */
	private function wrap_body( string $body_html, string $subject, ?int $user_id ): string {
		$view = $this->resolve_view( $this->view_name() );

		if ( null === $view ) {
			// Unresolvable is never fatal — send the bare rendered body.
			return $body_html;
		}

		return $this->render_view( $view, $this->build_view_vars( $body_html, $subject, $user_id ) );
	}

	/**
	 * The view name to resolve. H5 fix: this comes from the graphic *setting*
	 * (`notification_email_template`), never from `$notification->data()` — callers
	 * no longer choose an arbitrary file path.
	 *
	 * @return string
	 */
	private function view_name(): string {
		$name = (string) Helper::get_settings( 'general.notification_email_template', 'simple' );

		return '' === $name ? 'simple' : $name;
	}

	/**
	 * Resolve a view name to an absolute, existing file path behind a strict
	 * allow-list (H5). The old code concatenated a caller-supplied value
	 * straight into an `include` path with no sanitization, so
	 * `../../../../wp-config` escaped the views directory entirely.
	 *
	 * @param string $name View name, expected to match VIEW_NAME_PATTERN.
	 * @return string|null Absolute file path, or null when nothing resolves.
	 */
	private function resolve_view( string $name ): ?string {
		if ( 1 !== preg_match( self::VIEW_NAME_PATTERN, $name ) ) {
			return null;
		}

		// 1. Child theme override.
		$theme_path = get_stylesheet_directory() . '/hubu/notification/email/' . $name . '.php';
		$theme_real = realpath( $theme_path );

		if ( false !== $theme_real && is_file( $theme_real ) ) {
			return $theme_real;
		}

		$default_path = self::VIEWS_DIR . '/email/default.php';

		// 2. Registered views: an absolute path map contributed by Pro/themes.
		// Real tag: hubu/notification/email_views.
		$registered = $this->do_filter(
			'notification/email_views',
			array( 'default' => $default_path )
		);

		if ( is_array( $registered ) && isset( $registered[ $name ] ) && is_string( $registered[ $name ] ) ) {
			$registered_real = realpath( $registered[ $name ] );

			if ( false !== $registered_real && is_file( $registered_real ) ) {
				return $registered_real;
			}
		}

		// 3. Module default — verified to sit inside this module's own
		// views/ directory, never trusted just because the path string looks
		// right.
		$default_real = realpath( $default_path );
		$views_dir    = realpath( self::VIEWS_DIR );

		if (
			false !== $default_real
			&& false !== $views_dir
			&& is_file( $default_real )
			&& 0 === strpos( $default_real, $views_dir . DIRECTORY_SEPARATOR )
		) {
			return $default_real;
		}

		return null;
	}

	/**
	 * Render a resolved view file with exactly one prepared `$vars` array in
	 * scope (H6 fix — the old code did a bare `include` with nothing in
	 * scope at all).
	 *
	 * @param string              $view Absolute, already-verified file path.
	 * @param array<string,mixed> $vars Prepared view variables — see build_view_vars().
	 * @return string
	 */
	private function render_view( string $view, array $vars ): string {
		ob_start();
		include $view; // $vars is in scope here, deliberately not extract()ed — see views/email/default.php's own docblock for its keys.
		return (string) ob_get_clean();
	}

	/**
	 * The single prepared variable array a view receives (H6 fix).
	 *
	 * @param string   $body_html Already-rendered + escaped body HTML.
	 * @param string   $subject   Already-rendered subject.
	 * @param int|null $user_id   Acting user, when relevant.
	 * @return array<string,mixed>
	 */
	private function build_view_vars( string $body_html, string $subject, ?int $user_id ): array {
		$user = null;

		if ( null !== $user_id && $user_id > 0 ) {
			$found = get_userdata( $user_id );

			if ( $found instanceof \WP_User ) {
				$user = $found;
			}
		}

		return array(
			'content'     => $body_html,
			'subject'     => $subject,
			'site_name'   => get_bloginfo( 'name' ),
			'site_url'    => home_url(),
			'logo'        => self::image_url( Helper::get_settings( 'general.notification_email_logo' ) ),
			'signature'   => (string) Helper::get_settings( 'general.notification_email_signature' ),
			'footer_text' => (string) Helper::get_settings( 'general.notification_email_footer' ),
			'user'        => $user,
			'is_rtl'      => is_rtl(),
		);
	}

	/**
	 * The URL out of an image setting, whatever shape the store answered with.
	 *
	 * `notification_email_logo` is a UPF image field, and UPF stores one as an
	 * ARRAY -- `url`, `id`, `width`, `height`, `thumbnail`, `alt`, `title`,
	 * `description` -- exactly like `auth_basic_logo`. This was read with a
	 * bare `(string)` cast, which does two bad things at once:
	 *
	 * 1. It raises `Array to string conversion`. WP_DEBUG is on for this
	 *    install with no `WP_DEBUG_DISPLAY` override, so that warning PRINTS,
	 *    and every OTP email is sent from inside a REST request -- so the
	 *    warning landed in the body of `POST /hubu/v1/auth/login` ahead of the
	 *    JSON. jQuery could then not parse the response, `xhr.responseJSON`
	 *    came back undefined, and `auth-pro.js`'s error handler fell through
	 *    its envelope branch to `console.error( 'AJAX Error:', … )` -- a
	 *    sign-in that had actually SUCCEEDED in issuing a code, reported to the
	 *    visitor as nothing at all.
	 * 2. The cast yields the literal string `Array`, so a site that had set a
	 *    logo got `<img src="Array">` in its emails.
	 *
	 * A plain string is passed through, because that is what a filtered or
	 * hand-set value may legitimately be, and `views/email/default.php`
	 * documents its `logo` key as an attachment URL or the empty string.
	 *
	 * @param mixed $setting Whatever the settings store answered.
	 * @return string An attachment URL, or the empty string.
	 */
	private static function image_url( $setting ): string {
		if ( is_array( $setting ) ) {
			return isset( $setting['url'] ) && is_string( $setting['url'] ) ? $setting['url'] : '';
		}

		return is_string( $setting ) ? $setting : '';
	}
}

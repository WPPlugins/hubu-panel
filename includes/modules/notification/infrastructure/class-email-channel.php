<?php
/**
 * Email channel (infrastructure implementation).
 *
 * @since      1.0.0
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

	/** Logo width (px) bounds and default for `notification_email_logo_width_px`. */
	public const LOGO_WIDTH_DEFAULT = 140;
	public const LOGO_WIDTH_MIN     = 40;
	public const LOGO_WIDTH_MAX     = 280;

	/**
	 * Inbox preview text cap. Gmail shows ~100 characters, Apple Mail ~140;
	 * the view pads after it so body copy never trails into the preview.
	 */
	private const PREHEADER_MAX = 110;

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

		$view_vars = $this->build_view_vars( $body, $subject, $user_id, $this->email_components( $notification, $vars ) );

		$html = $this->wrap_body( $body, $view_vars );

		// Real tag: hubu/notification/email_message.
		$html = (string) $this->do_filter( 'notification/email_message', $html, $body, $notification );

		// Real tag: hubu/notification/email_plain_text.
		$text = (string) $this->do_filter( 'notification/email_plain_text', $this->build_plain_text( $view_vars ), $notification );

		$headers = $this->build_headers( $notification );

		$sent = $this->send_mail( $email, $subject, $html, $text, $headers );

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
					// Decoded: a subject is plain text, and get_bloginfo()
					// answers HTML-encoded ("Acme &amp; Co" would arrive
					// literally in the inbox).
					self::decode_entities( (string) get_bloginfo( 'name' ) ),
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
	 * @param string              $body_html Already-rendered body HTML.
	 * @param array<string,mixed> $view_vars Prepared view variables — see build_view_vars().
	 * @return string
	 */
	private function wrap_body( string $body_html, array $view_vars ): string {
		$view = $this->resolve_view( $this->view_name() );

		if ( null === $view ) {
			// Unresolvable is never fatal — send the bare rendered body.
			return $body_html;
		}

		return $this->render_view( $view, $view_vars );
	}

	/**
	 * Hand the message to wp_mail() with a plain-text alternative attached.
	 *
	 * There is no wp_mail() parameter for a text part, so the text is set on the
	 * PHPMailer instance through `phpmailer_init` — registered for THIS call
	 * only and removed in `finally`, so it can never leak into an unrelated
	 * wp_mail() later in the request (or a later recipient of this one).
	 * With a non-empty AltBody, PHPMailer sends `multipart/alternative`
	 * instead of HTML-only, which spam filters score as a negative signal.
	 *
	 * @param string            $to      Recipient address.
	 * @param string            $subject Final subject.
	 * @param string            $html    Final HTML body.
	 * @param string            $text    Plain-text alternative ('' sends HTML-only).
	 * @param array<int,string> $headers Final headers.
	 * @return bool wp_mail()'s result.
	 */
	private function send_mail( string $to, string $subject, string $html, string $text, array $headers ): bool {
		if ( '' === $text ) {
			return (bool) wp_mail( $to, $subject, $html, $headers );
		}

		$set_alt_body = static function ( $phpmailer ) use ( $text ): void {
			if ( is_object( $phpmailer ) ) {
				$phpmailer->AltBody = $text; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own property name.
			}
		};

		add_action( 'phpmailer_init', $set_alt_body );

		try {
			return (bool) wp_mail( $to, $subject, $html, $headers );
		} finally {
			remove_action( 'phpmailer_init', $set_alt_body );
		}
	}

	/**
	 * The optional components a template asks the email view to render
	 * outside its body — a highlighted code box and a call-to-action button.
	 *
	 * Declared per template, in the template's own meta, under `email`:
	 *
	 *     'meta' => array(
	 *         'email' => array(
	 *             'code'         => 'otp_code',            // variable shown in the code box
	 *             'code_label'   => __( 'Your code' ),     // optional, text-part label
	 *             'code_note'    => __( 'Valid for 10 minutes.' ), // optional caption
	 *             'action_url'   => 'link',                // variable holding the button URL
	 *             'action_label' => __( 'Reset password' ),
	 *             'note'         => __( 'If you did not ask for this…' ), // small print under the code / button
	 *         ),
	 *     )
	 *
	 * Values are names of TOP-LEVEL notification data keys, never values —
	 * the template declares where the data is, the notification supplies it.
	 *
	 * The code box only renders when the template body does NOT already
	 * place `{{code}}` itself. A site whose admin-edited body still prints the
	 * code inline keeps exactly that, instead of showing the code twice; a
	 * body that leaves it out gets the box.
	 *
	 * @param Notification_Data   $notification Notification being sent.
	 * @param array<string,mixed> $vars         `$notification->data()`.
	 * @return array{code:string,code_label:string,code_note:string,action_url:string,action_label:string,note:string}
	 */
	private function email_components( Notification_Data $notification, array $vars ): array {
		$components = array(
			'code'         => '',
			'code_label'   => '',
			'code_note'    => '',
			'action_url'   => '',
			'action_label' => '',
			'note'         => '',
		);

		if ( $notification->uses_template() ) {
			$template_id = (string) $notification->template_id();
			$definition  = $this->templates->get( $template_id );
			$meta        = null !== $definition ? $definition->meta( 'email', array() ) : array();
			$meta        = is_array( $meta ) ? $meta : array();
			$body        = (string) ( $this->templates->body( $template_id ) ?? '' );

			$code_var = self::meta_string( $meta, 'code' );

			if ( '' !== $code_var && false === strpos( $body, '{{' . $code_var . '}}' ) ) {
				$code = self::scalar_string( $vars[ $code_var ] ?? null );

				// A code is short by nature; anything longer is not one.
				if ( '' !== $code && strlen( $code ) <= 64 ) {
					$components['code']       = $code;
					$components['code_label'] = self::meta_string( $meta, 'code_label' );
					$components['code_note']  = self::meta_string( $meta, 'code_note' );
				}
			}

			$components['note'] = self::meta_string( $meta, 'note' );

			$url_var = self::meta_string( $meta, 'action_url' );
			$label   = self::meta_string( $meta, 'action_label' );

			if ( '' !== $url_var && '' !== $label ) {
				$url = self::scalar_string( $vars[ $url_var ] ?? null );

				if ( 1 === preg_match( '#^https?://#i', $url ) ) {
					$components['action_url']   = $url;
					$components['action_label'] = $label;
				}
			}
		}

		// Real tag: hubu/notification/email_components.
		$filtered = $this->do_filter( 'notification/email_components', $components, $notification );

		if ( is_array( $filtered ) ) {
			foreach ( array_keys( $components ) as $key ) {
				$components[ $key ] = self::scalar_string( $filtered[ $key ] ?? '' );
			}
		}

		// A button with no URL (or no label) is not a button.
		if ( '' === $components['action_url'] || '' === $components['action_label'] ) {
			$components['action_url']   = '';
			$components['action_label'] = '';
		}

		return $components;
	}

	/**
	 * The plain-text twin of the HTML message, built from the same parts.
	 *
	 * @param array<string,mixed> $v Prepared view variables — see build_view_vars().
	 * @return string
	 */
	private function build_plain_text( array $v ): string {
		$parts = array( (string) $v['heading'] );

		if ( '' !== $v['greeting_name'] ) {
			/* translators: %s: recipient's display name. */
			$parts[] = sprintf( __( 'Hello %s,', 'hubu-panel' ), $v['greeting_name'] );
		}

		$parts[] = Email_Plain_Text::from_html( (string) $v['content'] );

		if ( '' !== $v['code'] ) {
			$label   = '' !== $v['code_label'] ? $v['code_label'] : __( 'Your code', 'hubu-panel' );
			$parts[] = $label . ': ' . $v['code'] . ( '' !== $v['code_note'] ? "\n" . $v['code_note'] : '' );
		}

		if ( '' !== $v['action_url'] ) {
			$parts[] = $v['action_label'] . ":\n" . $v['action_url'];
		}

		$parts[] = (string) $v['note'];
		$parts[] = Email_Plain_Text::from_html( (string) $v['signature'] );
		$parts[] = '---';
		$parts[] = Email_Plain_Text::from_html( (string) $v['footer_text'] );

		if ( $v['show_notice'] ) {
			/* translators: %s: the site's domain name, e.g. example.com. */
			$parts[] = sprintf( __( 'You are receiving this email because of activity involving your email address on %s.', 'hubu-panel' ), $v['site_host'] );
		}

		$parts[] = $v['brand_name'] . "\n" . $v['site_url'];

		return Email_Plain_Text::compose( $parts );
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
	 * Every brand-facing value is read from the site, never hard-coded: the
	 * brand name from the `notification_email_brand_name` setting falling back
	 * to the site title, the colours from the plugin's primary colour
	 * (`panel_primary_color`), the address from home_url().
	 *
	 * @param string               $body_html  Already-rendered + escaped body HTML.
	 * @param string               $subject    Already-rendered subject.
	 * @param int|null             $user_id    Acting user, when relevant.
	 * @param array<string,string> $components See email_components().
	 * @return array<string,mixed>
	 */
	private function build_view_vars( string $body_html, string $subject, ?int $user_id, array $components = array() ): array {
		$user = null;

		if ( null !== $user_id && $user_id > 0 ) {
			$found = get_userdata( $user_id );

			if ( $found instanceof \WP_User ) {
				$user = $found;
			}
		}

		// get_bloginfo( 'name' ) comes back HTML-encoded ("Tom &amp; Jerry");
		// views escape at output, so decode once here or it double-encodes.
		$site_name = self::decode_entities( (string) get_bloginfo( 'name' ) );
		$brand     = trim( self::decode_entities( self::scalar_string( Helper::get_settings_raw( 'general.notification_email_brand_name', '' ) ) ) );
		$brand     = '' !== $brand ? $brand : $site_name;
		$site_url  = (string) home_url();
		$site_host = (string) wp_parse_url( $site_url, PHP_URL_HOST );

		// The plugin's one primary colour — the same setting the panel and the
		// auth pages are themed from (owned by Pro's Appearance; unset on a
		// Free-only site, which then gets the shared default).
		// Real tag: hubu/notification/email_accent_color.
		$accent  = $this->do_filter( 'notification/email_accent_color', Helper::get_settings( 'general.panel_primary_color', Email_Palette::DEFAULT_ACCENT ) );
		$palette = Email_Palette::from_accent( $accent );

		// Real tag: hubu/notification/email_palette.
		$filtered = $this->do_filter( 'notification/email_palette', $palette, $accent );

		if ( is_array( $filtered ) ) {
			foreach ( array_keys( $palette ) as $token ) {
				// Re-validated: the view prints these into a <style> block.
				$palette[ $token ] = Email_Palette::normalize_hex( $filtered[ $token ] ?? null ) ?? $palette[ $token ];
			}
		}

		$greeting_name = '';

		if ( $user instanceof \WP_User && self::enabled( 'notification_email_greeting_enabled' ) ) {
			$greeting_name = trim( (string) $user->display_name );
		}

		$logo_width = (int) Helper::get_settings( 'general.notification_email_logo_width_px', self::LOGO_WIDTH_DEFAULT );
		$logo_width = $logo_width > 0 ? max( self::LOGO_WIDTH_MIN, min( self::LOGO_WIDTH_MAX, $logo_width ) ) : self::LOGO_WIDTH_DEFAULT;

		$components = array_merge(
			array(
				'code'         => '',
				'code_label'   => '',
				'code_note'    => '',
				'action_url'   => '',
				'action_label' => '',
				'note'         => '',
			),
			$components
		);

		return array(
			// Original contract (unchanged keys and meaning).
			'content'       => $body_html,
			'subject'       => $subject,
			'site_name'     => $site_name,
			'site_url'      => $site_url,
			'logo'          => self::image_url( Helper::get_settings( 'general.notification_email_logo' ) ),
			'signature'     => $this->signature( $brand ),
			'footer_text'   => self::scalar_string( Helper::get_settings_raw( 'general.notification_email_footer', '' ) ),
			'user'          => $user,
			// The recipient's direction, not the sender's: is_rtl() does not
			// follow a language switch under WPML or Polylang (spec §4.1).
			'is_rtl'        => self::render_language()['is_rtl'],

			// Added with the 1.0.4 view — all optional for third-party views.
			'brand_name'    => $brand,
			'site_host'     => '' !== $site_host ? $site_host : $site_url,
			'lang'          => self::render_language()['lang'],
			'logo_width'    => $logo_width,
			'palette'       => $palette,
			'dark_mode'     => self::enabled( 'notification_email_dark_mode_enabled' ),
			'heading'       => self::enabled( 'notification_email_heading_enabled' ) ? $subject : '',
			'greeting_name' => $greeting_name,
			'preheader'     => $this->preheader( $body_html, $components['code'] ),
			'show_notice'   => self::enabled( 'notification_email_notice_enabled' ),
			'code'          => $components['code'],
			'code_label'    => $components['code_label'],
			'code_note'     => $components['code_note'],
			'action_url'    => $components['action_url'],
			'action_label'  => $components['action_label'],
			'note'          => $components['note'],
		);
	}

	/**
	 * Direction and `lang` of the language the email is rendered in: the
	 * recipient's, inside the dispatcher's language switch.
	 *
	 * @return array{is_rtl: bool, lang: string}
	 */
	private static function render_language(): array {
		$context = function_exists( 'hubu' ) ? ( hubu()->i18n ?? null ) : null;

		// A single-language site keeps the exact values it always had (D9).
		if ( ! $context instanceof \Hubu\Core\I18n\Language_Context || \Hubu\Core\I18n\Language_Context::MODE_DARK === $context->mode() ) {
			return array(
				'is_rtl' => is_rtl(),
				'lang'   => self::scalar_string( get_bloginfo( 'language' ) ),
			);
		}

		$language = $context->current();

		return array(
			'is_rtl' => $language->is_rtl(),
			'lang'   => $language->tag(),
		);
	}

	/**
	 * The signature block, defaulting to one built from the brand name.
	 *
	 * The field used to ship with the literal default "Thanks, The Hubu plugin
	 * Team" — every site's emails signed with OUR name. A stored value that is
	 * still exactly that legacy default (English or translated) is treated as
	 * unset, so those sites get their own brand without having to notice.
	 *
	 * @param string $brand Resolved brand name.
	 * @return string HTML.
	 */
	private function signature( string $brand ): string {
		$stored = trim( self::scalar_string( Helper::get_settings_raw( 'general.notification_email_signature', '' ) ) );
		$legacy = array( 'Thanks, The Hubu plugin Team', __( 'Thanks, The Hubu plugin Team', 'hubu-panel' ) );

		if ( '' !== $stored && ! in_array( trim( wp_strip_all_tags( $stored ) ), $legacy, true ) ) {
			return $stored;
		}

		return self::default_signature( $brand );
	}

	/**
	 * The brand-derived default signature, shared with the settings field.
	 *
	 * @param string $brand Brand name.
	 * @return string HTML (the brand name is escaped).
	 */
	public static function default_signature( string $brand ): string {
		return sprintf(
			/* translators: %s: brand / site name. */
			__( 'Thanks,<br>The %s team', 'hubu-panel' ),
			esc_html( $brand )
		);
	}

	/**
	 * Inbox preview text: the opening of the message as plain text, capped
	 * so the view's spacer stops the client from appending body copy to it.
	 *
	 * @param string $body_html Rendered body HTML.
	 * @param string $code      Highlighted code, when the template has one.
	 * @return string
	 */
	private function preheader( string $body_html, string $code ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', Email_Plain_Text::from_html( $body_html ) ) );

		if ( '' !== $code && false === strpos( $text, $code ) ) {
			$text = trim( $code . ' — ' . $text, ' —' );
		}

		if ( mb_strlen( $text ) > self::PREHEADER_MAX ) {
			$text = rtrim( mb_substr( $text, 0, self::PREHEADER_MAX - 1 ) ) . '…';
		}

		return $text;
	}

	/**
	 * A boolean appearance switch, defaulting to ON when never saved.
	 *
	 * @param string $id Setting id under `general.`.
	 * @return bool
	 */
	private static function enabled( string $id ): bool {
		return (bool) Helper::get_settings( 'general.' . $id, true );
	}

	/**
	 * Decode HTML entities the way WordPress stores option text.
	 *
	 * @param string $text Possibly-encoded text.
	 * @return string
	 */
	private static function decode_entities( string $text ): string {
		return html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * A string-typed meta entry, or ''.
	 *
	 * @param array<string,mixed> $meta Template `email` meta.
	 * @param string              $key  Entry name.
	 * @return string
	 */
	private static function meta_string( array $meta, string $key ): string {
		return isset( $meta[ $key ] ) && is_string( $meta[ $key ] ) ? trim( $meta[ $key ] ) : '';
	}

	/**
	 * A scalar coerced to a trimmed string; anything else becomes ''.
	 *
	 * @param mixed $value Candidate.
	 * @return string
	 */
	private static function scalar_string( $value ): string {
		if ( is_string( $value ) || is_int( $value ) || is_float( $value ) ) {
			return trim( (string) $value );
		}

		return '';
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

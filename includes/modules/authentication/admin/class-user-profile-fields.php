<?php
/**
 * User_Profile_Fields — Hubu's user meta, visible and editable in wp-admin.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Admin;

use Hubu\Authentication\Application\Validation_Service;
use Hubu\Authentication\Domain\Account_Status;
use Hubu\Core\Identity\Identity_Change_Gate_Interface;
use Hubu\Core\Identity\Identity_Hooks;
use Hubu\Core\Identity\Identity_Verification;
use Hubu\Core\Identity\Phone_Number;
use Hubu\Core\Identity\Phone_Uniqueness;
use Hubu\Core\User_Meta_Keys;
use Hubu\Frontend\Assets;
use Hubu\Helpers\Phone_Config;
use Hubu\Response;
use Hubu\Traits\Hooker;
use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/*
 * ADR-0004 decision 8. There were **no** `show_user_profile` /
 * `edit_user_profile` handlers anywhere in either plugin, so an administrator
 * could not see or correct a user's phone number — the identifier half the
 * login flow depends on — from the standard WordPress user screen. The only
 * way to repair a bad number was the database.
 *
 * That is worse than an inconvenience. The `up_phone`/`hubu_phone` divergence
 * that silently killed reset-by-SMS for months was one writer disagreeing with
 * the reader, and the reason it survived so long is that nobody could LOOK at
 * what was stored. This screen is the place to look, and it writes through the
 * same `Phone_Number` value object the login lookup reads through, so an admin
 * edit cannot produce a shape the lookup will not find.
 *
 * WHICH HOOKS PERSIST, AND WHY NOT THE OBVIOUS ONES
 *
 * Every tutorial says to save from `personal_options_update` /
 * `edit_user_profile_update`. Both fire in `wp-admin/user-edit.php` BEFORE
 * `edit_user()` is called — and `edit_user()` is where `user_profile_update_errors`
 * runs and where core ABANDONS the save if anyone objected. So meta written
 * from those hooks persists even when the save it arrived with was rejected:
 * the admin is shown "that email address is already in use", nothing appears to
 * have saved, and the phone number changed anyway.
 *
 * So this class splits the two halves across the hooks that actually mean them:
 *
 *     user_profile_update_errors   validate. Adding to the bag ABORTS the save
 *                                  and core renders the message above the form.
 *     profile_update, user_register  persist. Both fire from inside
 *                                  `wp_update_user()` / `wp_insert_user()`,
 *                                  which is to say after core has committed.
 *
 * The cost of the commit-time hooks is that they also fire for every
 * PROGRAMMATIC user write — the plugin's own registration path calls
 * `wp_insert_user()`, and the panel's profile save calls `wp_update_user()`.
 * Hence the nonce gate: this class does nothing at all unless its own field is
 * present in the request, which only its own markup renders. A `wp_insert_user()`
 * from code carries no such field and is left entirely alone.
 */

/**
 * The "Hubu" section on the user-new, user-edit and profile screens.
 */
class User_Profile_Fields {

	use Hooker;

	/**
	 * A phone number: the three-key family `Phone_Number` owns.
	 */
	public const TYPE_PHONE = 'phone';

	/**
	 * The account lock control from decision 7.
	 */
	public const TYPE_ACCOUNT_STATUS = 'account_status';

	/**
	 * A single-line string.
	 */
	public const TYPE_TEXT = 'text';

	/**
	 * A closed choice, from the field's own `options`.
	 */
	public const TYPE_SELECT = 'select';

	/**
	 * The one request key everything on this screen posts under, so a field id
	 * cannot collide with a core one. `email`, `role` and `description` are all
	 * core names on this very form.
	 */
	private const INPUT = 'hubu_profile';

	/**
	 * Nonce action and field.
	 *
	 * Core already verified its own referer before any of these hooks fire, so
	 * this is not the only gate — it is what tells a request that came through
	 * THIS markup apart from a programmatic `wp_update_user()` that happens to
	 * be running in the same request.
	 */
	private const NONCE_ACTION = 'hubu_user_profile_fields';

	/**
	 * The nonce field name.
	 */
	private const NONCE_FIELD = '_hubu_profile_fields_nonce';

	/**
	 * The admin pages (`$hook_suffix`) this section renders on.
	 */
	public const SCREENS = array( 'profile.php', 'user-edit.php', 'user-new.php' );

	/**
	 * The same validator the front end uses.
	 *
	 * Deliberately shared rather than reimplemented: an admin screen with its
	 * own idea of a valid phone number is the divergence this class exists to
	 * end. If the shared rules are wrong they are wrong in both places, which
	 * is a bug with one fix rather than two behaviours.
	 *
	 * @var Validation_Service
	 */
	private Validation_Service $validator;

	/**
	 * The site's one phone uniqueness rule, asked here for a visible error.
	 *
	 * @var Phone_Uniqueness|null
	 */
	private ?Phone_Uniqueness $phones;

	/**
	 * Constructor.
	 *
	 * @param Validation_Service    $validator The module's validator.
	 * @param Phone_Uniqueness|null $phones    Phone uniqueness; the site's own when omitted.
	 */
	public function __construct( Validation_Service $validator, ?Phone_Uniqueness $phones = null ) {
		$this->validator = $validator;
		$this->phones    = $phones;

		$this->setup_hooks();
	}

	/**
	 * Register the render, validate and persist hooks.
	 *
	 * @return void
	 */
	private function setup_hooks(): void {
		$this->action( 'show_user_profile', 'render_for_user' );
		$this->action( 'edit_user_profile', 'render_for_user' );
		$this->action( 'user_new_form', 'render_for_new_user' );

		$this->action( 'user_profile_update_errors', 'validate', 10, 3 );

		$this->action( 'profile_update', 'persist' );
		$this->action( 'user_register', 'persist' );

		$this->action( 'admin_enqueue_scripts', 'enqueue_phone_input' );
	}

	/**
	 * Load the international phone input on the three screens this class
	 * renders on, and nowhere else in wp-admin.
	 *
	 * The settings come from the sign-in form's phone element
	 * (`Phone_Config::CONTEXT_AUTH`), not the account form's: the number
	 * entered here is the one sign-in and reset look up, so the countries it
	 * offers are the ones those flows accept.
	 *
	 * @param mixed $hook_suffix The admin page being loaded.
	 * @return void
	 */
	public function enqueue_phone_input( $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, self::SCREENS, true ) ) {
			return;
		}

		Assets::register_phone_input();

		wp_enqueue_style( 'hubu-intl-tel-input' );
		wp_enqueue_script( 'hubu-intl-tel-input' );
		wp_enqueue_script( 'hubu-hubu' );

		Phone_Config::localize( 'hubu-hubu', Phone_Config::CONTEXT_AUTH );
	}

	// -- Definition -----------------------------------------------------------

	/**
	 * The fields this screen offers.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function fields(): array {
		$fields = array(
			'phone'          => array(
				'label'       => __( 'Phone number', 'hubu-panel' ),
				'type'        => self::TYPE_PHONE,
				'description' => __( 'In full international form, including the country code — for example +447700900123. This is the number sign-in and password reset look up, so it must match exactly.', 'hubu-panel' ),
				'self_edit'   => $this->phone_is_self_editable(),
			),
			'account_status' => array(
				'label'       => __( 'Sign-in', 'hubu-panel' ),
				'type'        => self::TYPE_ACCOUNT_STATUS,
				'description' => __( 'A locked account cannot sign in, whatever credential it presents. The person is told to contact an administrator and nothing more.', 'hubu-panel' ),
				// Decision 8: hidden from self-edit. This is what stops an
				// administrator locking themselves out of their own site, and
				// it holds regardless of capability.
				'self_edit'   => false,
			),
		);

		/**
		 * Filter the fields on the wp-admin user screens.
		 *
		 * The seam a module contributes its own user meta through, rather than
		 * adding a second profile screen beside this one.
		 *
		 * Each entry accepts:
		 *
		 *     label       string  Required. The row label.
		 *     type         string  One of the TYPE_* constants. An unrecognised
		 *                          type is SKIPPED rather than guessed at, so a
		 *                          typo cannot store unsanitised input.
		 *     meta_key     string  Where to store it. Defaults to the field id.
		 *                          Ignored for `phone`, which owns a key family.
		 *     description  string  Help text under the control.
		 *     options      array   value => label, for `select`.
		 *     self_edit    bool    Whether the account holder sees it at all.
		 *                          Default true.
		 *     capability   string  What an editor needs. Default `edit_users`.
		 *                          Not consulted on self-edit.
		 *     validate     string  A `hubu/auth/validation_rules` rule name to
		 *                          check the submitted value against.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, array<string, mixed>> $fields The field definitions.
		 */
		$fields = $this->do_filter( 'auth/profile_fields', $fields );

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * Whether an account holder may change their own phone number here.
	 *
	 * AUDIT FA-11. With Pro's "prove the new value first" gate on, the panel
	 * holds a new phone number until a code sent to it comes back -- but this
	 * screen wrote it straight away, so any member could put an unproven
	 * number on their account (and keep its real owner from registering it)
	 * through wp-admin's profile page. When the gate guards phone numbers, the
	 * change is made where it is proven -- the panel -- and this screen does
	 * not offer it to the account holder. Somebody who can edit users can
	 * already set anyone's number, their own included, so nothing changes for
	 * them; nor for any site without the gate.
	 *
	 * @return bool
	 */
	private function phone_is_self_editable(): bool {
		if ( current_user_can( 'edit_users' ) ) {
			return true;
		}

		$gate = Identity_Hooks::filter( Identity_Hooks::CHANGE_GATE, null );

		return ! ( $gate instanceof Identity_Change_Gate_Interface && $gate->guards( Identity_Verification::CHANNEL_PHONE ) );
	}

	/**
	 * The fields the current user may see and change for this account.
	 *
	 * @param int $user_id The account, or 0 on the add-new-user screen.
	 * @return array<string, array<string, mixed>>
	 */
	private function permitted_fields( int $user_id ): array {
		$is_create = 0 === $user_id;
		$is_self   = ! $is_create && get_current_user_id() === $user_id;

		if ( $is_create ) {
			if ( ! current_user_can( 'create_users' ) ) {
				return array();
			}
		} elseif ( ! $is_self && ! current_user_can( 'edit_user', $user_id ) ) {
			return array();
		}

		$permitted = array();

		foreach ( $this->fields() as $id => $field ) {
			if ( ! is_array( $field ) || empty( $field['label'] ) ) {
				continue;
			}

			// The account holder sees only what the field opts in to. Checked
			// before the capability, so an administrator editing their OWN
			// profile is still refused the lock control.
			if ( $is_self ) {
				if ( empty( $field['self_edit'] ) ) {
					continue;
				}
			} else {
				$capability = '' !== (string) ( $field['capability'] ?? '' )
					? (string) $field['capability']
					: 'edit_users';

				if ( ! current_user_can( $capability ) ) {
					continue;
				}
			}

			$permitted[ (string) $id ] = $field;
		}

		return $permitted;
	}

	// -- Rendering ------------------------------------------------------------

	/**
	 * Render on the profile and user-edit screens.
	 *
	 * @param mixed $user The account being edited.
	 * @return void
	 */
	public function render_for_user( $user ): void {
		$user_id = $user instanceof WP_User ? (int) $user->ID : 0;

		if ( $user_id <= 0 ) {
			return;
		}

		$this->render( $user_id );
	}

	/**
	 * Render on the add-new-user screen.
	 *
	 * @param mixed $type Which of the two forms on that screen is being drawn.
	 * @return void
	 */
	public function render_for_new_user( $type = '' ): void {
		// `add-existing-user` is the multisite form that attaches an account
		// that already exists to this site. It creates nobody, so there is no
		// new account here to carry these values.
		if ( 'add-new-user' !== $type ) {
			return;
		}

		$this->render( 0 );
	}

	/**
	 * Render the section.
	 *
	 * Core fires all three of these hooks AFTER closing its own
	 * `<table class="form-table">`, so this opens its own heading and table
	 * rather than contributing rows to theirs.
	 *
	 * @param int $user_id The account, or 0 when creating one.
	 * @return void
	 */
	private function render( int $user_id ): void {
		$fields = $this->permitted_fields( $user_id );

		if ( empty( $fields ) ) {
			return;
		}

		echo '<h2>' . esc_html__( 'Hubu', 'hubu-panel' ) . '</h2>';

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_FIELD );

		echo '<table class="form-table" role="presentation">';

		foreach ( $fields as $id => $field ) {
			$this->render_row( $id, $field, $user_id );
		}

		/**
		 * Fires inside the Hubu table, after the last field row.
		 *
		 * The seam other Hubu screens add `<tr>` rows through, so a Hubu-owned
		 * fact about an account (its verification state) sits in the one Hubu
		 * section instead of opening a second heading and table beside it.
		 *
		 * @since 1.2.0
		 *
		 * @param int $user_id The account, or 0 on the add-new-user screen.
		 */
		$this->do_action( 'auth/profile_fields_rows', $user_id );

		echo '</table>';
	}

	/**
	 * Render one row.
	 *
	 * @param string               $id      Field id.
	 * @param array<string, mixed> $field   Field definition.
	 * @param int                  $user_id The account, or 0 when creating one.
	 * @return void
	 */
	private function render_row( string $id, array $field, int $user_id ): void {
		$type = (string) ( $field['type'] ?? self::TYPE_TEXT );
		$name = sprintf( '%s[%s]', self::INPUT, $id );
		$slug = 'hubu-profile-' . $id;

		/*
		 * The RAW stored value, deliberately. This is a repair screen: an admin
		 * who arrives because a number does not work needs to see the number
		 * that is actually stored, not a normalised or blanked rendering of it.
		 * Hiding a malformed value is how a malformed value survives.
		 */
		$stored = $this->stored_value( $id, $field, $user_id );

		echo '<tr>';
		printf(
			'<th><label for="%s">%s</label></th>',
			esc_attr( $slug ),
			esc_html( (string) $field['label'] )
		);
		echo '<td>';

		switch ( $type ) {
			case self::TYPE_ACCOUNT_STATUS:
				$this->render_status_control( $slug, $name, $stored );
				break;

			case self::TYPE_SELECT:
				$options = is_array( $field['options'] ?? null ) ? $field['options'] : array();
				$this->render_select( $slug, $name, $stored, $options );
				break;

			case self::TYPE_PHONE:
				/*
				 * Upgraded by intl-tel-input (`data-hubu-phone`, see
				 * enqueue_phone_input()). `data-hubu-phone-name` makes the
				 * widget post its three parts under THIS field's name, and
				 * only them — the visible input then shows the national
				 * format, which is not a number on its own. Without JavaScript
				 * the input keeps its name and posts the typed string, which
				 * `posted_phone()` accepts too.
				 *
				 * `dir="ltr"`: a phone number reads left to right on a
				 * right-to-left screen as well.
				 */
				printf(
					'<input type="tel" class="regular-text" id="%1$s" name="%2$s" value="%3$s" dir="ltr" data-hubu-phone data-hubu-phone-name="%2$s" />',
					esc_attr( $slug ),
					esc_attr( $name ),
					esc_attr( $stored )
				);
				break;

			case self::TYPE_TEXT:
				printf(
					'<input type="text" class="regular-text" id="%s" name="%s" value="%s" />',
					esc_attr( $slug ),
					esc_attr( $name ),
					esc_attr( $stored )
				);
				break;

			default:
				// An unrecognised type renders nothing rather than guessing at
				// an input, matching the save side, which stores nothing.
				return;
		}

		if ( ! empty( $field['description'] ) ) {
			printf( '<p class="description">%s</p>', esc_html( (string) $field['description'] ) );
		}

		echo '</td></tr>';
	}

	/**
	 * The account lock control.
	 *
	 * `Account_Status` is deliberately an OPEN set — a site may store
	 * `suspended` or `pending_review` and the login guard refuses anything that
	 * is not `active`. A two-option select over an open set would quietly
	 * destroy such a state the first time an admin saved an unrelated field, so
	 * an unrecognised stored value is offered back as a third option.
	 *
	 * @param string $slug   Element id.
	 * @param string $name   Request name.
	 * @param string $stored The raw stored value.
	 * @return void
	 */
	private function render_status_control( string $slug, string $name, string $stored ): void {
		$status = Account_Status::from_meta( $stored );

		$options = array(
			Account_Status::ACTIVE => __( 'Allowed to sign in', 'hubu-panel' ),
			Account_Status::LOCKED => __( 'Locked', 'hubu-panel' ),
		);

		// Named rather than shown as a lock: it is a step the account holder can
		// finish, and choosing "Allowed to sign in" is how an admin skips it.
		if ( Account_Status::PENDING_VERIFICATION === $status->value() ) {
			$options[ $status->value() ] = __( 'Waiting for email or phone verification', 'hubu-panel' );
		}

		if ( ! isset( $options[ $status->value() ] ) ) {
			/* translators: %s: the status value stored for this account. */
			$options[ $status->value() ] = sprintf( __( 'Locked — %s', 'hubu-panel' ), $status->value() );
		}

		$this->render_select( $slug, $name, $status->value(), $options );
	}

	/**
	 * Render a select.
	 *
	 * @param string                $slug     Element id.
	 * @param string                $name     Request name.
	 * @param string                $selected Current value.
	 * @param array<string, string> $options  value => label.
	 * @return void
	 */
	private function render_select( string $slug, string $name, string $selected, array $options ): void {
		printf( '<select id="%s" name="%s">', esc_attr( $slug ), esc_attr( $name ) );

		foreach ( $options as $value => $label ) {
			printf(
				'<option value="%s"%s>%s</option>',
				esc_attr( (string) $value ),
				selected( (string) $value, $selected, false ),
				esc_html( (string) $label )
			);
		}

		echo '</select>';
	}

	/**
	 * What is stored for this field today.
	 *
	 * @param string               $id      Field id.
	 * @param array<string, mixed> $field   Field definition.
	 * @param int                  $user_id The account, or 0 when creating one.
	 * @return string
	 */
	private function stored_value( string $id, array $field, int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}

		return (string) get_user_meta( $user_id, $this->meta_key( $id, $field ), true );
	}

	/**
	 * Where a field's value lives.
	 *
	 * @param string               $id    Field id.
	 * @param array<string, mixed> $field Field definition.
	 * @return string
	 */
	private function meta_key( string $id, array $field ): string {
		if ( self::TYPE_PHONE === (string) ( $field['type'] ?? '' ) ) {
			return User_Meta_Keys::phone();
		}

		if ( self::TYPE_ACCOUNT_STATUS === (string) ( $field['type'] ?? '' ) ) {
			return User_Meta_Keys::account_status();
		}

		$key = (string) ( $field['meta_key'] ?? '' );

		return '' !== $key ? $key : $id;
	}

	// -- Validation -----------------------------------------------------------

	/**
	 * Validate the submission, and abort the save if it is wrong.
	 *
	 * Fires from `edit_user()`, which returns without writing anything the
	 * moment this bag has an error in it — which is the whole reason validation
	 * lives here rather than beside the persist step.
	 *
	 * @param WP_Error $errors Error bag, passed by reference by core.
	 * @param mixed    $update Whether this is an update rather than a create.
	 * @param mixed    $user   The user object being assembled.
	 * @return void
	 */
	public function validate( $errors, $update = false, $user = null ): void {
		$submitted = $errors instanceof WP_Error ? $this->submission() : null;

		if ( null === $submitted ) {
			return;
		}

		$user_id = ( is_object( $user ) && ! empty( $user->ID ) ) ? (int) $user->ID : 0;

		foreach ( $this->permitted_fields( $update ? $user_id : 0 ) as $id => $field ) {
			if ( ! array_key_exists( $id, $submitted ) ) {
				continue;
			}

			$verdict = $this->verdict_for( $id, $field, $submitted[ $id ] )
				?? $this->phone_taken( $field, $submitted[ $id ], $update ? $user_id : 0 );

			if ( $verdict instanceof Response ) {
				$errors->add( 'hubu_' . $id, $this->sentence( $field, $verdict ) );
			}
		}
	}

	/**
	 * Whether a submitted value is acceptable.
	 *
	 * @param string                       $id    Field id.
	 * @param array<string, mixed>         $field Field definition.
	 * @param string|array<string, string> $value The submitted value; an array
	 *                                            only for the phone widget's parts.
	 * @return Response|null A refusal, or null when acceptable.
	 */
	private function verdict_for( string $id, array $field, $value ): ?Response {
		$type = (string) ( $field['type'] ?? self::TYPE_TEXT );

		if ( self::TYPE_PHONE === $type ) {
			// Blank means "clear this number", which is always allowed.
			if ( Phone_Number::input_is_blank( $value ) ) {
				return null;
			}

			$number = $this->posted_phone( $value );

			if ( null === $number ) {
				return Response::error(
					'invalid_phone',
					__( 'That is not a phone number this site can use to sign anybody in.', 'hubu-panel' )
				);
			}

			// The shared rules see the number that will be stored, whichever
			// shape it was posted in.
			$value = $number->full();
		} elseif ( ! is_string( $value ) ) {
			// Only the phone posts parts. Anything else arriving as an array
			// is a forged request; refuse it rather than store a cast.
			return Response::error( 'invalid_value', __( 'That value could not be saved.', 'hubu-panel' ) );
		}

		if ( self::TYPE_SELECT === $type ) {
			$options = is_array( $field['options'] ?? null ) ? $field['options'] : array();

			if ( ! array_key_exists( $value, $options ) ) {
				return Response::error( 'invalid_choice', __( 'That is not one of the available choices.', 'hubu-panel' ) );
			}
		}

		if ( self::TYPE_ACCOUNT_STATUS === $type ) {
			try {
				Account_Status::of( $value );
			} catch ( \InvalidArgumentException $e ) {
				return Response::error( 'invalid_status', __( 'That is not a usable account status.', 'hubu-panel' ) );
			}
		}

		// And then the shared rules, which is the point: the front end and this
		// screen agree about what a valid value is because they ask the same
		// question of the same object.
		$rule = (string) ( $field['validate'] ?? '' );

		if ( '' === $rule && self::TYPE_PHONE === $type ) {
			$rule = User_Meta_Keys::phone();
		}

		if ( '' === $rule || '' === $value ) {
			return null;
		}

		$result = $this->validator->validate_field( $rule, $value );

		return ( $result instanceof Response && ! $result->is_success() ) ? $result : null;
	}

	/**
	 * Refuse a phone number another account already holds.
	 *
	 * The phone is a sign-in identifier: two accounts holding one number make
	 * `find_by_phone()` pick one of them, so a sign-in by code could open
	 * the wrong account. The account's own number is always kept, even one
	 * an older site already let a second account hold.
	 *
	 * @param array<string, mixed>         $field   Field definition.
	 * @param string|array<string, string> $value   The submitted (already valid) value.
	 * @param int                          $user_id The account being edited; 0 for a new one.
	 * @return Response|null
	 */
	private function phone_taken( array $field, $value, int $user_id ): ?Response {
		if ( self::TYPE_PHONE !== (string) ( $field['type'] ?? '' ) || Phone_Number::input_is_blank( $value ) ) {
			return null;
		}

		$number = $this->posted_phone( $value );
		$stored = $user_id > 0 ? Phone_Number::try_from( (string) get_user_meta( $user_id, User_Meta_Keys::phone(), true ) ) : null;

		if ( null === $number || ( null !== $stored && $stored->equals( $number ) ) ) {
			return null;
		}

		$phones = $this->phones ?? ( isset( hubu()->phone_uniqueness ) ? hubu()->phone_uniqueness : new Phone_Uniqueness() );

		return $phones->is_taken( $number, $user_id )
			? Response::error( 'phone_exists', __( 'This phone number is already registered to another account.', 'hubu-panel' ) )
			: null;
	}

	/**
	 * One readable sentence for the error bag.
	 *
	 * `Validation_Service` puts its sentence in the response TITLE and often
	 * leaves the body empty, so a naive `get_message()` here would show the
	 * admin a blank error. Both are used, in that order.
	 *
	 * @param array<string, mixed> $field   Field definition.
	 * @param Response             $verdict The refusal.
	 * @return string
	 */
	private function sentence( array $field, Response $verdict ): string {
		$parts = array_filter(
			array( $verdict->get_title(), $verdict->get_message() ),
			static fn( $part ): bool => '' !== trim( (string) $part )
		);

		$sentence = '' !== implode( ' ', $parts )
			? implode( ' ', $parts )
			: __( 'That value could not be saved.', 'hubu-panel' );

		return sprintf( '%s: %s', (string) $field['label'], $sentence );
	}

	// -- Persistence ----------------------------------------------------------

	/**
	 * Write the submitted values.
	 *
	 * Fires from inside `wp_update_user()` / `wp_insert_user()`, so reaching
	 * here means core committed the rest of the save.
	 *
	 * @param mixed $user_id The account.
	 * @return void
	 */
	public function persist( $user_id ): void {
		$user_id = (int) $user_id;

		$submitted = $user_id > 0 ? $this->submission() : null;

		if ( null === $submitted ) {
			return;
		}

		foreach ( $this->permitted_fields( $user_id ) as $id => $field ) {
			if ( ! array_key_exists( $id, $submitted ) ) {
				continue;
			}

			$this->write( $user_id, $id, $field, $submitted[ $id ] );
		}

		/**
		 * Fires after this screen has written an account's Hubu meta.
		 *
		 * @since 1.0.0
		 *
		 * @param int $user_id The account.
		 */
		$this->do_action( 'auth/profile_fields_saved', $user_id );
	}

	/**
	 * Write one field.
	 *
	 * @param int                          $user_id The account.
	 * @param string                       $id      Field id.
	 * @param array<string, mixed>         $field   Field definition.
	 * @param string|array<string, string> $value   The submitted value.
	 * @return void
	 */
	private function write( int $user_id, string $id, array $field, $value ): void {
		$type = (string) ( $field['type'] ?? self::TYPE_TEXT );

		if ( self::TYPE_PHONE === $type ) {
			$this->write_phone( $user_id, $value );

			return;
		}

		if ( ! is_string( $value ) ) {
			// Parts are the phone's shape only; see verdict_for().
			return;
		}

		if ( self::TYPE_ACCOUNT_STATUS === $type ) {
			$this->write_status( $user_id, $value );

			return;
		}

		if ( self::TYPE_TEXT !== $type && self::TYPE_SELECT !== $type ) {
			// Unrecognised type: store nothing. A field this class does not
			// know how to sanitise is a field it must not write.
			return;
		}

		update_user_meta( $user_id, $this->meta_key( $id, $field ), sanitize_text_field( $value ) );
	}

	/**
	 * Write a phone number through the value object.
	 *
	 * THREE outcomes, the same three the panel's profile save has, because this
	 * is the other update path and an update path has a stored value to protect:
	 *
	 *     a usable number    -> write the whole key family
	 *     a blank submission -> CLEAR the whole key family
	 *     anything else      -> touch nothing, leave the stored number alone
	 *
	 * The third can only be reached when validation was bypassed — a
	 * programmatic `edit_user()` skips `user_profile_update_errors` — and
	 * leaving the number alone is the safe reading either way.
	 *
	 * `to_meta()` always writes all three keys, so the `_main`/`_country`
	 * companions are blanked by an edit made here. That is correct rather than
	 * lossy: `find_by_phone()` searches the E.164 key ONLY, and a stale
	 * national part left beside a new full number is how a login by national
	 * number resolves to the number the admin just replaced.
	 *
	 * @param int                          $user_id The account.
	 * @param string|array<string, string> $value   The submitted value.
	 * @return void
	 */
	private function write_phone( int $user_id, $value ): void {
		$number = $this->posted_phone( $value );

		if ( null !== $number ) {
			foreach ( $number->to_meta() as $key => $part ) {
				update_user_meta( $user_id, $key, $part );
			}

			return;
		}

		if ( Phone_Number::input_is_blank( $value ) ) {
			foreach ( array_keys( Phone_Number::cleared_meta() ) as $key ) {
				delete_user_meta( $user_id, $key );
			}
		}
	}

	/**
	 * The phone number a submission carries, in either shape it arrives in.
	 *
	 * The widget posts its three parts; a browser without JavaScript posts
	 * the typed string. Both go through `Phone_Number::try_from()`, which
	 * takes either, so validation and the write cannot disagree about which
	 * number was submitted. Persian and Arabic digits are folded first, part
	 * by part, the same way the front end folds them.
	 *
	 * @param string|array<string, string> $value The submitted value.
	 * @return Phone_Number|null Null when no usable number was submitted.
	 */
	private function posted_phone( $value ): ?Phone_Number {
		$fold = fn ( $part ) => is_string( $part ) ? $this->validator->process_phone_number( $part ) : $part;

		return Phone_Number::try_from( is_array( $value ) ? array_map( $fold, $value ) : $fold( $value ) );
	}

	/**
	 * Write an account status.
	 *
	 * `active` DELETES the key rather than storing the word. Absence is the
	 * documented meaning of active, so unlocking an account returns it to the
	 * state every account on the site is already in, and a site can still tell
	 * "never locked" from "locked and released" by its own audit trail rather
	 * than by a meta row this class invented.
	 *
	 * @param int    $user_id The account.
	 * @param string $value   The submitted value.
	 * @return void
	 */
	private function write_status( int $user_id, string $value ): void {
		$status = Account_Status::from_meta( $value );

		if ( $status->is_active() ) {
			delete_user_meta( $user_id, User_Meta_Keys::account_status() );

			return;
		}

		update_user_meta( $user_id, User_Meta_Keys::account_status(), $status->value() );
	}

	// -- Request ---------------------------------------------------------------

	/**
	 * Whether this request came through this screen's own markup.
	 *
	 * The gate that keeps every programmatic `wp_insert_user()` /
	 * `wp_update_user()` out: the plugin's own registration path and the panel's
	 * profile save both fire the persist hooks, and neither renders this field.
	 *
	 * The gate and the read are ONE method deliberately. Two — a boolean
	 * `submitted()` beside a `submitted_values()` — can be called in the wrong
	 * order, and the failure mode of calling the second alone is reading
	 * unverified request data on a hook that fires for every user write in the
	 * request.
	 *
	 * Values are sanitised here rather than at the write, so there is one
	 * sanitised copy and validation cannot be looking at a different string from
	 * the one that gets stored. `sanitize_text_field()` is safe for every type
	 * this class supports — it leaves `+`, digits and the separators
	 * `Phone_Number::PATTERN` permits alone — and a type it does not support is
	 * not written at all. Nothing multi-line survives it, which is why there is
	 * no `textarea` type: adding one means giving it its own sanitiser, not
	 * relaxing this.
	 *
	 * One nested shape is kept: the phone widget's parts (see render_row()
	 * and is_phone_parts()). Any other nesting -- `hubu_profile[phone][]`
	 * from a hostile client -- is dropped rather than flattened, and only the
	 * phone accepts the parts (see verdict_for()).
	 *
	 * @return array<string, string|array<string, string>>|null The submitted
	 *         values, or null when this request did not come from this screen.
	 */
	private function submission(): ?array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified two lines below, before the payload is read.
		$nonce = isset( $_POST[ self::NONCE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_FIELD ] ) ) : '';

		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return null;
		}

		if ( ! isset( $_POST[ self::INPUT ] ) ) {
			return null;
		}

		$raw    = map_deep( (array) wp_unslash( $_POST[ self::INPUT ] ), 'sanitize_text_field' );
		$values = array();

		foreach ( $raw as $id => $value ) {
			if ( is_scalar( $value ) ) {
				$values[ (string) $id ] = trim( (string) $value );
			} elseif ( $this->is_phone_parts( $value ) ) {
				$values[ (string) $id ] = array_map( static fn ( $part ): string => trim( (string) $part ), $value );
			}
		}

		return $values;
	}

	/**
	 * Whether a posted array is the phone widget's three parts.
	 *
	 * The full part is required and nothing else may be present. A looser
	 * test would be dangerous rather than lenient: an array without a full
	 * part reads as BLANK to `Phone_Number::input_is_blank()`, and blank
	 * clears the stored number.
	 *
	 * @param mixed $value A posted value.
	 * @return bool
	 */
	private function is_phone_parts( $value ): bool {
		$parts = array( Phone_Number::PART_FULL, Phone_Number::PART_MAIN, Phone_Number::PART_COUNTRY );

		return is_array( $value )
			&& array_key_exists( Phone_Number::PART_FULL, $value )
			&& array() === array_diff( array_keys( $value ), $parts )
			&& count( array_filter( $value, 'is_scalar' ) ) === count( $value );
	}
}

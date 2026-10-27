<?php
/**
 * Two steps
 *
 * Two steps section of the authentication page.
 *
 * This template can be overridden by copying it to yourtheme/hubu/auth/two-steps.php.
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

use Hubu\Core\Redirect_Target;
use Hubu\Helper;

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * loaded through Hubu\Template_Loader (Gamajo) which ends at WordPress' load_template(),
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound


/*
 * This template only re-displays the previous step's submission so the user can
 * finish the OTP flow; it processes nothing and changes no state. The request is
 * actually handled and authenticated by Authentication\Rest_Controller, which is
 * where a check belongs — a nonce here would guard a render, not an action.
 */
// phpcs:disable WordPress.Security.NonceVerification.Missing -- Render-only re-display; the REST controller authenticates. See above.

/*
 * Normalise the request data ONCE, here, instead of reaching into $_POST from
 * inside the markup. Both the key and the value of the old lookup came straight
 * from the request, which made this template reflect arbitrary attacker input.
 *
 * `auth_by` is restricted to a known set of delivery channels, and every value
 * that reaches the markup is sanitised and escaped.
 */
$hubu_allowed_auth_ways = apply_filters( 'hubu/auth/two_steps_channels', [ 'email', 'phone' ] );

// A third party filter must not be able to break the page or widen the
// allowlist to something non-scalar.
$hubu_allowed_auth_ways = is_array( $hubu_allowed_auth_ways )
	? array_values( array_filter( $hubu_allowed_auth_ways, 'is_string' ) )
	: [ 'email', 'phone' ];

$hubu_two_steps_token = ( isset( $_POST['token'] ) && is_scalar( $_POST['token'] ) )
	? sanitize_text_field( wp_unslash( $_POST['token'] ) )
	: '';

$hubu_auth_destinations = [];
if ( ! empty( $_POST['auth_by'] ) && is_scalar( $_POST['auth_by'] ) ) {
	$hubu_requested_ways = explode( ',', sanitize_text_field( wp_unslash( $_POST['auth_by'] ) ) );

	foreach ( $hubu_requested_ways as $hubu_auth_way ) {
		$hubu_auth_way = trim( $hubu_auth_way );

		if ( ! in_array( $hubu_auth_way, $hubu_allowed_auth_ways, true ) ) {
			continue;
		}

		if ( empty( $_POST[ $hubu_auth_way ] ) || ! is_scalar( $_POST[ $hubu_auth_way ] ) ) {
			continue;
		}

		$hubu_auth_destinations[] = sanitize_text_field( wp_unslash( $_POST[ $hubu_auth_way ] ) );
	}
}

/*
 * Only these fields are carried forward into the hidden inputs below. Echoing
 * the whole of $_POST let an attacker seed the form with arbitrary fields, and
 * broke outright when any value was an array.
 *
 * `redirect_to` is on the list DELIBERATELY, and it is the reason a visitor who
 * arrives by `?redirect_to=/some/page` still gets that page after typing their
 * code. This page is the middle of the flow: the destination was posted here
 * by the previous step, and if it is not re-posted with the code then the last
 * step has no idea where anybody was going. Every step has to hand it on.
 *
 * Its value is caller-controlled, like everything else in this list — and like
 * everything else it is judged where it is USED, not here.
 * `Hubu\Core\Redirect_Target` runs it through `wp_validate_redirect()` on the
 * way in, so an off-host target is refused whether it arrived in a query
 * string or in this hidden field.
 */
$hubu_carry_fields = array_merge(
	[ 'token', 'type', 'auth_by', Redirect_Target::KEY ],
	$hubu_allowed_auth_ways
);
?>
<!-- two steps verification basic-->
<!-- Logo -->
<?php $logo = Helper::get_settings( 'general.auth_basic_logo', [] ); ?>
<?php if ( ! empty( $logo ) ) : ?>
	<div class="app-brand justify-content-center mb-4 mt-2">
		<a href="<?php echo esc_url( $logo['link']['url'] ); ?>" class="app-brand-link gap-2">
				<span class="app-brand-logo">
					<img src="<?php echo esc_url( $logo['logo']['url'] ); ?>"
						alt="<?php echo esc_attr( $logo['logo']['alt'] ); ?>"
						width="<?php echo esc_attr( $logo['logo']['width'] ); ?>"
						height="<?php echo esc_attr( $logo['logo']['height'] ); ?>">
				</span>
			<span class="app-brand-text demo text-body fw-bold ms-1"><?php echo esc_html( $logo['text'] ); ?></span>
		</a>
	</div>
<?php endif; ?>
<!-- /Logo -->
<h4 class="mb-1 pt-2"><?php esc_html_e( 'Two Step Verification ', 'hubu-panel' ); ?> 💬</h4>
<?php if ( '' === $hubu_two_steps_token ) : ?>
	<h4 class="card-title fw-bolder text-center mb-1"><?php esc_html_e( 'You do not have access to this page!', 'hubu-panel' ); ?>
		❌</h4>
	<?php
	return;
endif;
?>
<p class="text-start mb-4">
	<?php esc_html_e( 'We sent a verification code to your:', 'hubu-panel' ); ?>
	<?php foreach ( $hubu_auth_destinations as $hubu_destination ) : ?>
		<span class="fw-medium d-block mt-2"><?php echo nl2br( esc_html( $hubu_destination ) ); ?></span>
	<?php endforeach; ?>
	<?php esc_html_e( 'Enter received code in the field below.', 'hubu-panel' ); ?>
</p>

<?php if ( ! empty( $otp_info['meta'] ) ) : ?>
	<?php foreach ( $otp_info['meta'] as $info ) : ?>
		<p class="card-text fw-bolder mb-2"><?php echo esc_html( $info ); ?></p>
	<?php endforeach; ?>
<?php endif; ?>
<div class="alert d-none" role="alert">
	<div class="alert-body"></div>
</div>
<?php
/**
 * How many digits the code has — resolved ONCE.
 *
 * Finding A-13: this file read the same setting twice with DIFFERENT
 * defaults. The sentence below used 6 and the input loop used 4, so a site
 * that had never saved the setting rendered four boxes under the words "6
 * digit security code" — for a code the server issues with six digits. The
 * form could not be completed at all.
 *
 * The filter is the seam Pro answers from `Otp_Policy`, which is where the
 * length is actually decided (clamped, and after the
 * `hubu_pro/otp/length` override). Free's own default matches the policy's,
 * so the two agree whether Pro is active or not — which is the property that
 * was missing.
 */
$hubu_otp_code_length = (int) apply_filters(
	'hubu/auth/otp_code_length',
	(int) Helper::get_settings( 'general.auth_otp_code_length', 6 )
);

// A code nobody can type is worse than a wrong count, so the render is
// clamped as well as the policy.
$hubu_otp_code_length = max( 4, min( 10, $hubu_otp_code_length ) );
?>
<p class="mb-0 fw-medium">
<?php
	/* translators: %s: number of digits in the security code. */
	printf( esc_html__( 'Type your %s digit security code', 'hubu-panel' ), esc_html( (string) $hubu_otp_code_length ) );
?>
</p>
<form action="" method="POST" id="hubu-two-steps-form">
	<div class="mb-3">
		<div class="auth-input-wrapper d-flex align-items-center justify-content-sm-between numeral-mask-wrapper">
			<?php for ( $i = 0; $i < $hubu_otp_code_length; $i++ ) : ?>
				<?php
				/*
				 * No maxlength: a one-time-code autofill inserts the whole code
				 * into the first box, and the script spreads it across them.
				 */
				/* translators: 1: position of the digit, 2: number of digits in the code. */
				$hubu_digit_label = sprintf( __( 'Digit %1$d of %2$d', 'hubu-panel' ), $i + 1, $hubu_otp_code_length );
				?>
				<input type="tel"
						class="form-control auth-input h-px-50 text-center numeral-mask mx-1 my-2"
						inputmode="numeric"
						autocomplete="<?php echo 0 === $i ? 'one-time-code' : 'off'; ?>"
						aria-label="<?php echo esc_attr( $hubu_digit_label ); ?>"
						<?php echo 0 === $i ? 'autofocus' : ''; ?>/>
			<?php endfor; ?>
		</div>
		<input type="hidden" name="otp"/>
	</div>
	<?php foreach ( $hubu_carry_fields as $hubu_field ) : ?>
		<?php
		if ( empty( $_POST[ $hubu_field ] ) || ! is_scalar( $_POST[ $hubu_field ] ) ) {
			continue; }
		?>
		<input type="hidden" name="<?php echo esc_attr( $hubu_field ); ?>"
				value="<?php echo esc_attr( sanitize_text_field( wp_unslash( $_POST[ $hubu_field ] ) ) ); ?>">
	<?php endforeach; ?>
	<button type="submit" class="btn btn-primary d-grid w-100 mb-3"><?php esc_html_e( 'Submit', 'hubu-panel' ); ?></button>
</form>
	<div class="progress resend-countdown" style="height: 16px">
		<div class="progress-bar progress-bar-striped progress-bar-animated progress-bar-primary" role="progressbar"
			aria-valuemax="100" style="width: 100%"></div>
	</div>
	<div class="mt-2 resend">
		<div class="text-center">
			<?php esc_html_e( "Didn't get the code?", 'hubu-panel' ); ?>
			<a href="javascript:void(0);" id="resend-otp-code"> <?php esc_html_e( 'Resend', 'hubu-panel' ); ?> </a>
		</div>
	</div>
<!-- /two steps verification basic -->
<?php // phpcs:enable WordPress.Security.NonceVerification.Missing ?>

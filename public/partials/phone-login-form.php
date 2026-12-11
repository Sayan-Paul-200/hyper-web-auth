<?php
/**
 * Provide a public-facing view for the Phone Login form.
 *
 * This template is injected via woocommerce_login_form_end, which means
 * it renders INSIDE WooCommerce's own <form>. We must NOT use a nested
 * <form> tag — browsers silently strip nested forms, breaking our JS.
 * Instead we use a <div> wrapper and type="button" to prevent accidental
 * submission of the parent WooCommerce form.
 *
 * @link       https://github.com/Sayan-Paul-200
 * @since      1.0.0
 *
 * @package    Hyper_Web_Auth
 * @subpackage Hyper_Web_Auth/public/partials
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

?>

<div class="hwa-phone-auth-container hwa-phone-login">
	<p class="hwa-phone-separator"><?php esc_html_e( '— OR —', 'hyper-web-auth' ); ?></p>
	
	<div id="hwa-phone-login-form" class="hwa-phone-form">
		<div id="hwa-phone-login-error" class="woocommerce-error hwa-hidden" role="alert"></div>

		<!-- Step 1: Request SMS -->
		<div id="hwa-phone-login-step-1">
			<div class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="hwa_login_phone"><?php esc_html_e( 'Phone number', 'hyper-web-auth' ); ?>&nbsp;<span class="required">*</span></label>
				<div class="hwa-phone-input-group">
					<span class="hwa-country-code"><?php echo esc_html( HWA_Settings::get_setting( 'firebase_default_country_code', '+91' ) ); ?></span>
					<input type="tel" class="woocommerce-Input woocommerce-Input--text input-text hwa-indian-phone-input" name="hwa_login_phone" id="hwa_login_phone" inputmode="numeric" maxlength="16" pattern="[0-9]{10}" autocomplete="tel-national" placeholder="<?php esc_attr_e( '10-digit Mobile Number', 'hyper-web-auth' ); ?>" />
				</div>
			</div>

			<?php 
			$consent = HWA_Settings::get_setting( 'firebase_consent_text' );
			if ( ! empty( $consent ) ) : 
			?>
				<p class="hwa-consent-text"><?php echo esc_html( $consent ); ?></p>
			<?php endif; ?>

			<p class="form-row">
				<button type="button" class="woocommerce-button button" id="hwa-btn-send-login-sms"><?php esc_html_e( 'Continue with Phone', 'hyper-web-auth' ); ?></button>
			</p>
			<div id="hwa-recaptcha-login-container"></div>
		</div>

		<!-- Step 2: Verify OTP -->
		<div id="hwa-phone-login-step-2" class="hwa-hidden">
			<p class="woocommerce-form-row woocommerce-form-row--wide form-row form-row-wide">
				<label for="hwa_login_otp"><?php esc_html_e( 'Verification Code', 'hyper-web-auth' ); ?>&nbsp;<span class="required">*</span></label>
				<input type="text" inputmode="numeric" maxlength="6" pattern="[0-9]{6}" class="woocommerce-Input woocommerce-Input--text input-text hwa-otp-single-input" name="hwa_login_otp" id="hwa_login_otp" autocomplete="one-time-code" placeholder="123456" />
				<small class="hwa-help-text"><?php esc_html_e( 'Enter the 6-digit code sent to your phone.', 'hyper-web-auth' ); ?></small>
			</p>
			<p class="form-row">
				<button type="button" class="woocommerce-button button" id="hwa-btn-verify-login-otp"><?php esc_html_e( 'Verify and Login', 'hyper-web-auth' ); ?></button>
			</p>
		</div>
	</div>
</div>

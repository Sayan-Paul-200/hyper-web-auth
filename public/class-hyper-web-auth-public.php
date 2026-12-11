<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The public-facing functionality of the plugin.
 *
 * @link       https://github.com/Sayan-Paul-200
 * @since      1.0.0
 *
 * @package    Hyper_Web_Auth
 * @subpackage Hyper_Web_Auth/public
 */

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to
 * enqueue the public-facing stylesheet and JavaScript.
 *
 * @package    Hyper_Web_Auth
 * @subpackage Hyper_Web_Auth/public
 * @author     Sayan Paul <sayanpaul666.ap@gmail.com>
 */
class Hyper_Web_Auth_Public {

	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Tracks whether the unified auth form has been rendered on the current page,
	 * so duplicate legacy login/register forms and reCAPTCHA containers are suppressed.
	 *
	 * @since    1.1.0
	 * @access   private
	 * @var      bool
	 */
	private $unified_form_rendered = false;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct( $plugin_name, $version ) {

		$this->plugin_name = $plugin_name;
		$this->version = $version;

	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_styles() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Hyper_Web_Auth_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Hyper_Web_Auth_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		$css_path = plugin_dir_path( __FILE__ ) . 'css/hyper-web-auth-public.css';
		$css_ver  = file_exists( $css_path ) ? (string) filemtime( $css_path ) : $this->version;
		wp_enqueue_style( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'css/hyper-web-auth-public.css', array(), $css_ver, 'all' );

	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function enqueue_scripts() {

		/**
		 * This function is provided for demonstration purposes only.
		 *
		 * An instance of this class should be passed to the run() function
		 * defined in Hyper_Web_Auth_Loader as all of the hooks are defined
		 * in that particular class.
		 *
		 * The Hyper_Web_Auth_Loader will then create the relationship
		 * between the defined hooks and the functions defined in this
		 * class.
		 */

		$js_path = plugin_dir_path( __FILE__ ) . 'js/hyper-web-auth-public.js';
		$js_ver  = file_exists( $js_path ) ? (string) filemtime( $js_path ) : $this->version;
		wp_enqueue_script( $this->plugin_name, plugin_dir_url( __FILE__ ) . 'js/hyper-web-auth-public.js', array( 'jquery' ), $js_ver, true );

		// Localize Firebase configuration for the frontend script
		$firebase_config = array(
			'enabled'            => HWA_Settings::get_setting( 'firebase_phone_enabled' ) === 'yes',
			'apiKey'             => HWA_Settings::get_setting( 'firebase_api_key' ),
			'authDomain'         => HWA_Settings::get_setting( 'firebase_auth_domain' ),
			'projectId'          => HWA_Settings::get_setting( 'firebase_project_id' ),
			'appId'              => HWA_Settings::get_setting( 'firebase_app_id' ),
			'measurementId'      => HWA_Settings::get_setting( 'firebase_measurement_id' ),
			'messagingSenderId'  => HWA_Settings::get_setting( 'firebase_messaging_sender_id' ),
			'recaptchaMode'      => HWA_Settings::get_setting( 'firebase_recaptcha_mode', 'invisible' ),
			'defaultCountryCode' => HWA_Settings::get_setting( 'firebase_default_country_code', '+91' ),
			'apiBase'            => rest_url( 'hyper-web-auth/v1/firebase-phone/' ),
			'apiRoot'            => rest_url( 'hyper-web-auth/v1/' ),
			'nonce'              => wp_create_nonce( 'wp_rest' ),
			'strings'            => array(
				'invalid_phone'  => __( 'Please enter a valid 10-digit Indian mobile number.', 'hyper-web-auth' ),
				'invalid_otp'    => __( 'Please enter a valid 6-digit verification code.', 'hyper-web-auth' ),
				'missing_fields' => __( 'Please fill in all required fields.', 'hyper-web-auth' ),
				'generic_error'  => __( 'An error occurred. Please try again.', 'hyper-web-auth' ),
				'firebase_load_error' => __( 'Unable to load verification service. Please refresh the page and try again.', 'hyper-web-auth' ),
				'confirm_unlink' => __( "Are you sure you want to unlink this login method?\n\nIf you don't know your password, you may be locked out of your account.", 'hyper-web-auth' ),
			)
		);

		wp_localize_script( $this->plugin_name, 'hwaFirebaseConfig', $firebase_config );
	}

	/**
	 * Renders the Google Login button on the WooCommerce login form
	 * (only when the unified form is not active on this page).
	 *
	 * @since 1.0.0
	 */
	public function render_google_login_button() {
		if ( $this->unified_form_rendered ) {
			return;
		}
		$this->render_google_button( 'login', __( 'Continue with Google', 'hyper-web-auth' ) );
	}

	/**
	 * Renders the Google Register button on the WooCommerce registration form
	 * (only when the unified form is not active on this page).
	 *
	 * @since 1.0.0
	 */
	public function render_google_register_button() {
		if ( $this->unified_form_rendered ) {
			return;
		}
		$this->render_google_button( 'register', __( 'Sign up with Google', 'hyper-web-auth' ) );
	}

	/**
	 * Renders the Firebase Phone Login form
	 * (only when the unified form is not active on this page).
	 *
	 * @since 1.0.0
	 */
	public function render_phone_login_form() {
		if ( $this->unified_form_rendered ) {
			return;
		}
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return;
		}
		
		include plugin_dir_path( __FILE__ ) . 'partials/phone-login-form.php';
	}

	/**
	 * Renders the Firebase Phone Register form
	 * (only when the unified form is not active on this page).
	 *
	 * @since 1.0.0
	 */
	public function render_phone_register_form() {
		if ( $this->unified_form_rendered ) {
			return;
		}
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return;
		}

		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_registration_enabled' ) ) {
			return;
		}

		include plugin_dir_path( __FILE__ ) . 'partials/phone-register-form.php';
	}

	/**
	 * Renders the Unified Multi-Step Auth Form.
	 * Injects the unified form before the WooCommerce customer login form.
	 *
	 * @since 1.1.0
	 */
	public function render_unified_auth_form() {
		if ( is_user_logged_in() ) {
			return;
		}

		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return;
		}

		$this->unified_form_rendered = true;
		include plugin_dir_path( __FILE__ ) . 'partials/unified-auth-form.php';
	}

	/**
	 * Core logic to render the Google OAuth button.
	 *
	 * @since 1.0.0
	 * @param string $context The flow context ('login' or 'register').
	 * @param string $button_text The text to display on the button.
	 */
	private function render_google_button( $context, $button_text ) {
		// Do not show if the user is already logged in.
		if ( is_user_logged_in() ) {
			return;
		}

		// Do not show if Google login is disabled in settings.
		if ( 'yes' !== HWA_Settings::get_setting( 'google_enabled' ) ) {
			return;
		}

		$auth_url = rest_url( 'hyper-web-auth/v1/google/start' );
		$auth_url = add_query_arg( array(
			'context' => $context,
			'_'       => time(), // Cache-buster: unique per page render to prevent stale 302 redirects
		), $auth_url );

		// Forward the return_to destination so the user lands back where they started.
		// Priority: ?return_to query param (from forced checkout redirect) > current page URL.
		if ( isset( $_GET['return_to'] ) && ! empty( $_GET['return_to'] ) ) {
			$raw_return_to = sanitize_text_field( wp_unslash( $_GET['return_to'] ) );
			$return_to     = HWA_Security::safe_redirect_url( $raw_return_to );
			$auth_url      = add_query_arg( 'return_to', rawurlencode( $return_to ), $auth_url );
		} else {
			global $wp;
			if ( ! empty( $wp->request ) ) {
				$return_to = home_url( $wp->request );
				$auth_url  = add_query_arg( 'return_to', rawurlencode( $return_to ), $auth_url );
			}
		}

		include plugin_dir_path( __FILE__ ) . 'partials/google-button.php';
	}

	/**
	 * Intercepts errors passed via URL parameter (from REST API redirects)
	 * and adds them to the active WooCommerce session so they display properly.
	 *
	 * @since 1.0.0
	 */
	public function handle_url_errors() {
		// Only run if WooCommerce and its notice functions are active
		if ( ! function_exists( 'wc_add_notice' ) ) {
			return;
		}

		if ( isset( $_GET['hwa_error'] ) && ! empty( $_GET['hwa_error'] ) && is_string( $_GET['hwa_error'] ) ) {
			$token   = sanitize_text_field( wp_unslash( $_GET['hwa_error'] ) );
			$message = HWA_Security::verify_signed_error_message( $token );

			if ( $message ) {
				// Strictly escape as plain text to prevent HTML/phishing injection.
				wc_add_notice( esc_html( $message ), 'error' );
			}

			// Strip the error parameter from the URL regardless of validity.
			$clean_url = remove_query_arg( 'hwa_error' );
			wp_safe_redirect( $clean_url );
			exit;
		}
	}

	/**
	 * Intercepts direct-checkout add-to-cart requests on the checkout page
	 * BEFORE WooCommerce adds the product to the cart, when the user is logged out.
	 * Preserves the direct-checkout URL in `return_to` so login happens first
	 * without involving the cart while logged out.
	 *
	 * Hooked to `wp_loaded` at priority 10 (before WC_Form_Handler::add_to_cart_action at 20).
	 *
	 * @since 1.1.0
	 */
	public function intercept_direct_checkout_login() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		if ( is_user_logged_in() || ! function_exists( 'wc_get_page_permalink' ) || ! function_exists( 'wc_add_notice' ) ) {
			return;
		}

		if ( empty( $_REQUEST['add-to-cart'] ) ) {
			return;
		}

		$checkout_url  = wc_get_page_permalink( 'checkout' );
		$checkout_path = trim( (string) wp_parse_url( $checkout_url, PHP_URL_PATH ), '/' );
		$request_path  = trim( (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' );

		if ( '' === $checkout_path || $checkout_path !== $request_path ) {
			return;
		}

		// Preserve direct-checkout parameters so WooCommerce completes it right after login.
		$checkout_params = array(
			'add-to-cart' => absint( wp_unslash( $_REQUEST['add-to-cart'] ) ),
		);
		if ( ! empty( $_REQUEST['variation_id'] ) ) {
			$checkout_params['variation_id'] = absint( wp_unslash( $_REQUEST['variation_id'] ) );
		}
		if ( ! empty( $_REQUEST['quantity'] ) && is_scalar( $_REQUEST['quantity'] ) ) {
			$checkout_params['quantity'] = max( 1, absint( wp_unslash( $_REQUEST['quantity'] ) ) );
		}
		foreach ( $_REQUEST as $key => $val ) {
			if ( is_string( $key ) && strpos( $key, 'attribute_' ) === 0 && is_scalar( $val ) ) {
				$checkout_params[ sanitize_key( $key ) ] = sanitize_text_field( wp_unslash( $val ) );
			}
		}

		$return_checkout_url = add_query_arg( $checkout_params, $checkout_url );

		$this->redirect_to_login_for_checkout( $return_checkout_url );
	}

	/**
	 * Suppresses the "has been added to your cart [View cart]" notice on the
	 * checkout page for direct-checkout flows so the cart page is not pushed.
	 *
	 * @since  1.1.0
	 * @param  string $message
	 * @return string
	 */
	public function suppress_cart_notice_on_checkout( $message ) {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			return '';
		}
		return $message;
	}

	/**
	 * Intercepts non-logged-in users trying to access checkout with items in cart.
	 * Redirects them to My Account with a return_to parameter.
	 *
	 * @since 1.0.0
	 */
	public function force_checkout_login() {
		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// Do not run if WooCommerce functions aren't loaded or user is logged in
		if ( ! function_exists( 'is_checkout' ) || ! function_exists( 'wc_add_notice' ) || is_user_logged_in() ) {
			return;
		}

		// Only intercept on the checkout form itself (skip order-received and order-pay endpoints)
		if ( is_checkout() && ! is_wc_endpoint_url( 'order-received' ) && ! is_wc_endpoint_url( 'order-pay' ) ) {
			// Only intercept if cart has items
			if ( WC()->cart && ! WC()->cart->is_empty() ) {
				$this->redirect_to_login_for_checkout( 'checkout' );
			}
		}
	}

	/**
	 * Sets session notice (clearing any "added to cart" success notices), disables
	 * caching, and redirects to My Account with `return_to`.
	 *
	 * @since 1.1.0
	 * @param string $return_to Target checkout URL or 'checkout' keyword.
	 */
	private function redirect_to_login_for_checkout( $return_to ) {
		if ( class_exists( 'WooCommerce' ) ) {
			if ( ! WC()->session ) {
				WC()->session = new WC_Session_Handler();
				WC()->session->init();
			}

			// Ensure guest session cookie is created so the notice survives the 302 redirect.
			if ( method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
				WC()->session->set_customer_session_cookie( true );
			}

			// Strip "added to your cart [View cart]" success notices so login doesn't involve cart UI.
			if ( function_exists( 'wc_get_notices' ) && function_exists( 'wc_set_notices' ) ) {
				$notices = wc_get_notices();
				unset( $notices['success'] );
				wc_set_notices( $notices );
			}

			wc_add_notice( __( 'Please log in or create an account to proceed to checkout.', 'hyper-web-auth' ), 'notice' );
		}

		$my_account_url = wc_get_page_permalink( 'myaccount' );
		$redirect_url   = add_query_arg( 'return_to', rawurlencode( $return_to ), $my_account_url );

		nocache_headers();
		wp_safe_redirect( $redirect_url );
		exit;
	}

}

<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST API Controller for Hyper Web Auth.
 *
 * @link       https://github.com/Sayan-Paul-200
 * @since      1.0.0
 *
 * @package    Hyper_Web_Auth
 * @subpackage Hyper_Web_Auth/rest
 */

/**
 * The REST Controller Class.
 *
 * Handles API endpoints for initiating OAuth flows and processing callbacks.
 *
 * @package    Hyper_Web_Auth
 * @subpackage Hyper_Web_Auth/rest
 * @author     Sayan Paul <sayanpaul666.ap@gmail.com>
 */
class HWA_REST_Controller extends WP_REST_Controller {

	/**
	 * The Google OAuth Service instance.
	 *
	 * @var HWA_Google_OAuth_Service
	 */
	private $google_service;

	/**
	 * The Identity Repository instance.
	 *
	 * @var HWA_Identity_Repository
	 */
	private $identity_repo;

	/**
	 * The Customer Service instance.
	 *
	 * @var HWA_Customer_Service
	 */
	private $customer_service;

	/**
	 * The Firebase Auth Service instance.
	 *
	 * @var HWA_Firebase_Auth_Service
	 */
	private $firebase_service;

	/**
	 * The Rate Limiter instance.
	 *
	 * @var HWA_Rate_Limiter
	 */
	private $rate_limiter;

	/**
	 * Initialize the controller.
	 *
	 * @param HWA_Google_OAuth_Service  $google_service
	 * @param HWA_Identity_Repository   $identity_repo
	 * @param HWA_Customer_Service      $customer_service
	 * @param HWA_Firebase_Auth_Service $firebase_service
	 * @param HWA_Rate_Limiter          $rate_limiter
	 */
	public function __construct( $google_service, $identity_repo, $customer_service, $firebase_service, $rate_limiter ) {
		$this->namespace        = 'hyper-web-auth/v1';
		$this->google_service   = $google_service;
		$this->identity_repo    = $identity_repo;
		$this->customer_service = $customer_service;
		$this->firebase_service = $firebase_service;
		$this->rate_limiter     = $rate_limiter;
	}

	/**
	 * Register the REST routes.
	 *
	 * @since 1.0.0
	 */
	public function register_routes() {
		// Route: /wp-json/hyper-web-auth/v1/google/start
		register_rest_route(
			$this->namespace,
			'/google/start',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'google_start' ),
				'permission_callback' => '__return_true', // Public route; link_google enforces login inside callback
				'args'                => array(
					'context'   => array(
						'type'              => 'string',
						'default'           => 'login',
						'sanitize_callback' => 'sanitize_key',
					),
					'return_to' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/google/callback
		register_rest_route(
			$this->namespace,
			'/google/callback',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'google_callback' ),
				'permission_callback' => '__return_true', // Public OAuth callback; validated via state & CSRF cookie
			)
		);

		$phone_arg = array(
			'required'          => true,
			'type'              => 'string',
			'sanitize_callback' => 'sanitize_text_field',
			'validate_callback' => array( $this, 'validate_phone_param' ),
		);

		$token_arg = array(
			'required'          => true,
			'type'              => 'string',
			'validate_callback' => array( $this, 'validate_token_param' ),
		);

		$return_to_arg = array(
			'required'          => false,
			'type'              => 'string',
			'default'           => '',
			'sanitize_callback' => 'sanitize_text_field',
		);

		// --- Firebase Phone Routes ---

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/login/preflight
		register_rest_route(
			$this->namespace,
			'/firebase-phone/login/preflight',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_login_preflight' ),
				'permission_callback' => '__return_true', // Public route; rate-limited
				'args'                => array(
					'phone' => $phone_arg,
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/login/complete
		register_rest_route(
			$this->namespace,
			'/firebase-phone/login/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_login_complete' ),
				'permission_callback' => '__return_true', // Public route; verified via Firebase JWT
				'args'                => array(
					'phone'             => $phone_arg,
					'firebase_id_token' => $token_arg,
					'return_to'         => $return_to_arg,
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/register/preflight
		register_rest_route(
			$this->namespace,
			'/firebase-phone/register/preflight',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_register_preflight' ),
				'permission_callback' => '__return_true', // Public route; rate-limited
				'args'                => array(
					'phone' => $phone_arg,
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/register/complete
		register_rest_route(
			$this->namespace,
			'/firebase-phone/register/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_register_complete' ),
				'permission_callback' => '__return_true', // Public route; verified via Firebase JWT
				'args'                => array(
					'phone'             => $phone_arg,
					'firebase_id_token' => $token_arg,
					'first_name'        => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'last_name'         => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'email'             => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_email',
					),
					'return_to'         => $return_to_arg,
				),
			)
		);

		// --- Unified Phase 5 Routes ---

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/auth/preflight
		register_rest_route(
			$this->namespace,
			'/firebase-phone/auth/preflight',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_auth_preflight' ),
				'permission_callback' => '__return_true', // Public route; rate-limited
				'args'                => array(
					'phone' => $phone_arg,
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/auth/complete
		register_rest_route(
			$this->namespace,
			'/firebase-phone/auth/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_auth_complete' ),
				'permission_callback' => '__return_true', // Public route; verified via Firebase JWT
				'args'                => array(
					'phone'             => $phone_arg,
					'firebase_id_token' => $token_arg,
					'first_name'        => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'last_name'         => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'email'             => array(
						'required'          => false,
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_email',
					),
					'return_to'         => $return_to_arg,
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/link/preflight
		register_rest_route(
			$this->namespace,
			'/firebase-phone/link/preflight',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_link_preflight' ),
				'permission_callback' => 'is_user_logged_in', // Must be logged in + valid WP REST nonce
				'args'                => array(
					'phone' => $phone_arg,
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/firebase-phone/link/complete
		register_rest_route(
			$this->namespace,
			'/firebase-phone/link/complete',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'firebase_phone_link_complete' ),
				'permission_callback' => 'is_user_logged_in', // Must be logged in + valid WP REST nonce
				'args'                => array(
					'phone'             => $phone_arg,
					'firebase_id_token' => $token_arg,
				),
			)
		);

		// Route: /wp-json/hyper-web-auth/v1/unlink
		register_rest_route(
			$this->namespace,
			'/unlink',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'unlink_identity' ),
				'permission_callback' => 'is_user_logged_in', // Must be logged in + valid WP REST nonce
				'args'                => array(
					'provider' => array(
						'required'          => true,
						'type'              => 'string',
						'sanitize_callback' => 'sanitize_key',
					),
				),
			)
		);
	}

	/**
	 * Validates that the phone REST parameter is a clean string within bounds.
	 *
	 * @since  1.1.0
	 * @param  mixed $value
	 * @return bool
	 */
	public function validate_phone_param( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$trimmed = trim( $value );
		if ( '' === $trimmed || strlen( $trimmed ) > 20 ) {
			return false;
		}
		$normalized = HWA_Security::normalize_phone( $trimmed );
		return HWA_Security::is_valid_phone( $normalized );
	}

	/**
	 * Validates that the Firebase ID token parameter is a bounded JWT string.
	 *
	 * @since  1.1.0
	 * @param  mixed $value
	 * @return bool
	 */
	public function validate_token_param( $value ) {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$len = strlen( $value );
		return $len >= 20 && $len <= 8192;
	}

	/**
	 * Initiates the Google OAuth flow.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function google_start( $request ) {
		$is_enabled = HWA_Settings::get_setting( 'google_enabled' );
		if ( 'yes' !== $is_enabled ) {
			return new WP_Error( 'google_disabled', __( 'Google login is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$context   = $request->get_param( 'context' ) ?: 'login';
		$return_to = $request->get_param( 'return_to' ) ?: '';

		// Validate context
		$valid_contexts = array( 'login', 'register', 'link_google' );
		if ( ! in_array( $context, $valid_contexts, true ) ) {
			return new WP_Error( 'invalid_context', __( 'Invalid login context.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$user_id = null;
		if ( 'link_google' === $context ) {
			if ( ! is_user_logged_in() ) {
				// Must be logged in to link an account
				return new WP_Error( 'not_logged_in', __( 'You must be logged in to link a Google account.', 'hyper-web-auth' ), array( 'status' => 401 ) );
			}
			$user_id = get_current_user_id();
		}

		// Bind OAuth state to an HttpOnly cookie to mitigate Login/Link CSRF.
		$raw_nonce  = HWA_Security::generate_state_hash();
		$nonce_hash = hash( 'sha256', $raw_nonce );

		if ( ! headers_sent() ) {
			setcookie(
				'hwa_oauth_nonce',
				$raw_nonce,
				array(
					'expires'  => time() + 600,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => is_ssl(),
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);
		}

		$auth_url = $this->google_service->get_authorization_url( $context, $return_to, $user_id, $nonce_hash );

		if ( is_wp_error( $auth_url ) ) {
			return $auth_url;
		}

		// Perform the redirect to Google.
		// CRITICAL: Prevent all caching of this redirect response.
		// Each request generates a unique, single-use state token. If the browser
		// or a server-side proxy (CDN, Nginx, LiteSpeed) caches this 302 response,
		// subsequent clicks will reuse a stale/consumed state token and fail.
		nocache_headers();
		header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0, private' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );
		wp_redirect( $auth_url, 302 );
		exit;
	}

	/**
	 * Logs debug messages only when debug_logging is enabled.
	 *
	 * @since 1.1.0
	 * @param string $message
	 */
	private function debug_log( $message ) {
		if ( 'yes' === HWA_Settings::get_setting( 'debug_logging' ) ) {
			error_log( '[HWA] ' . $message );
		}
	}

	/**
	 * Handles the Google OAuth callback and executes the Phase 1.9 Flow Rules.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function google_callback( $request ) {
		$this->debug_log( 'google_callback ENTERED' );

		try {
			$code      = $request->get_param( 'code' );
			$state     = $request->get_param( 'state' );
			$error     = $request->get_param( 'error' );
			$ip        = HWA_Security::get_client_ip();
			$raw_nonce = isset( $_COOKIE['hwa_oauth_nonce'] ) && is_string( $_COOKIE['hwa_oauth_nonce'] )
				? sanitize_text_field( wp_unslash( $_COOKIE['hwa_oauth_nonce'] ) )
				: '';

			// Clear the one-time CSRF binding cookie immediately.
			if ( ! headers_sent() ) {
				setcookie(
					'hwa_oauth_nonce',
					'',
					array(
						'expires'  => time() - 3600,
						'path'     => COOKIEPATH ? COOKIEPATH : '/',
						'domain'   => COOKIE_DOMAIN,
						'secure'   => is_ssl(),
						'httponly' => true,
						'samesite' => 'Lax',
					)
				);
			}

			$this->debug_log( 'code=' . ( $code ? 'present' : 'MISSING' ) . ' state=' . ( $state ? 'present' : 'MISSING' ) . ' error=' . ( $error ?: 'none' ) );

			if ( ! empty( $error ) ) {
				HWA_Database::log_auth_event( null, 'google', 'login_failed', 'failed', $ip, 'Google returned error: ' . sanitize_text_field( $error ) );
				return $this->redirect_with_error( __( 'Google login was cancelled or failed.', 'hyper-web-auth' ) );
			}

			if ( empty( $code ) || empty( $state ) ) {
				HWA_Database::log_auth_event( null, 'google', 'login_failed', 'failed', $ip, 'Missing code or state.' );
				return $this->redirect_with_error( __( 'Invalid response from Google.', 'hyper-web-auth' ) );
			}

			$callback_data = $this->google_service->handle_callback( $code, $state, $raw_nonce );

			if ( is_wp_error( $callback_data ) ) {
				$this->debug_log( 'handle_callback error: ' . $callback_data->get_error_message() );
				HWA_Database::log_auth_event( null, 'google', 'login_failed', 'failed', $ip, $callback_data->get_error_message() );
				return $this->redirect_with_error( $callback_data->get_error_message() );
			}

			$profile    = $callback_data['profile'];
			$state_data = $callback_data['context'];
			$preserved_return_to = ! empty( $state_data['return_to'] ) ? $state_data['return_to'] : '';

			$this->debug_log( 'Profile email: ' . HWA_Security::mask_email( $profile['email'] ) . ' | Context: ' . $state_data['context'] );

			// Resolve User (Phase 1.9 Flow Rules)
			$user_id = $this->resolve_user_from_profile( $profile, $state_data );

			if ( is_wp_error( $user_id ) ) {
				$this->debug_log( 'resolve_user_from_profile error: ' . $user_id->get_error_message() );
				HWA_Database::log_auth_event( null, 'google', 'login_failed', 'failed', $ip, $user_id->get_error_message() );
				$error_dest = wc_get_page_permalink( 'myaccount' );
				if ( ! empty( $preserved_return_to ) && 'link_google' !== $state_data['context'] ) {
					$error_dest = add_query_arg( 'return_to', rawurlencode( $preserved_return_to ), $error_dest );
				} elseif ( 'link_google' === $state_data['context'] && ! empty( $preserved_return_to ) ) {
					$error_dest = $preserved_return_to;
				}
				return $this->redirect_with_error( $user_id->get_error_message(), $error_dest );
			}

			$this->debug_log( 'Resolved user_id: ' . $user_id );

			// Set authentication cookies to log the user in.
			$this->customer_service->login_customer( $user_id );
			
			// Log success
			HWA_Database::log_auth_event( $user_id, 'google', 'login_success', 'success', $ip, 'Google OAuth flow completed.' );
			
			// Update last login timestamp in identities table.
			$identity = $this->identity_repo->find_google_identity( $profile['sub'] );
			if ( $identity ) {
				$this->identity_repo->update_last_login( $identity->id );
			}

			// Redirect home or to requested path.
			$redirect_url = $this->customer_service->get_default_redirect_url( $state_data['context'] );
			if ( ! empty( $state_data['return_to'] ) ) {
				// Ensure it's a safe local URL.
				$redirect_url = HWA_Security::safe_redirect_url( $state_data['return_to'], $redirect_url );
			}

			// Use nocache_headers to prevent caching of the redirect.
			nocache_headers();
			wp_safe_redirect( $redirect_url );
			exit;

		} catch ( \Throwable $e ) {
			$this->debug_log( 'UNCAUGHT EXCEPTION in google_callback: ' . $e->getMessage() );
			return $this->redirect_with_error( __( 'An unexpected error occurred during authentication.', 'hyper-web-auth' ) );
		}
	}

	/**
	 * Implements the Flow Rules to determine which user logs in.
	 *
	 * @param array $profile
	 * @param array $state_data
	 * @return int|WP_Error User ID on success, WP_Error on failure.
	 */
	private function resolve_user_from_profile( $profile, $state_data ) {
		$context = $state_data['context'];

		// Context: link_google
		if ( 'link_google' === $context ) {
			$current_user_id = (int) $state_data['user_id'];
			if ( ! $current_user_id ) {
				return new WP_Error( 'invalid_link', __( 'Invalid linking context. You must be logged in.', 'hyper-web-auth' ) );
			}

			// If a session is active, ensure it belongs to the same user who initiated linking.
			$active_user_id = get_current_user_id();
			if ( $active_user_id && $active_user_id !== $current_user_id ) {
				return new WP_Error( 'invalid_link', __( 'Session mismatch during account linking. Please try again.', 'hyper-web-auth' ) );
			}

			// Check if this Google sub is already linked to someone else
			$existing = $this->identity_repo->find_google_identity( $profile['sub'] );
			if ( $existing && (int) $existing->user_id !== $current_user_id ) {
				return new WP_Error( 'already_linked', __( 'This Google account is already linked to another user.', 'hyper-web-auth' ) );
			}

			if ( ! $existing ) {
				$this->identity_repo->create_google_identity( $current_user_id, $profile['sub'], $profile['email'], $profile['email_verified'] );
			}

			return $current_user_id;
		}

		// Look up existing identity mapping
		$identity = $this->identity_repo->find_google_identity( $profile['sub'] );

		// Case A: Google sub already exists in hwa_identities -> Login linked user.
		if ( $identity ) {
			if ( isset( $identity->status ) && 'active' !== $identity->status ) {
				return new WP_Error( 'identity_disabled', __( 'This login method has been disabled.', 'hyper-web-auth' ) );
			}

			// Ensure the WordPress user actually still exists (in case it was deleted manually via WP Admin).
			$user_exists = get_userdata( (int) $identity->user_id );
			if ( $user_exists ) {
				return (int) $identity->user_id;
			}
			
			// The user was deleted from WordPress, but the identity row remained. Orphaned record detected!
			// Delete the orphaned identity record and proceed as if they are a new user.
			$this->identity_repo->delete_identity( $identity->id );
		}

		// Sub does not exist. Check if email exists in WP.
		if ( empty( $profile['email'] ) ) {
			return new WP_Error( 'no_email', __( 'Google did not provide an email address.', 'hyper-web-auth' ) );
		}

		$existing_customer = $this->customer_service->find_customer_by_email( $profile['email'] );

		if ( $existing_customer ) {
			// Email exists in WordPress.
			
			// We strictly require email_verified to link automatically.
			if ( ! $profile['email_verified'] ) {
				return new WP_Error( 'unverified_email', __( 'Your Google email is unverified. Cannot link account.', 'hyper-web-auth' ) );
			}

			$match_enabled = HWA_Settings::get_setting( 'google_match_existing_email' );

			if ( 'yes' === $match_enabled ) {
				// Case B: Match setting enabled -> Link Google identity to existing customer, then login.
				$this->identity_repo->create_google_identity( $existing_customer->ID, $profile['sub'], $profile['email'], true );
				return $existing_customer->ID;
			} else {
				// Case C: Match setting disabled -> Do not link silently.
				return new WP_Error( 'email_exists', __( 'An account with this email already exists. Please log in with your password and link Google from your My Account page.', 'hyper-web-auth' ) );
			}
		}

		// Email does not exist in WP.
		$auto_create = HWA_Settings::get_setting( 'google_auto_create_customer' );

		if ( 'yes' === $auto_create ) {
			// Case D: Auto-create enabled -> Create customer, link identity, login.
			$new_user_id = $this->customer_service->create_customer_from_google_profile( $profile );

			if ( is_wp_error( $new_user_id ) ) {
				return $new_user_id;
			}

			$this->identity_repo->create_google_identity( $new_user_id, $profile['sub'], $profile['email'], $profile['email_verified'] );
			
			return $new_user_id;
		}

		// Auto-create is disabled, and email doesn't exist.
		return new WP_Error( 'registration_disabled', __( 'Registration via Google is currently disabled.', 'hyper-web-auth' ) );
	}

	/**
	 * Renders a safe error and redirects back.
	 *
	 * @since 1.0.0
	 * @param string $message
	 * @param string $return_to
	 * @param string $code
	 */
	private function redirect_with_error( $message, $return_to = '', $code = 'hwa_error' ) {
		if ( empty( $return_to ) ) {
			$return_to = wc_get_page_permalink( 'myaccount' );
		}
		$return_to = HWA_Security::safe_redirect_url( $return_to );

		// Initialize the WooCommerce session if it doesn't exist, to safely use wc_add_notice.
		// WC()->session might be null in REST API requests.
		if ( class_exists( 'WooCommerce' ) ) {
			if ( ! WC()->session ) {
				WC()->session = new WC_Session_Handler();
				WC()->session->init();
			}
			wc_add_notice( esc_html( $message ), 'error' );
		}

		// Fallback to HMAC-signed URL parameter so attackers cannot forge notices or inject HTML.
		$redirect_url = add_query_arg(
			'hwa_error',
			HWA_Security::sign_error_message( $message ),
			$return_to
		);

		wp_safe_redirect( HWA_Security::safe_redirect_url( $redirect_url ) );
		exit;
	}

	// -------------------------------------------------------------------------
	// FIREBASE PHONE ENDPOINTS
	// -------------------------------------------------------------------------

	/**
	 * Preflight check for phone login.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_login_preflight( $request ) {
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$phone = $request->get_param( 'phone' );
		if ( empty( $phone ) ) {
			return new WP_Error( 'missing_phone', __( 'Phone number is required.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format. Please enter a 10-digit Indian mobile number.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Check rate limits
		$limit_check = $this->rate_limiter->check_firebase_preflight_limit( $phone_e164, $ip );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		// Check database identity
		$identity = $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 );

		if ( ! $identity ) {
			// Record IP attempt even on miss to prevent unthrottled phone enumeration.
			$this->rate_limiter->record_ip_preflight_attempt( $ip );
			return new WP_Error( 'phone_not_found', __( 'Phone number does not exist. Please sign up.', 'hyper-web-auth' ), array( 'status' => 404 ) );
		}

		// Success. Record attempt and allow frontend to proceed.
		$this->rate_limiter->record_firebase_preflight_attempt( $phone_e164, $ip );

		return rest_ensure_response( array(
			'success' => true,
			'message' => 'Preflight passed. SMS allowed.',
		) );
	}

	/**
	 * Completes the phone login after Firebase SMS verification.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_login_complete( $request ) {
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$phone             = $request->get_param( 'phone' );
		$firebase_id_token = $request->get_param( 'firebase_id_token' );
		$return_to         = $request->get_param( 'return_to' ) ?: wc_get_page_permalink( 'myaccount' );
		$return_to         = HWA_Security::safe_redirect_url( $return_to );

		if ( empty( $phone ) || empty( $firebase_id_token ) ) {
			return new WP_Error( 'missing_params', __( 'Phone and token are required.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Check IP verification limit
		$verify_limit = $this->rate_limiter->check_firebase_verification_limit( $ip );
		if ( is_wp_error( $verify_limit ) ) {
			return $verify_limit;
		}

		try {
			// Verify token server-side
			$claims = $this->firebase_service->verify_id_token( $firebase_id_token );
			
			// Extract claims
			$firebase_uid = $this->firebase_service->get_uid_from_verified_token( $claims );
			$token_phone  = $this->firebase_service->get_phone_from_verified_token( $claims );
			
			// Assert phones match
			$this->firebase_service->assert_phone_matches_expected( $token_phone, $phone_e164 );

		} catch ( \Exception $e ) {
			$this->rate_limiter->record_firebase_verification_failure( $ip );
			return new WP_Error( 'verification_failed', __( 'Phone verification failed. Please try again.', 'hyper-web-auth' ), array( 'status' => 401 ) );
		}

		// Token is valid and matches requested phone. Find the user.
		$identity = $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 );

		if ( ! $identity ) {
			return new WP_Error( 'phone_not_found', __( 'Phone number does not exist. Please sign up.', 'hyper-web-auth' ), array( 'status' => 404 ) );
		}

		if ( isset( $identity->status ) && 'active' !== $identity->status ) {
			return new WP_Error( 'identity_disabled', __( 'This login method has been disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		if ( $identity->provider_uid !== $firebase_uid ) {
			$uid_owner = $this->identity_repo->find_firebase_phone_by_uid( $firebase_uid );
			if ( $uid_owner && (int) $uid_owner->id !== (int) $identity->id ) {
				return new WP_Error( 'uid_conflict', __( 'This verification identity is already linked to another account.', 'hyper-web-auth' ), array( 'status' => 409 ) );
			}
			$this->identity_repo->update_firebase_uid( $identity->id, $firebase_uid );
		}

		// Verify user exists in WP
		$user = get_userdata( (int) $identity->user_id );
		if ( ! $user ) {
			// Orphaned record
			$this->identity_repo->delete_identity( $identity->id );
			return new WP_Error( 'user_not_found', __( 'User account deleted or corrupted. Please sign up again.', 'hyper-web-auth' ), array( 'status' => 404 ) );
		}

		// Login successful!
		$this->rate_limiter->clear_firebase_verification_failures( $ip );
		$this->identity_repo->update_firebase_phone_last_login( $identity->id );
		$this->customer_service->login_customer( $user->ID );

		HWA_Database::log_auth_event(
			$user->ID,
			'firebase_phone',
			'login_success',
			'success',
			$ip,
			'Phone login: ' . HWA_Security::mask_phone( $phone_e164 )
		);

		return rest_ensure_response( array(
			'success'      => true,
			'redirect_url' => $return_to,
		) );
	}

	/**
	 * Preflight check for phone registration.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_register_preflight( $request ) {
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		// Check if registration is enabled
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_registration_enabled' ) ) {
			return new WP_Error( 'registration_disabled', __( 'Phone registration is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$phone = $request->get_param( 'phone' );
		if ( empty( $phone ) ) {
			return new WP_Error( 'missing_phone', __( 'Phone number is required.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format. Please enter a 10-digit Indian mobile number.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Check rate limits
		$limit_check = $this->rate_limiter->check_firebase_preflight_limit( $phone_e164, $ip );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		// Check database identity
		$identity = $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 );

		if ( $identity ) {
			$this->rate_limiter->record_ip_preflight_attempt( $ip );
			return new WP_Error( 'phone_exists', __( 'Phone number already exists. Please login.', 'hyper-web-auth' ), array( 'status' => 409 ) );
		}

		// Success. Record attempt and allow frontend to proceed.
		$this->rate_limiter->record_firebase_preflight_attempt( $phone_e164, $ip );

		return rest_ensure_response( array(
			'success' => true,
			'message' => 'Preflight passed. SMS allowed.',
		) );
	}

	/**
	 * Completes the phone registration after Firebase SMS verification.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_register_complete( $request ) {
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		// Check if registration is enabled
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_registration_enabled' ) ) {
			return new WP_Error( 'registration_disabled', __( 'Phone registration is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$phone             = $request->get_param( 'phone' );
		$firebase_id_token = $request->get_param( 'firebase_id_token' );
		$email             = sanitize_email( (string) $request->get_param( 'email' ) );
		$first_name        = sanitize_text_field( (string) $request->get_param( 'first_name' ) );
		$last_name         = sanitize_text_field( (string) $request->get_param( 'last_name' ) );
		$return_to         = $request->get_param( 'return_to' ) ?: wc_get_page_permalink( 'myaccount' );
		$return_to         = HWA_Security::safe_redirect_url( $return_to );

		if ( empty( $phone ) || empty( $firebase_id_token ) ) {
			return new WP_Error( 'missing_params', __( 'Phone and token are required.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		if ( empty( $first_name ) || empty( $last_name ) ) {
			return new WP_Error( 'missing_fields', __( 'First name and last name are required for registration.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Check IP verification limit BEFORE token verification or DB lookups
		$verify_limit = $this->rate_limiter->check_firebase_verification_limit( $ip );
		if ( is_wp_error( $verify_limit ) ) {
			return $verify_limit;
		}

		try {
			// Verify token server-side BEFORE checking email_exists (prevents unauthenticated email enumeration)
			$claims = $this->firebase_service->verify_id_token( $firebase_id_token );
			
			// Extract claims
			$firebase_uid = $this->firebase_service->get_uid_from_verified_token( $claims );
			$token_phone  = $this->firebase_service->get_phone_from_verified_token( $claims );
			
			// Assert phones match
			$this->firebase_service->assert_phone_matches_expected( $token_phone, $phone_e164 );

		} catch ( \Exception $e ) {
			$this->rate_limiter->record_firebase_verification_failure( $ip );
			return new WP_Error( 'verification_failed', __( 'Phone verification failed. Please try again.', 'hyper-web-auth' ), array( 'status' => 401 ) );
		}

		// If email is not provided, generate a placeholder based on the phone number.
		if ( empty( $email ) ) {
			$hash        = substr( hash( 'sha256', $phone_e164 ), 0, 12 );
			$site_domain = wp_parse_url( home_url(), PHP_URL_HOST );
			if ( empty( $site_domain ) || strpos( $site_domain, '.' ) === false ) {
				$site_domain = 'example.invalid';
			}
			$email = 'phone.' . $hash . '@' . $site_domain;
		}

		// Validate email (whether user-provided or generated)
		if ( ! is_email( $email ) ) {
			return new WP_Error( 'invalid_email', __( 'Invalid email address.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		// Check if email already exists in WooCommerce
		if ( email_exists( $email ) ) {
			return new WP_Error( 'email_exists', __( 'An account is already registered with your email address. Please log in.', 'hyper-web-auth' ), array( 'status' => 409 ) );
		}

		// Double check that phone and UID do not already exist (race condition prevention)
		if ( $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 ) ) {
			return new WP_Error( 'phone_exists', __( 'Phone number already exists. Please login.', 'hyper-web-auth' ), array( 'status' => 409 ) );
		}
		
		if ( $this->identity_repo->find_firebase_phone_by_uid( $firebase_uid ) ) {
			return new WP_Error( 'uid_exists', __( 'Firebase UID is already linked to an account.', 'hyper-web-auth' ), array( 'status' => 409 ) );
		}

		// Provision the WooCommerce customer
		$user_id = $this->customer_service->create_customer( $email, $first_name, $last_name );

		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}

		// Link the identity
		$identity_id = $this->identity_repo->create_firebase_phone_identity( $user_id, $firebase_uid, $phone_e164, true );

		if ( ! $identity_id ) {
			return new WP_Error( 'identity_creation_failed', __( 'Failed to link phone number to new account.', 'hyper-web-auth' ), array( 'status' => 500 ) );
		}

		// Log them in
		$this->customer_service->login_customer( $user_id );

		// Record success
		$this->rate_limiter->clear_firebase_verification_failures( $ip );
		HWA_Database::log_auth_event(
			$user_id,
			'firebase_phone',
			'register_success',
			'success',
			$ip,
			'Phone registration: ' . HWA_Security::mask_phone( $phone_e164 )
		);

		return rest_ensure_response( array(
			'success'      => true,
			'redirect_url' => $return_to,
		) );
	}

	/**
	 * Unified preflight check for the combined auth form.
	 * Decides whether the user should follow the login or register flow.
	 *
	 * @since 1.1.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_auth_preflight( $request ) {
		// Check if phone auth is enabled overall
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$phone = $request->get_param( 'phone' );
		if ( empty( $phone ) ) {
			return new WP_Error( 'missing_phone', __( 'Phone number is required.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Check rate limits
		$limit_check = $this->rate_limiter->check_firebase_preflight_limit( $phone_e164, $ip );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		// Success. Record attempt.
		$this->rate_limiter->record_firebase_preflight_attempt( $phone_e164, $ip );

		// Check database identity
		$identity = $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 );

		if ( $identity ) {
			return rest_ensure_response( array(
				'success' => true,
				'flow'    => 'login',
			) );
		} else {
			// Ensure registration is allowed before returning register flow
			if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_registration_enabled' ) ) {
				return new WP_Error( 'registration_disabled', __( 'Phone registration is disabled. You must have an existing account.', 'hyper-web-auth' ), array( 'status' => 403 ) );
			}
			return rest_ensure_response( array(
				'success' => true,
				'flow'    => 'register',
			) );
		}
	}

	/**
	 * Unified completion endpoint for the combined auth form.
	 * Handles both logging in an existing user or registering a new one.
	 *
	 * @since 1.1.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_auth_complete( $request ) {
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$phone             = $request->get_param( 'phone' );
		$firebase_id_token = $request->get_param( 'firebase_id_token' );
		$return_to         = $request->get_param( 'return_to' ) ?: wc_get_page_permalink( 'myaccount' );
		$return_to         = HWA_Security::safe_redirect_url( $return_to );

		if ( empty( $phone ) || empty( $firebase_id_token ) ) {
			return new WP_Error( 'missing_params', __( 'Phone and token are required.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Check IP verification limit
		$verify_limit = $this->rate_limiter->check_firebase_verification_limit( $ip );
		if ( is_wp_error( $verify_limit ) ) {
			return $verify_limit;
		}

		try {
			// Verify token server-side
			$claims = $this->firebase_service->verify_id_token( $firebase_id_token );
			
			$firebase_uid = $this->firebase_service->get_uid_from_verified_token( $claims );
			$token_phone  = $this->firebase_service->get_phone_from_verified_token( $claims );
			
			// Assert phones match
			$this->firebase_service->assert_phone_matches_expected( $token_phone, $phone_e164 );

		} catch ( \Exception $e ) {
			$this->rate_limiter->record_firebase_verification_failure( $ip );
			return new WP_Error( 'verification_failed', __( 'Phone verification failed. Please try again.', 'hyper-web-auth' ), array( 'status' => 401 ) );
		}

		$identity = $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 );

		if ( $identity ) {
			// === LOGIN FLOW ===
			if ( isset( $identity->status ) && 'active' !== $identity->status ) {
				return new WP_Error( 'identity_disabled', __( 'This login method has been disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
			}

			if ( $identity->provider_uid !== $firebase_uid ) {
				// Ensure the new UID is not already claimed by a different account before updating.
				$uid_owner = $this->identity_repo->find_firebase_phone_by_uid( $firebase_uid );
				if ( $uid_owner && (int) $uid_owner->id !== (int) $identity->id ) {
					return new WP_Error( 'uid_conflict', __( 'This verification identity is already linked to another account.', 'hyper-web-auth' ), array( 'status' => 409 ) );
				}
				$this->identity_repo->update_firebase_uid( $identity->id, $firebase_uid );
			}

			$user = get_userdata( $identity->user_id );
			if ( ! $user ) {
				$this->identity_repo->delete_identity( $identity->id );
				return new WP_Error( 'user_not_found', __( 'Linked user account no longer exists.', 'hyper-web-auth' ), array( 'status' => 404 ) );
			}

			$this->identity_repo->update_firebase_phone_last_login( $identity->id );
			$this->customer_service->login_customer( $user->ID );

			$this->rate_limiter->clear_firebase_verification_failures( $ip );
			HWA_Database::log_auth_event(
				$user->ID,
				'firebase_phone',
				'login_success',
				'success',
				$ip,
				'Unified phone login: ' . HWA_Security::mask_phone( $phone_e164 )
			);

			return rest_ensure_response( array(
				'success'      => true,
				'redirect_url' => $return_to,
			) );

		} else {
			// === REGISTER FLOW ===
			if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_registration_enabled' ) ) {
				return new WP_Error( 'registration_disabled', __( 'Phone registration is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
			}

			// Ensure UID is not somehow linked to another account
			if ( $this->identity_repo->find_firebase_phone_by_uid( $firebase_uid ) ) {
				return new WP_Error( 'uid_exists', __( 'Firebase UID is already linked to an account.', 'hyper-web-auth' ), array( 'status' => 409 ) );
			}

			$first_name = $request->get_param( 'first_name' );
			$last_name  = $request->get_param( 'last_name' );
			$email      = $request->get_param( 'email' );

			if ( empty( $first_name ) || empty( $last_name ) ) {
				return new WP_Error( 'missing_fields', __( 'First name and last name are required for registration.', 'hyper-web-auth' ), array( 'status' => 400 ) );
			}

			// Create the user
			$user_id = $this->customer_service->create_customer_from_phone( $phone_e164, $first_name, $last_name, $email );

			if ( is_wp_error( $user_id ) ) {
				return $user_id; // e.g. email exists
			}

			// Link identity
			$identity_id = $this->identity_repo->create_firebase_phone_identity( $user_id, $firebase_uid, $phone_e164, true );

			if ( ! $identity_id ) {
				return new WP_Error( 'identity_creation_failed', __( 'Failed to link phone number to new account.', 'hyper-web-auth' ), array( 'status' => 500 ) );
			}

			// Log them in
			$this->customer_service->login_customer( $user_id );

			// Record success
			$this->rate_limiter->clear_firebase_verification_failures( $ip );
			HWA_Database::log_auth_event(
				$user_id,
				'firebase_phone',
				'register_success',
				'success',
				$ip,
				'Unified phone registration: ' . HWA_Security::mask_phone( $phone_e164 )
			);

			return rest_ensure_response( array(
				'success'      => true,
				'redirect_url' => $return_to,
			) );
		}
	}

	/**
	 * Preflight check for linking a phone number to an existing account..
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_link_preflight( $request ) {
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return new WP_Error( 'not_logged_in', __( 'You must be logged in to link a phone number.', 'hyper-web-auth' ), array( 'status' => 401 ) );
		}

		$phone = $request->get_param( 'phone' );
		if ( empty( $phone ) ) {
			return new WP_Error( 'missing_phone', __( 'Phone number is required.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format. Please enter a 10-digit Indian mobile number.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Check rate limits
		$limit_check = $this->rate_limiter->check_firebase_preflight_limit( $phone_e164, $ip );
		if ( is_wp_error( $limit_check ) ) {
			return $limit_check;
		}

		// Ensure this user doesn't already have a phone number linked
		$existing_user_phone = $this->identity_repo->find_user_firebase_phone_identity( $user_id );
		if ( $existing_user_phone ) {
			return new WP_Error( 'phone_already_linked', __( 'A phone number is already linked to your account.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		// Check database identity
		$identity = $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 );

		if ( $identity ) {
			$this->rate_limiter->record_ip_preflight_attempt( $ip );
			if ( (int) $identity->user_id === (int) $user_id ) {
				return new WP_Error( 'phone_already_linked', __( 'This phone number is already linked to your account.', 'hyper-web-auth' ), array( 'status' => 400 ) );
			} else {
				return new WP_Error( 'phone_taken', __( 'This phone number is already linked to another account.', 'hyper-web-auth' ), array( 'status' => 400 ) );
			}
		}

		// Success. Record attempt to enforce cooldown/IP limit and allow frontend to proceed.
		$this->rate_limiter->record_firebase_preflight_attempt( $phone_e164, $ip );
		HWA_Database::log_auth_event( $user_id, 'firebase_phone', 'link_preflight', 'success', $ip, 'Phone link preflight passed: ' . HWA_Security::mask_phone( $phone_e164 ) );

		return rest_ensure_response( array(
			'success' => true,
		) );
	}

	/**
	 * Completes the phone linking flow.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function firebase_phone_link_complete( $request ) {
		if ( 'yes' !== HWA_Settings::get_setting( 'firebase_phone_enabled' ) ) {
			return new WP_Error( 'phone_auth_disabled', __( 'Phone authentication is disabled.', 'hyper-web-auth' ), array( 'status' => 403 ) );
		}

		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return new WP_Error( 'not_logged_in', __( 'You must be logged in to link a phone number.', 'hyper-web-auth' ), array( 'status' => 401 ) );
		}

		$phone             = $request->get_param( 'phone' );
		$firebase_id_token = $request->get_param( 'firebase_id_token' );
		$ip                = HWA_Security::get_client_ip();

		if ( empty( $phone ) || empty( $firebase_id_token ) ) {
			HWA_Database::log_auth_event( $user_id, 'firebase_phone', 'link_failed', 'failed', $ip, 'Missing phone or token.' );
			return new WP_Error( 'missing_data', __( 'Missing phone number or verification token.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$phone_e164 = HWA_Security::normalize_phone( $phone );
		if ( ! HWA_Security::is_valid_phone( $phone_e164 ) ) {
			return new WP_Error( 'invalid_phone', __( 'Invalid phone number format.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$verify_limit = $this->rate_limiter->check_firebase_verification_limit( $ip );
		if ( is_wp_error( $verify_limit ) ) {
			HWA_Database::log_auth_event( $user_id, 'firebase_phone', 'link_failed', 'failed', $ip, 'Verification rate limit exceeded.' );
			return $verify_limit;
		}

		try {
			$claims       = $this->firebase_service->verify_id_token( $firebase_id_token );
			$verified_uid = $this->firebase_service->get_uid_from_verified_token( $claims );
			$token_phone  = $this->firebase_service->get_phone_from_verified_token( $claims );
			$this->firebase_service->assert_phone_matches_expected( $token_phone, $phone_e164 );
		} catch ( \Exception $e ) {
			$this->rate_limiter->record_firebase_verification_failure( $ip );
			HWA_Database::log_auth_event( $user_id, 'firebase_phone', 'link_failed', 'failed', $ip, 'Token verification failed.' );
			return new WP_Error( 'verification_failed', __( 'Phone verification failed. Please try again.', 'hyper-web-auth' ), array( 'status' => 401 ) );
		}

		// Token is valid and phone matches!
		$this->rate_limiter->clear_firebase_verification_failures( $ip );

		// Ensure current user does not already have a different phone linked
		$existing_user_phone = $this->identity_repo->find_user_firebase_phone_identity( $user_id );
		if ( $existing_user_phone ) {
			if ( $existing_user_phone->phone_e164 === $phone_e164 ) {
				return rest_ensure_response( array(
					'success' => true,
					'message' => __( 'Phone already linked.', 'hyper-web-auth' ),
				) );
			}
			return new WP_Error( 'phone_already_linked', __( 'A phone number is already linked to your account.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		// Final check to prevent race conditions on phone or Firebase UID
		$identity = $this->identity_repo->find_firebase_phone_by_phone( $phone_e164 );
		if ( $identity ) {
			if ( (int) $identity->user_id === (int) $user_id ) {
				return rest_ensure_response( array(
					'success' => true,
					'message' => __( 'Phone already linked.', 'hyper-web-auth' ),
				) );
			} else {
				return new WP_Error( 'phone_taken', __( 'This phone number is already linked to another account.', 'hyper-web-auth' ), array( 'status' => 400 ) );
			}
		}

		$uid_owner = $this->identity_repo->find_firebase_phone_by_uid( $verified_uid );
		if ( $uid_owner && (int) $uid_owner->user_id !== (int) $user_id ) {
			return new WP_Error( 'uid_taken', __( 'This Firebase identity is already linked to another account.', 'hyper-web-auth' ), array( 'status' => 409 ) );
		}

		// Create identity mapping
		$identity_id = $this->identity_repo->create_firebase_phone_identity( $user_id, $verified_uid, $phone_e164, true );

		if ( ! $identity_id ) {
			HWA_Database::log_auth_event( $user_id, 'firebase_phone', 'link_failed', 'failed', $ip, 'Failed to insert identity row.' );
			return new WP_Error( 'internal_error', __( 'Could not link phone to account due to a database error.', 'hyper-web-auth' ), array( 'status' => 500 ) );
		}

		HWA_Database::log_auth_event( $user_id, 'firebase_phone', 'link_success', 'success', $ip, 'Phone linking complete: ' . HWA_Security::mask_phone( $phone_e164 ) );

		return rest_ensure_response( array(
			'success'  => true,
		) );
	}

	/**
	 * Unlinks an identity from the current user.
	 *
	 * @since 1.0.0
	 * @param WP_REST_Request $request
	 */
	public function unlink_identity( $request ) {
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return new WP_Error( 'not_logged_in', __( 'You must be logged in to unlink an account.', 'hyper-web-auth' ), array( 'status' => 401 ) );
		}

		$provider = $request->get_param( 'provider' );
		if ( ! in_array( $provider, array( 'google', 'firebase_phone' ), true ) ) {
			return new WP_Error( 'invalid_provider', __( 'Invalid authentication provider.', 'hyper-web-auth' ), array( 'status' => 400 ) );
		}

		$ip = HWA_Security::get_client_ip();

		// Fetch all identities for this user to evaluate lockout risk.
		$google_identity = $this->identity_repo->find_user_google_identity( $user_id );
		$phone_identity  = $this->identity_repo->find_user_firebase_phone_identity( $user_id );

		$identities_count = 0;
		if ( $google_identity ) $identities_count++;
		if ( $phone_identity )  $identities_count++;

		// Determine which identity the user wants to unlink.
		$target_identity_id = null;
		if ( 'google' === $provider && $google_identity ) {
			$target_identity_id = $google_identity->id;
		} elseif ( 'firebase_phone' === $provider && $phone_identity ) {
			$target_identity_id = $phone_identity->id;
		}

		if ( ! $target_identity_id ) {
			return new WP_Error( 'identity_not_found', __( 'This login method is not linked to your account.', 'hyper-web-auth' ), array( 'status' => 404 ) );
		}

		// --- Lockout Prevention Safety Check ---
		if ( $identities_count <= 1 ) {
			// This is their ONLY external identity. Check their email.
			$user = get_userdata( $user_id );
			$email = $user->user_email;
			
			// Does the email start with our auto-generated placeholder format?
			if ( strpos( $email, 'phone.' ) === 0 && strpos( $email, '@' ) !== false ) {
				HWA_Database::log_auth_event( $user_id, $provider, 'unlink_failed', 'failed', $ip, 'Unlink blocked by lockout prevention.' );
				return new WP_Error( 'lockout_risk', __( 'You cannot unlink your only login method because you do not have an email address set for password recovery. Please link another method or update your email first.', 'hyper-web-auth' ), array( 'status' => 403 ) );
			}
		}

		// Proceed with unlinking.
		$deleted = $this->identity_repo->delete_identity( $target_identity_id );

		if ( ! $deleted ) {
			return new WP_Error( 'delete_failed', __( 'Could not remove the linked account due to a database error.', 'hyper-web-auth' ), array( 'status' => 500 ) );
		}

		HWA_Database::log_auth_event( $user_id, $provider, 'unlink_success', 'success', $ip, 'Successfully unlinked ' . $provider . ' identity.' );

		return rest_ensure_response( array(
			'success' => true,
		) );
	}

}

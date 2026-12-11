<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Security and cryptographic utility functions.
 *
 * @link       https://github.com/Sayan-Paul-200
 * @since      1.0.0
 *
 * @package    Hyper_Web_Auth
 * @subpackage Hyper_Web_Auth/includes
 */

/**
 * Security Helper Class.
 *
 * Provides static methods for identity hashing, state generation,
 * and request security.
 *
 * @package    Hyper_Web_Auth
 * @subpackage Hyper_Web_Auth/includes
 * @author     Sayan Paul <sayanpaul666.ap@gmail.com>
 */
class HWA_Security {

	/**
	 * Hashes an identity string (like a Google sub ID or phone number)
	 * securely for database storage.
	 *
	 * We use HMAC-SHA256 with the WordPress auth salt to ensure
	 * the hash cannot be reversed or subjected to rainbow table attacks.
	 *
	 * @since  1.0.0
	 * @param  string $raw_string The raw identity string.
	 * @return string The 64-character hex hash.
	 */
	public static function hash_identity( $raw_string ) {
		if ( empty( $raw_string ) ) {
			return '';
		}

		$salt = wp_salt( 'auth' );
		return hash_hmac( 'sha256', (string) $raw_string, $salt );
	}

	/**
	 * Hashes a phone number for database storage and lookups.
	 *
	 * @since  1.0.0
	 * @param  string $phone_e164 The normalized E.164 phone number.
	 * @return string The hashed phone number.
	 */
	public static function hash_phone( $phone_e164 ) {
		return self::hash_identity( $phone_e164 );
	}

	/**
	 * Hashes an IP address for privacy-conscious audit logging.
	 *
	 * @since  1.0.0
	 * @param  string $ip The raw IP address.
	 * @return string The hashed IP address.
	 */
	public static function hash_ip( $ip ) {
		return self::hash_identity( $ip );
	}

	/**
	 * Generates a cryptographically secure random string for use as
	 * an OAuth state or nonce to prevent CSRF attacks.
	 *
	 * @since  1.0.0
	 * @return string A 64-character hex string.
	 */
	public static function generate_state_hash() {
		// Use random_bytes if available (PHP 7+), otherwise fallback to wp_generate_password.
		if ( function_exists( 'random_bytes' ) ) {
			try {
				$random_data = random_bytes( 32 );
			} catch ( Exception $e ) {
				$random_data = wp_generate_password( 64, true, true );
			}
		} else {
			$random_data = wp_generate_password( 64, true, true );
		}

		return hash( 'sha256', $random_data );
	}

	/**
	 * Verifies a Firebase ID token.
	 *
	 * Placeholder for Phase 2: Firebase Integration.
	 *
	 * @since  1.0.0
	 * @param  string $id_token The Firebase ID token JWT.
	 * @return array|WP_Error Array of token claims on success, WP_Error on failure.
	 */
	public static function verify_firebase_jwt( $id_token ) {
		return new WP_Error(
			'deprecated',
			__( 'verify_firebase_jwt() is deprecated. Use HWA_Firebase_Auth_Service->verify_id_token() instead.', 'hyper-web-auth' ),
			array( 'status' => 501 )
		);
	}

	/**
	 * Safely retrieves the client's IP address.
	 *
	 * Uses REMOTE_ADDR by default to prevent IP spoofing via client-controlled
	 * proxy headers (e.g. X-Forwarded-For) that would bypass rate limiting.
	 * Sites behind a trusted reverse proxy/CDN may opt in via the
	 * `hwa_trust_proxy_headers` filter.
	 *
	 * @since  1.0.0
	 * @return string The IP address, or '0.0.0.0' if not found.
	 */
	public static function get_client_ip() {
		$trust_proxies = apply_filters( 'hwa_trust_proxy_headers', false );

		if ( $trust_proxies ) {
			$proxy_headers = apply_filters(
				'hwa_trusted_proxy_headers',
				array(
					'HTTP_CF_CONNECTING_IP',
					'HTTP_X_FORWARDED_FOR',
					'HTTP_CLIENT_IP',
				)
			);

			foreach ( $proxy_headers as $header ) {
				if ( ! empty( $_SERVER[ $header ] ) && is_string( $_SERVER[ $header ] ) ) {
					$ips = explode( ',', wp_unslash( $_SERVER[ $header ] ) );
					$ip  = trim( $ips[0] );

					if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) !== false ) {
						return $ip;
					}
				}
			}
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) && is_string( $_SERVER['REMOTE_ADDR'] ) ) {
			$remote_ip = trim( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
			if ( filter_var( $remote_ip, FILTER_VALIDATE_IP ) !== false ) {
				return $remote_ip;
			}
		}

		return '0.0.0.0';
	}

	/**
	 * Normalizes a phone number to E.164 format.
	 *
	 * For Indian websites (default country code +91), strips any pasted +91,
	 * 0091, 91 (12+ digits), or leading 0 (11 digits) and keeps strictly digits
	 * so it normalizes cleanly to +91XXXXXXXXXX.
	 *
	 * @since  1.0.0
	 * @param  string $phone Raw phone string.
	 * @return string Normalized phone string, or empty string on invalid input.
	 */
	public static function normalize_phone( $phone ) {
		if ( ! is_scalar( $phone ) ) {
			return '';
		}

		$raw = trim( (string) $phone );
		if ( '' === $raw ) {
			return '';
		}

		// Keep only '+' and digits for prefix inspection.
		$cleaned = preg_replace( '/[^+\d]/', '', $raw );
		if ( empty( $cleaned ) ) {
			return '';
		}

		$default_code = HWA_Settings::get_setting( 'firebase_default_country_code', '+91' );
		$default_code = preg_replace( '/[^+\d]/', '', (string) $default_code );
		if ( '' === $default_code ) {
			$default_code = '+91';
		} elseif ( strpos( $default_code, '+' ) !== 0 ) {
			$default_code = '+' . $default_code;
		}

		// Indian phone normalization (+91 + 10 digits).
		if ( '+91' === $default_code ) {
			if ( strpos( $cleaned, '+91' ) === 0 ) {
				$digits = preg_replace( '/\D/', '', substr( $cleaned, 3 ) );
				return '' !== $digits ? '+91' . $digits : '';
			}

			// Reject explicit non-Indian international prefixes (e.g. +1, +44).
			if ( strpos( $cleaned, '+' ) === 0 ) {
				return $cleaned;
			}

			$digits = preg_replace( '/\D/', '', $cleaned );
			if ( strpos( $digits, '0091' ) === 0 && strlen( $digits ) >= 14 ) {
				$digits = substr( $digits, 4 );
			} elseif ( strpos( $digits, '91' ) === 0 && strlen( $digits ) >= 12 ) {
				$digits = substr( $digits, 2 );
			} elseif ( strpos( $digits, '0' ) === 0 && strlen( $digits ) === 11 ) {
				$digits = substr( $digits, 1 );
			}

			return '' !== $digits ? '+91' . $digits : '';
		}

		// Generic E.164 normalization for non-+91 configurations.
		if ( strpos( $cleaned, '+' ) === 0 ) {
			return '+' . preg_replace( '/\D/', '', substr( $cleaned, 1 ) );
		}

		$digits = preg_replace( '/\D/', '', $cleaned );
		return '' !== $digits ? $default_code . $digits : '';
	}

	/**
	 * Validates if a phone number matches strict format requirements.
	 *
	 * When configured for India (+91), strictly requires +91 followed by
	 * exactly 10 digits. Otherwise requires valid E.164 (+ followed by 7-15 digits).
	 *
	 * @since  1.0.0
	 * @param  string $phone Normalized phone string.
	 * @return bool True if valid format.
	 */
	public static function is_valid_phone( $phone ) {
		if ( ! is_string( $phone ) || '' === $phone ) {
			return false;
		}

		$default_code = HWA_Settings::get_setting( 'firebase_default_country_code', '+91' );
		$default_code = preg_replace( '/[^+\d]/', '', (string) $default_code );
		if ( '' === $default_code || '+91' === $default_code || '91' === $default_code ) {
			return preg_match( '/^\+91\d{10}$/', $phone ) === 1;
		}

		return preg_match( '/^\+[1-9]\d{6,14}$/', $phone ) === 1;
	}

	/**
	 * Safely validates a redirect URL.
	 * Ensures the redirect stays within the current site domain to prevent open redirects.
	 *
	 * @since  1.0.0
	 * @param  string $url The requested redirect URL.
	 * @param  string $fallback The fallback URL if invalid.
	 * @return string A safe URL.
	 */
	public static function safe_redirect_url( $url, $fallback = '' ) {
		// Magic keyword support for forced checkout redirect
		if ( 'checkout' === $url && function_exists( 'wc_get_page_permalink' ) ) {
			$url = wc_get_page_permalink( 'checkout' );
		}

		if ( empty( $fallback ) ) {
			$fallback = home_url();
		}
		return wp_validate_redirect( $url, $fallback );
	}

	/**
	 * Masks a phone number for safe logging (e.g., +919876543210 -> +91******3210).
	 *
	 * @since 1.0.0
	 * @param string $phone The E.164 formatted phone number.
	 * @return string The masked phone number.
	 */
	public static function mask_phone( $phone ) {
		$phone = (string) $phone;
		$len   = strlen( $phone );
		if ( $len <= 4 ) {
			return str_repeat( '*', $len );
		}

		$prefix = ( strpos( $phone, '+91' ) === 0 ) ? '+91' : substr( $phone, 0, min( 3, $len - 4 ) );
		$suffix = substr( $phone, -4 );
		$masked_len = max( 2, $len - strlen( $prefix ) - strlen( $suffix ) );

		return $prefix . str_repeat( '*', $masked_len ) . $suffix;
	}

	/**
	 * Masks an email address for safe logging (e.g., test@example.com -> te**@example.com).
	 *
	 * @since 1.0.0
	 * @param string $email The email address.
	 * @return string The masked email address.
	 */
	public static function mask_email( $email ) {
		$email = (string) $email;
		if ( strpos( $email, '@' ) === false ) {
			return '***';
		}

		list( $local, $domain ) = explode( '@', $email, 2 );
		$local_len = strlen( $local );
		if ( $local_len <= 2 ) {
			$masked_local = substr( $local, 0, 1 ) . '*';
		} else {
			$masked_local = substr( $local, 0, 2 ) . str_repeat( '*', max( 2, $local_len - 2 ) );
		}

		return $masked_local . '@' . $domain;
	}

	/**
	 * Signs an error message for safe transit through redirect URLs,
	 * preventing arbitrary error notice spoofing and HTML injection.
	 *
	 * @since  1.1.0
	 * @param  string $message Plain-text error message.
	 * @return string URL-safe token.
	 */
	public static function sign_error_message( $message ) {
		$clean   = sanitize_text_field( (string) $message );
		$payload = base64_encode( wp_json_encode( array(
			'msg' => $clean,
			'exp' => time() + 120,
		) ) );
		$sig     = hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );

		return rawurlencode( $payload . '.' . $sig );
	}

	/**
	 * Verifies and decodes a signed error message token.
	 *
	 * @since  1.1.0
	 * @param  string $token The token from $_GET['hwa_error'].
	 * @return string|null Plain-text error message if valid and unexpired, null otherwise.
	 */
	public static function verify_signed_error_message( $token ) {
		if ( ! is_string( $token ) || strpos( $token, '.' ) === false ) {
			return null;
		}

		$parts = explode( '.', $token, 2 );
		if ( count( $parts ) !== 2 ) {
			return null;
		}

		list( $payload, $sig ) = $parts;
		$expected_sig = hash_hmac( 'sha256', $payload, wp_salt( 'auth' ) );
		if ( ! hash_equals( $expected_sig, $sig ) ) {
			return null;
		}

		$decoded_json = base64_decode( $payload, true );
		if ( false === $decoded_json ) {
			return null;
		}

		$data = json_decode( $decoded_json, true );
		if ( ! is_array( $data ) || empty( $data['msg'] ) || empty( $data['exp'] ) ) {
			return null;
		}

		if ( (int) $data['exp'] < time() ) {
			return null;
		}

		return sanitize_text_field( $data['msg'] );
	}

}

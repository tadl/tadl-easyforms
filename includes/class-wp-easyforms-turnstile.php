<?php
/**
 * Validate Cloudflare Turnstile challenges for protected forms.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_EASYFORMS_TESTING' ) ) {
	exit;
}

final class WP_EasyForms_Turnstile {
	const KEYS_OPTION = 'wp_easyforms_turnstile_keys';
	const ACTION      = 'easyforms';

	private const VERIFY_URL       = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';
	private const MAX_TOKEN_LENGTH = 2048;

	/** @return string The public site key, or an empty string if either key is missing. */
	public function site_key() {
		list( $site_key, $secret_key ) = $this->keys();
		return '' === $secret_key ? '' : $site_key;
	}

	/** @return string Hostname of the public WordPress site. */
	public function hostname() {
		$hostname = wp_parse_url( home_url(), PHP_URL_HOST );
		return is_string( $hostname ) ? strtolower( $hostname ) : '';
	}

	/**
	 * Check a submitted challenge without forwarding the visitor's form data or address.
	 *
	 * @param mixed $token Untrusted token from the submission envelope.
	 * @return true|WP_Error
	 */
	public function validate( $token ) {
		list( $site_key, $secret_key ) = $this->keys();
		$hostname                      = $this->hostname();
		if ( '' === $site_key || '' === $secret_key || '' === $hostname ) {
			return $this->verification_unavailable();
		}
		if ( ! is_string( $token ) || '' === trim( $token ) || strlen( $token ) > self::MAX_TOKEN_LENGTH ) {
			return $this->verification_failed();
		}

		$response = wp_remote_post(
			self::VERIFY_URL,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 8192,
				'body'                => array(
					'secret'   => $secret_key,
					'response' => $token,
				),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $this->verification_unavailable();
		}

		$result  = json_decode( wp_remote_retrieve_body( $response ), true );
		$success = is_array( $result ) ? ( $result['success'] ?? null ) : null;
		if ( ! is_bool( $success ) ) {
			return $this->verification_unavailable();
		}
		if ( ! $success ) {
			return $this->rejected_challenge( $result['error-codes'] ?? null );
		}

		$verified_hostname = $result['hostname'] ?? null;
		if ( ! is_string( $verified_hostname ) || strtolower( $verified_hostname ) !== $hostname || self::ACTION !== ( $result['action'] ?? null ) ) {
			return $this->verification_failed();
		}

		return true;
	}

	/** @return array{string,string} Public site key and private secret key. */
	private function keys() {
		$keys       = get_option( self::KEYS_OPTION, array() );
		$keys       = is_array( $keys ) ? $keys : array();
		$site_key   = $keys['site_key'] ?? '';
		$secret_key = $keys['secret_key'] ?? '';

		return array(
			is_string( $site_key ) ? trim( $site_key ) : '',
			is_string( $secret_key ) ? trim( $secret_key ) : '',
		);
	}

	/**
	 * Report token rejections separately from service and configuration errors.
	 *
	 * @param mixed $errors Error codes returned by Siteverify.
	 * @return WP_Error
	 */
	private function rejected_challenge( $errors ) {
		if ( ! is_array( $errors ) || ! $errors ) {
			return $this->verification_unavailable();
		}
		$token_errors = array( 'missing-input-response', 'invalid-input-response', 'timeout-or-duplicate' );
		foreach ( $errors as $error ) {
			if ( ! in_array( $error, $token_errors, true ) ) {
				return $this->verification_unavailable();
			}
		}

		return $this->verification_failed();
	}

	/** @return WP_Error */
	private function verification_failed() {
		return new WP_Error(
			'turnstile_failed',
			esc_html__( 'Spam verification failed. Please try again.', 'wp-easyforms' ),
			array( 'status' => 403 )
		);
	}

	/** @return WP_Error */
	private function verification_unavailable() {
		return new WP_Error(
			'turnstile_unavailable',
			esc_html__( 'Spam verification is temporarily unavailable. Try again later or contact the site administrator.', 'wp-easyforms' ),
			array( 'status' => 503 )
		);
	}
}

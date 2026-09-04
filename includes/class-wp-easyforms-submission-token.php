<?php
/**
 * Cache-friendly signed public submission tokens.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_EASYFORMS_TESTING' ) ) {
	exit;
}

final class WP_EasyForms_Submission_Token {
	const MAX_AGE = 604800;
	const MIN_AGE = 0;

	/**
	 * Create a form-specific signed token.
	 *
	 * @param int $form_id Form ID.
	 * @return string
	 */
	public function create( $form_id ) {
		$timestamp = time();
		$signature = hash_hmac( 'sha256', absint( $form_id ) . '|' . $timestamp, wp_salt( 'nonce' ) );
		return $timestamp . '.' . $signature;
	}

	/**
	 * Validate a form-specific signed token.
	 *
	 * @param int    $form_id Form ID.
	 * @param string $token Token value.
	 * @return bool
	 */
	public function verify( $form_id, $token ) {
		$parts = explode( '.', (string) $token, 2 );
		if ( 2 !== count( $parts ) || ! ctype_digit( $parts[0] ) || 64 !== strlen( $parts[1] ) ) {
			return false;
		}

		$timestamp = (int) $parts[0];
		$age       = time() - $timestamp;
		if ( $age < self::MIN_AGE || $age > self::MAX_AGE ) {
			return false;
		}

		$expected = hash_hmac( 'sha256', absint( $form_id ) . '|' . $timestamp, wp_salt( 'nonce' ) );
		return hash_equals( $expected, $parts[1] );
	}
}

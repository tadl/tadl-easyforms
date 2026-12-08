<?php
/**
 * Suggested WordPress privacy policy text.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Privacy {
	/** @return void */
	public function register_hooks() {
		// An email address in a form answer cannot establish ownership of a submission.
		add_action( 'admin_init', array( $this, 'add_policy_text' ) );
	}

	/** @return void */
	public function add_policy_text() {
		wp_add_privacy_policy_content(
			'TADL EasyForms',
			'<p>' . esc_html__( 'When you submit a form, this site stores your answers. Site staff review form entries when handling requests to access or erase personal data.', 'wp-easyforms' ) . '</p><p>' .
			esc_html__( 'Suggested text for sites that enable Turnstile on an EasyForms form.', 'wp-easyforms' ) . '</p><p>' .
			esc_html__( 'Some forms use Cloudflare Turnstile to check for automated submissions. When you submit one of these forms, Cloudflare processes browser and network signals, such as your IP address and browser information. EasyForms sends a verification token to Cloudflare and keeps the form answers on this site.', 'wp-easyforms' ) .
			' <a href="https://www.cloudflare.com/turnstile-privacy-policy/">' . esc_html__( 'Cloudflare Turnstile Privacy Addendum', 'wp-easyforms' ) . '</a></p>'
		);
	}
}

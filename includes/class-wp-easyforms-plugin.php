<?php
/**
 * Plugin composition root.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Plugin {
	/** @var self|null */
	private static $instance;

	/** @var bool */
	private $booted = false;

	/**
	 * Get the shared plugin instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Register plugin integrations.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		WP_EasyForms_Activator::maybe_upgrade();

		$form_repository  = new WP_EasyForms_Form_Repository();
		$entry_repository = new WP_EasyForms_Entry_Repository();
		$conditions       = new WP_EasyForms_Condition_Evaluator();
		$validator        = new WP_EasyForms_Validator( $conditions );
		$notifications    = new WP_EasyForms_Notification_Service( $conditions );
		$tokens           = new WP_EasyForms_Submission_Token();
		$turnstile        = new WP_EasyForms_Turnstile();

		$form_repository->register_hooks();

		$rest = new WP_EasyForms_REST_Controller(
			$form_repository,
			$entry_repository,
			$validator,
			$notifications,
			$tokens,
			$turnstile
		);
		$rest->register_hooks();

		$shortcode = new WP_EasyForms_Shortcode( $form_repository, $tokens, $turnstile );
		$shortcode->register_hooks();

		$privacy = new WP_EasyForms_Privacy( $form_repository, $entry_repository );
		$privacy->register_hooks();

		if ( is_admin() ) {
			$admin = new WP_EasyForms_Admin( $form_repository, $entry_repository, $turnstile );
			$admin->register_hooks();
		}
	}
}

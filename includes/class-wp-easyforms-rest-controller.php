<?php
/**
 * REST API routes for the builder and public submissions.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_REST_Controller {
	const REST_NAMESPACE = 'wp-easyforms/v1';

	/** @var WP_EasyForms_Form_Repository */
	private $forms;
	/** @var WP_EasyForms_Entry_Repository */
	private $entries;
	/** @var WP_EasyForms_Validator */
	private $validator;
	/** @var WP_EasyForms_Notification_Service */
	private $notifications;
	/** @var WP_EasyForms_Submission_Token */
	private $tokens;
	/** @var WP_EasyForms_Turnstile */
	private $turnstile;

	/** Constructor. */
	public function __construct( $forms, $entries, $validator, $notifications, $tokens, $turnstile ) {
		$this->forms         = $forms;
		$this->entries       = $entries;
		$this->validator     = $validator;
		$this->notifications = $notifications;
		$this->tokens        = $tokens;
		$this->turnstile     = $turnstile;
	}

	/** @return void */
	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/** @return void */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/forms',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_forms' ),
					'permission_callback' => array( $this, 'can_manage_forms' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_form' ),
					'permission_callback' => array( $this, 'can_manage_forms' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/forms/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_form' ),
					'permission_callback' => array( $this, 'can_manage_forms' ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_form' ),
					'permission_callback' => array( $this, 'can_manage_forms' ),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/forms/(?P<id>\d+)/entries',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_entries' ),
				'permission_callback' => array( $this, 'can_manage_entries' ),
				'args'                => array(
					'page'     => array(
						'sanitize_callback' => 'absint',
						'default'           => 1,
					),
					'per_page' => array(
						'sanitize_callback' => 'absint',
						'default'           => 50,
					),
				),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/entries/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'delete_entry' ),
				'permission_callback' => array( $this, 'can_manage_entries' ),
			)
		);
		register_rest_route(
			self::REST_NAMESPACE,
			'/submit/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'submit' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/** @return bool */
	public function can_manage_forms() {
		return current_user_can( 'manage_easyforms' );
	}

	/** @return bool */
	public function can_manage_entries() {
		return current_user_can( 'manage_easyforms' );
	}

	/** @return WP_REST_Response */
	public function list_forms() {
		return rest_ensure_response( $this->forms->all() );
	}

	/** @return WP_REST_Response|WP_Error */
	public function get_form( $request ) {
		$form = $this->forms->find( $request['id'] );
		return $form ? rest_ensure_response( $form ) : new WP_Error( 'form_not_found', esc_html__( 'Form not found.', 'wp-easyforms' ), array( 'status' => 404 ) );
	}

	/** @return WP_REST_Response|WP_Error */
	public function save_form( $request ) {
		$params = $request->get_json_params();
		$data   = $this->validator->form_definition( $params ? $params : array() );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$form_id = isset( $request['id'] ) ? absint( $request['id'] ) : 0;
		$current = $form_id ? $this->forms->find( $form_id ) : null;
		if ( $form_id && ! $current ) {
			return new WP_Error( 'form_not_found', esc_html__( 'Form not found.', 'wp-easyforms' ), array( 'status' => 404 ) );
		}
		$keys    = array_column( $data['config']['fields'], 'key' );
		$retired = $current['config']['retired_keys'] ?? array();
		if ( array_intersect( $keys, $retired ) ) {
			return new WP_Error( 'retired_field_key', __( 'A deleted field used this key. Give the new field a different key.', 'wp-easyforms' ), array( 'status' => 400 ) );
		}
		$previous                       = array_column( $current['config']['fields'] ?? array(), 'key' );
		$data['config']['retired_keys'] = array_merge( $retired, array_diff( $previous, $keys ) );
		$was_enabled                    = true === ( $current['config']['turnstile_enabled'] ?? false );
		if ( $was_enabled && ! is_bool( $params['config']['turnstile_enabled'] ?? null ) ) {
			// Older builders and API clients omit this setting when editing a form.
			$data['config']['turnstile_enabled'] = true;
		}
		if ( $data['config']['turnstile_enabled'] && ! $was_enabled && '' === $this->turnstile->site_key() ) {
			return new WP_Error( 'turnstile_not_configured', esc_html__( 'Set up your keys in EasyForms → Turnstile before enabling spam verification.', 'wp-easyforms' ), array( 'status' => 400 ) );
		}

		$result = $this->forms->save( $data, $form_id );
		return is_wp_error( $result ) ? $result : rest_ensure_response( $this->forms->find( $result ) );
	}

	/** @return WP_REST_Response|WP_Error */
	public function list_entries( $request ) {
		if ( ! $this->forms->find( $request['id'] ) ) {
			return new WP_Error( 'form_not_found', esc_html__( 'Form not found.', 'wp-easyforms' ), array( 'status' => 404 ) );
		}
		return rest_ensure_response( $this->entries->list_for_form( $request['id'], $request['page'], $request['per_page'] ) );
	}

	/** @return WP_REST_Response */
	public function delete_entry( $request ) {
		return rest_ensure_response( array( 'deleted' => $this->entries->delete( $request['id'] ) ) );
	}

	/** @return WP_REST_Response|WP_Error */
	public function submit( $request ) {
		$form_id = absint( $request['id'] );
		$form    = $this->forms->find_published( $form_id );
		if ( ! $form ) {
			return new WP_Error( 'form_not_found', esc_html__( 'Form not found.', 'wp-easyforms' ), array( 'status' => 404 ) );
		}

		$payload = $request->get_json_params();
		$payload = is_array( $payload ) ? $payload : array();
		if ( ! empty( $payload['website'] ) ) {
			return new WP_Error( 'spam_detected', esc_html__( 'Submission rejected.', 'wp-easyforms' ), array( 'status' => 400 ) );
		}
		if ( empty( $payload['token'] ) || ! $this->tokens->verify( $form_id, sanitize_text_field( $payload['token'] ) ) ) {
			return new WP_Error( 'invalid_token', esc_html__( 'This form has expired. Reload the page and try again.', 'wp-easyforms' ), array( 'status' => 403 ) );
		}
		if ( $this->is_rate_limited( $form_id ) ) {
			return new WP_Error( 'rate_limited', esc_html__( 'Too many submissions. Please wait and try again.', 'wp-easyforms' ), array( 'status' => 429 ) );
		}

		$raw_values = isset( $payload['values'] ) && is_array( $payload['values'] ) ? $payload['values'] : array();
		$values     = $this->validator->submission( $form['config']['fields'], $raw_values );
		if ( is_wp_error( $values ) ) {
			return $values;
		}
		if ( true === ( $form['config']['turnstile_enabled'] ?? false ) ) {
			$verified = $this->turnstile->validate( $payload['turnstile_token'] ?? null );
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}
		}

		$labels   = array_column( $form['config']['fields'], 'label', 'key' );
		$entry_id = $this->entries->create( $form_id, $values, array_intersect_key( $labels, $values ) );
		if ( is_wp_error( $entry_id ) ) {
			return $entry_id;
		}

		$this->notifications->send( $form, $entry_id, $values );
		do_action( 'wp_easyforms_submission_created', $entry_id, $form, $values );

		$confirmation = $form['config']['confirmation'];
		return rest_ensure_response(
			array(
				'success'      => true,
				'confirmation' => array(
					'type'     => $confirmation['type'],
					'message'  => $confirmation['message'],
					'redirect' => 'redirect' === $confirmation['type'] ? wp_validate_redirect( $confirmation['redirect'], '' ) : '',
				),
			)
		);
	}

	/** @return bool */
	private function is_rate_limited( $form_id ) {
		$address = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
		$address = (string) apply_filters( 'wp_easyforms_rate_limit_identifier', $address, $form_id );
		$key     = 'wef_rate_' . hash_hmac( 'sha256', $form_id . '|' . $address, wp_salt( 'nonce' ) );
		$count   = (int) get_transient( $key );
		$maximum = max( 1, (int) apply_filters( 'wp_easyforms_rate_limit_max', 30, $form_id ) );
		if ( $count >= $maximum ) {
			return true;
		}
		set_transient( $key, $count + 1, MINUTE_IN_SECONDS );
		return false;
	}
}

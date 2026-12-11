<?php
/**
 * Dependency-free core behavior tests.
 *
 * Run with: php tests/run.php
 */

define( 'WP_EASYFORMS_TESTING', true );
define( 'ABSPATH', dirname( __DIR__ ) . '/' );
define( 'MINUTE_IN_SECONDS', 60 );

class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code, $message, $data = null ) {
		$this->code = $code;
		$this->message = $message;
		$this->data = $data;
	}
}

function sanitize_text_field( $value ) { return trim( preg_replace( '/[\r\n\t]+/', ' ', strip_tags( (string) $value ) ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/i', '', (string) $value ) ); }
function sanitize_email( $value ) { return filter_var( trim( (string) $value ), FILTER_SANITIZE_EMAIL ); }
function is_email( $value ) { return false !== filter_var( $value, FILTER_VALIDATE_EMAIL ); }
function esc_url_raw( $value ) { return filter_var( $value, FILTER_SANITIZE_URL ); }
function wp_http_validate_url( $value ) { return false !== filter_var( $value, FILTER_VALIDATE_URL ); }
function __( $value ) { return $value; }
function esc_html__( $value ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_list_pluck( $list, $key ) { return array_map( static function ( $item ) use ( $key ) { return $item[ $key ]; }, $list ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_salt() { return 'unit-test-only-salt'; }
function wp_specialchars_decode( $value ) { return html_entity_decode( $value, ENT_QUOTES ); }
function get_bloginfo() { return 'Example Site'; }
function get_option( $name, $default = false ) { return $GLOBALS['wef_test_options'][ $name ] ?? $default; }
function admin_url( $path = '' ) { return 'https://example.com/wp-admin/' . ltrim( $path, '/' ); }
function home_url() { return 'https://example.com/library'; }
function wp_parse_url( $url, $component ) { return parse_url( $url, $component ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function wp_json_encode( $value ) { return json_encode( $value ); }
function apply_filters( $name, $value ) { return $value; }
function get_transient( $key ) { return $GLOBALS['wef_test_transients'][ $key ] ?? false; }
function set_transient( $key, $value ) { $GLOBALS['wef_test_transients'][ $key ] = $value; }
function rest_ensure_response( $value ) { return $value; }

function wp_remote_post( $url, $arguments ) {
	$GLOBALS['wef_test_http_requests'][] = array( $url, $arguments );
	return $GLOBALS['wef_test_http_response'];
}

function wp_remote_retrieve_response_code( $response ) { return $response['response']['code']; }
function wp_remote_retrieve_body( $response ) { return $response['body']; }

$GLOBALS['wef_test_options'] = array( 'admin_email' => 'admin@example.com' );
$GLOBALS['wef_test_mail'] = array();
$GLOBALS['wef_test_actions'] = array();
$GLOBALS['wef_test_transients'] = array();
$GLOBALS['wef_test_http_requests'] = array();
$GLOBALS['wef_test_http_response'] = new WP_Error( 'unexpected_http_request', 'No response was configured for this request.' );
function wp_mail( $to, $subject, $message, $headers ) {
	$GLOBALS['wef_test_mail'][] = compact( 'to', 'subject', 'message', 'headers' );
	return true;
}
function do_action( ...$arguments ) { $GLOBALS['wef_test_actions'][] = $arguments; }

require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-condition-evaluator.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-validator.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-templates.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-submission-token.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-notification-service.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-turnstile.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-rest-controller.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-csv.php';

$tests = 0;
function expect( $condition, $message ) {
	global $tests;
	++$tests;
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$conditions = new WP_EasyForms_Condition_Evaluator();
expect( $conditions->matches( array( 'relation' => 'all', 'rules' => array( array( 'field' => 'department', 'operator' => 'equals', 'value' => 'it' ) ) ), array( 'department' => 'it' ) ), 'Equality condition should match.' );
expect( ! $conditions->matches( array( 'relation' => 'all', 'rules' => array( array( 'field' => 'age', 'operator' => 'greater_than', 'value' => '18' ) ) ), array( 'age' => '18' ) ), 'Greater-than condition should be strict.' );
expect( $conditions->matches( array( 'relation' => 'any', 'rules' => array( array( 'field' => 'topics', 'operator' => 'equals', 'value' => 'events' ), array( 'field' => 'name', 'operator' => 'equals', 'value' => 'Nobody' ) ) ), array( 'topics' => array( 'news', 'events' ), 'name' => 'Alice' ) ), 'Any condition should support checkbox values.' );

$validator = new WP_EasyForms_Validator( $conditions );
foreach ( array_keys( WP_EasyForms_Templates::all() ) as $template_key ) {
	$draft = WP_EasyForms_Templates::draft( $template_key );
	$validated_draft = $validator->form_definition( $draft );
	expect( 0 === $draft['id'] && ! is_wp_error( $validated_draft ) && 'draft' === $validated_draft['status'], 'Every starter should provide an unsaved, valid draft.' );
}
$contact = WP_EasyForms_Templates::draft( 'contact' );
expect( '{field:email}' === $contact['config']['notifications'][0]['reply_to'] && in_array( 'email', array_column( $contact['config']['fields'], 'key' ), true ), 'The contact template should supply the email field used by its Reply-To.' );
$feedback = WP_EasyForms_Templates::draft( 'feedback' );
expect( '' === $feedback['config']['notifications'][0]['reply_to'] && ! in_array( 'email', array_column( $feedback['config']['fields'], 'type' ), true ), 'The feedback template should work without collecting an email address.' );

$fields = array(
	array( 'key' => 'department', 'type' => 'select', 'label' => 'Department', 'required' => true, 'options' => array( array( 'label' => 'IT', 'value' => 'it' ), array( 'label' => 'Other', 'value' => 'other' ) ), 'conditional' => array( 'enabled' => false ) ),
	array( 'key' => 'details', 'type' => 'text', 'label' => 'Details', 'required' => true, 'options' => array(), 'conditional' => array( 'enabled' => true, 'action' => 'show', 'relation' => 'all', 'rules' => array( array( 'field' => 'department', 'operator' => 'equals', 'value' => 'other' ) ) ) ),
);
$result = $validator->submission( $fields, array( 'department' => 'it' ) );
expect( ! is_wp_error( $result ) && ! isset( $result['details'] ), 'A hidden required field should not be required or stored.' );
$result = $validator->submission( $fields, array( 'department' => 'other' ) );
expect( is_wp_error( $result ) && isset( $result->data['fields']['details'] ), 'A visible required field should be enforced.' );
$result = $validator->submission( $fields, array( 'department' => 'forged' ) );
expect( is_wp_error( $result ) && isset( $result->data['fields']['department'] ), 'Choice values must be allow-listed.' );
$optional_choice = array( array_replace( $fields[0], array( 'required' => false ) ) );
$result = $validator->submission( $optional_choice, array( 'department' => '' ) );
expect( ! is_wp_error( $result ) && '' === $result['department'], 'Leaving an optional choice blank should be accepted.' );
$long_field = array( array( 'key' => 'comment', 'type' => 'text', 'label' => 'Comment', 'required' => false, 'options' => array(), 'conditional' => array( 'enabled' => false ) ) );
$result = $validator->submission( $long_field, array( 'comment' => str_repeat( 'a', 2001 ) ) );
expect( is_wp_error( $result ), 'Overlong public values should be rejected.' );
$date_field = array( array( 'key' => 'visit', 'type' => 'date', 'label' => 'Visit', 'required' => false, 'options' => array(), 'conditional' => array( 'enabled' => false ) ) );
$result = $validator->submission( $date_field, array( 'visit' => '2026-02-30' ) );
expect( is_wp_error( $result ), 'Impossible dates should be rejected.' );

$definition = $validator->form_definition(
	array(
		'title' => 'Example',
		'config' => array(
			'fields' => array(
				array( 'key' => 'same key', 'label' => 'First' ),
				array( 'key' => 'same key', 'label' => 'Second' ),
			),
		),
	)
);
expect( is_wp_error( $definition ) && 'invalid_field_key' === $definition->code, 'Duplicate normalized field keys should be rejected.' );
$definition = $validator->form_definition(
	array(
		'title'  => 'Example',
		'config' => array(
			'fields' => array(
				array( 'key' => 'guest_email', 'label' => 'Guest email', 'type' => 'email', 'autocomplete' => 'email' ),
				array( 'key' => 'topics', 'type' => 'checkbox', 'autocomplete' => 'name' ),
				array( 'key' => 'details', 'label' => ' ', 'autocomplete' => 'invalid' ),
			),
		),
	)
);
$accessible_fields = $definition['config']['fields'];
expect( array( 'email', '', '' ) === array_column( $accessible_fields, 'autocomplete' ), 'Only known autocomplete purposes should be applied to supported controls.' );
expect( 'details' === $accessible_fields[2]['label'], 'An empty field label should fall back to the field key.' );
$definition = $validator->form_definition(
	array(
		'title'  => 'Example steps',
		'config' => array(
			'fields' => array(
				array( 'key' => 'guest_name', 'label' => 'Guest name', 'required' => true ),
				array( 'key' => 'page_break', 'type' => 'page_break', 'label' => '<b>Event</b>', 'required' => true ),
				array( 'key' => 'session', 'label' => 'Session', 'required' => true ),
			),
		),
	)
);
$step_fields = $definition['config']['fields'];
expect( array( 'key' => 'page_break', 'type' => 'page_break', 'label' => 'Event' ) === $step_fields[1], 'A page break carries only its key, type, and optional title.' );
$result = $validator->submission( $step_fields, array( 'guest_name' => 'Example Visitor', 'page_break' => 'ignored', 'session' => 'Morning' ) );
expect( array( 'guest_name' => 'Example Visitor', 'session' => 'Morning' ) === $result, 'All pages contribute answers and page breaks never contribute entry values.' );
$result = $validator->submission( $step_fields, array( 'session' => 'Morning' ) );
expect( is_wp_error( $result ) && array( 'guest_name' ) === array_keys( $result->data['fields'] ), 'Server validation still requires answers from earlier pages.' );
$result = $validator->submission( $step_fields, array( 'guest_name' => 'Example Visitor' ) );
expect( is_wp_error( $result ) && array( 'session' ) === array_keys( $result->data['fields'] ), 'A partial submission cannot bypass required fields on later pages.' );
$definition = $validator->form_definition( array( 'title' => 'Example' ) );
expect( false === $definition['config']['turnstile_enabled'], 'Turnstile should default off for form definitions without the setting.' );
$definition = $validator->form_definition( array( 'title' => 'Example', 'config' => array( 'turnstile_enabled' => true ) ) );
expect( true === $definition['config']['turnstile_enabled'], 'A form definition should preserve an explicitly enabled Turnstile setting.' );
$definition = $validator->form_definition( array( 'title' => 'Example', 'config' => array( 'turnstile_enabled' => 'false' ) ) );
expect( false === $definition['config']['turnstile_enabled'], 'Turnstile should be enabled only by a boolean true.' );

$tokens = new WP_EasyForms_Submission_Token();
$token = $tokens->create( 42 );
expect( $tokens->verify( 42, $token ), 'A current token should verify for its form.' );
expect( ! $tokens->verify( 43, $token ), 'A token must not verify for another form.' );
expect( ! $tokens->verify( 42, 'invalid' ), 'Malformed tokens should be rejected.' );

$notifications = new WP_EasyForms_Notification_Service( $conditions );
$form = array(
	'id' => 7,
	'title' => 'Request help',
	'config' => array(
		'fields' => array( array( 'key' => 'email', 'label' => 'Email' ), array( 'key' => 'department', 'label' => 'Department' ) ),
		'notifications' => array(
			array( 'enabled' => true, 'to' => 'it@example.com', 'from_email' => 'forms@example.com', 'from_name' => 'Example Forms', 'reply_to' => '{field:email}', 'subject' => '{form_title}', 'message' => "View entry: {entry_url}\n{all_fields}", 'conditional' => array( 'enabled' => true, 'action' => 'show', 'relation' => 'all', 'rules' => array( array( 'field' => 'department', 'operator' => 'equals', 'value' => 'it' ) ) ) ),
			array( 'enabled' => true, 'to' => '{field:email}', 'reply_to' => '', 'subject' => 'Unsafe', 'message' => '', 'conditional' => array( 'enabled' => false ) ),
		),
	),
);
$notifications->send( $form, 9, array( 'email' => 'alice@example.com', 'department' => 'it' ) );
expect( 1 === count( $GLOBALS['wef_test_mail'] ), 'Only a configured recipient should receive mail.' );
expect( array( 'it@example.com' ) === $GLOBALS['wef_test_mail'][0]['to'], 'Conditional route should use the fixed recipient.' );
expect( in_array( 'Reply-To: alice@example.com', $GLOBALS['wef_test_mail'][0]['headers'], true ), 'A validated reply-to merge tag should be supported.' );
expect( in_array( 'From: Example Forms <forms@example.com>', $GLOBALS['wef_test_mail'][0]['headers'], true ), 'A configured sender should be included in the mail headers.' );
expect( false !== strpos( $GLOBALS['wef_test_mail'][0]['message'], 'https://example.com/wp-admin/admin.php?page=tadl-easyforms-entries&entry_id=9' ), 'The entry URL merge tag should link to the protected admin entry.' );
expect( 1 === count( $GLOBALS['wef_test_actions'] ) && 'invalid_recipients' === $GLOBALS['wef_test_actions'][0][4], 'A recipient merge tag should be rejected.' );

$fallback_form = $form;
$fallback_form['config']['notifications'] = array(
	array( 'enabled' => true, 'to' => 'it@example.com', 'from_email' => '', 'from_name' => '', 'reply_to' => '', 'subject' => 'Fallback', 'message' => '', 'conditional' => array( 'enabled' => false ) ),
);
$notifications->send( $fallback_form, 10, array() );
expect( in_array( 'From: Example Site <admin@example.com>', $GLOBALS['wef_test_mail'][1]['headers'], true ), 'The administrator email should be the default sender.' );

$forms = new class() {
	public $form;
	public function find( $form_id ) {
		return $form_id === $this->form['id'] ? $this->form : null;
	}
	public function find_published( $form_id ) {
		return $this->find( $form_id );
	}
	public function save( $data, $form_id ) {
		$this->form = $data + array( 'id' => $form_id );
		return $form_id;
	}
};
$entries = new class() {
	public $saved = array();
	public function create( $form_id, $values ) {
		$this->saved[] = array( $form_id, $values );
		return count( $this->saved );
	}
};
$turnstile = new WP_EasyForms_Turnstile();
$controller = new WP_EasyForms_REST_Controller( $forms, $entries, $validator, $notifications, $tokens, $turnstile );
$forms->form = $fallback_form;
$forms->form['config']['fields'] = $fields;
$forms->form['config']['confirmation'] = array( 'type' => 'message', 'message' => 'Thank you', 'redirect' => '' );
$payload = array( 'token' => $tokens->create( $forms->form['id'] ), 'values' => array( 'department' => 'it' ) );
$make_request = static function ( $payload ) use ( $forms ) {
	return new class( $forms->form['id'], $payload ) extends ArrayObject {
		private $payload;
		public function __construct( $form_id, $payload ) {
			parent::__construct( array( 'id' => $form_id ) );
			$this->payload = $payload;
		}
		public function get_json_params() {
			return $this->payload;
		}
	};
};
$submit = static fn( $payload ) => $controller->submit( $make_request( $payload ) );

$GLOBALS['wef_test_mail'] = array();
$GLOBALS['wef_test_actions'] = array();
$result = $submit( $payload );
expect( ! is_wp_error( $result ) && $result['success'], 'An existing form without a Turnstile setting should still accept submissions.' );
expect( array() === $GLOBALS['wef_test_http_requests'], 'An unprotected form should make no Turnstile requests.' );
expect( 1 === count( $entries->saved ) && 1 === count( $GLOBALS['wef_test_mail'] ), 'An unprotected form should store and email the submission.' );

$GLOBALS['wef_test_options'][ WP_EasyForms_Turnstile::KEYS_OPTION ] = array( 'site_key' => 'test-widget-site-key' );
$enable_form = $forms->form;
$enable_form['config']['turnstile_enabled'] = true;
$result = $controller->save_form( $make_request( $enable_form ) );
expect( is_wp_error( $result ) && 'turnstile_not_configured' === $result->code && 400 === $result->data['status'], 'An administrator should get setup guidance when enabling Turnstile without a complete key pair.' );
expect( ! isset( $forms->form['config']['turnstile_enabled'] ), 'A failed enable attempt should preserve the existing form.' );

$forms->form['config']['turnstile_enabled'] = true;
$legacy_payload = $forms->form;
unset( $legacy_payload['config']['turnstile_enabled'] );
$result = $controller->save_form( $make_request( $legacy_payload ) );
expect( ! is_wp_error( $result ) && true === $forms->form['config']['turnstile_enabled'], 'An edit from an older client should preserve existing Turnstile protection.' );
$turnstile_payload = $payload + array( 'turnstile_token' => 'test-widget-response' );
$result = $submit( $turnstile_payload );
expect( is_wp_error( $result ) && 'turnstile_unavailable' === $result->code && 503 === $result->data['status'], 'A protected form with incomplete configuration should reject submissions.' );
expect( '' === $turnstile->site_key(), 'Incomplete configuration should not expose a widget site key.' );

$GLOBALS['wef_test_options'][ WP_EasyForms_Turnstile::KEYS_OPTION ]['secret_key'] = 'test-widget-secret';
expect( 'test-widget-site-key' === $turnstile->site_key(), 'A configured widget should expose its public site key.' );
$result = $submit( $turnstile_payload + array( 'website' => 'https://example.org/' ) );
expect( is_wp_error( $result ) && 'spam_detected' === $result->code, 'The honeypot should still be checked on protected forms.' );
$result = $submit( array_replace( $turnstile_payload, array( 'token' => 'invalid' ) ) );
expect( is_wp_error( $result ) && 'invalid_token' === $result->code, 'Turnstile should still require the signed form token.' );
$result = $submit( $payload + array( 'turnstile_enabled' => false ) );
expect( is_wp_error( $result ) && 'turnstile_failed' === $result->code && 403 === $result->data['status'], 'An enabled form should require a verification token.' );
$result = $submit( $payload + array( 'turnstile_token' => array( 'invalid' ) ) );
expect( is_wp_error( $result ) && 'turnstile_failed' === $result->code, 'A non-string verification token should be rejected locally.' );
$result = $submit( $payload + array( 'turnstile_token' => str_repeat( 'a', 2049 ) ) );
expect( is_wp_error( $result ) && 'turnstile_failed' === $result->code, 'An oversized verification token should be rejected locally.' );
$result = $submit( array_replace( $turnstile_payload, array( 'values' => array() ) ) );
expect( is_wp_error( $result ) && 'validation_failed' === $result->code, 'Field errors should be returned before verifying Turnstile.' );
expect( array() === $GLOBALS['wef_test_http_requests'], 'Missing configuration, bad tokens, and invalid fields should not use Siteverify.' );

$success = array( 'success' => true, 'hostname' => 'example.com', 'action' => 'easyforms' );
$rejections = array(
	'invalid or spent token' => array( 'success' => false, 'error-codes' => array( 'timeout-or-duplicate' ) ),
	'unexpected hostname'    => array_replace( $success, array( 'hostname' => 'example.org' ) ),
	'unexpected action'      => array_replace( $success, array( 'action' => 'another-form-handler' ) ),
);
foreach ( $rejections as $reason => $response_body ) {
	$GLOBALS['wef_test_http_response'] = array( 'response' => array( 'code' => 200 ), 'body' => json_encode( $response_body ) );
	$result = $submit( $turnstile_payload );
	expect( is_wp_error( $result ) && 'turnstile_failed' === $result->code && 403 === $result->data['status'], "Siteverify should be rejected for {$reason}." );
}

$outages = array(
	'transport failure' => new WP_Error( 'http_request_failed', 'Synthetic connection failure' ),
	'HTTP failure'      => array( 'response' => array( 'code' => 500 ), 'body' => json_encode( $success ) ),
	'malformed JSON'    => array( 'response' => array( 'code' => 200 ), 'body' => '<html>Unexpected response</html>' ),
	'internal error'    => array( 'response' => array( 'code' => 200 ), 'body' => json_encode( array( 'success' => false, 'error-codes' => array( 'internal-error' ) ) ) ),
);
foreach ( $outages as $reason => $response ) {
	$GLOBALS['wef_test_http_response'] = $response;
	$result = $submit( $turnstile_payload );
	expect( is_wp_error( $result ) && 'turnstile_unavailable' === $result->code && 503 === $result->data['status'], "Siteverify should be unavailable after {$reason}." );
}
expect( 1 === count( $entries->saved ) && 1 === count( $GLOBALS['wef_test_mail'] ) && 1 === count( $GLOBALS['wef_test_actions'] ), 'Rejected submissions should not store entries, send mail, or run the creation hook.' );

$GLOBALS['wef_test_http_response'] = array( 'response' => array( 'code' => 200 ), 'body' => json_encode( $success ) );
$result = $submit( $turnstile_payload );
expect( ! is_wp_error( $result ) && $result['success'] && 'Thank you' === $result['confirmation']['message'], 'A verified submission should return the normal confirmation.' );
expect( 2 === count( $entries->saved ) && 2 === count( $GLOBALS['wef_test_mail'] ) && 2 === count( $GLOBALS['wef_test_actions'] ), 'A verified submission should store the entry, send mail, and run the creation hook.' );
expect( array( $forms->form['id'], $payload['values'] ) === $entries->saved[1], 'The verification token should not be stored with submitted fields.' );
list( $verification_url, $verification_request ) = end( $GLOBALS['wef_test_http_requests'] );
expect( 'https://challenges.cloudflare.com/turnstile/v0/siteverify' === $verification_url, 'Verification should only contact the Cloudflare HTTPS endpoint.' );
expect(
	array( 'secret' => 'test-widget-secret', 'response' => 'test-widget-response' ) === $verification_request['body'],
	'Siteverify should receive only the secret and token, with no visitor IP or form answers.'
);

$forms->form['config']['turnstile_enabled'] = false;
$result = $controller->save_form( $make_request( $enable_form ) );
expect( ! is_wp_error( $result ) && true === $result['config']['turnstile_enabled'], 'A form can enable protection once a key pair is configured.' );

unset( $GLOBALS['wef_test_options'][ WP_EasyForms_Turnstile::KEYS_OPTION ] );
$result = $controller->save_form( $make_request( $enable_form ) );
expect( ! is_wp_error( $result ) && true === $result['config']['turnstile_enabled'], 'Editing a currently protected form should preserve protection when the keys are missing.' );
$enable_form['config']['turnstile_enabled'] = false;
$result = $controller->save_form( $make_request( $enable_form ) );
expect( ! is_wp_error( $result ) && false === $result['config']['turnstile_enabled'], 'An administrator should be able to turn off protection even when keys are missing.' );

foreach ( array( 'show', 'hide' ) as $action ) {
	foreach ( array(
		array(),
		array( array( 'field' => '', 'operator' => 'is_empty' ) ),
		array( array( 'field' => 'department', 'operator' => 'unknown' ) ),
		array( array( 'field' => 'department', 'operator' => 'equals', 'value' => 'it' ), array( 'field' => 'removed', 'operator' => 'not_empty' ) ),
	) as $rules ) {
		$broken = $form;
		$broken['config']['notifications'][0]['conditional'] = array( 'enabled' => true, 'action' => $action, 'rules' => $rules );
		$validation = $validator->form_definition( $broken );
		expect( is_wp_error( $validation ) && 'invalid_notification_condition' === $validation->code, 'Reject incomplete routes on save.' );
		$broken['config']['notifications'][1] = $fallback_form['config']['notifications'][0];
		$broken['config']['notifications'][1]['to'] = 'other@example.org';
		$GLOBALS['wef_test_mail'] = array();
		$notifications->send( $broken, 42, array( 'department' => 'it' ) );
		expect( array( array( 'other@example.org' ) ) === array_column( $GLOBALS['wef_test_mail'], 'to' ), 'Skip incomplete routes before applying either action and keep unconditional delivery.' );
	}
}
foreach ( array( 'is_empty' => true, 'not_empty' => false ) as $operator => $expected ) {
	$group = array( 'rules' => array( array( 'field' => 'topics', 'operator' => $operator ) ) );
	expect( $conditions->matches( $group, array( 'topics' => array() ) ) === $expected, 'An unchecked group is empty.' );
	expect( $conditions->matches( $group, array( 'topics' => array( '0' ) ) ) !== $expected, 'The zero value is a selection.' );
}
$source = $forms->form;
$removed = $source;
$removed['config']['fields'] = array();
$result = $controller->save_form( $make_request( $removed ) );
expect( ! is_wp_error( $result ) && in_array( 'department', $result['config']['retired_keys'], true ), 'Reserve removed keys.' );
$result = $controller->save_form( $make_request( $source ) );
expect( is_wp_error( $result ) && 'retired_field_key' === $result->code, 'Reject reuse of a retired key.' );

$csv = fopen( 'php://memory', 'w+b' );
$history = array(
	array( 'id' => 4, 'created_at' => '2026-01-04', 'field_labels' => array( 'new' => 'Topic' ), 'values' => array( 'new' => '=test' ) ),
	array( 'id' => 3, 'created_at' => '2026-01-03', 'field_labels' => array( 'topic' => 'Updated' ), 'values' => array( 'topic' => 'second' ) ),
	array( 'id' => 2, 'created_at' => '2026-01-02', 'field_labels' => array( 'topic' => 'Topic' ), 'values' => array( 'topic' => array( 'first', 'choice' ) ) ),
	array( 'id' => 1, 'created_at' => '2026-01-01', 'values' => array( 'topic' => 'legacy' ) ),
);
WP_EasyForms_CSV::write( $csv, array( array( 'key' => 'new', 'type' => 'text', 'label' => 'Topic' ) ), $history );
rewind( $csv );
expect( array( 'Entry ID', 'Submitted at', '[new] Topic', '[topic] Updated', '[topic] Topic', 'Legacy field [topic]' ) === fgetcsv( $csv, 0, ',', '"', '' ), 'Export distinct headings across edits.' );
foreach ( array( "'=test", 'second', 'first, choice', 'legacy' ) as $offset => $answer ) {
	$row = array_slice( fgetcsv( $csv, 0, ',', '"', '' ), 2 );
	expect( array( $offset => $answer ) === array_filter( $row ), 'Export each answer exactly once under its original heading.' );
}
fclose( $csv );
echo "OK ({$tests} assertions)\n";

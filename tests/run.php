<?php
/**
 * Dependency-free core behavior tests.
 *
 * Run with: php tests/run.php
 */

define( 'WP_EASYFORMS_TESTING', true );
define( 'ABSPATH', dirname( __DIR__ ) . '/' );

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
function esc_html__( $value ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function wp_list_pluck( $list, $key ) { return array_map( static function ( $item ) use ( $key ) { return $item[ $key ]; }, $list ); }
function absint( $value ) { return abs( (int) $value ); }
function wp_salt() { return 'unit-test-only-salt'; }
function wp_specialchars_decode( $value ) { return html_entity_decode( $value, ENT_QUOTES ); }
function get_bloginfo() { return 'Example Site'; }
function get_option( $name ) { return 'admin_email' === $name ? 'admin@example.com' : ''; }
function admin_url( $path = '' ) { return 'https://example.com/wp-admin/' . ltrim( $path, '/' ); }

$GLOBALS['wef_test_mail'] = array();
$GLOBALS['wef_test_actions'] = array();
function wp_mail( $to, $subject, $message, $headers ) {
	$GLOBALS['wef_test_mail'][] = compact( 'to', 'subject', 'message', 'headers' );
	return true;
}
function do_action( ...$arguments ) { $GLOBALS['wef_test_actions'][] = $arguments; }

require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-condition-evaluator.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-validator.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-submission-token.php';
require_once dirname( __DIR__ ) . '/includes/class-wp-easyforms-notification-service.php';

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
expect( false !== strpos( $GLOBALS['wef_test_mail'][0]['message'], 'https://example.com/wp-admin/admin.php?page=wp-easyforms-entries&entry_id=9' ), 'The entry URL merge tag should link to the protected admin entry.' );
expect( 1 === count( $GLOBALS['wef_test_actions'] ) && 'invalid_recipients' === $GLOBALS['wef_test_actions'][0][4], 'A recipient merge tag should be rejected.' );

$fallback_form = $form;
$fallback_form['config']['notifications'] = array(
	array( 'enabled' => true, 'to' => 'it@example.com', 'from_email' => '', 'from_name' => '', 'reply_to' => '', 'subject' => 'Fallback', 'message' => '', 'conditional' => array( 'enabled' => false ) ),
);
$notifications->send( $fallback_form, 10, array() );
expect( in_array( 'From: Example Site <admin@example.com>', $GLOBALS['wef_test_mail'][1]['headers'], true ), 'The administrator email should be the default sender.' );

echo "OK ({$tests} assertions)\n";

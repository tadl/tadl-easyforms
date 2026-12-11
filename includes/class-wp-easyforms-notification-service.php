<?php
/**
 * Conditional email notification delivery.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Notification_Service {
	/** @var WP_EasyForms_Condition_Evaluator */
	private $conditions;

	/**
	 * Constructor.
	 *
	 * @param WP_EasyForms_Condition_Evaluator $conditions Condition evaluator.
	 */
	public function __construct( $conditions ) {
		$this->conditions = $conditions;
	}

	/**
	 * Send every matching notification.
	 *
	 * Delivery failures do not discard an already-stored entry. Callers can use
	 * the wp_easyforms_notification_failed action to report them.
	 *
	 * @param array<string,mixed> $form Form definition.
	 * @param int                 $entry_id Entry ID.
	 * @param array<string,mixed> $values Sanitized values.
	 * @return void
	 */
	public function send( $form, $entry_id, $values ) {
		$notifications = isset( $form['config']['notifications'] ) ? $form['config']['notifications'] : array();
		foreach ( $notifications as $notification ) {
			if ( empty( $notification['enabled'] ) ) {
				continue;
			}
			if ( ! WP_EasyForms_Condition_Evaluator::valid_route( $notification, $form['config']['fields'] ) ) {
				do_action( 'wp_easyforms_notification_failed', $form['id'], $entry_id, $notification, 'invalid_condition' );
				continue;
			}
			if ( ! empty( $notification['conditional']['enabled'] ) ) {
				$matched = $this->conditions->matches( $notification['conditional'], $values );
				$send    = 'hide' === ( $notification['conditional']['action'] ?? 'show' ) ? ! $matched : $matched;
				if ( ! $send ) {
					continue;
				}
			}

			// Visitor-controlled recipient merge tags would create an email relay.
			$recipients = $this->recipients( $notification['to'] );
			if ( empty( $recipients ) ) {
				do_action( 'wp_easyforms_notification_failed', $form['id'], $entry_id, $notification, 'invalid_recipients' );
				continue;
			}

			$subject = $this->single_line( $this->merge( $notification['subject'], $form, $entry_id, $values ) );
			$message = $this->merge( $notification['message'], $form, $entry_id, $values );
			$headers = array( 'Content-Type: text/plain; charset=UTF-8' );
			$from    = isset( $notification['from_email'] ) ? sanitize_email( $notification['from_email'] ) : '';
			$from    = is_email( $from ) ? $from : sanitize_email( get_option( 'admin_email' ) );
			if ( is_email( $from ) ) {
				$from_name = $this->sender_name( ! empty( $notification['from_name'] ) ? $notification['from_name'] : get_bloginfo( 'name' ) );
				$headers[] = $from_name ? 'From: ' . $from_name . ' <' . $from . '>' : 'From: ' . $from;
			}
			$reply = $this->recipients( $this->merge( $notification['reply_to'], $form, $entry_id, $values ) );
			if ( $reply ) {
				$headers[] = 'Reply-To: ' . $reply[0];
			}

			$sent = wp_mail( $recipients, $subject, $message, $headers );
			if ( ! $sent ) {
				do_action( 'wp_easyforms_notification_failed', $form['id'], $entry_id, $notification, 'wp_mail_failed' );
			}
		}
	}

	/** @return array<int,string> */
	private function recipients( $value ) {
		$emails = preg_split( '/[,;\s]+/', $this->single_line( $value ), -1, PREG_SPLIT_NO_EMPTY );
		$emails = array_map( 'sanitize_email', $emails ? $emails : array() );
		return array_values( array_unique( array_filter( $emails, 'is_email' ) ) );
	}

	/** @return string */
	private function single_line( $value ) {
		return trim( str_replace( array( "\r", "\n" ), ' ', (string) $value ) );
	}

	/** @return string */
	private function sender_name( $value ) {
		$name = sanitize_text_field( $this->single_line( $value ) );
		return trim( str_replace( array( '<', '>', '"', ',' ), '', $name ) );
	}

	/** @return string */
	private function merge( $template, $form, $entry_id, $values ) {
		$template = (string) $template;
		$fields   = isset( $form['config']['fields'] ) ? $form['config']['fields'] : array();
		$labels   = array();
		foreach ( $fields as $field ) {
			$labels[ $field['key'] ] = $field['label'];
		}

		$lines = array();
		foreach ( $values as $key => $value ) {
			$display = is_array( $value ) ? implode( ', ', $value ) : $value;
			$lines[] = ( isset( $labels[ $key ] ) ? $labels[ $key ] : $key ) . ': ' . $display;
		}

		$replacements = array(
			'{all_fields}' => implode( "\n", $lines ),
			'{entry_id}'   => (string) $entry_id,
			'{entry_url}'  => admin_url( 'admin.php?page=tadl-easyforms-entries&entry_id=' . absint( $entry_id ) ),
			'{form_id}'    => (string) $form['id'],
			'{form_title}' => $form['title'],
			'{site_name}'  => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);

		foreach ( $values as $key => $value ) {
			$replacements[ '{field:' . $key . '}' ] = is_array( $value ) ? implode( ', ', $value ) : $value;
		}

		return strtr( $template, $replacements );
	}
}

<?php
/**
 * WordPress personal-data integration.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Privacy {
	/** @var WP_EasyForms_Form_Repository */
	private $forms;

	/** @var WP_EasyForms_Entry_Repository */
	private $entries;

	/** Constructor. */
	public function __construct( $forms, $entries ) {
		$this->forms   = $forms;
		$this->entries = $entries;
	}

	/** @return void */
	public function register_hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
	}

	/** @return array<string,mixed> */
	public function register_exporter( $exporters ) {
		$exporters['wp-easyforms'] = array(
			'exporter_friendly_name' => esc_html__( 'WP EasyForms entries', 'wp-easyforms' ),
			'callback'               => array( $this, 'export_personal_data' ),
		);
		return $exporters;
	}

	/** @return array<string,mixed> */
	public function register_eraser( $erasers ) {
		$erasers['wp-easyforms'] = array(
			'eraser_friendly_name' => esc_html__( 'WP EasyForms entries', 'wp-easyforms' ),
			'callback'             => array( $this, 'erase_personal_data' ),
		);
		return $erasers;
	}

	/** @return array<string,mixed> */
	public function export_personal_data( $email_address, $page = 1 ) {
		$email = sanitize_email( $email_address );
		if ( ! is_email( $email ) ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}
		$result = $this->entries->find_by_value( $email, $page );
		$data   = array();
		foreach ( $result['items'] as $entry ) {
			$form = $this->forms->find( $entry['form_id'] );
			$item = array(
				array(
					'name'  => esc_html__( 'Form', 'wp-easyforms' ),
					'value' => $form ? $form['title'] : (string) $entry['form_id'],
				),
				array(
					'name'  => esc_html__( 'Submitted at', 'wp-easyforms' ),
					'value' => $entry['created_at'] . ' UTC',
				),
			);
			foreach ( $entry['values'] as $key => $value ) {
				$item[] = array(
					'name'  => $form ? $this->field_label( $form, $key ) : $key,
					'value' => is_array( $value ) ? implode( ', ', $value ) : $value,
				);
			}
			$data[] = array(
				'group_id'    => 'wp-easyforms',
				'group_label' => esc_html__( 'Form submissions', 'wp-easyforms' ),
				'item_id'     => 'entry-' . $entry['id'],
				'data'        => $item,
			);
		}

		return array(
			'data' => $data,
			'done' => $result['done'],
		);
	}

	/** @return array<string,mixed> */
	public function erase_personal_data( $email_address, $page = 1 ) {
		unset( $page );
		$email = sanitize_email( $email_address );
		if ( ! is_email( $email ) ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}
		$result  = $this->entries->find_by_value( $email, 1 );
		$removed = false;
		foreach ( $result['items'] as $entry ) {
			$removed = $this->entries->delete( $entry['id'] ) || $removed;
		}

		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => array(),
			// Deleting shifts the next match into the first page.
			'done'           => count( $result['items'] ) < 100,
		);
	}

	/** @return string */
	private function field_label( $form, $key ) {
		foreach ( $form['config']['fields'] as $field ) {
			if ( $key === $field['key'] ) {
				return $field['label'];
			}
		}
		return $key;
	}
}

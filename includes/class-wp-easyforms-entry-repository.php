<?php
/**
 * Submission entry persistence.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Entry_Repository {
	/**
	 * Store a form entry.
	 *
	 * @param int                 $form_id Form ID.
	 * @param array<string,mixed> $values Sanitized values.
	 * @return int|WP_Error
	 */
	public function create( $form_id, $values ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			$this->table_name(),
			array(
				'form_id'     => absint( $form_id ),
				'status'      => 'unread',
				'values_json' => wp_json_encode( $values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'user_id'     => get_current_user_id() ? get_current_user_id() : null,
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'entry_storage_failed', esc_html__( 'The submission could not be stored.', 'wp-easyforms' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * List entries for a form.
	 *
	 * @param int $form_id Form ID.
	 * @param int $page Page number.
	 * @param int $per_page Page size.
	 * @return array<string,mixed>
	 */
	public function list_for_form( $form_id, $page = 1, $per_page = 50 ) {
		global $wpdb;

		$page     = max( 1, absint( $page ) );
		$per_page = min( 100, max( 1, absint( $per_page ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		$table    = $this->table_name();
		$total    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE form_id = %d", $form_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, form_id, status, values_json, user_id, created_at FROM {$table} WHERE form_id = %d ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$form_id,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		foreach ( $rows as &$row ) {
			$values         = json_decode( $row['values_json'], true );
			$row['id']      = (int) $row['id'];
			$row['form_id'] = (int) $row['form_id'];
			$row['values']  = is_array( $values ) ? $values : array();
			unset( $row['values_json'] );
		}

		return array(
			'items' => $rows,
			'total' => $total,
			'page'  => $page,
		);
	}

	/**
	 * Find one entry by ID.
	 *
	 * @param int $entry_id Entry ID.
	 * @return array<string,mixed>|null
	 */
	public function find( $entry_id ) {
		global $wpdb;

		$table = $this->table_name();
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, form_id, status, values_json, user_id, created_at FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				absint( $entry_id )
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		$values         = json_decode( $row['values_json'], true );
		$row['id']      = (int) $row['id'];
		$row['form_id'] = (int) $row['form_id'];
		$row['user_id'] = null === $row['user_id'] ? null : (int) $row['user_id'];
		$row['values']  = is_array( $values ) ? $values : array();
		unset( $row['values_json'] );

		return $row;
	}

	/**
	 * Delete one entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @return bool
	 */
	public function delete( $entry_id ) {
		global $wpdb;

		return false !== $wpdb->delete( $this->table_name(), array( 'id' => absint( $entry_id ) ), array( '%d' ) );
	}

	/**
	 * Find entries containing an exact JSON string value for privacy requests.
	 *
	 * @param string $value Value to find.
	 * @param int    $page Page number.
	 * @param int    $per_page Page size.
	 * @return array<string,mixed>
	 */
	public function find_by_value( $value, $page = 1, $per_page = 100 ) {
		global $wpdb;

		$page     = max( 1, absint( $page ) );
		$per_page = min( 100, max( 1, absint( $per_page ) ) );
		$offset   = ( $page - 1 ) * $per_page;
		$table    = $this->table_name();
		$needle   = '%' . $wpdb->esc_like( wp_json_encode( (string) $value ) ) . '%';
		$total    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE values_json LIKE %s", $needle ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows     = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, form_id, values_json, created_at FROM {$table} WHERE values_json LIKE %s ORDER BY id ASC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$needle,
				$per_page,
				$offset
			),
			ARRAY_A
		);

		foreach ( $rows as &$row ) {
			$decoded        = json_decode( $row['values_json'], true );
			$row['id']      = (int) $row['id'];
			$row['form_id'] = (int) $row['form_id'];
			$row['values']  = is_array( $decoded ) ? $decoded : array();
			unset( $row['values_json'] );
		}

		return array(
			'items' => $rows,
			'total' => $total,
			'done'  => $offset + count( $rows ) >= $total,
		);
	}

	/**
	 * Get the prefixed table name.
	 *
	 * @return string
	 */
	private function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'easyforms_entries';
	}
}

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
	 * @param array<string,string> $labels Answer labels from the submitted form revision.
	 * @return int|WP_Error
	 */
	public function create( $form_id, $values, $labels = array() ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			$this->table_name(),
			array(
				'form_id'           => absint( $form_id ),
				'status'            => 'unread',
				'values_json'       => wp_json_encode( $values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'field_labels_json' => wp_json_encode( $labels, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				'user_id'           => get_current_user_id() ? get_current_user_id() : null,
				'created_at'        => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s' )
		);

		if ( false === $inserted ) {
			return new WP_Error( 'entry_storage_failed', esc_html__( 'The submission could not be stored.', 'wp-easyforms' ) );
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * List entries for a form.
	 *
	 * @param int                  $form_id Form ID.
	 * @param int                  $page Page number.
	 * @param int                  $per_page Page size.
	 * @param array<string,string> $filters Answer search and UTC date bounds.
	 * @return array<string,mixed>|WP_Error
	 */
	public function list_for_form( $form_id, $page = 1, $per_page = 50, $filters = array() ) {
		list( $where, $parameters ) = $this->where_for_form( $form_id, $filters );

		$page     = max( 1, absint( $page ) );
		$per_page = min( 100, max( 1, absint( $per_page ) ) );
		$items    = array();
		try {
			$total = (int) $this->entry_query( "SELECT COUNT(*) FROM %i WHERE {$where}", $parameters, true );
			// Avoid an overflow and an extra database query for an out-of-range page.
			if ( $page <= (int) ceil( $total / $per_page ) ) {
				$items = $this->select_entries( $where, $parameters, $per_page, ( $page - 1 ) * $per_page );
			}
		} catch ( RuntimeException $error ) {
			return new WP_Error( 'entry_read_failed', $error->getMessage(), array( 'status' => 500 ) );
		}

		return array(
			'items' => $items,
			'total' => $total,
			'page'  => $page,
		);
	}

	/**
	 * Stream matching entries, excluding entries created since export began.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string,string> $filters Answer search and UTC date bounds.
	 * @return Generator<int,array<string,mixed>>
	 */
	public function export_rows( $form_id, $filters ) {
		list( $where, $parameters ) = $this->where_for_form( $form_id, $filters );

		$max_id       = (int) $this->entry_query( 'SELECT MAX(id) FROM %i WHERE form_id = %d', array( $form_id ), true );
		$where       .= ' AND id <= %d';
		$parameters[] = $max_id;
		$batch_size   = 100;
		$cursor       = null;

		do {
			if ( null === $cursor ) {
				$rows = $this->select_entries( $where, $parameters, $batch_size );
			} else {
				$rows = $this->select_entries(
					$where . ' AND (created_at < %s OR (created_at = %s AND id < %d))',
					array_merge( $parameters, array( $cursor['created_at'], $cursor['created_at'], $cursor['id'] ) ),
					$batch_size
				);
			}
			foreach ( $rows as $row ) {
				yield $row;
				$cursor = $row;
			}
		} while ( count( $rows ) === $batch_size );
	}

	/**
	 * Build shared filter clauses from already normalized values.
	 *
	 * @param int                  $form_id Form ID.
	 * @param array<string,string> $filters Answer search and UTC date bounds.
	 * @return array{string,list<int|string>}
	 */
	private function where_for_form( $form_id, $filters ) {
		$where      = 'form_id = %d';
		$parameters = array( $form_id );
		if ( '' !== ( $filters['search'] ?? '' ) ) {
			$where       .= ' AND values_json REGEXP %s';
			$parameters[] = $this->answer_pattern( $filters['search'] );
		}
		if ( isset( $filters['from_utc'] ) ) {
			$where       .= ' AND created_at >= %s';
			$parameters[] = $filters['from_utc'];
		}
		if ( isset( $filters['before_utc'] ) ) {
			$where       .= ' AND created_at < %s';
			$parameters[] = $filters['before_utc'];
		}
		return array( $where, $parameters );
	}

	/**
	 * Match a literal within a complete JSON string value, including checkbox choices.
	 *
	 * Entry storage uses compact JSON. A quoted key is followed by a colon, so it
	 * cannot match the value delimiters. Keep escaped characters in the string intact.
	 *
	 * @param string $search Literal search text.
	 * @return string
	 */
	private function answer_pattern( $search ) {
		$encoded = wp_json_encode( $search, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$literal = addcslashes( substr( $encoded, 1, -1 ), '\.^$|()[]{}*+?' );
		$plain   = '[^"\\\\]*';
		$escape  = '(\\\\.' . $plain . ')';
		// Group escapes to keep long, multiline answers within SQLite's PCRE stack limit.
		$characters = $plain . '(' . $escape . '{16})*' . $escape . '{0,15}';
		return '(\[|:|,)"' . $characters . $literal . $characters . '"(\]|\}|,)';
	}

	/**
	 * Fetch a bounded, ordered set of entries.
	 *
	 * @param string           $where Fixed clauses with parameter placeholders.
	 * @param list<int|string> $parameters Prepared filter values.
	 * @param int              $limit Row limit.
	 * @param int              $offset Row offset.
	 * @return list<array<string,mixed>>
	 */
	private function select_entries( $where, $parameters, $limit, $offset = 0 ) {
		$rows = $this->entry_query(
			"SELECT id, form_id, status, values_json, field_labels_json, user_id, created_at FROM %i WHERE {$where} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d",
			array_merge( $parameters, array( $limit, $offset ) )
		);

		foreach ( $rows as &$row ) {
			$values              = json_decode( $row['values_json'], true );
			$row['id']           = (int) $row['id'];
			$row['form_id']      = (int) $row['form_id'];
			$row['values']       = is_array( $values ) ? $values : array();
			$row['field_labels'] = json_decode( $row['field_labels_json'] ?? '', true ) ?? array();
			unset( $row['values_json'], $row['field_labels_json'] );
		}

		return $rows;
	}

	/**
	 * Run a prepared read without logging queries that can contain personal data.
	 *
	 * @param string           $sql Query assembled from fixed clauses with placeholders.
	 * @param list<int|string> $parameters Query parameters following the table name.
	 * @param bool             $scalar Whether to select a single value.
	 * @return mixed
	 * @throws RuntimeException If the database cannot perform the read.
	 */
	private function entry_query( $sql, $parameters, $scalar = false ) {
		global $wpdb;

		$suppressed = $wpdb->suppress_errors();
		try {
			$query  = $wpdb->prepare( $sql, array_merge( array( $this->table_name() ), $parameters ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed clauses with prepared values.
			$result = $scalar ? $wpdb->get_var( $query ) : $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
			if ( '' !== $wpdb->last_error ) {
				throw new RuntimeException( __( 'EasyForms could not read the requested entries.', 'wp-easyforms' ) );
			}
			return $result;
		} finally {
			$wpdb->suppress_errors( $suppressed );
		}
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
				"SELECT id, form_id, status, values_json, field_labels_json, user_id, created_at FROM {$table} WHERE id = %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				absint( $entry_id )
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		$values              = json_decode( $row['values_json'], true );
		$row['id']           = (int) $row['id'];
		$row['form_id']      = (int) $row['form_id'];
		$row['user_id']      = null === $row['user_id'] ? null : (int) $row['user_id'];
		$row['values']       = is_array( $values ) ? $values : array();
		$row['field_labels'] = json_decode( $row['field_labels_json'] ?? '', true ) ?? array();
		unset( $row['values_json'], $row['field_labels_json'] );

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
	 * Get the prefixed table name.
	 *
	 * @return string
	 */
	private function table_name() {
		global $wpdb;

		return $wpdb->prefix . 'easyforms_entries';
	}
}

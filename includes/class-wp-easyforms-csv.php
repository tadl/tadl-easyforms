<?php
/**
 * Export answers with the field names that were in effect at submission.
 *
 * @package WP_EasyForms
 */

defined( 'ABSPATH' ) || exit;

final class WP_EasyForms_CSV {
	/** Older entries have no label snapshot. The current form may have reused their keys. */
	public static function answer_label( $entry, $key ) {
		/* translators: %s: stored field key. */
		return $entry['field_labels'][ $key ] ?? sprintf( __( 'Legacy field [%s]', 'wp-easyforms' ), $key );
	}

	/**
	 * Discover columns while reading the DB once. A private temporary stream
	 * holds sparse rows until the final set of headings is known.
	 *
	 * @param resource $output Destination stream.
	 * @param array    $fields Current form fields.
	 * @param iterable $entries Filtered submissions, in export order.
	 */
	public static function write( $output, $fields, $entries ) {
		$rows = fopen( 'php://temp', 'w+b' );
		if ( ! $rows ) {
			throw new RuntimeException( __( 'Unable to create export.', 'wp-easyforms' ) );
		}
		try {
			$columns = array();
			$headers = array( 'Entry ID', 'Submitted at' );
			foreach ( $fields as $field ) {
				if ( 'page_break' !== $field['type'] ) {
					self::column( $columns, $headers, $field['key'], $field['label'] );
				}
			}
			foreach ( $entries as $entry ) {
				$row = array( $entry['id'], $entry['created_at'] );
				foreach ( $entry['values'] as $key => $value ) {
					$index         = self::column( $columns, $headers, $key, $entry['field_labels'][ $key ] ?? null );
					$row[ $index ] = is_array( $value ) ? implode( ', ', $value ) : $value;
				}
				$line = wp_json_encode( $row );
				if ( false === $line || strlen( $line ) + 1 !== fwrite( $rows, $line . "\n" ) ) {
					throw new RuntimeException( __( 'Unable to create export.', 'wp-easyforms' ) );
				}
			}
			if ( ! rewind( $rows ) ) {
				throw new RuntimeException( __( 'Unable to read export.', 'wp-easyforms' ) );
			}
			self::write_row( $output, $headers );
			$blank = array_fill( 0, count( $headers ), '' );
			while ( ! feof( $rows ) ) {
				$line = fgets( $rows );
				if ( false === $line ) {
					break;
				}
				$row = json_decode( $line, true );
				if ( ! is_array( $row ) ) {
					throw new RuntimeException( __( 'Unable to read export.', 'wp-easyforms' ) );
				}
				self::write_row( $output, array_replace( $blank, $row ) );
			}
			if ( ! feof( $rows ) ) {
				throw new RuntimeException( __( 'Unable to read export.', 'wp-easyforms' ) );
			}
		} finally {
			fclose( $rows );
		}
	}

	private static function column( &$columns, &$headers, $key, $label ) {
		$id = wp_json_encode( array( (string) $key, $label ) );
		if ( ! isset( $columns[ $id ] ) ) {
			$columns[ $id ] = count( $headers );
			$headers[]      = null === $label ? self::answer_label( array(), $key ) : sprintf( '[%s] %s', $key, $label );
		}
		return $columns[ $id ];
	}

	private static function write_row( $output, $row ) {
		$safe = array_map(
			static function ( $value ) {
				$value = (string) $value;
				return preg_match( '/^[=+\-@\t\r\n＝＋－＠]/u', $value ) ? "'" . $value : $value;
			},
			$row
		);
		if ( false === fputcsv( $output, $safe, ',', '"', '' ) ) {
			throw new RuntimeException( __( 'Unable to create export.', 'wp-easyforms' ) );
		}
	}
}

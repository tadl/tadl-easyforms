<?php
/**
 * Shared conditional logic evaluator.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_EASYFORMS_TESTING' ) ) {
	exit;
}

final class WP_EasyForms_Condition_Evaluator {
	const OPERATORS = array( 'equals', 'not_equals', 'contains', 'not_contains', 'greater_than', 'less_than', 'is_empty', 'not_empty' );

	/** Validate the whole route before applying either the send or suppress action. */
	public static function valid_route( $notification, $fields ) {
		$group = $notification['conditional'] ?? array();
		if ( ! is_array( $group ) ) {
			return false;
		}
		if ( empty( $group['enabled'] ) ) {
			return true;
		}
		if ( empty( $group['rules'] ) || ! is_array( $group['rules'] ) || count( $group['rules'] ) > 50
			|| ! in_array( $group['action'] ?? 'show', array( 'show', 'hide' ), true )
			|| ! in_array( $group['relation'] ?? 'all', array( 'all', 'any' ), true ) ) {
			return false;
		}

		$keys = array();
		foreach ( $fields as $field ) {
			if ( 'page_break' !== ( $field['type'] ?? '' ) ) {
				$keys[ $field['key'] ] = true;
			}
		}
		foreach ( $group['rules'] as $rule ) {
			if ( ! is_string( $rule['field'] ?? null ) || ! isset( $keys[ $rule['field'] ] )
				|| ! in_array( $rule['operator'] ?? '', self::OPERATORS, true )
				|| ! is_scalar( $rule['value'] ?? '' ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Determine whether a condition group matches submitted values.
	 *
	 * @param array<string,mixed> $group Condition group.
	 * @param array<string,mixed> $values Submitted values.
	 * @return bool
	 */
	public function matches( $group, $values ) {
		$rules = isset( $group['rules'] ) && is_array( $group['rules'] ) ? $group['rules'] : array();
		if ( empty( $rules ) ) {
			return true;
		}

		$relation = isset( $group['relation'] ) && 'any' === $group['relation'] ? 'any' : 'all';
		$matches  = array();

		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) || '' === ( $rule['field'] ?? '' ) ) {
				continue;
			}

			$actual    = isset( $values[ $rule['field'] ] ) ? $values[ $rule['field'] ] : '';
			$expected  = isset( $rule['value'] ) ? $rule['value'] : '';
			$operator  = isset( $rule['operator'] ) ? $rule['operator'] : 'equals';
			$matches[] = $this->compare( $actual, $operator, $expected );
		}

		if ( empty( $matches ) ) {
			return true;
		}

		return 'any' === $relation ? in_array( true, $matches, true ) : ! in_array( false, $matches, true );
	}

	/**
	 * Compare a submitted value with one condition.
	 *
	 * @param mixed  $actual Actual value.
	 * @param string $operator Operator name.
	 * @param mixed  $expected Expected value.
	 * @return bool
	 */
	private function compare( $actual, $operator, $expected ) {
		$actual_values = is_array( $actual ) ? array_map( 'strval', $actual ) : array( (string) $actual );
		$expected      = (string) $expected;
		$is_empty      = ! $actual_values || ( 1 === count( $actual_values ) && '' === trim( $actual_values[0] ) );

		switch ( $operator ) {
			case 'not_equals':
				return ! in_array( $expected, $actual_values, true );
			case 'contains':
				foreach ( $actual_values as $value ) {
					if ( false !== stripos( $value, $expected ) ) {
						return true;
					}
				}
				return false;
			case 'not_contains':
				return ! $this->compare( $actual, 'contains', $expected );
			case 'greater_than':
				return is_numeric( $actual_values[0] ?? null ) && is_numeric( $expected ) && (float) $actual_values[0] > (float) $expected;
			case 'less_than':
				return is_numeric( $actual_values[0] ?? null ) && is_numeric( $expected ) && (float) $actual_values[0] < (float) $expected;
			case 'is_empty':
				return $is_empty;
			case 'not_empty':
				return ! $is_empty;
			case 'equals':
			default:
				return in_array( $expected, $actual_values, true );
		}
	}
}

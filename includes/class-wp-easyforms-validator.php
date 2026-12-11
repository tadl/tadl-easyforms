<?php
/**
 * Form definition and submission validation.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) && ! defined( 'WP_EASYFORMS_TESTING' ) ) {
	exit;
}

final class WP_EasyForms_Validator {
	const FIELD_TYPES         = array( 'text', 'email', 'textarea', 'select', 'radio', 'checkbox', 'number', 'tel', 'url', 'date', 'hidden', 'page_break' );
	const AUTOCOMPLETE_FIELDS = array( 'text', 'email', 'textarea', 'select', 'number', 'tel', 'url', 'date' );

	/** @return array<string,string> Browser autocomplete purposes available to form editors. */
	public static function autocomplete_purposes() {
		return array(
			'name'               => __( 'Full name', 'wp-easyforms' ),
			'honorific-prefix'   => __( 'Name prefix', 'wp-easyforms' ),
			'given-name'         => __( 'First name', 'wp-easyforms' ),
			'additional-name'    => __( 'Middle name', 'wp-easyforms' ),
			'family-name'        => __( 'Last name', 'wp-easyforms' ),
			'honorific-suffix'   => __( 'Name suffix', 'wp-easyforms' ),
			'nickname'           => __( 'Nickname', 'wp-easyforms' ),
			'email'              => __( 'Email address', 'wp-easyforms' ),
			'tel'                => __( 'Telephone number', 'wp-easyforms' ),
			'tel-country-code'   => __( 'Telephone country code', 'wp-easyforms' ),
			'tel-national'       => __( 'Telephone number without country code', 'wp-easyforms' ),
			'tel-area-code'      => __( 'Telephone area code', 'wp-easyforms' ),
			'tel-local'          => __( 'Local telephone number', 'wp-easyforms' ),
			'tel-local-prefix'   => __( 'Local telephone prefix', 'wp-easyforms' ),
			'tel-local-suffix'   => __( 'Local telephone suffix', 'wp-easyforms' ),
			'tel-extension'      => __( 'Telephone extension', 'wp-easyforms' ),
			'impp'               => __( 'Instant messaging address', 'wp-easyforms' ),
			'organization'       => __( 'Organization', 'wp-easyforms' ),
			'organization-title' => __( 'Job title', 'wp-easyforms' ),
			'street-address'     => __( 'Full street address', 'wp-easyforms' ),
			'address-line1'      => __( 'Street address line 1', 'wp-easyforms' ),
			'address-line2'      => __( 'Street address line 2', 'wp-easyforms' ),
			'address-line3'      => __( 'Street address line 3', 'wp-easyforms' ),
			'address-level1'     => __( 'State or province', 'wp-easyforms' ),
			'address-level2'     => __( 'City or town', 'wp-easyforms' ),
			'address-level3'     => __( 'Locality', 'wp-easyforms' ),
			'address-level4'     => __( 'Sublocality', 'wp-easyforms' ),
			'country'            => __( 'Country code', 'wp-easyforms' ),
			'country-name'       => __( 'Country name', 'wp-easyforms' ),
			'postal-code'        => __( 'Postal code', 'wp-easyforms' ),
			'bday'               => __( 'Date of birth', 'wp-easyforms' ),
			'bday-day'           => __( 'Birth day', 'wp-easyforms' ),
			'bday-month'         => __( 'Birth month', 'wp-easyforms' ),
			'bday-year'          => __( 'Birth year', 'wp-easyforms' ),
			'language'           => __( 'Preferred language', 'wp-easyforms' ),
			'sex'                => __( 'Gender identity', 'wp-easyforms' ),
			'username'           => __( 'Username', 'wp-easyforms' ),
			'url'                => __( 'Website address', 'wp-easyforms' ),
			'photo'              => __( 'Photograph URL', 'wp-easyforms' ),
		);
	}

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
	 * Normalize an admin-supplied form definition.
	 *
	 * @param array<string,mixed> $input Raw definition.
	 * @return array<string,mixed>|WP_Error
	 */
	public function form_definition( $input ) {
		$title  = isset( $input['title'] ) ? sanitize_text_field( $input['title'] ) : '';
		$status = isset( $input['status'] ) && 'draft' === $input['status'] ? 'draft' : 'publish';
		$config = isset( $input['config'] ) && is_array( $input['config'] ) ? $input['config'] : array();

		if ( '' === $title ) {
			return new WP_Error( 'invalid_title', esc_html__( 'Give the form a title.', 'wp-easyforms' ) );
		}

		$fields     = array();
		$seen_keys  = array();
		$purposes   = self::autocomplete_purposes();
		$raw_fields = isset( $config['fields'] ) && is_array( $config['fields'] ) ? $config['fields'] : array();
		if ( count( $raw_fields ) > 200 ) {
			return new WP_Error( 'too_many_fields', esc_html__( 'A form cannot contain more than 200 fields.', 'wp-easyforms' ) );
		}
		foreach ( $raw_fields as $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}

			$key = isset( $field['key'] ) ? sanitize_key( $field['key'] ) : '';
			if ( '' === $key || isset( $seen_keys[ $key ] ) ) {
				return new WP_Error( 'invalid_field_key', esc_html__( 'Every field needs a unique key.', 'wp-easyforms' ) );
			}
			$seen_keys[ $key ] = true;

			$type  = isset( $field['type'] ) && in_array( $field['type'], self::FIELD_TYPES, true ) ? $field['type'] : 'text';
			$label = sanitize_text_field( $field['label'] ?? '' );
			if ( 'page_break' === $type ) {
				$fields[] = array(
					'key'   => $key,
					'type'  => $type,
					'label' => $label,
				);
				continue;
			}

			$autocomplete = sanitize_key( $field['autocomplete'] ?? '' );
			$fields[]     = array(
				'key'          => $key,
				'type'         => $type,
				'label'        => '' !== $label ? $label : $key,
				'description'  => sanitize_text_field( isset( $field['description'] ) ? $field['description'] : '' ),
				'placeholder'  => sanitize_text_field( isset( $field['placeholder'] ) ? $field['placeholder'] : '' ),
				'default'      => $this->sanitize_scalar_or_array( isset( $field['default'] ) ? $field['default'] : '' ),
				'required'     => ! empty( $field['required'] ),
				'options'      => $this->sanitize_options( isset( $field['options'] ) ? $field['options'] : array() ),
				'conditional'  => $this->sanitize_condition_group( isset( $field['conditional'] ) ? $field['conditional'] : array() ),
				'autocomplete' => isset( $purposes[ $autocomplete ] ) && in_array( $type, self::AUTOCOMPLETE_FIELDS, true ) ? $autocomplete : '',
			);
		}

		$notifications     = array();
		$raw_notifications = isset( $config['notifications'] ) && is_array( $config['notifications'] ) ? $config['notifications'] : array();
		if ( count( $raw_notifications ) > 50 ) {
			return new WP_Error( 'too_many_notifications', esc_html__( 'A form cannot contain more than 50 notification routes.', 'wp-easyforms' ) );
		}
		foreach ( $raw_notifications as $notification ) {
			if ( ! is_array( $notification ) ) {
				continue;
			}
			if ( ( ! isset( $notification['enabled'] ) || $notification['enabled'] ) && ! WP_EasyForms_Condition_Evaluator::valid_route( $notification, $fields ) ) {
				/* translators: %d: notification route number. */
				return new WP_Error( 'invalid_notification_condition', sprintf( __( 'Check notification route %d. Each enabled condition needs a valid rule for an existing field.', 'wp-easyforms' ), count( $notifications ) + 1 ), array( 'status' => 400 ) );
			}
			$notifications[] = array(
				'name'        => sanitize_text_field( isset( $notification['name'] ) ? $notification['name'] : '' ),
				'enabled'     => ! isset( $notification['enabled'] ) || ! empty( $notification['enabled'] ),
				'to'          => sanitize_text_field( isset( $notification['to'] ) ? $notification['to'] : '' ),
				'from_email'  => sanitize_email( isset( $notification['from_email'] ) ? $notification['from_email'] : '' ),
				'from_name'   => sanitize_text_field( isset( $notification['from_name'] ) ? $notification['from_name'] : '' ),
				'reply_to'    => sanitize_text_field( isset( $notification['reply_to'] ) ? $notification['reply_to'] : '' ),
				'subject'     => sanitize_text_field( isset( $notification['subject'] ) ? $notification['subject'] : '' ),
				'message'     => sanitize_textarea_field( isset( $notification['message'] ) ? $notification['message'] : '' ),
				'conditional' => $this->sanitize_condition_group( isset( $notification['conditional'] ) ? $notification['conditional'] : array() ),
			);
		}

		$confirmation      = isset( $config['confirmation'] ) && is_array( $config['confirmation'] ) ? $config['confirmation'] : array();
		$confirmation_type = isset( $confirmation['type'] ) && in_array( $confirmation['type'], array( 'message', 'redirect' ), true ) ? $confirmation['type'] : 'message';

		return array(
			'title'  => $title,
			'status' => $status,
			'config' => array(
				'fields'            => $fields,
				'notifications'     => $notifications,
				'confirmation'      => array(
					'type'     => $confirmation_type,
					'message'  => sanitize_textarea_field( isset( $confirmation['message'] ) ? $confirmation['message'] : '' ),
					'redirect' => esc_url_raw( isset( $confirmation['redirect'] ) ? $confirmation['redirect'] : '' ),
				),
				'turnstile_enabled' => true === ( $config['turnstile_enabled'] ?? false ),
			),
		);
	}

	/**
	 * Validate and sanitize public submission values.
	 *
	 * @param array<int,array<string,mixed>> $fields Field definitions.
	 * @param array<string,mixed>            $input Raw values.
	 * @return array<string,mixed>|WP_Error
	 */
	public function submission( $fields, $input ) {
		$values = array();
		$errors = array();

		foreach ( $fields as $field ) {
			if ( 'page_break' === $field['type'] ) {
				unset( $input[ $field['key'] ] );
			}
		}

		foreach ( $fields as $field ) {
			$key = $field['key'];
			if ( 'page_break' === $field['type'] || ! $this->field_is_visible( $field, $input ) ) {
				continue;
			}

			$raw   = array_key_exists( $key, $input ) ? $input[ $key ] : '';
			$limit = 'textarea' === $field['type'] ? 10000 : 2000;
			if ( ( is_array( $raw ) && ( count( $raw ) > 100 || $this->array_value_too_long( $raw, $limit ) ) ) || ( ! is_array( $raw ) && strlen( (string) $raw ) > $limit ) ) {
				/* translators: %s: form field label. */
				$errors[ $key ] = sprintf( esc_html__( '%s is too long.', 'wp-easyforms' ), $field['label'] );
				continue;
			}
			$value = $this->sanitize_field_value( $field, $raw );
			$empty = is_array( $value ) ? empty( $value ) : '' === trim( (string) $value );

			if ( ! empty( $field['required'] ) && $empty ) {
				/* translators: %s: form field label. */
				$errors[ $key ] = sprintf( esc_html__( '%s is required.', 'wp-easyforms' ), $field['label'] );
				continue;
			}

			if ( ! $empty && 'email' === $field['type'] && ! is_email( $value ) ) {
				/* translators: %s: form field label. */
				$errors[ $key ] = sprintf( esc_html__( '%s must be a valid email address.', 'wp-easyforms' ), $field['label'] );
				continue;
			}

			if ( ! $empty && 'url' === $field['type'] && ! wp_http_validate_url( $value ) ) {
				/* translators: %s: form field label. */
				$errors[ $key ] = sprintf( esc_html__( '%s must be a valid URL.', 'wp-easyforms' ), $field['label'] );
				continue;
			}

			if ( ! $empty && 'date' === $field['type'] ) {
				$date = DateTime::createFromFormat( '!Y-m-d', $value );
				if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
					/* translators: %s: form field label. */
					$errors[ $key ] = sprintf( esc_html__( '%s must be a valid date.', 'wp-easyforms' ), $field['label'] );
					continue;
				}
			}

			if ( ! $empty && in_array( $field['type'], array( 'select', 'radio', 'checkbox' ), true ) ) {
				$allowed = wp_list_pluck( $field['options'], 'value' );
				$chosen  = is_array( $value ) ? $value : array( $value );
				if ( array_diff( $chosen, $allowed ) ) {
					/* translators: %s: form field label. */
					$errors[ $key ] = sprintf( esc_html__( '%s contains an invalid selection.', 'wp-easyforms' ), $field['label'] );
					continue;
				}
			}

			$values[ $key ] = $value;
		}

		if ( $errors ) {
			return new WP_Error(
				'validation_failed',
				esc_html__( 'Please correct the highlighted fields.', 'wp-easyforms' ),
				array(
					'status' => 422,
					'fields' => $errors,
				)
			);
		}

		return $values;
	}

	/**
	 * Determine whether a conditional field applies.
	 *
	 * @param array<string,mixed> $field Field definition.
	 * @param array<string,mixed> $values Current values.
	 * @return bool
	 */
	private function field_is_visible( $field, $values ) {
		$conditional = isset( $field['conditional'] ) ? $field['conditional'] : array();
		if ( empty( $conditional['enabled'] ) ) {
			return true;
		}

		$matched = $this->conditions->matches( $conditional, $values );
		return 'hide' === $conditional['action'] ? ! $matched : $matched;
	}

	/** @return mixed */
	private function sanitize_field_value( $field, $value ) {
		if ( 'checkbox' === $field['type'] ) {
			$value = is_array( $value ) ? $value : array( $value );
			return array_values( array_filter( array_map( 'sanitize_text_field', $value ), 'strlen' ) );
		}

		if ( is_array( $value ) ) {
			return '';
		}

		switch ( $field['type'] ) {
			case 'email':
				return sanitize_email( $value );
			case 'textarea':
				return sanitize_textarea_field( $value );
			case 'url':
				return esc_url_raw( $value );
			case 'number':
				return is_numeric( $value ) ? (string) $value : '';
			default:
				return sanitize_text_field( $value );
		}
	}

	/** @return array<int,array<string,string>> */
	private function sanitize_options( $options ) {
		$clean = array();
		if ( ! is_array( $options ) ) {
			return $clean;
		}
		foreach ( array_slice( $options, 0, 500 ) as $option ) {
			if ( is_string( $option ) ) {
				$option = array(
					'label' => $option,
					'value' => $option,
				);
			}
			if ( ! is_array( $option ) ) {
				continue;
			}
			$value = sanitize_text_field( isset( $option['value'] ) ? $option['value'] : '' );
			$label = sanitize_text_field( isset( $option['label'] ) ? $option['label'] : $value );
			if ( '' !== $value ) {
				$clean[] = array(
					'label' => '' !== $label ? $label : $value,
					'value' => $value,
				);
			}
		}
		return $clean;
	}

	/** @return array<string,mixed> */
	private function sanitize_condition_group( $group ) {
		if ( ! is_array( $group ) ) {
			$group = array();
		}
		$rules     = array();
		$raw_rules = isset( $group['rules'] ) && is_array( $group['rules'] ) ? array_slice( $group['rules'], 0, 50 ) : array();
		foreach ( $raw_rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			$operator = isset( $rule['operator'] ) ? $rule['operator'] : 'equals';
			if ( ! in_array( $operator, WP_EasyForms_Condition_Evaluator::OPERATORS, true ) ) {
				$operator = 'equals';
			}
			$rules[] = array(
				'field'    => sanitize_key( isset( $rule['field'] ) ? $rule['field'] : '' ),
				'operator' => $operator,
				'value'    => sanitize_text_field( isset( $rule['value'] ) ? $rule['value'] : '' ),
			);
		}
		return array(
			'enabled'  => ! empty( $group['enabled'] ),
			'action'   => isset( $group['action'] ) && 'hide' === $group['action'] ? 'hide' : 'show',
			'relation' => isset( $group['relation'] ) && 'any' === $group['relation'] ? 'any' : 'all',
			'rules'    => $rules,
		);
	}

	/** @return mixed */
	private function sanitize_scalar_or_array( $value ) {
		return is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_text_field( $value );
	}

	/**
	 * Check an array for non-scalar or overlong values.
	 *
	 * @param array<int,mixed> $values Values to inspect.
	 * @param int              $limit Maximum byte length.
	 * @return bool
	 */
	private function array_value_too_long( $values, $limit ) {
		foreach ( $values as $value ) {
			if ( ! is_scalar( $value ) || strlen( (string) $value ) > $limit ) {
				return true;
			}
		}
		return false;
	}
}

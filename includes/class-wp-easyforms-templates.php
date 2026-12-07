<?php
/**
 * Built-in starting points for new forms.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Templates {
	/** @return array<string,array<string,mixed>> Template labels, descriptions, and starter fields. */
	public static function all() {
		$name  = self::field( 'name', 'text', __( 'Name', 'wp-easyforms' ), array( 'autocomplete' => 'name' ) );
		$email = self::field( 'email', 'email', __( 'Email address', 'wp-easyforms' ), array( 'autocomplete' => 'email' ) );

		return array(
			'blank'              => array(
				'label'       => __( 'Blank form', 'wp-easyforms' ),
				'description' => __( 'Choose each field yourself.', 'wp-easyforms' ),
				'fields'      => array(),
			),
			'contact'            => array(
				'label'       => __( 'Contact form', 'wp-easyforms' ),
				'description' => __( 'Collect messages and the email address needed to reply.', 'wp-easyforms' ),
				'fields'      => array(
					$name,
					$email,
					self::field( 'message', 'textarea', __( 'How can we help?', 'wp-easyforms' ) ),
				),
			),
			'feedback'           => array(
				'label'       => __( 'Feedback form', 'wp-easyforms' ),
				'description' => __( 'Ask for a rating and comments without collecting contact details.', 'wp-easyforms' ),
				'fields'      => array(
					self::field(
						'rating',
						'radio',
						__( 'How was your experience?', 'wp-easyforms' ),
						array(
							'options' => array(
								array(
									'label' => __( 'Very good', 'wp-easyforms' ),
									'value' => 'very_good',
								),
								array(
									'label' => __( 'Good', 'wp-easyforms' ),
									'value' => 'good',
								),
								array(
									'label' => __( 'Okay', 'wp-easyforms' ),
									'value' => 'okay',
								),
								array(
									'label' => __( 'Poor', 'wp-easyforms' ),
									'value' => 'poor',
								),
								array(
									'label' => __( 'Very poor', 'wp-easyforms' ),
									'value' => 'very_poor',
								),
							),
						)
					),
					self::field( 'comments', 'textarea', __( 'What would you like us to know?', 'wp-easyforms' ), array( 'required' => false ) ),
				),
			),
			'event-registration' => array(
				'label'       => __( 'Event registration', 'wp-easyforms' ),
				'description' => __( 'Collect an attendee’s name, email address, and optional notes.', 'wp-easyforms' ),
				'fields'      => array(
					$name,
					$email,
					self::field( 'notes', 'textarea', __( 'Notes for the event organizer', 'wp-easyforms' ), array( 'required' => false ) ),
				),
			),
			'volunteer-interest' => array(
				'label'       => __( 'Volunteer interest', 'wp-easyforms' ),
				'description' => __( 'Ask prospective volunteers about their interests and availability.', 'wp-easyforms' ),
				'fields'      => array(
					$name,
					$email,
					self::field( 'interests', 'textarea', __( 'How would you like to help?', 'wp-easyforms' ) ),
					self::field( 'availability', 'text', __( 'General availability', 'wp-easyforms' ), array( 'required' => false ) ),
				),
			),
		);
	}

	/**
	 * Build an unsaved form in the usual editor format.
	 *
	 * @param string $key Template key.
	 * @return array<string,mixed>|null
	 */
	public static function draft( $key ) {
		$template = self::all()[ $key ] ?? null;
		if ( ! $template ) {
			return null;
		}

		$admin_email = sanitize_email( get_option( 'admin_email' ) );
		$site_name   = sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		$has_email   = in_array( 'email', array_column( $template['fields'], 'key' ), true );

		return array(
			'id'     => 0,
			'title'  => 'blank' === $key ? __( 'Untitled Form', 'wp-easyforms' ) : $template['label'],
			'status' => 'draft',
			'config' => array(
				'fields'        => $template['fields'],
				'notifications' => array(
					array(
						'name'       => __( 'Site administrator', 'wp-easyforms' ),
						'enabled'    => true,
						'to'         => $admin_email,
						'from_email' => $admin_email,
						'from_name'  => $site_name,
						'reply_to'   => $has_email ? '{field:email}' : '',
						// translators: Preserve the {form_title} merge tag.
						'subject'    => __( 'New submission: {form_title}', 'wp-easyforms' ),
						'message'    => '{all_fields}',
					),
				),
				'confirmation'  => array(
					'type'     => 'message',
					'message'  => __( 'Thanks! Your submission has been received.', 'wp-easyforms' ),
					'redirect' => '',
				),
			),
		);
	}

	/**
	 * Define a field with the default values expected by the editor.
	 *
	 * @param string              $key Field key.
	 * @param string              $type Field type.
	 * @param string              $label Display label.
	 * @param array<string,mixed> $settings Optional settings.
	 * @return array<string,mixed>
	 */
	private static function field( $key, $type, $label, $settings = array() ) {
		return array_merge(
			array(
				'key'          => $key,
				'type'         => $type,
				'label'        => $label,
				'description'  => '',
				'placeholder'  => '',
				'default'      => '',
				'required'     => true,
				'options'      => array(),
				'autocomplete' => '',
			),
			$settings
		);
	}
}

<?php
/**
 * Form definition persistence.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Form_Repository {
	const POST_TYPE   = 'wef_form';
	const CONFIG_META = '_wef_config';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register_post_type' ) );
	}

	/**
	 * Register private form definitions.
	 *
	 * @return void
	 */
	public function register_post_type() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => esc_html__( 'Forms', 'wp-easyforms' ),
					'singular_name' => esc_html__( 'Form', 'wp-easyforms' ),
				),
				'public'              => false,
				'show_ui'             => false,
				'show_in_rest'        => false,
				'supports'            => array( 'title' ),
				'capability_type'     => self::POST_TYPE,
				'capabilities'        => array(
					'read'                   => 'manage_easyforms',
					'edit_posts'             => 'manage_easyforms',
					'edit_others_posts'      => 'manage_easyforms',
					'edit_private_posts'     => 'manage_easyforms',
					'edit_published_posts'   => 'manage_easyforms',
					'publish_posts'          => 'manage_easyforms',
					'read_private_posts'     => 'manage_easyforms',
					'delete_posts'           => 'manage_easyforms',
					'delete_others_posts'    => 'manage_easyforms',
					'delete_private_posts'   => 'manage_easyforms',
					'delete_published_posts' => 'manage_easyforms',
				),
				'map_meta_cap'        => true,
				'exclude_from_search' => true,
			)
		);
	}

	/**
	 * Find a published form.
	 *
	 * @param int $form_id Form ID.
	 * @return array|null
	 */
	public function find_published( $form_id ) {
		$post = get_post( absint( $form_id ) );
		if ( ! $post || self::POST_TYPE !== $post->post_type || 'publish' !== $post->post_status ) {
			return null;
		}

		return $this->to_array( $post );
	}

	/**
	 * Find any editable form.
	 *
	 * @param int $form_id Form ID.
	 * @return array|null
	 */
	public function find( $form_id ) {
		$post = get_post( absint( $form_id ) );
		if ( ! $post || self::POST_TYPE !== $post->post_type ) {
			return null;
		}

		return $this->to_array( $post );
	}

	/**
	 * List forms for the admin UI.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function all() {
		$posts = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => -1,
				'orderby'        => 'modified',
				'order'          => 'DESC',
			)
		);

		return array_map( array( $this, 'to_array' ), $posts );
	}

	/**
	 * Save a form.
	 *
	 * @param array<string,mixed> $data Normalized form data.
	 * @param int                 $form_id Existing form ID.
	 * @return int|WP_Error
	 */
	public function save( $data, $form_id = 0 ) {
		$post_data = array(
			'post_type'   => self::POST_TYPE,
			'post_title'  => $data['title'],
			'post_status' => $data['status'],
		);

		if ( $form_id ) {
			$post_data['ID'] = absint( $form_id );
			$result          = wp_update_post( wp_slash( $post_data ), true );
		} else {
			$result = wp_insert_post( wp_slash( $post_data ), true );
		}

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$saved = update_post_meta( $result, self::CONFIG_META, wp_slash( $data['config'] ) );
		if ( false === $saved && get_post_meta( $result, self::CONFIG_META, true ) !== $data['config'] ) {
			if ( ! $form_id ) {
				wp_delete_post( $result, true );
			}
			return new WP_Error( 'form_config_not_saved', __( 'The form settings could not be saved. Try again.', 'wp-easyforms' ) );
		}

		return (int) $result;
	}

	/**
	 * Convert a post to API data.
	 *
	 * @param WP_Post $post Form post.
	 * @return array<string,mixed>
	 */
	public function to_array( $post ) {
		$config = get_post_meta( $post->ID, self::CONFIG_META, true );
		$config = is_array( $config ) ? $config : array();

		return array(
			'id'       => (int) $post->ID,
			'title'    => $post->post_title,
			'status'   => $post->post_status,
			'modified' => mysql_to_rfc3339( $post->post_modified_gmt ),
			'config'   => wp_parse_args(
				$config,
				array(
					'fields'            => array(),
					'notifications'     => array(),
					'confirmation'      => array(
						'type'    => 'message',
						'message' => esc_html__( 'Thanks! Your submission has been received.', 'wp-easyforms' ),
					),
					'turnstile_enabled' => false,
				)
			),
		);
	}
}

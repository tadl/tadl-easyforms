<?php
/**
 * Public form rendering.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Shortcode {
	/** @var WP_EasyForms_Form_Repository */
	private $forms;
	/** @var WP_EasyForms_Submission_Token */
	private $tokens;
	/** @var WP_EasyForms_Turnstile|null */
	private $turnstile;

	/** Constructor. */
	public function __construct( $forms, $tokens, $turnstile = null ) {
		$this->forms     = $forms;
		$this->tokens    = $tokens;
		$this->turnstile = $turnstile;
	}

	/** @return void */
	public function register_hooks() {
		add_shortcode( 'easyform', array( $this, 'render' ) );
	}

	/**
	 * Render an EasyForm.
	 *
	 * @param array<string,mixed> $attributes Shortcode attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$attributes = shortcode_atts(
			array(
				'id'    => 0,
				'title' => 'false',
			),
			$attributes,
			'easyform'
		);
		$form       = $this->forms->find_published( absint( $attributes['id'] ) );
		if ( ! $form ) {
			return current_user_can( 'manage_easyforms' ) ? '<p>' . esc_html__( 'EasyForm not found or not published.', 'wp-easyforms' ) . '</p>' : '';
		}

		wp_enqueue_style( 'wp-easyforms-public', WP_EASYFORMS_URL . 'assets/public.css', array(), WP_EASYFORMS_VERSION );
		wp_enqueue_script( 'wp-easyforms-public', WP_EASYFORMS_URL . 'assets/public.js', array(), WP_EASYFORMS_VERSION, true );

		$fields      = $form['config']['fields'];
		$steps       = $this->form_steps( $fields );
		$inputs      = array_values( array_filter( $fields, static fn( $field ) => 'page_break' !== $field['type'] ) );
		$multi_step  = count( $steps ) > 1;
		$form_dom_id = 'wp-easyforms-' . $form['id'] . '-' . wp_unique_id();
		$config      = array(
			'endpoint' => rest_url( WP_EasyForms_REST_Controller::REST_NAMESPACE . '/submit/' . $form['id'] ),
			'token'    => $this->tokens->create( $form['id'] ),
			'messages' => array(
				'invalid'    => __( 'Review the following fields.', 'wp-easyforms' ),
				'checkbox'   => __( 'Choose at least one option.', 'wp-easyforms' ),
				'submitting' => __( 'Submitting…', 'wp-easyforms' ),
				'failed'     => __( 'The form could not be submitted. Try again.', 'wp-easyforms' ),
				'success'    => __( 'Thanks! Your submission has been received.', 'wp-easyforms' ),
				'next'       => __( 'Next', 'wp-easyforms' ),
				/* translators: %1$d: current form step, %2$d: total steps. */
				'step'       => __( 'Step %1$d of %2$d', 'wp-easyforms' ),
			),
			'fields'   => array_map(
				static function ( $field ) {
					return array(
						'key'         => $field['key'],
						'conditional' => $field['conditional'],
					);
				},
				$inputs
			),
		);

		$turnstile_enabled = true === ( $form['config']['turnstile_enabled'] ?? false );
		if ( $turnstile_enabled ) {
			$config['turnstile'] = array(
				'siteKey'  => $this->turnstile ? $this->turnstile->site_key() : '',
				'action'   => WP_EasyForms_Turnstile::ACTION,
				'messages' => array(
					'checking'    => __( 'Running the security check…', 'wp-easyforms' ),
					'challenge'   => __( 'Complete the security check to submit the form.', 'wp-easyforms' ),
					'retry'       => __( 'The security check did not complete. Select Submit to try again.', 'wp-easyforms' ),
					'unavailable' => __( 'The security check is unavailable. Try again or contact the site administrator.', 'wp-easyforms' ),
				),
			);
		}

		ob_start();
		?>
		<div class="wp-easyforms" id="<?php echo esc_attr( $form_dom_id ); ?>" data-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<?php if ( 'true' === $attributes['title'] ) : ?>
				<h2 class="wp-easyforms__title" id="<?php echo esc_attr( $form_dom_id . '-title' ); ?>"><?php echo esc_html( $form['title'] ); ?></h2>
			<?php endif; ?>
			<form class="wp-easyforms__form" method="post" novalidate
				<?php if ( 'true' === $attributes['title'] ) : ?>
					aria-labelledby="<?php echo esc_attr( $form_dom_id . '-title' ); ?>"
				<?php else : ?>
					aria-label="<?php echo esc_attr( $form['title'] ); ?>"
				<?php endif; ?>>
				<div class="wp-easyforms__status" role="group" aria-labelledby="<?php echo esc_attr( $form_dom_id . '-feedback' ); ?>" tabindex="-1" hidden>
					<p id="<?php echo esc_attr( $form_dom_id . '-feedback' ); ?>"></p>
					<ul hidden></ul>
				</div>
				<noscript><p><?php esc_html_e( 'Enable JavaScript to submit this form.', 'wp-easyforms' ); ?></p></noscript>
				<div class="wp-easyforms__honeypot" aria-hidden="true" inert>
					<label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
				</div>
				<?php $this->render_fields( $inputs, $steps, $form_dom_id ); ?>
				<div class="wp-easyforms__progress" role="status"></div>
				<?php if ( $turnstile_enabled ) : ?>
					<div class="wp-easyforms__turnstile" role="group" aria-label="<?php esc_attr_e( 'Security check', 'wp-easyforms' ); ?>" tabindex="-1" hidden>
						<div data-turnstile-widget></div>
						<button class="wp-easyforms__submit" type="button" data-turnstile-cancel hidden><?php esc_html_e( 'Cancel security check', 'wp-easyforms' ); ?></button>
					</div>
				<?php endif; ?>
				<div class="wp-easyforms__actions">
					<?php if ( $multi_step ) : ?>
						<button class="wp-easyforms__submit wp-easyforms__back" type="button" data-step-back hidden><?php esc_html_e( 'Back', 'wp-easyforms' ); ?></button>
					<?php endif; ?>
					<button class="wp-easyforms__submit" type="submit" disabled><?php echo esc_html__( 'Submit', 'wp-easyforms' ); ?></button>
				</div>
			</form>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Build steps without empty groups or hidden controls as page content.
	 *
	 * @param array<int,array<string,mixed>> $fields Saved fields and page breaks.
	 * @return array<int,array<string,mixed>>
	 */
	private function form_steps( $fields ) {
		$steps = array();
		$step  = array(
			'title'  => '',
			'fields' => array(),
		);
		foreach ( $fields as $field ) {
			if ( 'page_break' === $field['type'] ) {
				if ( $step['fields'] ) {
					$steps[] = $step;
				}
				$step = array(
					'title'  => $field['label'],
					'fields' => array(),
				);
			} elseif ( 'hidden' !== $field['type'] ) {
				$step['fields'][] = $field;
			}
		}
		if ( $step['fields'] ) {
			$steps[] = $step;
		}
		return $steps;
	}

	/**
	 * Render the inputs in their steps, or as a continuous form.
	 *
	 * @param array<int,array<string,mixed>> $inputs Input definitions.
	 * @param array<int,array<string,mixed>> $steps Visible inputs grouped by step.
	 * @param string                        $form_dom_id Unique form ID.
	 * @return void
	 */
	private function render_fields( $inputs, $steps, $form_dom_id ) {
		if ( count( $steps ) < 2 ) {
			foreach ( $inputs as $field ) {
				$this->render_field( $field, $form_dom_id );
			}
			return;
		}

		foreach ( $inputs as $field ) {
			if ( 'hidden' === $field['type'] ) {
				$this->render_field( $field, $form_dom_id );
			}
		}
		foreach ( $steps as $index => $step ) {
			?>
			<div data-wef-step<?php echo 0 === $index ? '' : ' hidden'; ?>>
				<p class="wp-easyforms__step-heading" data-step-heading tabindex="-1" hidden>
					<span data-step-count></span>
					<?php if ( '' !== $step['title'] ) : ?>
						<strong><?php echo esc_html( $step['title'] ); ?></strong>
					<?php endif; ?>
				</p>
				<?php foreach ( $step['fields'] as $field ) : ?>
					<?php $this->render_field( $field, $form_dom_id ); ?>
				<?php endforeach; ?>
			</div>
			<?php
		}
	}

	/** @return void */
	private function render_field( $field, $form_dom_id ) {
		$input_id   = $form_dom_id . '-' . $field['key'];
		$input_name = 'wef_' . $field['key'];
		$required   = ! empty( $field['required'] );
		$label      = '' !== $field['label'] ? $field['label'] : $field['key'];
		$group      = in_array( $field['type'], array( 'checkbox', 'radio' ), true );
		$checkbox   = 'checkbox' === $field['type'];
		if ( 'hidden' === $field['type'] ) {
			printf( '<input type="hidden" name="%s" value="%s" data-field-key="%s">', esc_attr( $input_name ), esc_attr( is_array( $field['default'] ) ? '' : $field['default'] ), esc_attr( $field['key'] ) );
			return;
		}
		?>
		<div class="wp-easyforms__field" data-field-key="<?php echo esc_attr( $field['key'] ); ?>" data-field-label="<?php echo esc_attr( $label ); ?>"<?php echo $checkbox && $required ? ' data-choice-required' : ''; ?>>
			<?php if ( $group ) : ?>
				<fieldset><legend><?php echo esc_html( $label ); ?>
				<?php if ( $required && $checkbox ) : ?>
					<span><?php esc_html_e( '(choose at least one)', 'wp-easyforms' ); ?></span>
				<?php elseif ( $required ) : ?>
					<span aria-hidden="true"><?php esc_html_e( '(required)', 'wp-easyforms' ); ?></span>
				<?php endif; ?></legend>
			<?php else : ?>
				<label for="<?php echo esc_attr( $input_id ); ?>"><?php echo esc_html( $label ); ?>
				<?php if ( $required ) : ?>
					<span aria-hidden="true"><?php esc_html_e( '(required)', 'wp-easyforms' ); ?></span>
				<?php endif; ?></label>
			<?php endif; ?>

			<?php $this->render_control( $field, $input_id, $input_name, $required ); ?>

			<?php
			if ( $group ) :
				?>
				</fieldset><?php endif; ?>
			<?php
			if ( $field['description'] ) :
				?>
				<p class="wp-easyforms__description" id="<?php echo esc_attr( $input_id . '-description' ); ?>"><?php echo esc_html( $field['description'] ); ?></p><?php endif; ?>
			<p class="wp-easyforms__error" id="<?php echo esc_attr( $input_id . '-error' ); ?>"></p>
		</div>
		<?php
	}

	/** @return void */
	private function render_control( $field, $input_id, $input_name, $required ) {
		$description_id = $field['description'] ? $input_id . '-description' : '';
		$error_id       = $input_id . '-error';
		$described_by   = trim( $description_id . ' ' . $error_id );
		$autocomplete   = ! empty( $field['autocomplete'] ) ? sprintf( ' autocomplete="%s"', esc_attr( $field['autocomplete'] ) ) : '';
		$common         = sprintf(
			'id="%s" name="%s"%s aria-describedby="%s"%s',
			esc_attr( $input_id ),
			esc_attr( $input_name ),
			$required ? ' required' : '',
			esc_attr( $described_by ),
			$autocomplete
		);

		switch ( $field['type'] ) {
			case 'textarea':
				printf( '<textarea %s placeholder="%s">%s</textarea>', $common, esc_attr( $field['placeholder'] ), esc_textarea( $field['default'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				break;
			case 'select':
				printf( '<select %s><option value="">%s</option>', $common, esc_html__( 'Select an option', 'wp-easyforms' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				foreach ( $field['options'] as $option ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $option['value'] ), selected( $field['default'], $option['value'], false ), esc_html( '' !== $option['label'] ? $option['label'] : $option['value'] ) );
				}
				echo '</select>';
				break;
			case 'checkbox':
			case 'radio':
				$defaults = is_array( $field['default'] ) ? $field['default'] : array( $field['default'] );
				foreach ( $field['options'] as $index => $option ) {
					$choice_id = $input_id . '-' . $index;
					$name      = 'checkbox' === $field['type'] ? $input_name . '[]' : $input_name;
					printf(
						'<label class="wp-easyforms__choice" for="%1$s"><input id="%1$s" name="%2$s" type="%3$s" value="%4$s"%5$s%6$s aria-describedby="%7$s"> %8$s</label>',
						esc_attr( $choice_id ),
						esc_attr( $name ),
						esc_attr( $field['type'] ),
						esc_attr( $option['value'] ),
						checked( in_array( $option['value'], $defaults, true ), true, false ),
						$required && 'radio' === $field['type'] ? ' required' : '',
						esc_attr( $described_by ),
						esc_html( '' !== $option['label'] ? $option['label'] : $option['value'] )
					);
				}
				break;
			default:
				$type = in_array( $field['type'], array( 'email', 'number', 'tel', 'url', 'date', 'hidden' ), true ) ? $field['type'] : 'text';
				printf(
					'<input %s type="%s" value="%s" placeholder="%s">',
					$common, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					esc_attr( $type ),
					esc_attr( is_array( $field['default'] ) ? '' : $field['default'] ),
					esc_attr( $field['placeholder'] )
				);
		}
	}
}

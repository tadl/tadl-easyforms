<?php
/**
 * WordPress administration screens.
 *
 * @package WP_EasyForms
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WP_EasyForms_Admin {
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
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_head', array( $this, 'hide_builder_menu_item' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_wp_easyforms_export', array( $this, 'export_entries' ) );
		add_action( 'admin_post_wp_easyforms_delete_entry', array( $this, 'delete_entry' ) );
		add_filter( 'parent_file', array( $this, 'highlight_forms_menu' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_forms_submenu' ) );
	}

	/** @return void */
	public function register_menu() {
		add_menu_page(
			esc_html__( 'EasyForms', 'wp-easyforms' ),
			esc_html__( 'EasyForms', 'wp-easyforms' ),
			'manage_easyforms',
			'wp-easyforms',
			array( $this, 'forms_page' ),
			'dashicons-feedback',
			30
		);
		add_submenu_page( 'wp-easyforms', esc_html__( 'Forms', 'wp-easyforms' ), esc_html__( 'Forms', 'wp-easyforms' ), 'manage_easyforms', 'wp-easyforms', array( $this, 'forms_page' ) );
		add_submenu_page( 'wp-easyforms', esc_html__( 'Entries', 'wp-easyforms' ), esc_html__( 'Entries', 'wp-easyforms' ), 'manage_easyforms', 'wp-easyforms-entries', array( $this, 'entries_page' ) );
		add_submenu_page( 'wp-easyforms', esc_html__( 'Form Builder', 'wp-easyforms' ), esc_html__( 'Add New', 'wp-easyforms' ), 'manage_easyforms', 'wp-easyforms-builder', array( $this, 'builder_page' ) );
	}

	/**
	 * Hide the builder link after WordPress has resolved page access and ancestry.
	 *
	 * @return void
	 */
	public function hide_builder_menu_item() {
		remove_submenu_page( 'wp-easyforms', 'wp-easyforms-builder' );
	}

	/**
	 * Keep the EasyForms parent menu selected on the hidden builder screen.
	 *
	 * @param string $parent_file Current parent menu slug.
	 * @return string
	 */
	public function highlight_forms_menu( $parent_file ) {
		global $plugin_page;

		return 'wp-easyforms-builder' === $plugin_page ? 'wp-easyforms' : $parent_file;
	}

	/**
	 * Highlight Forms while adding or editing a form.
	 *
	 * @param string|null $submenu_file Current submenu slug.
	 * @return string|null
	 */
	public function highlight_forms_submenu( $submenu_file ) {
		global $plugin_page;

		return 'wp-easyforms-builder' === $plugin_page ? 'wp-easyforms' : $submenu_file;
	}

	/** @return void */
	public function enqueue_assets( $hook_suffix ) {
		if ( false === strpos( $hook_suffix, 'wp-easyforms' ) ) {
			return;
		}

		wp_enqueue_style( 'wp-easyforms-admin', WP_EASYFORMS_URL . 'assets/admin.css', array(), WP_EASYFORMS_VERSION );
		if ( false !== strpos( $hook_suffix, 'wp-easyforms-builder' ) ) {
			wp_enqueue_script( 'wp-easyforms-admin', WP_EASYFORMS_URL . 'assets/admin.js', array( 'wp-api-fetch' ), WP_EASYFORMS_VERSION, true );
			$form_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
			$form    = $form_id ? $this->forms->find( $form_id ) : null;
			wp_localize_script(
				'wp-easyforms-admin',
				'wpEasyFormsAdmin',
				array(
					'form'       => $form,
					'nonce'      => wp_create_nonce( 'wp_rest' ),
					'listUrl'    => admin_url( 'admin.php?page=wp-easyforms' ),
					'adminUrl'   => admin_url( 'admin.php?page=wp-easyforms-builder' ),
					'adminEmail' => sanitize_email( get_option( 'admin_email' ) ),
					'siteName'   => sanitize_text_field( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
				)
			);
		}
	}

	/** @return void */
	public function forms_page() {
		if ( ! current_user_can( 'manage_easyforms' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage forms.', 'wp-easyforms' ) );
		}
		$forms = $this->forms->all();
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html__( 'EasyForms', 'wp-easyforms' ); ?></h1>
			<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easyforms-builder' ) ); ?>"><?php echo esc_html__( 'Add New', 'wp-easyforms' ); ?></a>
			<hr class="wp-header-end">
			<?php if ( empty( $forms ) ) : ?>
				<div class="wef-empty"><h2><?php echo esc_html__( 'Create your first form', 'wp-easyforms' ); ?></h2><p><?php echo esc_html__( 'Build it visually, publish it, then place its shortcode on any page.', 'wp-easyforms' ); ?></p></div>
			<?php else : ?>
				<table class="wp-list-table widefat fixed striped">
					<thead><tr><th><?php echo esc_html__( 'Title', 'wp-easyforms' ); ?></th><th><?php echo esc_html__( 'Shortcode', 'wp-easyforms' ); ?></th><th><?php echo esc_html__( 'Status', 'wp-easyforms' ); ?></th><th><?php echo esc_html__( 'Actions', 'wp-easyforms' ); ?></th></tr></thead>
					<tbody>
					<?php foreach ( $forms as $form ) : ?>
						<tr>
							<td><strong><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easyforms-builder&id=' . $form['id'] ) ); ?>"><?php echo esc_html( $form['title'] ); ?></a></strong></td>
							<td><code>[easyform id="<?php echo esc_attr( $form['id'] ); ?>"]</code></td>
							<td><?php echo esc_html( ucfirst( $form['status'] ) ); ?></td>
							<td><a href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easyforms-entries&form_id=' . $form['id'] ) ); ?>"><?php echo esc_html__( 'Entries', 'wp-easyforms' ); ?></a></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/** @return void */
	public function builder_page() {
		if ( ! current_user_can( 'manage_easyforms' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage forms.', 'wp-easyforms' ) );
		}
		?>
		<div class="wrap wef-builder-wrap">
			<div class="wef-builder-header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html__( 'EasyForms Builder', 'wp-easyforms' ); ?></h1>
					<a class="page-title-action" href="<?php echo esc_url( admin_url( 'admin.php?page=wp-easyforms' ) ); ?>"><?php echo esc_html__( 'Back to Forms', 'wp-easyforms' ); ?></a>
				</div>
				<div><span id="wef-save-status" role="status" aria-live="polite"></span> <button type="button" class="button button-primary" id="wef-save"><?php echo esc_html__( 'Save Form', 'wp-easyforms' ); ?></button></div>
			</div>
			<div class="wef-builder">
				<aside class="wef-palette" data-field-tool aria-label="<?php echo esc_attr__( 'Available fields', 'wp-easyforms' ); ?>">
					<h2><?php echo esc_html__( 'Fields', 'wp-easyforms' ); ?></h2>
					<p><?php echo esc_html__( 'Drag a field into the form or click to add it.', 'wp-easyforms' ); ?></p>
					<div id="wef-field-palette"></div>
				</aside>
				<main class="wef-canvas-column">
					<div class="wef-tabs" role="tablist">
						<button class="is-active" id="wef-tab-fields" type="button" role="tab" aria-controls="wef-panel-fields" aria-selected="true" data-tab="fields"><?php echo esc_html__( 'Fields', 'wp-easyforms' ); ?></button>
						<button id="wef-tab-notifications" type="button" role="tab" aria-controls="wef-panel-notifications" aria-selected="false" tabindex="-1" data-tab="notifications"><?php echo esc_html__( 'Notifications', 'wp-easyforms' ); ?></button>
						<button id="wef-tab-confirmation" type="button" role="tab" aria-controls="wef-panel-confirmation" aria-selected="false" tabindex="-1" data-tab="confirmation"><?php echo esc_html__( 'Confirmation', 'wp-easyforms' ); ?></button>
					</div>
					<section class="wef-tab-panel" id="wef-panel-fields" role="tabpanel" aria-labelledby="wef-tab-fields" data-panel="fields"><div id="wef-canvas" class="wef-canvas"></div></section>
					<section class="wef-tab-panel" id="wef-panel-notifications" role="tabpanel" aria-labelledby="wef-tab-notifications" data-panel="notifications" hidden><div id="wef-notifications"></div><button class="button" type="button" id="wef-add-notification"><?php echo esc_html__( 'Add notification route', 'wp-easyforms' ); ?></button></section>
					<section class="wef-tab-panel" id="wef-panel-confirmation" role="tabpanel" aria-labelledby="wef-tab-confirmation" data-panel="confirmation" hidden><div id="wef-confirmation"></div></section>
				</main>
				<div class="wef-sidebar">
					<aside class="wef-form-settings" aria-label="<?php echo esc_attr__( 'Form settings', 'wp-easyforms' ); ?>">
						<h2><?php echo esc_html__( 'Form settings', 'wp-easyforms' ); ?></h2>
						<label><?php echo esc_html__( 'Title', 'wp-easyforms' ); ?><input id="wef-title" type="text"></label>
						<label><?php echo esc_html__( 'Status', 'wp-easyforms' ); ?><select id="wef-status"><option value="publish"><?php echo esc_html__( 'Published', 'wp-easyforms' ); ?></option><option value="draft"><?php echo esc_html__( 'Draft', 'wp-easyforms' ); ?></option></select></label>
					</aside>
					<aside class="wef-settings" data-field-tool aria-label="<?php echo esc_attr__( 'Field settings', 'wp-easyforms' ); ?>"><div id="wef-field-settings"><p><?php echo esc_html__( 'Select a field to edit its settings.', 'wp-easyforms' ); ?></p></div></aside>
				</div>
			</div>
		</div>
		<?php
	}

	/** @return void */
	public function entries_page() {
		if ( ! current_user_can( 'manage_easyforms' ) ) {
			wp_die( esc_html__( 'You do not have permission to view entries.', 'wp-easyforms' ) );
		}
		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		if ( $entry_id ) {
			$this->single_entry_page( $entry_id );
			return;
		}

		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		$page    = isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1;
		$form    = $form_id ? $this->forms->find( $form_id ) : null;
		$forms   = $this->forms->all();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'EasyForms Entries', 'wp-easyforms' ); ?></h1>
			<form method="get"><input type="hidden" name="page" value="wp-easyforms-entries"><label for="wef-form-filter"><?php echo esc_html__( 'Form', 'wp-easyforms' ); ?></label> <select id="wef-form-filter" name="form_id"><option value=""><?php echo esc_html__( 'Choose a form', 'wp-easyforms' ); ?></option>
			<?php
			foreach ( $forms as $item ) :
				?>
				<option value="<?php echo esc_attr( $item['id'] ); ?>" <?php selected( $form_id, $item['id'] ); ?>><?php echo esc_html( $item['title'] ); ?></option><?php endforeach; ?></select> <button class="button"><?php echo esc_html__( 'View', 'wp-easyforms' ); ?></button></form>
			<?php
			if ( $form ) :
				$per_page    = 20;
				$result      = $this->entries->list_for_form( $form_id, $page, $per_page );
				$total_pages = max( 1, (int) ceil( $result['total'] / $per_page ) );
				?>
				<p><a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wp_easyforms_export&form_id=' . $form_id ), 'wp_easyforms_export_' . $form_id ) ); ?>"><?php echo esc_html__( 'Export CSV', 'wp-easyforms' ); ?></a></p>
				<p><?php /* translators: %d: total number of entries. */ echo esc_html( sprintf( _n( '%d entry', '%d entries', $result['total'], 'wp-easyforms' ), $result['total'] ) ); ?></p>
				<?php if ( empty( $result['items'] ) ) : ?>
					<p><?php echo esc_html__( 'No entries found on this page.', 'wp-easyforms' ); ?></p>
				<?php else : ?>
					<div class="wef-entry-list">
					<?php
					foreach ( $result['items'] as $entry ) :
						$entry_url = admin_url( 'admin.php?page=wp-easyforms-entries&entry_id=' . $entry['id'] . '&list_page=' . $page );
						?>
					<article class="wef-entry"><header><strong><a href="<?php echo esc_url( $entry_url ); ?>" aria-label="<?php /* translators: %d: entry ID. */ echo esc_attr( sprintf( __( 'View entry #%d', 'wp-easyforms' ), $entry['id'] ) ); ?>">#<?php echo esc_html( $entry['id'] ); ?></a></strong> <time><?php echo esc_html( get_date_from_gmt( $entry['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></time><a class="wef-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wp_easyforms_delete_entry&entry_id=' . $entry['id'] . '&form_id=' . $form_id ), 'wp_easyforms_delete_entry_' . $entry['id'] ) ); ?>"><?php echo esc_html__( 'Delete', 'wp-easyforms' ); ?></a></header><dl>
						<?php
						foreach ( $entry['values'] as $key => $value ) :
							?>
						<dt><?php echo esc_html( $this->field_label( $form, $key ) ); ?></dt><dd><?php echo nl2br( esc_html( is_array( $value ) ? implode( ', ', $value ) : $value ) ); ?></dd><?php endforeach; ?></dl></article>
					<?php endforeach; ?>
					</div>
					<?php
				endif;
				if ( $total_pages > 1 ) :
					$pagination_base = add_query_arg(
						'paged',
						999999999,
						admin_url( 'admin.php?page=wp-easyforms-entries&form_id=' . $form_id )
					);
					$pagination_base = str_replace( '999999999', '%#%', $pagination_base );
					?>
					<nav class="tablenav-pages wef-pagination" aria-label="<?php echo esc_attr__( 'Entries pagination', 'wp-easyforms' ); ?>">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => $pagination_base,
									'current'   => $page,
									'total'     => $total_pages,
									'prev_text' => esc_html__( 'Previous', 'wp-easyforms' ),
									'next_text' => esc_html__( 'Next', 'wp-easyforms' ),
								)
							)
						);
						?>
					</nav>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render one protected entry.
	 *
	 * @param int $entry_id Entry ID.
	 * @return void
	 */
	private function single_entry_page( $entry_id ) {
		$entry = $this->entries->find( $entry_id );
		if ( ! $entry ) {
			wp_die( esc_html__( 'Entry not found.', 'wp-easyforms' ) );
		}

		$form      = $this->forms->find( $entry['form_id'] );
		$list_page = isset( $_GET['list_page'] ) ? max( 1, absint( $_GET['list_page'] ) ) : 1;
		$back_url  = admin_url( 'admin.php?page=wp-easyforms-entries&form_id=' . $entry['form_id'] );
		if ( $list_page > 1 ) {
			$back_url = add_query_arg( 'paged', $list_page, $back_url );
		}
		$form_title = $form ? $form['title'] : sprintf( /* translators: %d: form ID. */ __( 'Form #%d', 'wp-easyforms' ), $entry['form_id'] );
		?>
		<div class="wrap">
			<h1><?php /* translators: %d: entry ID. */ echo esc_html( sprintf( __( 'EasyForms Entry #%d', 'wp-easyforms' ), $entry['id'] ) ); ?></h1>
			<p><a href="<?php echo esc_url( $back_url ); ?>">&larr; <?php echo esc_html__( 'Back to entries', 'wp-easyforms' ); ?></a></p>
			<article class="wef-entry wef-single-entry">
				<header>
					<strong><?php echo esc_html( $form_title ); ?></strong>
					<time><?php echo esc_html( get_date_from_gmt( $entry['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></time>
					<a class="wef-delete" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wp_easyforms_delete_entry&entry_id=' . $entry['id'] . '&form_id=' . $entry['form_id'] ), 'wp_easyforms_delete_entry_' . $entry['id'] ) ); ?>"><?php echo esc_html__( 'Delete', 'wp-easyforms' ); ?></a>
				</header>
				<dl>
				<?php foreach ( $entry['values'] as $key => $value ) : ?>
					<dt><?php echo esc_html( $this->field_label( $form, $key ) ); ?></dt>
					<dd><?php echo nl2br( esc_html( is_array( $value ) ? implode( ', ', $value ) : $value ) ); ?></dd>
				<?php endforeach; ?>
				</dl>
			</article>
		</div>
		<?php
	}

	/** @return void */
	public function export_entries() {
		$form_id = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		check_admin_referer( 'wp_easyforms_export_' . $form_id );
		if ( ! current_user_can( 'manage_easyforms' ) ) {
			wp_die( esc_html__( 'You do not have permission to export entries.', 'wp-easyforms' ) );
		}
		$form = $this->forms->find( $form_id );
		if ( ! $form ) {
			wp_die( esc_html__( 'Form not found.', 'wp-easyforms' ) );
		}

		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="easyforms-' . $form_id . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$output = fopen( 'php://output', 'w' );
		if ( false === $output ) {
			wp_die( esc_html__( 'Unable to create export.', 'wp-easyforms' ) );
		}
		$keys = wp_list_pluck( $form['config']['fields'], 'key' );
		fputcsv(
			$output,
			array_merge(
				array( 'Entry ID', 'Submitted at' ),
				array_map(
					function ( $key ) use ( $form ) {
						return $this->field_label( $form, $key );
					},
					$keys
				)
			),
			',',
			'"',
			''
		);
		$page = 1;
		do {
			$result = $this->entries->list_for_form( $form_id, $page, 100 );
			foreach ( $result['items'] as $entry ) {
				$row = array( $entry['id'], $entry['created_at'] );
				foreach ( $keys as $key ) {
					$value = isset( $entry['values'][ $key ] ) ? $entry['values'][ $key ] : '';
					$row[] = $this->csv_cell( is_array( $value ) ? implode( ', ', $value ) : $value );
				}
				fputcsv( $output, $row, ',', '"', '' );
			}
			++$page;
		} while ( ( $page - 1 ) * 100 < $result['total'] );
		fclose( $output );
		exit;
	}

	/** @return void */
	public function delete_entry() {
		$entry_id = isset( $_GET['entry_id'] ) ? absint( $_GET['entry_id'] ) : 0;
		$form_id  = isset( $_GET['form_id'] ) ? absint( $_GET['form_id'] ) : 0;
		check_admin_referer( 'wp_easyforms_delete_entry_' . $entry_id );
		if ( ! current_user_can( 'manage_easyforms' ) ) {
			wp_die( esc_html__( 'You do not have permission to delete entries.', 'wp-easyforms' ) );
		}
		$this->entries->delete( $entry_id );
		wp_safe_redirect( admin_url( 'admin.php?page=wp-easyforms-entries&form_id=' . $form_id ) );
		exit;
	}

	/** @return string */
	private function field_label( $form, $key ) {
		if ( empty( $form['config']['fields'] ) ) {
			return $key;
		}
		foreach ( $form['config']['fields'] as $field ) {
			if ( $key === $field['key'] ) {
				return $field['label'];
			}
		}
		return $key;
	}

	/**
	 * Prevent spreadsheet applications from evaluating exported values.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	private function csv_cell( $value ) {
		$value = (string) $value;
		return preg_match( '/^[=+\-@\t\r]/', $value ) ? "'" . $value : $value;
	}
}

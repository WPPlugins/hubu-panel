<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: resource_manager
 *
 * Renders a dynamic list + slide-down form for managing records in a custom DB table.
 * Works in conjunction with UPF_Resource_Manager.
 * Header / footer / save-button are all handled by UPF core — we never draw them manually.
 *
 * Page regions, top to bottom:
 *   stats      → KPI cards          (opt-in via the 'stats' config)
 *   action bar → add / bulk / search
 *   filters    → status pill tabs   (opt-in via the 'filters' config)
 *   sortbar    → sort controls      (opt-in via 'sortable' + 2 sortable columns)
 *   list       → rows + pager
 *
 * Every region degrades to nothing when unconfigured, so a bare consumer
 * renders exactly the original action-bar-plus-list layout.
 *
 * @since 1.1.0
 * @version 1.2.0
 *
 */
if ( ! class_exists( 'UPF_Field_resource_manager' ) ) {

	class UPF_Field_resource_manager extends UPF_Fields {

		/** @var UPF_Resource_Manager|null */
		protected $manager = null;

		public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
			parent::__construct( $field, $value, $unique, $where, $parent );
			$this->manager = $field['manager'] ?? null;
		}

		public function render() {

			$fields    = $this->field['fields']    ?? array();
			$per_page  = $this->field['per_page']  ?? 20;
			$searchable= $this->field['searchable']?? true;
			$option_id = $this->field['option_id'] ?? '';
			$field_id  = $this->field['id']        ?? '';
			$filters   = $this->field['filters']   ?? array();
			$description = $this->field['description'] ?? '';

			// UPF calls field_before() / field_after() which wrap us in .upf-field.
			// We skip them here because resource_manager fills the full section width.

			echo '<div class="upf-rm-container" '
				. 'data-option-id="' . esc_attr( $option_id ) . '" '
				. 'data-field-id="'  . esc_attr( $field_id )  . '">';

			// ── Stats row ───────────────────────────────────────
			echo '<div class="upf-rm-stats-slot">';
			if ( $this->manager ) {
				$this->manager->render_stats();
			}
			echo '</div>';

			// ── Action bar ──────────────────────────────────────
			echo '<div class="upf-rm-action-bar">';

			echo '<div class="upf-rm-action-bar-left">';
			echo '<button type="button" class="upf-rm-add-new">'
				. '<i class="fas fa-plus" aria-hidden="true"></i>'
				. '<span>' . esc_html( $this->field['add_label'] ?? __( 'Add New', 'upf' ) ) . '</span>'
				. '</button>';
			echo '<button type="button" class="upf-rm-bulk-delete" style="display:none;">'
				. '<i class="fas fa-trash-alt" aria-hidden="true"></i>'
				. '<span>' . esc_html__( 'Delete Selected', 'upf' ) . '</span>'
				. '<span class="upf-rm-bulk-count"></span>'
				. '</button>';
			echo '</div>';

			if ( $searchable ) {
				echo '<div class="upf-rm-action-bar-right">';
				echo '<div class="upf-rm-search-box">'
					. '<span class="upf-rm-search-icon" aria-hidden="true"><i class="fas fa-search"></i></span>'
					. '<input type="search" class="upf-rm-search" placeholder="' . esc_attr__( 'Search…', 'upf' ) . '" '
					. 'aria-label="' . esc_attr__( 'Search records', 'upf' ) . '" />'
					// Results update as you type, so the trailing control
					// clears the field rather than submitting it.
					. '<button type="button" class="upf-rm-search-btn" aria-label="' . esc_attr__( 'Clear search', 'upf' ) . '">'
					. '<i class="fas fa-times" aria-hidden="true"></i>'
					. '</button>'
					. '</div>';
				echo '</div>';
			}

			echo '</div>'; // .upf-rm-action-bar

			if ( $description !== '' ) {
				echo '<p class="upf-rm-description">' . esc_html( $description ) . '</p>';
			}

			// ── Slide-down form panel ────────────────────────────
			echo '<div class="upf-rm-form-panel" style="display:none;">';

			echo '<div class="upf-rm-form-header">'
				. '<span class="upf-rm-form-title">' . esc_html__( 'Add New', 'upf' ) . '</span>'
				. '<button type="button" class="upf-rm-form-close" aria-label="' . esc_attr__( 'Close', 'upf' ) . '">'
					. '<i class="dashicons dashicons-no-alt"></i>'
				. '</button>'
				. '</div>';

			echo '<div class="upf-rm-form-body">';

			if ( $this->manager ) {
				$this->manager->render_form_fields();
			} else {
				// Standalone fallback: no manager means no record context.
				$form_unique = 'upf_rm_form_' . $field_id;
				foreach ( $fields as $form_field ) {
					UPF::field( $form_field, $form_field['default'] ?? '', $form_unique, 'field/resource-manager' );
				}
			}

			echo '</div>'; // .upf-rm-form-body

			echo '<div class="upf-rm-form-footer">'
				. '<input type="hidden" class="upf-rm-edit-id" value="0" />'
				. '<button type="button" class="upf-rm-save-btn">'
					. '<span>' . esc_html__( 'Save', 'upf' ) . '</span>'
				. '</button>'
				. '<button type="button" class="upf-rm-cancel-btn">'
					. esc_html__( 'Cancel', 'upf' )
				. '</button>'
				. '<span class="upf-rm-form-message"></span>'
				. '</div>';

			echo '</div>'; // .upf-rm-form-panel

			// ── Toolbar: filter tabs + sort controls ─────────────
			if ( $this->manager && ( ! empty( $filters ) || ! empty( $this->manager->get_sort_options() ) ) ) {
				echo '<div class="upf-rm-toolbar">';
				$this->manager->render_filters();
				$this->manager->render_sortbar();
				echo '</div>';
			}

			// ── List shell: items grow, pagination sticks to bottom ──
			echo '<div class="upf-rm-list-shell">';

			echo '<div class="upf-rm-items" data-empty-text="' . esc_attr__( 'No items found.', 'upf' ) . '">';

			$result = null;
			if ( $this->manager ) {
				$page   = max( 1, (int) ( $_GET['paged'] ?? 1 ) );
				$search = sanitize_text_field( $_GET['s'] ?? '' );
				$result = $this->manager->list_records( $page, $per_page, $search );
				$this->manager->render_list_rows( $result['items'], $page, $per_page, $result['total'], $search !== '' );
			}

			echo '</div>'; // .upf-rm-items

			// ── Pagination (re-rendered wholesale on every AJAX refresh) ──
			echo '<div class="upf-rm-pagination-slot">';
			if ( $this->manager && $result ) {
				$this->manager->render_pagination(
					max( 1, (int) ( $_GET['paged'] ?? 1 ) ),
					$per_page,
					$result['total']
				);
			}
			echo '</div>';

			// State inputs read by refreshList() in main.js.
			$default_filter = $filters[0]['id'] ?? '';
			echo '<input type="hidden" class="upf-rm-current-page" value="' . esc_attr( max( 1, (int) ( $_GET['paged'] ?? 1 ) ) ) . '" />';
			echo '<input type="hidden" class="upf-rm-per-page"     value="' . esc_attr( $per_page ) . '" />';
			echo '<input type="hidden" class="upf-rm-orderby"      value="" />';
			echo '<input type="hidden" class="upf-rm-order"        value="' . esc_attr( strtoupper( $this->field['default_order'] ?? 'DESC' ) ) . '" />';
			echo '<input type="hidden" class="upf-rm-filter-value" value="' . esc_attr( $default_filter ) . '" />';

			echo '</div>'; // .upf-rm-list-shell

			echo '</div>'; // .upf-rm-container
		}

		public function enqueue() {
			if ( ! wp_script_is( 'jquery-ui-sortable' ) ) {
				wp_enqueue_script( 'jquery-ui-sortable' );
			}
		}
	}
}

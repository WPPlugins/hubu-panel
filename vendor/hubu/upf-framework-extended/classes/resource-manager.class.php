<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Resource Manager Class
 *
 * A generic, dynamic form-builder + list manager that reads from
 * and writes to a custom database table specified by the consumer.
 *
 * @since 1.1.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Resource_Manager' ) ) {

	class UPF_Resource_Manager {

		/**
		 * Configuration array.
		 *
		 * @var array
		 */
		protected $args = array();

		/**
		 * Resolved table name (with prefix).
		 *
		 * @var string
		 */
		protected $table = '';

		/**
		 * Default arguments.
		 *
		 * @var array
		 */
		protected $defaults = array(
			'option_id'       => '',    // UPF option unique key
			'field_id'        => '',    // Field id inside the section
			'menu_title'      => '',
			'page_title'      => '',
			'menu_slug'       => '',
			'menu_parent'     => 'hubu',
			'menu_position'   => 30,
			'capability'      => 'manage_options',
			'framework_title' => '',
			'framework_class' => '',    // CSS hook for the consuming plugin's admin skin
			'footer_text'     => '',    // Consumer-supplied footer text (e.g. "Management of X")
			'table'           => '',    // Table name without prefix
			'title_field'     => 'title', // DB column used as display title
			'fields'          => array(), // UPF field definitions for the form
			'columns'         => array(), // List column definitions
			'per_page'        => 20,
			'searchable'      => true,
			'sortable'        => true,
			'default_orderby' => 'created_at',
			'default_order'   => 'DESC',
			'ajax_save'       => false,  // UPF ajax save for the options page itself

			// ── Generic presentation layer (opt-in, resource-agnostic) ──
			// Each entry: id, label, icon, color, and an optional column/value
			// pair that scopes the count. Omit column/value to count all rows.
			'stats'           => array(), // KPI card row above the list
			// Each entry: id, label, and an optional column/value pair that
			// scopes the list. The first entry is the default (usually "all").
			'filters'         => array(), // Pill tabs that scope the list
			// icon / title / text / cta_label for the designed empty state.
			'empty_state'     => array(),
			'description'     => '',      // Short lede under the action bar
			// 'auto'   → two columns when any field declares column => 'side'
			// 'single' → always one column (ignores every column hint)
			// 'split'  → always two columns
			'form_layout'     => 'auto',
		);

		/**
		 * Constructor.
		 *
		 * @param array $args Configuration arguments.
		 */
		public function __construct( $args = array() ) {

			$this->args = wp_parse_args( $args, $this->defaults );

			// Resolve table name.
			global $wpdb;
			$this->table = $wpdb->prefix . $this->args['table'];

			// Register UPF admin page immediately — must happen before UPF::setup() on init.
			$this->register_page();

			// Register AJAX handlers.
			add_action( 'wp_ajax_upf_rm_list',     array( $this, 'ajax_list' ) );
			add_action( 'wp_ajax_upf_rm_save',     array( $this, 'ajax_save' ) );
			add_action( 'wp_ajax_upf_rm_delete',   array( $this, 'ajax_delete' ) );
			add_action( 'wp_ajax_upf_rm_get',      array( $this, 'ajax_get' ) );
			add_action( 'wp_ajax_upf_rm_get_form', array( $this, 'ajax_get_form' ) );

			// Enqueue assets on our page.
			add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ), 20 );
		}

		/**
		 * Get the resolved table name.
		 *
		 * @return string
		 */
		public function get_table(): string {
			return $this->table;
		}

		/**
		 * Get config argument.
		 *
		 * @param string $key
		 * @return mixed
		 */
		public function get_arg( string $key ) {
			return $this->args[ $key ] ?? null;
		}

		/**
		 * Already-registered option IDs (prevents double-render).
		 *
		 * @var array
		 */
		private static $registered = array();

		/**
		 * Register the UPF admin page and section.
		 */
		public function register_page(): void {

			if ( ! class_exists( 'UPF' ) ) {
				return;
			}

			$option_id = $this->args['option_id'];

			if ( isset( self::$registered[ $option_id ] ) ) {
				return;
			}
			self::$registered[ $option_id ] = true;

			UPF::createOptions( $option_id, array(
				'framework_title'   => $this->args['framework_title'] ?: $this->args['page_title'],
				'framework_class'   => $this->args['framework_class'],
				'footer_text'       => $this->args['footer_text'],
				'menu_title'        => $this->args['menu_title'],
				'menu_slug'         => $this->args['menu_slug'],
				'menu_parent'       => $this->args['menu_parent'],
				'menu_type'         => 'submenu',
				'menu_position'     => $this->args['menu_position'],
				'menu_capability'   => $this->args['capability'],
				'menu_hidden'       => false,
				'show_bar_menu'     => false,
				'show_sub_menu'     => false,
				'show_in_network'   => false,
				'show_in_customizer'=> false,
				'show_all_options'  => false,
				'show_search'       => false,
				'show_reset_all'    => false,
				'show_reset_section'=> false,
				'ajax_save'         => $this->args['ajax_save'],
			) );

			UPF::createSection( $option_id, array(
				'title'  => $this->args['page_title'],
				'fields' => array(
					array(
						'id'         => $this->args['field_id'],
						'type'       => 'resource_manager',
						'table'      => $this->table,
						'title_field'=> $this->args['title_field'],
						'fields'     => $this->args['fields'],
						'columns'    => $this->args['columns'],
						'per_page'   => $this->args['per_page'],
						'searchable' => $this->args['searchable'],
						'sortable'   => $this->args['sortable'],
						'stats'      => $this->args['stats'],
						'filters'    => $this->args['filters'],
						'empty_state'=> $this->args['empty_state'],
						'description'=> $this->args['description'],
						'form_layout'=> $this->args['form_layout'],
						'default_orderby' => $this->args['default_orderby'],
						'default_order'   => $this->args['default_order'],
						'option_id'  => $option_id,
						'manager'    => $this,
					),
				),
			) );
		}

		/**
		 * Enqueue assets on our admin page.
		 */
		public function enqueue_assets( string $hook ): void {

			if ( strpos( $hook, $this->args['menu_slug'] ) === false ) {
				return;
			}

			wp_enqueue_media();

			// Pass data to JS.
			wp_localize_script( 'upf-extended', 'upf_rm_config', array(
				'ajax_url' => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'upf_rm_nonce' ),
				'option_id'=> $this->args['option_id'],
				'field_id' => $this->args['field_id'],
			) );

			wp_localize_script( 'upf-extended', 'upfRmL10n', array(
				'addNew'           => __( 'Add New', 'upf' ),
				'editItem'         => __( 'Edit Item', 'upf' ),
				'save'             => __( 'Save', 'upf' ),
				'saving'           => __( 'Saving...', 'upf' ),
				'confirmDelete'    => __( 'Are you sure you want to delete this item?', 'upf' ),
				'confirmBulkDelete'=> __( 'Are you sure you want to delete the selected items?', 'upf' ),
			) );

			wp_add_inline_style( 'upf-extended', '
				/* resource_manager: hide UPF save/reset — CRUD is AJAX only */
				.upf-save,
				.upf-reset-section,
				.upf-reset-all,
				.upf-form-warning,
				.upf-expand-all,
				.upf-search { display: none !important; }

				/* resource_manager field wrapper — design-system spacing */
				.upf-field-resource_manager { border: none !important; padding: 1.5rem !important; }
				.upf-field-resource_manager > .upf-title { display: none !important; }
				.upf-field-resource_manager > .upf-fieldset { border: 0 !important; padding: 0 !important; }
				.upf-section-title { display: none !important; }
			' );
		}

		// ─── CRUD Methods ───────────────────────────────────────────

		/**
		 * Get a single record by ID.
		 *
		 * @param int $id
		 * @return array|null
		 */
		public function get_record( int $id ): ?array {
			global $wpdb;
			return $wpdb->get_row(
				$wpdb->prepare( "SELECT * FROM `{$this->table}` WHERE id = %d LIMIT 1", $id ),
				ARRAY_A
			) ?: null;
		}

		/**
		 * Columns that may safely appear in a WHERE clause.
		 *
		 * Built from the declared form fields and list columns, so a consumer
		 * can only ever scope by a column it actually declared. Never trust a
		 * request value against this list without an in_array() check — these
		 * names are interpolated into SQL, not bound as parameters.
		 *
		 * @return array
		 */
		protected function get_filterable_columns(): array {
			$allowed = array( 'id', 'created_at' );

			foreach ( $this->args['fields'] as $field ) {
				if ( ! empty( $field['id'] ) ) {
					$allowed[] = $field['id'];
				}
			}
			foreach ( $this->args['columns'] as $col ) {
				if ( ! empty( $col['id'] ) ) {
					$allowed[] = $col['id'];
				}
			}

			return array_values( array_unique( $allowed ) );
		}

		/**
		 * Resolve a filter id to its column/value constraint.
		 *
		 * @param string $filter_id
		 * @return array{column: string, value: mixed}|null Null when unscoped.
		 */
		protected function resolve_filter( string $filter_id ): ?array {
			if ( $filter_id === '' ) {
				return null;
			}

			foreach ( $this->args['filters'] as $filter ) {
				if ( ( $filter['id'] ?? '' ) !== $filter_id ) {
					continue;
				}
				$column = $filter['column'] ?? '';
				if ( $column === '' || ! in_array( $column, $this->get_filterable_columns(), true ) ) {
					return null;
				}
				return array(
					'column' => $column,
					'value'  => $filter['value'] ?? '',
				);
			}

			return null;
		}

		/**
		 * Count rows, optionally scoped to a single column/value pair.
		 *
		 * Shared by the stats cards and the filter tab counts.
		 *
		 * @param string $column Empty string counts every row.
		 * @param mixed  $value
		 * @return int
		 */
		public function count_records( string $column = '', $value = '' ): int {
			global $wpdb;

			if ( $column === '' || ! in_array( $column, $this->get_filterable_columns(), true ) ) {
				return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$this->table}`" );
			}

			return (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM `{$this->table}` WHERE `{$column}` = %s", $value )
			);
		}

		/**
		 * Paginate records.
		 *
		 * @param int    $page
		 * @param int    $per_page
		 * @param string $search
		 * @param string $orderby
		 * @param string $order
		 * @param string $filter    Filter id declared in the 'filters' config.
		 * @return array{items: array, total: int}
		 */
		public function list_records( int $page, int $per_page, string $search = '', string $orderby = '', string $order = 'DESC', string $filter = '' ): array {
			global $wpdb;

			$allowed = $this->get_sortable_columns();
			$orderby = in_array( $orderby, $allowed, true ) ? $orderby : $this->args['default_orderby'];
			$order   = strtoupper( $order ) === 'ASC' ? 'ASC' : 'DESC';
			$offset  = ( $page - 1 ) * $per_page;

			$title_field = $this->args['title_field'];

			// Build the WHERE clause from the (already whitelisted) search and
			// filter constraints. Column names are interpolated; values bound.
			$where  = array();
			$params = array();

			if ( $search !== '' ) {
				$where[]  = "`{$title_field}` LIKE %s";
				$params[] = '%' . $wpdb->esc_like( $search ) . '%';
			}

			$scope = $this->resolve_filter( $filter );
			if ( $scope !== null ) {
				$where[]  = "`{$scope['column']}` = %s";
				$params[] = $scope['value'];
			}

			$where_sql = $where ? ' WHERE ' . implode( ' AND ', $where ) : '';

			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM `{$this->table}`{$where_sql} ORDER BY `{$orderby}` {$order} LIMIT %d OFFSET %d",
					array_merge( $params, array( $per_page, $offset ) )
				),
				ARRAY_A
			);

			$total = $where
				? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$this->table}`{$where_sql}", $params ) )
				: (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$this->table}`" );

			return array(
				'items' => $rows ?: array(),
				'total' => $total,
			);
		}

		/**
		 * Create a new record.
		 *
		 * @param array $data Sanitized data.
		 * @return int|\WP_Error New ID or error.
		 */
		public function create_record( array $data ) {
			global $wpdb;

			$data = apply_filters( "upf_rm_before_save_{$this->args['option_id']}", $data, 0 );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			$result = $wpdb->insert( $this->table, $data );
			if ( $result === false ) {
				return new \WP_Error( 'db_error', __( 'Failed to create record.', 'upf' ) );
			}

			$id = (int) $wpdb->insert_id;
			do_action( "upf_rm_after_save_{$this->args['option_id']}", $id, $data, false );

			return $id;
		}

		/**
		 * Update an existing record.
		 *
		 * @param int   $id
		 * @param array $data Sanitized data.
		 * @return bool|\WP_Error
		 */
		public function update_record( int $id, array $data ) {
			global $wpdb;

			$data = apply_filters( "upf_rm_before_save_{$this->args['option_id']}", $data, $id );
			if ( is_wp_error( $data ) ) {
				return $data;
			}

			$result = $wpdb->update( $this->table, $data, array( 'id' => $id ) );
			if ( $result === false ) {
				return new \WP_Error( 'db_error', __( 'Failed to update record.', 'upf' ) );
			}

			do_action( "upf_rm_after_save_{$this->args['option_id']}", $id, $data, true );

			return true;
		}

		/**
		 * Delete a record.
		 *
		 * @param int $id
		 * @return bool
		 */
		public function delete_record( int $id ): bool {
			global $wpdb;

			do_action( "upf_rm_before_delete_{$this->args['option_id']}", $id );

			$result = $wpdb->delete( $this->table, array( 'id' => $id ) );
			return $result !== false;
		}

		/**
		 * Get sortable column keys from column definitions.
		 *
		 * @return array
		 */
		protected function get_sortable_columns(): array {
			$sortable = array( 'id', 'created_at' );
			foreach ( $this->args['columns'] as $col ) {
				if ( ! empty( $col['sortable'] ) && ! empty( $col['id'] ) ) {
					// A column may sort by a different DB column than it
					// displays — e.g. show published_at but order by created_at
					// so drafts (which have no publish date) still sort sanely.
					$sortable[] = $col['orderby'] ?? $col['id'];
				}
			}
			return array_values( array_unique( $sortable ) );
		}

		// ─── AJAX Handlers ──────────────────────────────────────────

		/**
		 * AJAX: List records (returns HTML).
		 */
		/**
		 * Whether an incoming AJAX request is addressed to THIS screen.
		 *
		 * The five upf_rm_* actions are global WordPress hooks, so every
		 * Resource Manager on the site subscribes to all of them. With one RM
		 * that is harmless; with two, whichever instance was constructed first
		 * answers for both — it lists its own table on the other's screen, and
		 * `ajax_save` writes the other screen's form into its own table. The
		 * request therefore has to name the screen it belongs to.
		 *
		 * A request that carries no option_id is treated as ours, so a caller
		 * still running the older script keeps working exactly as before.
		 *
		 * @return bool
		 */
		protected function owns_request(): bool {

			$requested = isset( $_POST['option_id'] ) ? sanitize_key( wp_unslash( $_POST['option_id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification

			return '' === $requested || $requested === $this->args['option_id'];
		}

		public function ajax_list(): void {

			check_ajax_referer( 'upf_rm_nonce', 'nonce' );

			// Not this screen's request — another Resource Manager will answer it.
			if ( ! $this->owns_request() ) {
				return;
			}

			if ( ! current_user_can( $this->args['capability'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Access denied.', 'upf' ) ) );
			}

			$page     = max( 1, (int) ( $_POST['page'] ?? 1 ) );
			$per_page = $this->clamp_per_page( $_POST['per_page'] ?? $this->args['per_page'] );
			$search   = sanitize_text_field( wp_unslash( $_POST['search'] ?? '' ) );
			$orderby  = sanitize_key( $_POST['orderby'] ?? '' );
			$order    = sanitize_key( $_POST['order'] ?? 'DESC' );
			$filter   = sanitize_key( $_POST['filter'] ?? '' );

			$result = $this->list_records( $page, $per_page, $search, $orderby, $order, $filter );

			ob_start();
			$this->render_list_rows( $result['items'], $page, $per_page, $result['total'], $search !== '' );
			$html = ob_get_clean();

			// Re-render the pager so page numbers stay in step with the new
			// result set — a filtered list rarely has the same page count.
			ob_start();
			$this->render_pagination( $page, $per_page, $result['total'] );
			$pagination = ob_get_clean();

			// Counts shift whenever a record is created or deleted, so refresh
			// the stat cards and tab badges alongside the rows.
			ob_start();
			$this->render_stats();
			$stats = ob_get_clean();

			wp_send_json_success( array(
				'html'       => $html,
				'pagination' => $pagination,
				'stats'      => $stats,
				'counts'     => $this->get_filter_counts(),
				'total'  => $result['total'],
				'pages'  => (int) ceil( $result['total'] / $per_page ),
				'page'   => $page,
			) );
		}

		/**
		 * AJAX: Get a single record for editing.
		 */
		public function ajax_get(): void {

			check_ajax_referer( 'upf_rm_nonce', 'nonce' );

			// Not this screen's request — another Resource Manager will answer it.
			if ( ! $this->owns_request() ) {
				return;
			}

			if ( ! current_user_can( $this->args['capability'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Access denied.', 'upf' ) ) );
			}

			$id = (int) ( $_POST['id'] ?? 0 );
			if ( ! $id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid ID.', 'upf' ) ) );
			}

			$record = $this->get_record( $id );
			if ( ! $record ) {
				wp_send_json_error( array( 'message' => __( 'Record not found.', 'upf' ) ) );
			}

			wp_send_json_success( array( 'record' => $record ) );
		}

		/**
		 * AJAX: Render form fields for inline accordion edit, populated with record data.
		 */
		public function ajax_get_form(): void {

			check_ajax_referer( 'upf_rm_nonce', 'nonce' );

			// Not this screen's request — another Resource Manager will answer it.
			if ( ! $this->owns_request() ) {
				return;
			}

			if ( ! current_user_can( $this->args['capability'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Access denied.', 'upf' ) ) );
			}

			$id = (int) ( $_POST['id'] ?? 0 );
			if ( ! $id ) {
				wp_send_json_error( array( 'message' => __( 'Invalid ID.', 'upf' ) ) );
			}

			$record = $this->get_record( $id );
			if ( ! $record ) {
				wp_send_json_error( array( 'message' => __( 'Record not found.', 'upf' ) ) );
			}

			ob_start();
			$this->render_form_fields( $record );
			$html = ob_get_clean();

			wp_send_json_success( array( 'html' => $html ) );
		}

		/**
		 * AJAX: Save (create or update) a record.
		 */
		/**
		 * A page size the list query can use: at least 1 (0 divided by zero
		 * further down, a negative one broke the SQL) and at most a ceiling,
		 * so one request cannot pull the whole table.
		 *
		 * The ceiling is 100, or the screen's own `per_page` if that is larger,
		 * and can be changed with the `upf_rm_max_per_page` filter.
		 *
		 * @param mixed $requested The submitted page size.
		 * @return int
		 */
		protected function clamp_per_page( $requested ): int {

			$default = max( 1, (int) $this->args['per_page'] );
			$max     = (int) apply_filters( 'upf_rm_max_per_page', max( 100, $default ), $this->args['option_id'] );
			$max     = max( 1, $max );

			$per_page = is_scalar( $requested ) ? (int) $requested : $default;

			if ( $per_page < 1 ) {
				$per_page = $default;
			}

			return min( $per_page, $max );
		}

		public function ajax_save(): void {

			check_ajax_referer( 'upf_rm_nonce', 'nonce' );

			// Not this screen's request — another Resource Manager will answer it.
			if ( ! $this->owns_request() ) {
				return;
			}

			if ( ! current_user_can( $this->args['capability'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Access denied.', 'upf' ) ) );
			}

			$id   = (int) ( $_POST['id'] ?? 0 );
			// WordPress slashes every request; unslash before sanitizing, or a
			// quote is stored as \' and comes back with its backslash.
			$data = ( isset( $_POST['data'] ) && is_array( $_POST['data'] ) ) ? wp_unslash( $_POST['data'] ) : array();

			// Sanitize data based on field definitions.
			$sanitized = $this->sanitize_data( $data );

			if ( is_wp_error( $sanitized ) ) {
				wp_send_json_error( array( 'message' => $sanitized->get_error_message() ) );
			}

			if ( $id ) {
				$result = $this->update_record( $id, $sanitized );
			} else {
				$result = $this->create_record( $sanitized );
			}

			if ( is_wp_error( $result ) ) {
				wp_send_json_error( array( 'message' => $result->get_error_message() ) );
			}

			$new_id = $id ?: (int) $result;

			wp_send_json_success( array(
				'id'      => $new_id,
				'message' => $id ? __( 'Record updated.', 'upf' ) : __( 'Record created.', 'upf' ),
			) );
		}

		/**
		 * AJAX: Delete a record.
		 */
		public function ajax_delete(): void {

			check_ajax_referer( 'upf_rm_nonce', 'nonce' );

			// Not this screen's request — another Resource Manager will answer it.
			if ( ! $this->owns_request() ) {
				return;
			}

			if ( ! current_user_can( $this->args['capability'] ) ) {
				wp_send_json_error( array( 'message' => __( 'Access denied.', 'upf' ) ) );
			}

			$ids = isset( $_POST['ids'] ) ? array_map( 'intval', (array) $_POST['ids'] ) : array();
			if ( empty( $ids ) ) {
				wp_send_json_error( array( 'message' => __( 'No IDs provided.', 'upf' ) ) );
			}

			$deleted = 0;
			foreach ( $ids as $id ) {
				if ( $this->delete_record( $id ) ) {
					$deleted++;
				}
			}

			wp_send_json_success( array(
				'deleted' => $deleted,
				'message' => sprintf( _n( '%d record deleted.', '%d records deleted.', $deleted, 'upf' ), $deleted ),
			) );
		}

		// ─── Sanitization ───────────────────────────────────────────

		/**
		 * Sanitize incoming data based on field definitions.
		 *
		 * @param array $data Raw data from POST.
		 * @return array|\WP_Error
		 */
		protected function sanitize_data( array $data ) {

			$sanitized = array();
			$errors    = array();

			foreach ( $this->args['fields'] as $field ) {

				$id  = $field['id'] ?? '';
				$val = $data[ $id ] ?? '';

				if ( empty( $id ) ) {
					continue;
				}

				// Check required.
				if ( ! empty( $field['required'] ) && empty( $val ) ) {
					$errors[] = sprintf( __( '%s is required.', 'upf' ), $field['title'] ?? $id );
					continue;
				}

				// Sanitize based on field type.
				$type = $field['type'] ?? 'text';
				$sanitized[ $id ] = $this->sanitize_field( $val, $type, $field );
			}

			if ( ! empty( $errors ) ) {
				return new \WP_Error( 'validation', implode( ' ', $errors ) );
			}

			return $sanitized;
		}

		/**
		 * Sanitize a single field value based on its type.
		 *
		 * @param mixed  $value
		 * @param string $type
		 * @param array  $field
		 * @return mixed
		 */
		protected function sanitize_field( $value, string $type, array $field ) {

			switch ( $type ) {
				case 'text':
				case 'datetime':
					return sanitize_text_field( $value );

				case 'textarea':
					return sanitize_textarea_field( $value );

				case 'wp_editor':
					return wp_kses_post( $value );

				case 'media':
					return (int) $value;

				case 'select':
					if ( ! empty( $field['multiple'] ) ) {
						$value = is_array( $value ) ? array_map( 'sanitize_key', $value ) : array();
						return $this->keep_offered_options( $value, $field, true );
					}
					return $this->keep_offered_options( sanitize_key( $value ), $field, false );

				case 'switcher':
					return ! empty( $value ) ? 1 : 0;

				case 'checkbox':
					return ! empty( $value ) ? 1 : 0;

				case 'radio':
					return $this->keep_offered_options( sanitize_key( $value ), $field, false );

				case 'number':
					return (float) $value;

				case 'url':
					return esc_url_raw( $value );

				case 'icon':
					return sanitize_text_field( $value );

				default:
					if ( is_array( $value ) ) {
						return array_map( 'sanitize_text_field', $value );
					}
					return sanitize_text_field( $value );
			}
		}

		/**
		 * Drop a select or radio value the field does not offer.
		 *
		 * Only when the field lists its options as an array: a provider name
		 * ('users', 'roles'), a callback or an AJAX search builds them at render
		 * time, and the list seen here may not be the one the form showed.
		 * Keys are compared the way values are sanitized (sanitize_key), and
		 * option groups are looked into.
		 *
		 * @param mixed $value    Sanitized value (an array when multiple).
		 * @param array $field    Field definition.
		 * @param bool  $multiple Whether the value is a list.
		 * @return mixed
		 */
		protected function keep_offered_options( $value, array $field, bool $multiple ) {

			if ( ! isset( $field['options'] ) || ! is_array( $field['options'] ) || ! empty( $field['ajax'] ) ) {
				return $value;
			}

			$offered = array( '' );

			foreach ( $field['options'] as $key => $label ) {
				if ( is_array( $label ) ) {
					foreach ( array_keys( $label ) as $group_key ) {
						$offered[] = sanitize_key( (string) $group_key );
					}
				} else {
					$offered[] = sanitize_key( (string) $key );
				}
			}

			if ( $multiple ) {
				return array_values( array_filter( (array) $value, static function ( $item ) use ( $offered ) {
					return in_array( $item, $offered, true );
				} ) );
			}

			return in_array( $value, $offered, true ) ? $value : '';
		}

		// ─── Form Rendering ─────────────────────────────────────────

		/**
		 * Restore a stored value to the shape its field expects.
		 *
		 * Array-valued fields (multi-selects, repeaters) are persisted as JSON
		 * strings. Handing that raw string back to UPF::field() makes the field
		 * render the JSON blob as a single bogus option and lose the real
		 * selection — so a round-trip through the edit form would silently wipe
		 * the value. Decode before rendering.
		 *
		 * @param array $field UPF field definition.
		 * @param mixed $value Raw value as stored.
		 * @return mixed
		 */
		protected function hydrate_field_value( array $field, $value ) {

			$expects_array = ! empty( $field['multiple'] )
				|| in_array( $field['type'] ?? '', array( 'repeater', 'group', 'group_extend', 'sorter', 'fieldset' ), true );

			if ( ! $expects_array || ! is_string( $value ) || $value === '' ) {
				return $value;
			}

			$decoded = json_decode( $value, true );

			// Only accept a decode that actually produced the expected shape;
			// anything else is left untouched.
			return is_array( $decoded ) ? $decoded : $value;
		}

		/**
		 * Render the form fields, grouped into sections and columns.
		 *
		 * Fields opt in with 'section' (a heading label) and 'column'
		 * ('main' or 'side'). When no field declares either, the fields render
		 * as a plain stack — so existing consumers are unaffected.
		 *
		 * @param array $record Record to populate from; empty for a new record.
		 */
		public function render_form_fields( array $record = array() ): void {

			$fields      = $this->args['fields'];
			$form_unique = 'upf_rm_form_' . $this->args['field_id'];

			$layout = $this->args['form_layout'];

			// Bucket fields by column, preserving declaration order within each.
			$columns  = array( 'main' => array(), 'side' => array() );
			$sectioned = false;

			foreach ( $fields as $field ) {
				// 'single' collapses everything into one column, so a consumer
				// can keep its section grouping without the split layout.
				$column = ( $layout !== 'single' && ( $field['column'] ?? 'main' ) === 'side' )
					? 'side'
					: 'main';

				$section = $field['section'] ?? '';
				if ( $section !== '' ) {
					$sectioned = true;
				}
				$columns[ $column ][ $section ][] = $field;
			}

			$has_side = ! empty( $columns['side'] ) || ( $layout === 'split' );

			if ( ! $sectioned && ! $has_side ) {
				foreach ( $fields as $field ) {
					$this->render_single_field( $field, $record, $form_unique );
				}
				return;
			}

			echo '<div class="upf-rm-form-grid' . ( $has_side ? ' upf-rm-form-grid-split' : '' ) . '">';

			foreach ( array( 'main', 'side' ) as $column ) {
				if ( empty( $columns[ $column ] ) ) {
					continue;
				}

				echo '<div class="upf-rm-form-col upf-rm-form-col-' . esc_attr( $column ) . '">';

				foreach ( $columns[ $column ] as $section => $section_fields ) {
					echo '<div class="upf-rm-form-section">';

					if ( $section !== '' ) {
						echo '<div class="upf-rm-form-section-head">'
							. '<span class="upf-rm-form-section-title">' . esc_html( $section ) . '</span>'
							. '</div>';
					}

					echo '<div class="upf-rm-form-section-body">';
					foreach ( $section_fields as $field ) {
						$this->render_single_field( $field, $record, $form_unique );
					}
					echo '</div>';

					echo '</div>';
				}

				echo '</div>';
			}

			echo '</div>';
		}

		/**
		 * Render one form field with its value hydrated.
		 *
		 * @param array  $field
		 * @param array  $record
		 * @param string $form_unique
		 */
		protected function render_single_field( array $field, array $record, string $form_unique ): void {

			$key     = $field['id'] ?? '';
			$default = $field['default'] ?? '';

			// Not every field maps onto a column of the same name — a value may
			// live inside a JSON payload shared with others, or be derived. A
			// 'value_callback' receives the whole record and returns the value,
			// so such a field round-trips through the edit form instead of
			// silently reverting to its default.
			if ( isset( $field['value_callback'] ) && is_callable( $field['value_callback'] ) ) {
				$value = empty( $record )
					? $default
					: call_user_func( $field['value_callback'], $record, $field );
			} else {
				$value = ( $key !== '' && array_key_exists( $key, $record ) )
					? $record[ $key ]
					: $default;
			}

			UPF::field( $field, $this->hydrate_field_value( $field, $value ), $form_unique, 'field/resource-manager' );
		}

		// ─── Rendering Helpers ──────────────────────────────────────

		/**
		 * Render the KPI stat card row. No-op when no stats are configured.
		 */
		public function render_stats(): void {

			if ( empty( $this->args['stats'] ) ) {
				return;
			}

			echo '<div class="upf-rm-stats">';

			foreach ( $this->args['stats'] as $stat ) {
				$color = $stat['color'] ?? 'primary';
				$count = $this->count_records( $stat['column'] ?? '', $stat['value'] ?? '' );

				echo '<div class="upf-rm-stat upf-rm-stat-' . esc_attr( $color ) . '">';
				if ( ! empty( $stat['icon'] ) ) {
					echo '<span class="upf-rm-stat-icon" aria-hidden="true">'
						. '<i class="' . esc_attr( $stat['icon'] ) . '"></i>'
						. '</span>';
				}
				echo '<span class="upf-rm-stat-body">'
					. '<span class="upf-rm-stat-value">' . esc_html( number_format_i18n( $count ) ) . '</span>'
					. '<span class="upf-rm-stat-label">' . esc_html( $stat['label'] ?? '' ) . '</span>'
					. '</span>';
				echo '</div>';
			}

			echo '</div>';
		}

		/**
		 * Current count for each configured filter, keyed by filter id.
		 *
		 * @return array
		 */
		public function get_filter_counts(): array {
			$counts = array();

			foreach ( $this->args['filters'] as $filter ) {
				$id = $filter['id'] ?? '';
				if ( $id === '' ) {
					continue;
				}
				$counts[ $id ] = $this->count_records( $filter['column'] ?? '', $filter['value'] ?? '' );
			}

			return $counts;
		}

		/**
		 * Render the filter pill tabs. No-op when no filters are configured.
		 */
		public function render_filters(): void {

			if ( empty( $this->args['filters'] ) ) {
				return;
			}

			$counts  = $this->get_filter_counts();
			$default = $this->args['filters'][0]['id'] ?? '';

			echo '<div class="upf-rm-filters" role="tablist">';

			foreach ( $this->args['filters'] as $filter ) {
				$id     = $filter['id'] ?? '';
				$active = ( $id === $default );

				echo '<button type="button" role="tab"'
					. ' class="upf-rm-filter' . ( $active ? ' is-active' : '' ) . '"'
					. ' data-filter="' . esc_attr( $id ) . '"'
					. ' aria-selected="' . ( $active ? 'true' : 'false' ) . '">'
					. '<span class="upf-rm-filter-label">' . esc_html( $filter['label'] ?? $id ) . '</span>'
					. '<span class="upf-rm-filter-count" data-filter-count="' . esc_attr( $id ) . '">'
					. esc_html( number_format_i18n( $counts[ $id ] ?? 0 ) )
					. '</span>'
					. '</button>';
			}

			echo '</div>';
		}

		/**
		 * Sortable columns paired with their display labels.
		 *
		 * @return array
		 */
		public function get_sort_options(): array {
			$options = array();

			foreach ( $this->args['columns'] as $col ) {
				if ( empty( $col['sortable'] ) || empty( $col['id'] ) ) {
					continue;
				}
				$options[] = array(
					'id'    => $col['orderby'] ?? $col['id'],
					'label' => $col['title'] ?? $col['id'],
				);
			}

			return $options;
		}

		/**
		 * Render the sort control row.
		 *
		 * The AJAX list handler already honours orderby/order; this simply
		 * gives the user a way to set them.
		 */
		public function render_sortbar(): void {

			$options = $this->get_sort_options();

			if ( ! $this->args['sortable'] || count( $options ) < 2 ) {
				return;
			}

			$default_orderby = $this->args['default_orderby'];
			$default_order   = strtoupper( $this->args['default_order'] ) === 'ASC' ? 'ASC' : 'DESC';

			echo '<div class="upf-rm-sortbar">';
			echo '<span class="upf-rm-sortbar-label">' . esc_html__( 'Sort by', 'upf' ) . '</span>';

			foreach ( $options as $option ) {
				$active = ( $option['id'] === $default_orderby );
				$order  = $active ? $default_order : 'DESC';

				echo '<button type="button"'
					. ' class="upf-rm-sort' . ( $active ? ' is-active' : '' ) . '"'
					. ' data-orderby="' . esc_attr( $option['id'] ) . '"'
					. ' data-order="' . esc_attr( $order ) . '"'
					. ' aria-pressed="' . ( $active ? 'true' : 'false' ) . '">'
					. '<span>' . esc_html( $option['label'] ) . '</span>'
					. '<i class="upf-rm-sort-arrow fas fa-arrow-down" aria-hidden="true"></i>'
					. '</button>';
			}

			echo '</div>';
		}

		/**
		 * Render the pager.
		 *
		 * Emits the record count always, but the page links only when there is
		 * more than one page — a single-page pager is pure noise.
		 *
		 * @param int $page
		 * @param int $per_page
		 * @param int $total
		 */
		public function render_pagination( int $page, int $per_page, int $total ): void {

			$per_page = max( 1, $per_page );
			$pages    = max( 1, (int) ceil( $total / $per_page ) );
			$curr     = min( max( 1, $page ), $pages );

			echo '<div class="upf-rm-pagination">';

			echo '<span class="upf-rm-pagination-info">'
				. esc_html( sprintf(
					/* translators: %s: number of records. */
					_n( '%s record', '%s records', $total, 'upf' ),
					number_format_i18n( $total )
				) )
				. '</span>';

			if ( $pages > 1 ) {
				echo '<nav class="upf-rm-pagination-nav" aria-label="' . esc_attr__( 'Resource navigation', 'upf' ) . '">';
				echo '<ul class="pagination upf-rm-pagination-list">';

				echo '<li class="page-item first' . ( $curr <= 1 ? ' disabled' : '' ) . '">'
					. '<a class="page-link upf-rm-page-first" href="javascript:void(0);" aria-label="' . esc_attr__( 'First page', 'upf' ) . '">'
					. '<i class="dashicons dashicons-controls-back"></i></a></li>';
				echo '<li class="page-item prev' . ( $curr <= 1 ? ' disabled' : '' ) . '">'
					. '<a class="page-link upf-rm-page-prev" href="javascript:void(0);" aria-label="' . esc_attr__( 'Previous page', 'upf' ) . '">'
					. '<i class="dashicons dashicons-arrow-left-alt2"></i></a></li>';

				$start = max( 1, $curr - 2 );
				$end   = min( $pages, $curr + 2 );

				if ( $start > 1 ) {
					echo '<li class="page-item"><a class="page-link upf-rm-page-num" data-page="1" href="javascript:void(0);">1</a></li>';
					if ( $start > 2 ) {
						echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
					}
				}
				for ( $i = $start; $i <= $end; $i++ ) {
					echo '<li class="page-item' . ( $i === $curr ? ' active' : '' ) . '">'
						. '<a class="page-link upf-rm-page-num" data-page="' . esc_attr( $i ) . '" href="javascript:void(0);">'
						. esc_html( number_format_i18n( $i ) ) . '</a></li>';
				}
				if ( $end < $pages ) {
					if ( $end < $pages - 1 ) {
						echo '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
					}
					echo '<li class="page-item"><a class="page-link upf-rm-page-num" data-page="' . esc_attr( $pages ) . '" href="javascript:void(0);">' . esc_html( number_format_i18n( $pages ) ) . '</a></li>';
				}

				echo '<li class="page-item next' . ( $curr >= $pages ? ' disabled' : '' ) . '">'
					. '<a class="page-link upf-rm-page-next" href="javascript:void(0);" aria-label="' . esc_attr__( 'Next page', 'upf' ) . '">'
					. '<i class="dashicons dashicons-arrow-right-alt2"></i></a></li>';
				echo '<li class="page-item last' . ( $curr >= $pages ? ' disabled' : '' ) . '">'
					. '<a class="page-link upf-rm-page-last" href="javascript:void(0);" aria-label="' . esc_attr__( 'Last page', 'upf' ) . '">'
					. '<i class="dashicons dashicons-controls-forward"></i></a></li>';

				echo '</ul>';
				echo '</nav>';
			}

			echo '</div>';
		}

		/**
		 * Render the empty state.
		 *
		 * Distinguishes "nothing here yet" (offer the primary action) from
		 * "your search matched nothing" (offer to clear the search).
		 *
		 * @param bool $is_search Whether a search/filter produced the empty set.
		 */
		public function render_empty_state( bool $is_search = false ): void {

			$config = $this->args['empty_state'];

			echo '<div class="upf-rm-empty' . ( $is_search ? ' upf-rm-empty-search' : '' ) . '">';

			$icon = $is_search
				? 'fas fa-search'
				: ( $config['icon'] ?? 'fas fa-inbox' );

			echo '<span class="upf-rm-empty-icon" aria-hidden="true"><i class="' . esc_attr( $icon ) . '"></i></span>';

			$title = $is_search
				? __( 'No matching results', 'upf' )
				: ( $config['title'] ?? __( 'Nothing here yet', 'upf' ) );

			$text = $is_search
				? __( 'Try a different search term, or clear the search to see everything.', 'upf' )
				: ( $config['text'] ?? __( 'Create your first item to get started.', 'upf' ) );

			echo '<span class="upf-rm-empty-title">' . esc_html( $title ) . '</span>';
			echo '<span class="upf-rm-empty-text">' . esc_html( $text ) . '</span>';

			if ( $is_search ) {
				echo '<button type="button" class="upf-rm-empty-cta upf-rm-empty-clear">'
					. esc_html__( 'Clear search', 'upf' )
					. '</button>';
			} else {
				echo '<button type="button" class="upf-rm-empty-cta upf-rm-empty-add">'
					. esc_html( $config['cta_label'] ?? __( 'Add New', 'upf' ) )
					. '</button>';
			}

			echo '</div>';
		}

		/**
		 * Render list table rows (used by initial render + AJAX refresh).
		 *
		 * @param array $items
		 * @param int   $page
		 * @param int   $per_page
		 * @param int   $total
		 * @param bool  $is_search Whether the current result set is filtered.
		 */
		public function render_list_rows( array $items, int $page, int $per_page, int $total, bool $is_search = false ): void {

			$columns    = $this->args['columns'];
			$title_field= $this->args['title_field'];
			$option_id  = $this->args['option_id'];
			$field_id   = $this->args['field_id'];

			if ( empty( $items ) ) {
				$this->render_empty_state( $is_search );
				return;
			}

			// Split the columns into the three row regions once, up front:
			// the leading tile, the meta line under the title, and the badges
			// on the trailing edge.
			$leading = null;
			$meta    = array();
			$badges  = array();

			foreach ( $columns as $col ) {
				if ( ( $col['id'] ?? '' ) === $title_field ) {
					continue;
				}
				if ( ( $col['type'] ?? '' ) === 'leading' ) {
					$leading = $col;
				} elseif ( ( $col['position'] ?? '' ) === 'meta' ) {
					$meta[] = $col;
				} else {
					$badges[] = $col;
				}
			}

			foreach ( $items as $item ) {
				// ── Accordion item (matches group_extend pattern) ──
				echo '<div class="upf-rm-item" data-id="' . esc_attr( $item['id'] ) . '">';

				// ── Title bar (clickable, like upf-group-extend-title) ──
				echo '<h4 class="upf-rm-title">';

				// Checkbox (always visible, before title — like group_extend enable)
				echo '<span class="upf-rm-helper-cb">';
				echo '<input type="checkbox" name="rm_ids[]" value="' . esc_attr( $item['id'] ) . '"'
					. ' aria-label="' . esc_attr__( 'Select item', 'upf' ) . '" />';
				echo '</span>';

				// Accordion dropdown icon (matches group_extend jQuery UI accordion)
				echo '<span class="upf-group-extend-header-icon fas fa-angle-right" aria-hidden="true"></span>';

				// Leading tile (icon/avatar), when a column opts into it.
				if ( $leading !== null ) {
					echo $this->render_leading_tile( $item, $leading );
				}

				// ── Primary region: title + meta line ──
				echo '<span class="upf-rm-primary">';

				$title_val = $item[ $title_field ] ?? '';
				if ( $title_val === '' ) {
					$title_val = __( '(no title)', 'upf' );
				}
				echo '<span class="upf-rm-title-text">' . esc_html( $title_val ) . '</span>';

				if ( ! empty( $meta ) ) {
					$parts = array();
					foreach ( $meta as $col ) {
						$rendered = $this->render_column_value( $item, $col );
						if ( $rendered !== '' && $rendered !== '&mdash;' ) {
							$parts[] = '<span class="upf-rm-metaline-item upf-rm-metaline-' . esc_attr( $col['id'] ) . '">'
								. ( ! empty( $col['icon'] ) ? '<i class="' . esc_attr( $col['icon'] ) . '" aria-hidden="true"></i>' : '' )
								. $rendered
								. '</span>';
						}
					}
					if ( ! empty( $parts ) ) {
						echo '<span class="upf-rm-metaline">' . implode( '', $parts ) . '</span>';
					}
				}

				echo '</span>'; // .upf-rm-primary

				// Helper area (trailing edge: badges, date, delete)
				echo '<span class="upf-rm-helper">';

				foreach ( $badges as $col ) {
					$col_id   = $col['id'];
					$col_type = $col['type'] ?? 'text';

					if ( $col_type === 'status' ) {
						$status_val = $item[ $col_id ] ?? '';
						echo '<span class="upf-rm-status upf-rm-status-' . esc_attr( $status_val ) . '">'
							. esc_html( $this->get_status_label( $status_val, $col ) )
							. '</span>';
					} elseif ( $col_type === 'date' ) {
						$date_val = $item[ $col_id ] ?? '';
						if ( ! empty( $date_val ) && $date_val !== '0000-00-00 00:00:00' ) {
							echo '<span class="upf-rm-meta-date" title="'
								. esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $date_val ) ) )
								. '">'
								. esc_html( wp_date( get_option( 'date_format' ), strtotime( $date_val ) ) )
								. '</span>';
						}
					} else {
						$rendered = $this->render_column_value( $item, $col );
						if ( $rendered === '&mdash;' ) {
							continue; // Don't spend row width on an em dash.
						}
						echo '<span class="upf-rm-meta upf-rm-meta-' . esc_attr( $col_id ) . '">'
							. $rendered
							. '</span>';
					}
				}

				// Delete button (hidden, reveal on hover — like group_extend remove)
				echo '<button type="button" class="upf-group-extend-remove upf-rm-delete" aria-label="' . esc_attr__( 'Delete', 'upf' ) . '">'
					. '<i class="fas fa-trash-alt" aria-hidden="true"></i>'
					. '</button>';

				echo '</span>'; // .upf-rm-helper

				echo '</h4>';

				// ── Accordion content (inline edit form) ─────────
				echo '<div class="upf-rm-item-content" style="display:none;">';
				echo '<div class="upf-rm-item-form-body"></div>';
				echo '<div class="upf-rm-item-form-footer">'
					. '<button type="button" class="upf-rm-item-save-btn">'
						. '<span>' . esc_html__( 'Save', 'upf' ) . '</span>'
					. '</button>'
					. '<button type="button" class="upf-rm-item-cancel-btn">'
						. esc_html__( 'Cancel', 'upf' )
					. '</button>'
					. '<span class="upf-rm-form-message"></span>'
					. '</div>';
				echo '</div>'; // .upf-rm-item-content

				echo '</div>'; // .upf-rm-item
			}
		}

		/**
		 * Human-readable label for a status value.
		 *
		 * Consumers supply a 'labels' map on the column so the strings are
		 * translatable; ucfirst() is only the last resort.
		 *
		 * @param string $value
		 * @param array  $col
		 * @return string
		 */
		protected function get_status_label( string $value, array $col ): string {
			$labels = $col['labels'] ?? array();
			return $labels[ $value ] ?? ucfirst( str_replace( '_', ' ', $value ) );
		}

		/**
		 * Render the leading tile that opens a row.
		 *
		 * Three interchangeable sources, so the same column type serves an
		 * icon-per-record resource (announcements), a severity-mapped one
		 * (tickets) and an author avatar (messages):
		 *
		 *   'avatar_field' → user id, rendered as that user's avatar
		 *   'map'          → value => [icon, color] lookup
		 *   otherwise      → the column value is itself an icon class
		 *
		 * Per-record colours come from 'color_field' / 'bg_field'; without
		 * them the tile falls back to a semantic tinted class.
		 *
		 * @param array $item
		 * @param array $col
		 * @return string
		 */
		/**
		 * Sanitize a CSS colour, allowing alpha.
		 *
		 * sanitize_hex_color() rejects anything that is not #rgb / #rrggbb, so
		 * a colour chosen with reduced opacity is silently discarded. Accept
		 * hex plus rgb()/rgba() and reject everything else — the result is
		 * interpolated into a style attribute, so it must not be free-form.
		 *
		 * @param mixed $value
		 * @return string Empty string when the value is not a colour.
		 */
		protected function sanitize_css_color( $value ): string {

			$value = trim( (string) $value );

			if ( $value === '' ) {
				return '';
			}

			$hex = sanitize_hex_color( $value );

			if ( ! empty( $hex ) ) {
				return $hex;
			}

			$rgb = '\s*(\d{1,3})\s*';
			$alpha = '\s*(?:0|1|0?\.\d+)\s*';

			if ( preg_match( "/^rgba?\({$rgb},{$rgb},{$rgb}(?:,{$alpha})?\)$/i", $value, $m ) ) {
				// Reject out-of-range channels rather than emitting invalid CSS.
				foreach ( array( $m[1], $m[2], $m[3] ) as $channel ) {
					if ( (int) $channel > 255 ) {
						return '';
					}
				}
				return $value;
			}

			return '';
		}

		protected function render_leading_tile( array $item, array $col ): string {

			$value = $item[ $col['id'] ] ?? '';

			// Avatar variant — takes precedence when configured.
			if ( ! empty( $col['avatar_field'] ) ) {
				$user_id = (int) ( $item[ $col['avatar_field'] ] ?? 0 );
				if ( $user_id > 0 ) {
					return '<span class="upf-rm-tile upf-rm-tile-avatar">'
						. get_avatar( $user_id, 36, '', '', array( 'extra_attr' => 'aria-hidden="true"' ) )
						. '</span>';
				}
			}

			$color = $col['color'] ?? 'primary';
			$icon  = '';

			// Mapped variant — value drives both icon and semantic colour.
			if ( ! empty( $col['map'] ) && isset( $col['map'][ $value ] ) ) {
				$mapped = $col['map'][ $value ];
				$icon   = $mapped['icon'] ?? '';
				$color  = $mapped['color'] ?? $color;
			} elseif ( is_string( $value ) && $value !== '' ) {
				$icon = $value;
			}

			if ( $icon === '' ) {
				$icon = $col['fallback'] ?? 'fas fa-circle';
			}

			// Per-record colours, when the resource stores them.
			$style = '';
			if ( ! empty( $col['bg_field'] ) && ! empty( $item[ $col['bg_field'] ] ) ) {
				$background = $this->sanitize_css_color( $item[ $col['bg_field'] ] );
				if ( $background !== '' ) {
					$style .= 'background:' . $background . ';';
				}
			}
			if ( ! empty( $col['color_field'] ) && ! empty( $item[ $col['color_field'] ] ) ) {
				$foreground = $this->sanitize_css_color( $item[ $col['color_field'] ] );
				if ( $foreground !== '' ) {
					$style .= 'color:' . $foreground . ';';
				}
			}

			return '<span class="upf-rm-tile upf-rm-tile-' . esc_attr( $color ) . '"'
				. ( $style !== '' ? ' style="' . esc_attr( $style ) . '"' : '' )
				. ' aria-hidden="true">'
				. '<i class="' . esc_attr( $icon ) . '"></i>'
				. '</span>';
		}

		/**
		 * Render a column value based on its type.
		 *
		 * @param array $item
		 * @param array $col
		 * @return string
		 */
		protected function render_column_value( array $item, array $col ): string {

			$col_id = $col['id'];
			$value  = $item[ $col_id ] ?? '';
			$type   = $col['type'] ?? 'text';

			switch ( $type ) {
				case 'image':
					if ( empty( $value ) ) {
						return '&mdash;';
					}
					$img = wp_get_attachment_image( (int) $value, array( 60, 60 ) );
					return $img ?: '&mdash;';

				case 'status':
					return '<span class="upf-rm-status upf-rm-status-' . esc_attr( $value ) . '">'
						. esc_html( $this->get_status_label( (string) $value, $col ) )
						. '</span>';

				// Generic value => label/colour badge. Unlike 'status' (which
				// keys its palette off the raw value) this lets a consumer map
				// arbitrary values onto the semantic colours explicitly.
				case 'badge':
					if ( $value === '' || $value === null ) {
						return '&mdash;';
					}
					$map   = $col['map'] ?? array();
					$entry = $map[ $value ] ?? array();
					$color = $entry['color'] ?? ( $col['color'] ?? 'secondary' );
					$label = $entry['label'] ?? $this->get_status_label( (string) $value, $col );
					$icon  = $entry['icon'] ?? '';

					return '<span class="upf-rm-badge upf-rm-badge-' . esc_attr( $color ) . '">'
						. ( $icon !== '' ? '<i class="' . esc_attr( $icon ) . '" aria-hidden="true"></i>' : '' )
						. esc_html( $label )
						. '</span>';

				case 'date':
					if ( empty( $value ) || $value === '0000-00-00 00:00:00' ) {
						return '&mdash;';
					}
					return esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $value ) ) );

				case 'boolean':
					return ! empty( $value ) ? '&#9989;' : '&mdash;';

				case 'pinned':
					if ( empty( $value ) ) {
						return '&mdash;';
					}
					return '<span class="upf-rm-pin-badge">'
						. '<i class="' . esc_attr( $col['icon'] ?? 'fas fa-thumbtack' ) . '" aria-hidden="true"></i>'
						. esc_html( $col['label_on'] ?? __( 'Pinned', 'upf' ) )
						. '</span>';

				case 'roles':
					if ( empty( $value ) ) {
						return esc_html__( 'All Users', 'upf' );
					}
					$roles = json_decode( $value, true );
					if ( ! is_array( $roles ) || in_array( 'all', $roles, true ) ) {
						return esc_html__( 'All Users', 'upf' );
					}
					$wp_roles = wp_roles();
					$labels   = array();
					foreach ( $roles as $slug ) {
						$labels[] = isset( $wp_roles->roles[ $slug ] )
							? translate_user_role( $wp_roles->roles[ $slug ]['name'] )
							: esc_html( $slug );
					}
					return esc_html( implode( ', ', $labels ) );

				case 'callback':
					$cb = $col['callback'] ?? null;
					if ( is_callable( $cb ) ) {
						return call_user_func( $cb, $item, $col );
					}
					return esc_html( $value );

				default:
					return esc_html( $value );
			}
		}
	}
}

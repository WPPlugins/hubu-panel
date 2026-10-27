<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: scanner
 *
 * Generic async "scan and pick" panel: a row of scan-action buttons, a
 * results region and a save button, styled by the Hubu design tokens.
 *
 * The field renders structure and styling only — it saves nothing and
 * fetches nothing itself. The consumer binds its own script to the
 * rendered hooks:
 *
 *   [data-scanner-action="<key>"]   scan trigger buttons
 *   .upf--scanner-status            loading/feedback row (hidden by default)
 *   .upf--scanner-results           container the consumer renders into
 *   .upf--scanner-save              save button (hidden by default)
 *   .upf--scanner-save-note         inline feedback next to the save button
 *                                   (add .upf--scanner-save-note--error to alert)
 *
 * Result markup contract (what the consumer script should render, so the
 * bundled stylesheet applies):
 *
 *   .upf--scanner-group           one result section
 *     > header                    holds an <h4> title + .upf--scanner-count pill
 *     > ul > li                   one row per result (.upf--scanner-row--muted to dim)
 *   .upf--scanner-badge           tinted tag; add one tone modifier:
 *                                 .upf--scanner-badge--{primary|secondary|success
 *                                 |danger|warning|info}
 *   .upf--scanner-handle          monospace identifier
 *   .upf--scanner-src             muted, truncated path
 *
 * Modifiers carry the field prefix on purpose — bare `.is-{tone}` utility
 * names are already claimed by admin stylesheets and would repaint these.
 *
 * Field args:
 *   'actions'    => array( 'key' => 'Button label', ... )  scan buttons
 *   'save_label' => string                                 save button text
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_scanner' ) ) {
  class UPF_Field_scanner extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $args = wp_parse_args( $this->field, array(
        'actions'    => array(),
        'save_label' => esc_html__( 'Save selections', 'upf' ),
      ) );

      echo $this->field_before();

      echo '<div class="upf--scanner">';

      if ( ! empty( $args['actions'] ) && is_array( $args['actions'] ) ) {
        echo '<div class="upf--scanner-actions">';
        foreach ( $args['actions'] as $key => $label ) {
          echo '<button type="button" class="upf--scanner-action" data-scanner-action="'. esc_attr( $key ) .'">'. esc_html( $label ) .'</button>';
        }
        echo '</div>';
      }

      echo '<div class="upf--scanner-status" hidden>';
      echo '<span class="upf--scanner-spinner" aria-hidden="true"></span>';
      echo '<span class="upf--scanner-status-text" role="status"></span>';
      echo '</div>';

      echo '<div class="upf--scanner-results"></div>';

      echo '<div class="upf--scanner-footer" hidden>';
      echo '<button type="button" class="upf--scanner-save">'. esc_html( $args['save_label'] ) .'</button>';
      echo '<span class="upf--scanner-save-note" role="status"></span>';
      echo '</div>';

      echo '</div>';

      echo $this->field_after();

    }

    public function enqueue() {

      if ( wp_style_is( 'upf-field-scanner', 'enqueued' ) ) {
        return;
      }

      // UPF::$version only moves on framework releases, so a field-level
      // style fix would sit behind browser caches until the next bump.
      // The file's own mtime tracks every edit.
      $path    = UPF::$dir . '/fields/scanner/scanner.css';
      $version = file_exists( $path ) ? (string) filemtime( $path ) : UPF::$version;

      wp_enqueue_style( 'upf-field-scanner', UPF::include_plugin_url( 'fields/scanner/scanner.css' ), array( 'upf-hubu-tokens' ), $version );

    }

  }
}

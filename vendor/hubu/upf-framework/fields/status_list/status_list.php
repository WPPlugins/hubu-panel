<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: status_list
 *
 * A read-only list of status rows: tone dot, title, message and an optional
 * action button. Render-only — the consumer supplies the data.
 *
 * Field args:
 *   'summary' => string   // optional heading line above the list
 *   'items'   => array of array(
 *      'tone'         => string,  // primary|secondary|success|danger|warning|info
 *      'title'        => string,
 *      'message'      => string,
 *      'action_label' => string,  // optional; omit to render no button
 *      'action_url'   => string,  // in-page tab links may start with '#'
 *   )
 *
 * Markup contract:
 *   .upf--status-list > .upf--status-summary + ul > li.upf--status-row(.upf--status-row--{tone})
 *
 * @since 1.1.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_status_list' ) ) {
  class UPF_Field_status_list extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $items   = ( ! empty( $this->field['items'] ) && is_array( $this->field['items'] ) ) ? $this->field['items'] : array();
      $summary = ( ! empty( $this->field['summary'] ) ) ? $this->field['summary'] : '';

      echo $this->field_before();

      echo '<div class="upf--status-list">';

      if ( $summary ) {
        echo '<div class="upf--status-summary">'. esc_html( $summary ) .'</div>';
      }

      if ( ! empty( $items ) ) {

        echo '<ul>';

        foreach ( $items as $item ) {

          $tone = ( ! empty( $item['tone'] ) ) ? sanitize_html_class( $item['tone'] ) : 'secondary';

          echo '<li class="upf--status-row upf--status-row--'. esc_attr( $tone ) .'">';
          echo '<span class="upf--status-dot" aria-hidden="true"></span>';

          echo '<span class="upf--status-body">';
          echo '<span class="upf--status-title">'. esc_html( $item['title'] ?? '' ) .'</span>';
          if ( ! empty( $item['message'] ) ) {
            echo '<span class="upf--status-message">'. esc_html( $item['message'] ) .'</span>';
          }
          echo '</span>';

          if ( ! empty( $item['action_label'] ) && ! empty( $item['action_url'] ) ) {
            $url = $item['action_url'];
            // In-page tab links ('#tab=panel') must survive esc_url intact.
            $url = ( strpos( $url, '#' ) === 0 ) ? esc_attr( $url ) : esc_url( $url );
            echo '<a class="upf--status-action" href="'. $url .'">'. esc_html( $item['action_label'] ) .'</a>';
          }

          echo '</li>';

        }

        echo '</ul>';

      }

      echo '</div>';

      echo $this->field_after();

    }

    public function enqueue() {

      if ( wp_style_is( 'upf-field-status-list', 'enqueued' ) ) {
        return;
      }

      $path    = UPF::$dir . '/fields/status_list/status_list.css';
      $version = file_exists( $path ) ? (string) filemtime( $path ) : UPF::$version;

      wp_enqueue_style( 'upf-field-status-list', UPF::include_plugin_url( 'fields/status_list/status_list.css' ), array( 'upf-hubu-tokens' ), $version );

    }

  }
}

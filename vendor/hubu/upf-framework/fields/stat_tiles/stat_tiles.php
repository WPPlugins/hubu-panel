<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: stat_tiles
 *
 * A read-only row of KPI tiles: label, value, optional icon, optional link.
 * Render-only — the consumer supplies the data.
 *
 * Field args:
 *   'tiles' => array of array(
 *      'label' => string,            // small caption above the value
 *      'value' => string,            // the figure or short text
 *      'icon'  => string,            // optional icon class, e.g. 'fas fa-user'
 *      'tone'  => string,            // primary|secondary|success|danger|warning|info
 *      'href'  => string,            // optional; makes the whole tile a link
 *   )
 *
 * Markup contract (for consumers styling around it):
 *   .upf--stat-tiles > .upf--stat-tile(.upf--stat-tile--{tone})
 *     > .upf--stat-tile-icon, .upf--stat-tile-label, .upf--stat-tile-value
 *
 * @since 1.1.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_stat_tiles' ) ) {
  class UPF_Field_stat_tiles extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $tiles = ( ! empty( $this->field['tiles'] ) && is_array( $this->field['tiles'] ) ) ? $this->field['tiles'] : array();

      echo $this->field_before();

      if ( empty( $tiles ) ) {
        echo '<div class="upf--stat-tiles is-empty"></div>';
        echo $this->field_after();
        return;
      }

      echo '<div class="upf--stat-tiles">';

      foreach ( $tiles as $tile ) {

        $tone  = ( ! empty( $tile['tone'] ) ) ? sanitize_html_class( $tile['tone'] ) : 'primary';
        $href  = ( ! empty( $tile['href'] ) ) ? $tile['href'] : '';
        $tag   = ( $href ) ? 'a' : 'div';
        $attrs = ( $href ) ? ' href="'. esc_url( $href ) .'"' : '';

        echo '<'. $tag .' class="upf--stat-tile upf--stat-tile--'. esc_attr( $tone ) .'"'. $attrs .'>';

        if ( ! empty( $tile['icon'] ) ) {
          echo '<span class="upf--stat-tile-icon"><i class="'. esc_attr( $tile['icon'] ) .'" aria-hidden="true"></i></span>';
        }

        echo '<span class="upf--stat-tile-body">';
        echo '<span class="upf--stat-tile-label">'. esc_html( $tile['label'] ?? '' ) .'</span>';
        echo '<span class="upf--stat-tile-value">'. esc_html( $tile['value'] ?? '' ) .'</span>';
        echo '</span>';

        echo '</'. $tag .'>';

      }

      echo '</div>';

      echo $this->field_after();

    }

    public function enqueue() {

      if ( wp_style_is( 'upf-field-stat-tiles', 'enqueued' ) ) {
        return;
      }

      // UPF::$version only moves on framework releases, so a field-level style
      // fix would sit behind browser caches until the next bump.
      $path    = UPF::$dir . '/fields/stat_tiles/stat_tiles.css';
      $version = file_exists( $path ) ? (string) filemtime( $path ) : UPF::$version;

      wp_enqueue_style( 'upf-field-stat-tiles', UPF::include_plugin_url( 'fields/stat_tiles/stat_tiles.css' ), array( 'upf-hubu-tokens' ), $version );

    }

  }
}

<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: box_manager
 *
 * One drag-sortable list where every row is a manageable block: a drag handle,
 * an on/off toggle, a label, an optional width picker and — for rows that
 * declare their own fields — a settings drawer that expands inline.
 *
 * It exists because `sorter` cannot carry per-item controls: it renders two
 * flat columns of labels and nothing else, so width and per-item settings had
 * to live in a second, disconnected `accordion`. This field collapses both
 * into one control where each item is edited where it is ordered.
 *
 * Field args:
 *   'items' => array of slug => array(
 *      'label'  => string,           // row title
 *      'desc'   => string,           // optional second line
 *      'icon'   => string,           // optional icon class, e.g. 'fas fa-user'
 *      'group'  => string,           // optional heading this row sits under
 *      'badge'  => string,           // optional small tag, e.g. 'WooCommerce'
 *      'width'  => string,           // default width value for this row
 *      'widths' => array,            // value => label; omit to hide the picker
 *      'fields' => array,            // UPF field definitions for the drawer
 *   )
 *   'groups'        => array of group key => label, to order/label the headings
 *   'enabled_title' => string        // optional heading above the list
 *   'empty_text'    => string        // shown when 'items' is empty
 *
 * Value:
 *   slug => array(
 *     'enabled'  => '1' | '0',
 *     'width'    => string,
 *     'settings' => array( field_id => value ),
 *   )
 *
 * Row order is the submitted order: rows are `<li>` elements holding their own
 * inputs, so dragging one moves its inputs with it and PHP receives the keys in
 * the order they appear. Nothing needs to track an index, and with JavaScript
 * unavailable the field still saves exactly what it rendered.
 *
 * Markup contract (for consumers styling around it):
 *   .upf-box-manager > .upf-box-manager__list > .upf-box-manager__row
 *     > .upf-box-manager__head, .upf-box-manager__body
 *
 * @since 1.1.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_box_manager' ) ) {
  class UPF_Field_box_manager extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $args = wp_parse_args( $this->field, array(
        'items'         => array(),
        'groups'        => array(),
        'enabled_title' => '',
        'empty_text'    => esc_html__( 'Nothing to manage yet.', 'upf' ),
      ) );

      echo $this->field_before();

      $items = ( is_array( $args['items'] ) ) ? $args['items'] : array();

      if ( empty( $items ) ) {
        echo '<div class="upf-box-manager is-empty">'. esc_html( $args['empty_text'] ) .'</div>';
        echo $this->field_after();
        return;
      }

      $value = ( is_array( $this->value ) ) ? $this->value : array();

      // A saved order is authoritative: rows the value knows about come first,
      // in its order, and anything shipped since is appended so a new block is
      // never silently swallowed by a stale value.
      $ordered = array();
      foreach ( array_keys( $value ) as $slug ) {
        if ( isset( $items[ $slug ] ) ) {
          $ordered[ $slug ] = $items[ $slug ];
        }
      }
      foreach ( $items as $slug => $item ) {
        if ( ! isset( $ordered[ $slug ] ) ) {
          $ordered[ $slug ] = $item;
        }
      }

      echo '<div class="upf-box-manager" data-depend-id="'. esc_attr( $this->field['id'] ) .'">';

      if ( ! empty( $args['enabled_title'] ) ) {
        echo '<div class="upf-box-manager__title">'. esc_html( $args['enabled_title'] ) .'</div>';
      }

      echo '<ul class="upf-box-manager__list">';

      foreach ( $ordered as $slug => $item ) {
        $this->render_row( (string) $slug, (array) $item, $value, $args['groups'] );
      }

      echo '</ul>';
      echo '</div>';

      echo $this->field_after();

    }

    /**
     * One row: the head bar, plus the settings drawer when the row has fields.
     */
    private function render_row( $slug, $item, $value, $groups ) {

      $saved    = ( ! empty( $value[ $slug ] ) && is_array( $value[ $slug ] ) ) ? $value[ $slug ] : array();
      $settings = ( ! empty( $saved['settings'] ) && is_array( $saved['settings'] ) ) ? $saved['settings'] : array();
      $fields   = ( ! empty( $item['fields'] ) && is_array( $item['fields'] ) ) ? $item['fields'] : array();
      $widths   = ( ! empty( $item['widths'] ) && is_array( $item['widths'] ) ) ? $item['widths'] : array();

      // An unsaved row falls back to the catalogue default rather than to off,
      // so shipping a new block shows it instead of hiding it.
      $enabled = ( isset( $saved['enabled'] ) ) ? ! empty( $saved['enabled'] ) : ! empty( $item['enabled'] );
      $width   = ( isset( $saved['width'] ) && isset( $widths[ $saved['width'] ] ) ) ? $saved['width'] : ( ! empty( $item['width'] ) ? $item['width'] : '' );

      $classes = 'upf-box-manager__row';
      $classes .= ( $enabled ) ? ' is-enabled' : ' is-disabled';
      $classes .= ( ! empty( $fields ) ) ? ' has-settings' : '';

      echo '<li class="'. esc_attr( $classes ) .'" data-slug="'. esc_attr( $slug ) .'">';

        echo '<div class="upf-box-manager__head">';

          echo '<span class="upf-box-manager__handle" aria-hidden="true"><i class="fas fa-grip-vertical"></i></span>';

          // UPF's own switcher shape: a hidden input carrying the value, which
          // JavaScript flips. A checkbox would submit nothing when off, making
          // "off" indistinguishable from "never saved".
          echo '<div class="upf-box-manager__toggle upf--switcher'. ( $enabled ? ' upf--active' : '' ) .'"';
          echo ' role="switch" tabindex="0" aria-checked="'. ( $enabled ? 'true' : 'false' ) .'"';
          echo ' aria-label="'. esc_attr( $item['label'] ?? $slug ) .'">';
          echo '<span class="upf--ball" aria-hidden="true"></span>';
          echo '<input type="hidden" name="'. esc_attr( $this->field_name( '['. $slug .'][enabled]' ) ) .'" value="'. ( $enabled ? '1' : '0' ) .'"/>';
          echo '</div>';

          if ( ! empty( $item['icon'] ) ) {
            echo '<span class="upf-box-manager__icon"><i class="'. esc_attr( $item['icon'] ) .'" aria-hidden="true"></i></span>';
          }

          echo '<span class="upf-box-manager__body-text">';
          echo '<span class="upf-box-manager__label">'. esc_html( $item['label'] ?? $slug );
          if ( ! empty( $item['badge'] ) ) {
            echo ' <span class="upf-box-manager__badge">'. esc_html( $item['badge'] ) .'</span>';
          }
          if ( ! empty( $item['group'] ) && ! empty( $groups[ $item['group'] ] ) ) {
            echo ' <span class="upf-box-manager__group">'. esc_html( $groups[ $item['group'] ] ) .'</span>';
          }
          echo '</span>';
          if ( ! empty( $item['desc'] ) ) {
            echo '<span class="upf-box-manager__desc">'. esc_html( $item['desc'] ) .'</span>';
          }
          echo '</span>';

          echo '<span class="upf-box-manager__controls">';

          if ( ! empty( $widths ) ) {
            echo '<select class="upf-box-manager__width" name="'. esc_attr( $this->field_name( '['. $slug .'][width]' ) ) .'">';
            foreach ( $widths as $key => $label ) {
              echo '<option value="'. esc_attr( $key ) .'"'. selected( $width, $key, false ) .'>'. esc_html( $label ) .'</option>';
            }
            echo '</select>';
          } elseif ( '' !== $width ) {
            echo '<input type="hidden" name="'. esc_attr( $this->field_name( '['. $slug .'][width]' ) ) .'" value="'. esc_attr( $width ) .'"/>';
          }

          if ( ! empty( $fields ) ) {
            echo '<button type="button" class="upf-box-manager__gear" aria-expanded="false" title="'. esc_attr__( 'Settings', 'upf' ) .'">';
            echo '<i class="fas fa-cog" aria-hidden="true"></i>';
            echo '<span class="screen-reader-text">'. esc_attr__( 'Settings', 'upf' ) .'</span>';
            echo '</button>';
          }

          echo '</span>';

        echo '</div>';

        if ( ! empty( $fields ) ) {

          echo '<div class="upf-box-manager__body">';

          $base      = ( ! empty( $this->unique ) ) ? $this->unique .'['. $this->field['id'] .']' : $this->field['id'];
          $unique_id = $base .'['. $slug .'][settings]';

          foreach ( $fields as $field ) {

            // A nested manager would nest its own drawers; refuse it the way
            // accordion refuses to contain another accordion.
            if ( isset( $field['type'] ) && 'box_manager' === $field['type'] ) {
              $field['_notice'] = true;
            }

            $field_id      = ( isset( $field['id'] ) ) ? $field['id'] : '';
            $field_default = ( isset( $field['default'] ) ) ? $field['default'] : '';
            $field_value   = ( isset( $settings[ $field_id ] ) ) ? $settings[ $field_id ] : $field_default;

            UPF::field( $field, $field_value, $unique_id, 'field/box_manager' );

          }

          echo '</div>';

        }

      echo '</li>';

    }

    public function enqueue() {

      if ( ! wp_script_is( 'jquery-ui-sortable' ) ) {
        wp_enqueue_script( 'jquery-ui-sortable' );
      }

      if ( wp_style_is( 'upf-field-box-manager', 'enqueued' ) ) {
        return;
      }

      // UPF::$version only moves on framework releases, so a field-level
      // asset fix would sit behind browser caches until the next bump.
      // Each file's own mtime tracks every edit.
      $css = UPF::$dir . '/fields/box_manager/box_manager.css';
      $js  = UPF::$dir . '/fields/box_manager/box_manager.js';

      wp_enqueue_style(
        'upf-field-box-manager',
        UPF::include_plugin_url( 'fields/box_manager/box_manager.css' ),
        array( 'upf-hubu-tokens' ),
        file_exists( $css ) ? (string) filemtime( $css ) : UPF::$version
      );

      wp_enqueue_script(
        'upf-field-box-manager',
        UPF::include_plugin_url( 'fields/box_manager/box_manager.js' ),
        array( 'jquery', 'jquery-ui-sortable' ),
        file_exists( $js ) ? (string) filemtime( $js ) : UPF::$version,
        true
      );

    }

  }
}

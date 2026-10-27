<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: accordion
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_accordion' ) ) {
  class UPF_Field_accordion extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $unallows = array( 'accordion' );

      echo $this->field_before();

      echo '<div class="upf-accordion-items" data-depend-id="'. esc_attr( $this->field['id'] ) .'">';

      foreach ( $this->field['accordions'] as $key => $accordion ) {

        echo '<div class="upf-accordion-item">';

          echo '<h4 class="upf-accordion-title">';
          echo '<span class="upf-accordion-title__leading">';

          if ( ! empty( $accordion['icon'] ) ) {
            echo '<i class="upf--icon '. esc_attr( $accordion['icon'] ) .'" aria-hidden="true"></i>';
          }

          echo '</span>';
          echo '<span class="upf-accordion-title__label">'. esc_html( $accordion['title'] ) .'</span>';
          echo '<i class="upf-accordion-icon fas fa-chevron-down" aria-hidden="true"></i>';
          echo '</h4>';

          echo '<div class="upf-accordion-content">';

          foreach ( $accordion['fields'] as $field ) {

            if ( in_array( $field['type'], $unallows ) ) { $field['_notice'] = true; }

            $field_id      = ( isset( $field['id'] ) ) ? $field['id'] : '';
            $field_default = ( isset( $field['default'] ) ) ? $field['default'] : '';
            $field_value   = ( isset( $this->value[$field_id] ) ) ? $this->value[$field_id] : $field_default;
            $unique_id     = ( ! empty( $this->unique ) ) ? $this->unique .'['. $this->field['id'] .']' : $this->field['id'];

            UPF::field( $field, $field_value, $unique_id, 'field/accordion' );

          }

          echo '</div>';

        echo '</div>';

      }

      echo '</div>';

      echo $this->field_after();

    }

  }
}

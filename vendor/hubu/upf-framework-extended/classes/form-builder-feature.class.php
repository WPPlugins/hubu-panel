<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Form Builder Feature Class.
 *
 */
if ( ! class_exists( 'UPF_Form_Builder_Feature' ) ) {

  class UPF_Form_Builder_Feature{

    public $args;

    public function __construct( $args ) {

      $this->args = $args;

      add_filter( 'upf_'. $this->args['option_name']. '_sections', array( $this, 'add_new_elements' ), 10, 2 );

    }

    public function add_new_elements( $sections, $instance ) {

      $fields  = array();

      foreach ( $sections as $skey => $section ) {
        if ( ! empty( $section['fields'] ) ) {
          foreach ( $section['fields'] as $fkey => $field ) {
            if ( ! empty( $field['id'] ) && $field['id'] === $this->args['field_name'] ) {
              $sections[ $skey ]['fields'][ $fkey ]['elements'] = array_merge( $sections[ $skey ]['fields'][ $fkey ]['elements'], $this->args['elements'] );
            }
          }
        }
      }

      return $sections;

    }

  }
}

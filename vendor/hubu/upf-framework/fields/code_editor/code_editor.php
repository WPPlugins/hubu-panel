<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: code_editor
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_code_editor' ) ) {
  class UPF_Field_code_editor extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      // Only the modes and the default theme bundled with WordPress core are
      // available: clike, css, diff, gfm, htmlmixed, http, javascript, jsx,
      // markdown, nginx, php, sass, shell, sql, xml, yaml.
      $default_settings = array(
        'tabSize'       => 2,
        'lineNumbers'   => true,
        'theme'         => 'default',
        'mode'          => 'htmlmixed',
      );

      $settings = ( ! empty( $this->field['settings'] ) ) ? $this->field['settings'] : array();
      $settings = wp_parse_args( $settings, $default_settings );

      echo $this->field_before();
      echo '<textarea name="'. esc_attr( $this->field_name() ) .'"'. $this->field_attributes() .' data-editor="'. esc_attr( json_encode( $settings ) ) .'">'. esc_textarea( is_scalar( $this->value ) ? (string) $this->value : '' ) .'</textarea>';
      echo $this->field_after();

    }

    public function enqueue() {

      $page = ( ! empty( $_GET[ 'page' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'page' ] ) ) : '';

      // Do not loads CodeMirror in revslider page.
      if ( in_array( $page, array( 'revslider' ) ) ) { return; }

      // CodeMirror ships with WordPress core (exposed as wp.CodeMirror), so it
      // is never loaded from a third-party CDN, which WordPress.org forbids.
      wp_enqueue_script( 'wp-codemirror' );
      wp_enqueue_style( 'wp-codemirror' );

    }

  }
}

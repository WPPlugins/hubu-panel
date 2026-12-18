<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: wp_editor
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_wp_editor' ) ) {
  class UPF_Field_wp_editor extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $args = wp_parse_args( $this->field, array(
        'tinymce'       => true,
        'quicktags'     => true,
        'media_buttons' => true,
        'wpautop'       => false,
        'height'        => '',
      ) );

      $attributes = array(
        'rows'         => 10,
        'class'        => 'wp-editor-area',
        'autocomplete' => 'off',
      );

      $editor_height = ( ! empty( $args['height'] ) ) ? ' style="height:'. esc_attr( $args['height'] ) .';"' : '';

      $editor_settings  = array(
        'tinymce'       => $args['tinymce'],
        'quicktags'     => $args['quicktags'],
        'media_buttons' => $args['media_buttons'],
        'wpautop'       => $args['wpautop'],
      );

      echo $this->field_before();

      echo ( upf_wp_editor_api() ) ? '<div class="upf-wp-editor" data-editor-settings="'. esc_attr( json_encode( $editor_settings ) ) .'">' : '';

      echo '<textarea name="'. esc_attr( $this->field_name() ) .'"'. $this->field_attributes( $attributes ) . $editor_height .'>'. esc_textarea( is_scalar( $this->value ) ? (string) $this->value : '' ) .'</textarea>';

      echo ( upf_wp_editor_api() ) ? '</div>' : '';

      echo $this->field_after();

    }

    public function enqueue() {

      if ( upf_wp_editor_api() && function_exists( 'wp_enqueue_editor' ) ) {

        wp_enqueue_editor();

        $this->setup_wp_editor_settings();

        $this->setup_wp_editor_media_buttons();

      }

    }

    // Setup wp editor media buttons. main.js reads them from upf_media_buttons
    // when it builds an editor, so they ride on the upf script handle rather
    // than a script tag of their own; UPF enqueues that handle before it asks
    // any field to enqueue.
    public function setup_wp_editor_media_buttons() {

      if ( ! function_exists( 'media_buttons' ) ) {
        return;
      }

      ob_start();
        echo '<div class="wp-media-buttons">';
          do_action( 'media_buttons' );
        echo '</div>';
      $media_buttons = ob_get_clean();

      wp_add_inline_script( 'upf', 'var upf_media_buttons = '. wp_json_encode( $media_buttons ) .';', 'before' );

    }

    // Setup wp editor settings
    public function setup_wp_editor_settings() {

      if ( upf_wp_editor_api() && class_exists( '_WP_Editors') ) {

        $defaults = apply_filters( 'upf_wp_editor', array(
          'tinymce' => array(
            'wp_skip_init' => true
          ),
        ) );

        $setup = _WP_Editors::parse_settings( 'upf_wp_editor', $defaults );

        _WP_Editors::editor_settings( 'upf_wp_editor', $setup );

      }

    }

  }
}

<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/*
Plugin Name: Webiha Framework Extended
Description: Webiha Framework extended version for new fields.
Version: 1.3.0
Author: Webiha
*/
/**
 *
 * Webiha Framework Extended
 *
 */
if ( ! class_exists( 'UPF_Extended' ) ) {
  class UPF_Extended{


    public function __construct() {

      $this->includes();

      add_action( 'init', array( $this, 'add_new_field' ), 20 );
      add_action( 'upf_enqueue', array( $this, 'add_new_field_scripts' ), 20 );
      add_filter( 'upf_fields', array( $this, 'register_field_types' ) );

    }

    public function includes() {
      require_once dirname( __FILE__ ) . '/classes/form-builder-feature.class.php';
      require_once dirname( __FILE__ ) . '/classes/group-extend-feature.class.php';
      require_once dirname( __FILE__ ) . '/classes/resource-manager.class.php';
      require_once dirname( __FILE__ ) . '/classes/upsell.class.php';
    }

    public function add_new_field() {

      if ( class_exists( 'UPF' ) ) {
        require_once dirname( __FILE__ ) . '/fields/form-builder.php';
        require_once dirname( __FILE__ ) . '/fields/group-extend.php';
        require_once dirname( __FILE__ ) . '/fields/resource-manager.php';
      }

    }

    public function add_new_field_scripts() {

      $style_path  = dirname( __FILE__ ) . '/assets/css/style.css';
      $script_path = dirname( __FILE__ ) . '/assets/js/main.js';

      wp_enqueue_style( 'upf-extended', plugin_dir_url( __FILE__ ) .'assets/css/style.css', array( 'upf-hubu-structure-fields' ), filemtime( $style_path ), 'all' );
      wp_enqueue_script( 'upf-extended', plugin_dir_url( __FILE__ ) .'assets/js/main.js', array(), filemtime( $script_path ), true );

    }

    public function register_field_types( $fields ) {

      $fields[] = 'form_builder';
      $fields[] = 'group_extend';
      $fields[] = 'resource_manager';

      return $fields;

    }

  }
}

new UPF_Extended();

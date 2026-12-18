<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Setup Class
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Setup' ) ) {
  class UPF_Setup {

    // Default constants
    public static $premium  = true;
    public static $version  = '2.3.0';
    public static $dir      = '';
    public static $url      = '';
    public static $css      = '';
    public static $file     = '';
    public static $enqueue  = false;
    public static $webfonts = array();
    public static $subsets  = array();
    public static $inited   = array();
    public static $fields   = array();
    public static $available_fields = array();
    public static $args     = array(
      'admin_options'       => array(),
      'customize_options'   => array(),
      'metabox_options'     => array(),
      'nav_menu_options'    => array(),
      'profile_options'     => array(),
      'taxonomy_options'    => array(),
      'widget_options'      => array(),
      'comment_options'     => array(),
      'shortcode_options'   => array(),
    );

    // Shortcode instances
    public static $shortcode_instances = array();

    private static $instance = null;

    public static function init( $file = __FILE__, $premium = true ) {

      // Set file constant
      self::$file = $file;

      // Set file constant
      self::$premium = $premium;

      // Set constants
      self::constants();

      // Include files
      self::includes();

      if ( is_null( self::$instance ) ) {
        self::$instance = new self();
      }

      return self::$instance;

    }

    // Initalize
    public function __construct() {

      // Init action
      do_action( 'upf_init' );

      // Setup textdomain
      self::textdomain();

      add_action( 'after_setup_theme', array( 'UPF', 'setup' ) );
      add_action( 'init', array( 'UPF', 'setup' ) );
      add_action( 'switch_theme', array( 'UPF', 'setup' ) );
      add_action( 'admin_enqueue_scripts', array( 'UPF', 'add_admin_enqueue_scripts' ) );
      add_action( 'wp_enqueue_scripts', array( 'UPF', 'add_typography_enqueue_styles' ), 80 );
      add_action( 'wp_enqueue_scripts', array( 'UPF', 'add_custom_css' ), 999 );
      add_filter( 'admin_body_class', array( 'UPF', 'add_admin_body_class' ) );

    }

    // Setup frameworks
    public static function setup() {

      // Setup admin option framework
      $params = array();
      if ( class_exists( 'UPF_Options' ) && ! empty( self::$args['admin_options'] ) ) {
        foreach ( self::$args['admin_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Options::instance( $key, $params );

            if ( ! empty( $value['show_in_customizer'] ) ) {
              $value['output_css'] = false;
              $value['enqueue_webfont'] = false;
              self::$args['customize_options'][$key] = $value;
              self::$inited[$key] = null;
            }

          }
        }
      }

      // Setup customize option framework
      $params = array();
      if ( class_exists( 'UPF_Customize_Options' ) && ! empty( self::$args['customize_options'] ) ) {
        foreach ( self::$args['customize_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Customize_Options::instance( $key, $params );

          }
        }
      }

      // Setup metabox option framework
      $params = array();
      if ( class_exists( 'UPF_Metabox' ) && ! empty( self::$args['metabox_options'] ) ) {
        foreach ( self::$args['metabox_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Metabox::instance( $key, $params );

          }
        }
      }

      // Setup nav menu option framework
      $params = array();
      if ( class_exists( 'UPF_Nav_Menu_Options' ) && ! empty( self::$args['nav_menu_options'] ) ) {
        foreach ( self::$args['nav_menu_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Nav_Menu_Options::instance( $key, $params );

          }
        }
      }

      // Setup profile option framework
      $params = array();
      if ( class_exists( 'UPF_Profile_Options' ) && ! empty( self::$args['profile_options'] ) ) {
        foreach ( self::$args['profile_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Profile_Options::instance( $key, $params );

          }
        }
      }

      // Setup taxonomy option framework
      $params = array();
      if ( class_exists( 'UPF_Taxonomy_Options' ) && ! empty( self::$args['taxonomy_options'] ) ) {
        $taxonomy = ( isset( $_GET['taxonomy'] ) ) ? sanitize_text_field( wp_unslash( $_GET['taxonomy'] ) ) : '';
        foreach ( self::$args['taxonomy_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Taxonomy_Options::instance( $key, $params );

          }
        }
      }

      // Setup widget option framework
      if ( class_exists( 'UPF_Widget' ) && class_exists( 'WP_Widget_Factory' ) && ! empty( self::$args['widget_options'] ) ) {
        $wp_widget_factory = new WP_Widget_Factory();
        global $wp_widget_factory;
        foreach ( self::$args['widget_options'] as $key => $value ) {
          if ( ! isset( self::$inited[$key] ) ) {

            self::$inited[$key] = true;
            $wp_widget_factory->register( UPF_Widget::instance( $key, $value ) );

          }
        }
      }

      // Setup comment option framework
      $params = array();
      if ( class_exists( 'UPF_Comment_Metabox' ) && ! empty( self::$args['comment_options'] ) ) {
        foreach ( self::$args['comment_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Comment_Metabox::instance( $key, $params );

          }
        }
      }

      // Setup shortcode option framework
      $params = array();
      if ( class_exists( 'UPF_Shortcoder' ) && ! empty( self::$args['shortcode_options'] ) ) {
        foreach ( self::$args['shortcode_options'] as $key => $value ) {
          if ( ! empty( self::$args['sections'][$key] ) && ! isset( self::$inited[$key] ) ) {

            $params['args']     = $value;
            $params['sections'] = self::$args['sections'][$key];
            self::$inited[$key] = true;

            UPF_Shortcoder::instance( $key, $params );

          }
        }

        // Once editor setup for gutenberg and media buttons
        if ( class_exists( 'UPF_Shortcoder' ) && ! empty( self::$shortcode_instances ) ) {
          foreach ( self::$shortcode_instances as $instance ) {
            if ( ! empty( $instance['show_in_editor'] ) ) {
              UPF_Shortcoder::once_editor_setup();
              break;
            }
          }
        }

      }

      do_action( 'upf_loaded' );

    }

    // Create options
    public static function createOptions( $id, $args = array() ) {
      self::$args['admin_options'][$id] = $args;
    }

    // Create customize options
    public static function createCustomizeOptions( $id, $args = array() ) {
      self::$args['customize_options'][$id] = $args;
    }

    // Create metabox options
    public static function createMetabox( $id, $args = array() ) {
      self::$args['metabox_options'][$id] = $args;
    }

    // Create menu options
    public static function createNavMenuOptions( $id, $args = array() ) {
      self::$args['nav_menu_options'][$id] = $args;
    }

    // Create shortcoder options
    public static function createShortcoder( $id, $args = array() ) {
      self::$args['shortcode_options'][$id] = $args;
    }

    // Create taxonomy options
    public static function createTaxonomyOptions( $id, $args = array() ) {
      self::$args['taxonomy_options'][$id] = $args;
    }

    // Create profile options
    public static function createProfileOptions( $id, $args = array() ) {
      self::$args['profile_options'][$id] = $args;
    }

    // Create widget
    public static function createWidget( $id, $args = array() ) {
      self::$args['widget_options'][$id] = $args;
      self::set_used_fields( $args );
    }

    // Create comment metabox
    public static function createCommentMetabox( $id, $args = array() ) {
      self::$args['comment_options'][$id] = $args;
    }

    // Create section
    public static function createSection( $id, $sections ) {
      self::$args['sections'][$id][] = $sections;
      self::set_used_fields( $sections );
    }

    // Set directory constants
    public static function constants() {

      // We need this path-finder code for set URL of framework
      $dirname        = str_replace( '//', '/', wp_normalize_path( dirname( dirname( self::$file ) ) ) );
      $theme_dir      = str_replace( '//', '/', wp_normalize_path( get_parent_theme_file_path() ) );
      $plugin_dir     = str_replace( '//', '/', wp_normalize_path( WP_PLUGIN_DIR ) );
      $plugin_dir     = str_replace( '/opt/bitnami', '/bitnami', $plugin_dir );
      $located_plugin = ( preg_match( '#'. self::sanitize_dirname( $plugin_dir ) .'#', self::sanitize_dirname( $dirname ) ) ) ? true : false;
      $directory      = ( $located_plugin ) ? $plugin_dir : $theme_dir;
      $directory_uri  = ( $located_plugin ) ? WP_PLUGIN_URL : get_parent_theme_file_uri();
      $foldername     = str_replace( $directory, '', $dirname );
      $protocol_uri   = ( is_ssl() ) ? 'https' : 'http';
      $directory_uri  = set_url_scheme( $directory_uri, $protocol_uri );

      self::$dir = $dirname;
      self::$url = $directory_uri . $foldername;

    }

    // Include file helper
    public static function include_plugin_file( $file, $load = true ) {

      $path     = '';
      $file     = ltrim( $file, '/' );
      $override = apply_filters( 'upf_override', 'upf-override' );

      if ( file_exists( get_parent_theme_file_path( $override .'/'. $file ) ) ) {
        $path = get_parent_theme_file_path( $override .'/'. $file );
      } elseif ( file_exists( get_theme_file_path( $override .'/'. $file ) ) ) {
        $path = get_theme_file_path( $override .'/'. $file );
      } elseif ( file_exists( self::$dir .'/'. $override .'/'. $file ) ) {
        $path = self::$dir .'/'. $override .'/'. $file;
      } elseif ( file_exists( self::$dir .'/'. $file ) ) {
        $path = self::$dir .'/'. $file;
      }

      if ( ! empty( $path ) && ! empty( $file ) && $load ) {

        global $wp_query;

        if ( is_object( $wp_query ) && function_exists( 'load_template' ) ) {

          load_template( $path, true );

        } else {

          require_once( $path );

        }

      } else {

        return self::$dir .'/'. $file;

      }

    }

    // Is active plugin helper
    public static function is_active_plugin( $file = '' ) {
      return in_array( $file, (array) get_option( 'active_plugins', array() ) );
    }

    // Sanitize dirname
    public static function sanitize_dirname( $dirname ) {
      return preg_replace( '/[^A-Za-z]/', '', $dirname );
    }

    // Set url constant
    public static function include_plugin_url( $file ) {
      return esc_url( self::$url ) .'/'. ltrim( $file, '/' );
    }

    // Include files
    public static function includes() {

      // Include common functions
      self::include_plugin_file( 'functions/actions.php'  );
      self::include_plugin_file( 'functions/helpers.php'  );
      self::include_plugin_file( 'functions/sanitize.php' );
      self::include_plugin_file( 'functions/validate.php' );
      self::include_plugin_file( 'functions/tabler-filter.php' ); // Add Tabler Icons support

      // Include free version classes
      self::include_plugin_file( 'classes/abstract.class.php'      );
      self::include_plugin_file( 'classes/fields.class.php'        );
      self::include_plugin_file( 'classes/pro-lock.class.php'      );
      self::include_plugin_file( 'classes/admin-options.class.php' );

      // Include premium version classes only when needed
      if ( self::$premium ) {

        // Load container classes only if corresponding options are registered
        if ( ! empty( self::$args['customize_options'] ) ) {
          self::include_plugin_file( 'classes/customize-options.class.php' );
        }

        if ( ! empty( self::$args['metabox_options'] ) ) {
          self::include_plugin_file( 'classes/metabox-options.class.php' );
        }

        if ( ! empty( self::$args['nav_menu_options'] ) ) {
          self::include_plugin_file( 'classes/nav-menu-options.class.php' );
        }

        if ( ! empty( self::$args['profile_options'] ) ) {
          self::include_plugin_file( 'classes/profile-options.class.php' );
        }

        if ( ! empty( self::$args['shortcode_options'] ) ) {
          self::include_plugin_file( 'classes/shortcode-options.class.php' );
        }

        if ( ! empty( self::$args['taxonomy_options'] ) ) {
          self::include_plugin_file( 'classes/taxonomy-options.class.php' );
        }

        if ( ! empty( self::$args['widget_options'] ) ) {
          self::include_plugin_file( 'classes/widget-options.class.php' );
        }

        if ( ! empty( self::$args['comment_options'] ) ) {
          self::include_plugin_file( 'classes/comment-options.class.php' );
        }

      }

      // Fields are lazy-loaded on demand in UPF::field() method.
      // The upf_fields filter is still available for third-party registration.
      $fields = apply_filters( 'upf_fields', array(
        'accordion',
        'background',
        'backup',
        'border',
        'button_set',
        'callback',
        'checkbox',
        'code_editor',
        'color',
        'color_group',
        'content',
        'date',
        'datetime',
        'dimensions',
        'fieldset',
        'gallery',
        'group',
        'heading',
        'icon',
        'image_select',
        'link',
        'link_color',
        'map',
        'media',
        'notice',
        'number',
        'palette',
        'pro_teaser',
        'radio',
        'repeater',
        'select',
        'slider',
        'sortable',
        'sorter',
        'spacing',
        'spinner',
        'subheading',
        'submessage',
        'switcher',
        'tabbed',
        'text',
        'textarea',
        'typography',
        'upload',
        'wp_editor',
      ) );

      // Store the available field types for lazy loading reference.
      // Actual file inclusion happens in UPF::field() when a field is rendered.
      self::$available_fields = $fields;

    }

    // Setup textdomain
    public static function textdomain() {
      load_textdomain( 'upf', self::$dir .'/languages/'. get_locale() .'.mo' );
    }

    // Set all of used fields
    public static function set_used_fields( $sections ) {

      if ( ! empty( $sections['fields'] ) ) {

        foreach ( $sections['fields'] as $field ) {

          if ( ! empty( $field['fields'] ) ) {
            self::set_used_fields( $field );
          }

          if ( ! empty( $field['tabs'] ) ) {
            self::set_used_fields( array( 'fields' => $field['tabs'] ) );
          }

          if ( ! empty( $field['accordions'] ) ) {
            self::set_used_fields( array( 'fields' => $field['accordions'] ) );
          }
          if ( ! empty( $field['elements'] ) ) {
                self::set_used_fields( array( 'fields' => $field['elements'] ) );
          }
          // box_manager keeps a row per item and each row carries its own
          // fields; without this the rows render but their nested fields'
          // enqueue() never runs, so pickers and editors arrive unstyled.
          if ( ! empty( $field['items'] ) && is_array( $field['items'] ) ) {
            self::set_used_fields( array( 'fields' => $field['items'] ) );
          }
          if ( ! empty( $field['type'] ) ) {
            self::$fields[$field['type']] = $field;
          }

        }

      }

    }

    // Enqueue admin and fields styles and scripts
    public static function add_admin_enqueue_scripts() {

      if ( ! self::$enqueue ) {

        // Loads scripts and styles only when needed
        $wpscreen = get_current_screen();

        if ( ! empty( self::$args['admin_options'] ) ) {
          foreach ( self::$args['admin_options'] as $argument ) {
            if ( substr( $wpscreen->id, -strlen( $argument['menu_slug'] ) ) === $argument['menu_slug'] ) {
              self::$enqueue = true;
            }
          }
        }

        if ( ! empty( self::$args['metabox_options'] ) ) {
          foreach ( self::$args['metabox_options'] as $argument ) {
            if ( in_array( $wpscreen->post_type, (array) $argument['post_type'] ) ) {
              self::$enqueue = true;
            }
          }
        }

        if ( ! empty( self::$args['taxonomy_options'] ) ) {
          foreach ( self::$args['taxonomy_options'] as $argument ) {
            if ( in_array( $wpscreen->taxonomy, (array) $argument['taxonomy'] ) ) {
              self::$enqueue = true;
            }
          }
        }

        if ( ! empty( self::$shortcode_instances ) ) {
          foreach ( self::$shortcode_instances as $argument ) {
            if ( ( $argument['show_in_editor'] && $wpscreen->base === 'post' ) || $argument['show_in_custom'] ) {
              self::$enqueue = true;
            }
          }
        }

        if ( ! empty( self::$args['widget_options'] ) && ( $wpscreen->id === 'widgets' || $wpscreen->id === 'customize' ) ) {
          self::$enqueue = true;
        }

        if ( ! empty( self::$args['customize_options'] ) && $wpscreen->id === 'customize' ) {
          self::$enqueue = true;
        }

        if ( ! empty( self::$args['nav_menu_options'] ) && $wpscreen->id === 'nav-menus' ) {
          self::$enqueue = true;
        }

        if ( ! empty( self::$args['profile_options'] ) && ( $wpscreen->id === 'profile' || $wpscreen->id === 'user-edit' ) ) {
          self::$enqueue = true;
        }

        if ( ! empty( self::$args['comment_options'] ) && $wpscreen->id === 'comment' ) {
          self::$enqueue = true;
        }

      }

      if ( ! apply_filters( 'upf_enqueue_assets', self::$enqueue ) ) {
        return;
      }

      // Admin utilities
      wp_enqueue_media();

      // Wp color picker
      wp_enqueue_style( 'wp-color-picker' );
      wp_enqueue_script( 'wp-color-picker' );
      
      // Tabler Icons — bundled, because WordPress.org does not allow plugins to
      // load CSS or JavaScript from a third-party CDN.
      wp_enqueue_style( 'upf-tabler-icons', self::include_plugin_url( 'assets/vendor/tabler-icons/tabler-icons.min.css' ), array(), '3.49.0', 'all' );
      // The `ti-*-filled` classes the icon field stores, on Tabler's separate filled font.
      wp_enqueue_style( 'upf-tabler-icons-filled', self::include_plugin_url( 'assets/vendor/tabler-icons/tabler-icons-filled.min.css' ), array( 'upf-tabler-icons' ), '3.49.0', 'all' );

      // Check for developer mode
      $min = ( self::$premium && SCRIPT_DEBUG ) ? '' : '.min';

      // Main style
      wp_enqueue_style( 'upf', self::include_plugin_url( 'assets/css/style'. $min .'.css' ), array(), self::$version, 'all' );

      // Main RTL styles
      if ( is_rtl() ) {
        wp_enqueue_style( 'upf-rtl', self::include_plugin_url( 'assets/css/style-rtl'. $min .'.css' ), array(), self::$version, 'all' );
      }

      // Main scripts
      wp_enqueue_script( 'upf-plugins', self::include_plugin_url( 'assets/js/plugins'. $min .'.js' ), array(), self::$version, true );
      wp_enqueue_script( 'upf', self::include_plugin_url( 'assets/js/main'. $min .'.js' ), array( 'upf-plugins' ), self::$version, true );

      // Main variables
      wp_localize_script( 'upf', 'upf_vars', array(
        'color_palette'     => apply_filters( 'upf_color_palette', array() ),
        'i18n'              => array(
          'confirm'         => esc_html__( 'Are you sure?', 'upf' ),
          'typing_text'     => esc_html__( 'Please enter %s or more characters', 'upf' ),
          'searching_text'  => esc_html__( 'Searching...', 'upf' ),
          'no_results_text' => esc_html__( 'No results found.', 'upf' ),
        ),
      ) );

      // Enqueue fields scripts and styles
      $enqueued = array();

      if ( ! empty( self::$fields ) ) {
        foreach ( self::$fields as $field ) {
          if ( ! empty( $field['type'] ) ) {
            $classname = 'UPF_Field_' . $field['type'];

            // Lazy-load field class file if not already loaded
            if ( ! class_exists( $classname ) && class_exists( 'UPF_Fields' ) ) {
              self::include_plugin_file( 'fields/'. $field['type'] .'/'. $field['type'] .'.php' );
            }

            if ( class_exists( $classname ) && method_exists( $classname, 'enqueue' ) ) {
              $instance = new $classname( $field );
              if ( method_exists( $classname, 'enqueue' ) ) {
                $instance->enqueue();
              }
              unset( $instance );
            }
          }
        }
      }

      do_action( 'upf_enqueue' );

      self::add_hubu_token_enqueue_styles( $min );
      self::add_hubu_shell_enqueue_styles( $min );
      self::add_hubu_atomic_fields_enqueue_styles( $min );
      self::add_hubu_styling_fields_enqueue_styles( $min );
      self::add_hubu_media_fields_enqueue_styles( $min );
      self::add_hubu_content_fields_enqueue_styles( $min );
      self::add_hubu_structure_fields_enqueue_styles( $min );
      self::add_hubu_pro_lock_enqueue_styles( $min );
      self::add_hubu_responsive_rtl_enqueue_styles( $min );

    }

    // Enqueue Hubu design tokens for UPF redesign layers.
    public static function add_hubu_token_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_tokens', true ) ) {
        return;
      }

      $dependencies = array( 'upf' );

      if ( is_rtl() ) {
        $dependencies[] = 'upf-rtl';
      }

      $dependencies = apply_filters( 'upf_hubu_token_style_dependencies', $dependencies );

      wp_enqueue_style( 'upf-hubu-tokens', self::include_plugin_url( 'assets/css/upf-hubu-tokens'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue Hubu shell styles for the UPF options layout.
    public static function add_hubu_shell_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_shell', true ) ) {
        return;
      }

      $dependencies = apply_filters( 'upf_hubu_shell_style_dependencies', array( 'upf-hubu-tokens' ) );

      wp_enqueue_style( 'upf-hubu-shell', self::include_plugin_url( 'assets/css/upf-hubu-shell'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue Hubu atomic-field styles for base inputs, choices, toggles, and ranges.
    public static function add_hubu_atomic_fields_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_atomic_fields', true ) ) {
        return;
      }

      $dependencies = apply_filters( 'upf_hubu_atomic_fields_style_dependencies', array( 'upf-hubu-shell' ) );

      wp_enqueue_style( 'upf-hubu-atomic-fields', self::include_plugin_url( 'assets/css/upf-hubu-atomic-fields'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue Hubu styling-field styles for color, palette, background, spacing, and typography controls.
    public static function add_hubu_styling_fields_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_styling_fields', true ) ) {
        return;
      }

      $dependencies = apply_filters( 'upf_hubu_styling_fields_style_dependencies', array( 'upf-hubu-atomic-fields' ) );

      wp_enqueue_style( 'upf-hubu-styling-fields', self::include_plugin_url( 'assets/css/upf-hubu-styling-fields'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue Hubu media-field styles for upload, media, image select, gallery, and icon controls.
    public static function add_hubu_media_fields_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_media_fields', true ) ) {
        return;
      }

      $dependencies = apply_filters( 'upf_hubu_media_fields_style_dependencies', array( 'upf-hubu-styling-fields' ) );

      wp_enqueue_style( 'upf-hubu-media-fields', self::include_plugin_url( 'assets/css/upf-hubu-media-fields'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue Hubu content-field styles for editors, date controls, links, and maps.
    public static function add_hubu_content_fields_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_content_fields', true ) ) {
        return;
      }

      $dependencies = apply_filters( 'upf_hubu_content_fields_style_dependencies', array( 'upf-hubu-media-fields' ) );

      wp_enqueue_style( 'upf-hubu-content-fields', self::include_plugin_url( 'assets/css/upf-hubu-content-fields'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue Hubu structure-field styles for layout builders and ordering controls.
    public static function add_hubu_structure_fields_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_structure_fields', true ) ) {
        return;
      }

      $dependencies = apply_filters( 'upf_hubu_structure_fields_style_dependencies', array( 'upf-hubu-content-fields' ) );

      wp_enqueue_style( 'upf-hubu-structure-fields', self::include_plugin_url( 'assets/css/upf-hubu-structure-fields'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue the locked/teaser field styles for paid-tier upsells.
    public static function add_hubu_pro_lock_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_pro_lock', true ) ) {
        return;
      }

      $dependencies = apply_filters( 'upf_hubu_pro_lock_style_dependencies', array( 'upf-hubu-structure-fields' ) );

      wp_enqueue_style( 'upf-hubu-pro-lock', self::include_plugin_url( 'assets/css/upf-hubu-pro-lock'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Enqueue Hubu responsive and RTL fixes for the full UPF redesign chain.
    public static function add_hubu_responsive_rtl_enqueue_styles( $min = '.min' ) {

      if ( ! apply_filters( 'upf_hubu_enqueue_responsive_rtl', true ) ) {
        return;
      }

      // Deliberately depends on structure-fields, not pro-lock: pro-lock is
      // behind a filter, and a dependency on a handle that was never
      // registered would stop this stylesheet loading at all. Print order is
      // already correct — pro-lock is enqueued first, in the chain above.
      $dependencies = apply_filters( 'upf_hubu_responsive_rtl_style_dependencies', array( 'upf-hubu-structure-fields' ) );

      wp_enqueue_style( 'upf-hubu-responsive-rtl', self::include_plugin_url( 'assets/css/upf-hubu-responsive-rtl'. $min .'.css' ), $dependencies, self::$version, 'all' );

    }

    // Add typography enqueue styles to front page
    public static function add_typography_enqueue_styles() {

      // A Google font chosen in a typography field is fetched from Google's
      // servers, which hands every visitor's IP address to Google. Sites that
      // must not (GDPR) can return false and serve fonts locally instead,
      // e.g. through the `custom_fonts` field. On by default: unchanged.
      if ( ! apply_filters( 'upf_load_google_fonts', true ) ) {
        return;
      }

      if ( ! empty( self::$webfonts ) ) {

        if ( ! empty( self::$webfonts['enqueue'] ) ) {

          $query = array();
          $fonts = array();

          foreach ( self::$webfonts['enqueue'] as $family => $styles ) {
            $fonts[] = $family . ( ( ! empty( $styles ) ) ? ':'. implode( ',', $styles ) : '' );
          }

          if ( ! empty( $fonts ) ) {
            $query['family'] = implode( '%7C', $fonts );
          }

          if ( ! empty( self::$subsets ) ) {
            $query['subset'] = implode( ',', self::$subsets );
          }

          $query['display'] = 'swap';

          wp_enqueue_style( 'upf-google-web-fonts', esc_url( add_query_arg( $query, '//fonts.googleapis.com/css' ) ), array(), null );

        }

        if ( ! empty( self::$webfonts['async'] ) ) {

          $fonts = array();

          foreach ( self::$webfonts['async'] as $family => $styles ) {
            $fonts[] = $family . ( ( ! empty( $styles ) ) ? ':'. implode( ',', $styles ) : '' );
          }

          // The loader script is bundled; only the font files themselves come
          // from Google, which WordPress.org permits for font inclusion.
          wp_enqueue_script( 'upf-google-web-fonts', self::include_plugin_url( 'assets/vendor/webfontloader/webfontloader.js' ), array(), '1.6.28' );

          wp_localize_script( 'upf-google-web-fonts', 'WebFontConfig', array( 'google' => array( 'families' => $fonts ) ) );

        }

      }

    }

    // Add admin body class
    public static function add_admin_body_class( $classes ) {

      if ( apply_filters( 'upf_fa4', false ) ) {
        $classes .= 'upf-fa5-shims';
      }

      return $classes;

    }

    // Add custom css to front page, on a style handle of its own rather than
    // a style tag printed by hand. Enqueued late, so the rules still follow every
    // stylesheet enqueued at a normal priority, as they did when they were
    // printed at the end of wp_head.
    public static function add_custom_css() {

      if ( ! empty( self::$css ) ) {
        wp_register_style( 'upf-custom-css', false, array(), self::$version );
        wp_enqueue_style( 'upf-custom-css' );
        wp_add_inline_style( 'upf-custom-css', wp_strip_all_tags( self::$css ) );
      }

    }

    // Add a new framework field
    public static function field( $field = array(), $value = '', $unique = '', $where = '', $parent = '' ) {

      // Check for unallow fields
      if ( ! empty( $field['_notice'] ) ) {

        $field_type = $field['type'];

        $field            = array();
        $field['content'] = esc_html__( 'Oops! Not allowed.', 'upf' ) .' <strong>('. $field_type .')</strong>';
        $field['type']    = 'notice';
        $field['style']   = 'danger';

      }

      // A locked field is drawn as a read-only teaser. Neutralizing it here —
      // before anything reads the array — is what makes it unsaveable: the
      // `id` is gone, and every save, reset, sanitize and default-seeding path
      // in this framework is guarded by `! empty( $field['id'] )`.
      $pro_lock = ( class_exists( 'UPF_Pro_Lock' ) ) ? UPF_Pro_Lock::resolve( $field ) : false;

      $inside_lock = ( class_exists( 'UPF_Pro_Lock' ) && UPF_Pro_Lock::inside() );

      if ( ! empty( $pro_lock ) ) {
        // Read the preview value before neutralize() strips it. It only ever
        // reaches the field's render(); with no `id` there is nowhere for it
        // to be saved to.
        $value = UPF_Pro_Lock::preview_value( $field );
        $field = UPF_Pro_Lock::neutralize( $field );
      } elseif ( $inside_lock ) {
        // A child of a locked container. It gets the same neutering, but no
        // badge and no call to action of its own — the container carries
        // those, and a padlock on every row inside a locked repeater would be
        // noise.
        $field = UPF_Pro_Lock::neutralize( $field );
      }

      $depend     = '';
      $visible    = '';
      $unique     = ( ! empty( $unique ) ) ? $unique : '';
      $class      = ( ! empty( $field['class'] ) ) ? ' ' . esc_attr( $field['class'] ) : '';
      $is_pseudo  = ( ! empty( $field['pseudo'] ) ) ? ' upf-pseudo-field' : '';
      $is_locked  = ( ! empty( $pro_lock ) ) ? ' upf-field-pro-locked' : '';
      $field_type = ( ! empty( $field['type'] ) ) ? esc_attr( $field['type'] ) : '';

      if ( ! empty( $field['dependency'] ) ) {

        $dependency      = $field['dependency'];
        $depend_visible  = '';
        $data_controller = '';
        $data_condition  = '';
        $data_value      = '';
        $data_global     = '';

        if ( is_array( $dependency[0] ) ) {
          $data_controller = implode( '|', array_column( $dependency, 0 ) );
          $data_condition  = implode( '|', array_column( $dependency, 1 ) );
          $data_value      = implode( '|', array_column( $dependency, 2 ) );
          $data_global     = implode( '|', array_column( $dependency, 3 ) );
          $depend_visible  = implode( '|', array_column( $dependency, 4 ) );
        } else {
          $data_controller = ( ! empty( $dependency[0] ) ) ? $dependency[0] : '';
          $data_condition  = ( ! empty( $dependency[1] ) ) ? $dependency[1] : '';
          $data_value      = ( ! empty( $dependency[2] ) ) ? $dependency[2] : '';
          $data_global     = ( ! empty( $dependency[3] ) ) ? $dependency[3] : '';
          $depend_visible  = ( ! empty( $dependency[4] ) ) ? $dependency[4] : '';
        }

        $depend .= ' data-controller="'. esc_attr( $data_controller ) .'"';
        $depend .= ' data-condition="'. esc_attr( $data_condition ) .'"';
        $depend .= ' data-value="'. esc_attr( $data_value ) .'"';
        $depend .= ( ! empty( $data_global ) ) ? ' data-depend-global="true"' : '';

        $visible = ( ! empty( $depend_visible ) ) ? ' upf-depend-visible' : ' upf-depend-hidden';

      }

      $locked_attr = ( ! empty( $pro_lock ) ) ? ' data-upf-pro-lock="1"' : '';

      // These attributes has been sanitized above.
      echo '<div class="upf-field upf-field-'. $field_type . $is_pseudo . $is_locked . $class . $visible .'"'. $depend . $locked_attr .'>';

      if ( ! empty( $field_type ) ) {

        if ( ! empty( $field['title'] ) ) {
          echo '<div class="upf-title">';
          echo '<h4>'. $field['title'];
          echo ( ! empty( $pro_lock ) ) ? UPF_Pro_Lock::badge( $pro_lock ) : '';
          echo ( ! empty( $field['help'] ) ) ? '<span class="upf-title-help" role="button" tabindex="0" aria-label="'. esc_attr__( 'Show help', 'upf' ) .'"><span class="upf-title-help-text">'. $field['help'] .'</span><i class="fas fa-question-circle" aria-hidden="true"></i></span>' : '';
          echo '</h4>';
          echo ( ! empty( $field['subtitle'] ) ) ? '<div class="upf-subtitle-text">'. $field['subtitle'] .'</div>' : '';
          echo '</div>';
        }

        echo ( ! empty( $field['title'] ) ) ? '<div class="upf-fieldset">' : '';

        echo ( ! empty( $pro_lock ) ) ? UPF_Pro_Lock::before_control( $pro_lock ) : '';

        $value = ( ! isset( $value ) && isset( $field['default'] ) ) ? $field['default'] : $value;
        $value = ( isset( $field['value'] ) ) ? $field['value'] : $value;

        $classname = 'UPF_Field_'. $field_type;

        // Lazy-load field class file if not already loaded
        if ( ! class_exists( $classname ) && class_exists( 'UPF_Fields' ) ) {
          self::include_plugin_file( 'fields/'. $field_type .'/'. $field_type .'.php' );
        }

        if ( class_exists( $classname ) ) {

          // Mark the subtree while a container renders, so the children it
          // emits through this same method are neutered too.
          if ( ! empty( $pro_lock ) ) {
            UPF_Pro_Lock::enter();
          }

          $instance = new $classname( $field, $value, $unique, $where, $parent );
          $instance->render();

          if ( ! empty( $pro_lock ) ) {
            UPF_Pro_Lock::leave();
          }

        } else {
          echo '<p>'. esc_html__( 'Field not found!', 'upf' ) .'</p>';
        }

        echo ( ! empty( $pro_lock ) ) ? UPF_Pro_Lock::after_control( $pro_lock ) : '';

      } else {
        echo '<p>'. esc_html__( 'Field not found!', 'upf' ) .'</p>';
      }

      echo ( ! empty( $field['title'] ) ) ? '</div>' : '';
      echo '<div class="clear"></div>';
      echo '</div>';

    }

  }

}

UPF_Setup::init( __FILE__, true );

/**
 *
 * Extended Setup Class for Shortland
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF' ) ) {
  class UPF extends UPF_Setup{}
}

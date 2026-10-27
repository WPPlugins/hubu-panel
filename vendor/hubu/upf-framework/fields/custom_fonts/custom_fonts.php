<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: custom_fonts
 *
 * A list of self-hosted font faces. Each row is one `@font-face`: a family
 * name, a weight, a style and the file(s) that carry it. Rows sharing a family
 * name compose that family, which is exactly how CSS models a typeface — so
 * the stored value maps onto the output with nothing left to interpret.
 *
 * The field exists because `typography` can only ever offer fonts somebody
 * else hosts: its picker lists Google and websafe families, and the only way
 * in for a self-hosted one was the `upf_field_typography_customwebfonts`
 * filter — PHP, not an admin screen. This field is that filter's missing UI.
 *
 * What the framework does here, so no consumer has to repeat it:
 *   - allows font files (woff2/woff/ttf/otf) through the media library, for
 *     users who may already upload arbitrary files (see functions/actions.php);
 *   - normalises whatever is stored into faces that are safe to print;
 *   - builds the `@font-face` CSS;
 *   - feeds the family names into the `typography` picker (via ::attach()).
 *
 * Where the CSS is *printed* stays with the consumer: a plugin that styles
 * only its own screens must not have the framework emitting font rules
 * site-wide on its behalf.
 *
 * Field args:
 *   'max'          => int    // 0 = unlimited rows
 *   'min'          => int
 *   'display'      => string // font-display descriptor, default 'swap'
 *   'weights'      => array  // value => label, overrides the default list
 *   'styles'       => array  // value => label
 *   'formats'      => array  // extension => CSS format(), overrides the default
 *   'button_title' => string
 *
 * Value:
 *   array of array(
 *     'family'        => 'Inter',
 *     'weight'        => '400',
 *     'style'         => 'normal',
 *     'file'          => 'https://…/inter.woff2',
 *     'file_fallback' => 'https://…/inter.woff',   // optional
 *   )
 *
 * Consumer usage:
 *
 *     // Once, in admin: put the saved families in the typography picker.
 *     UPF_Field_custom_fonts::attach( 'my_options', 'my_fonts' );
 *
 *     // Anywhere the fonts should actually load:
 *     $faces = UPF_Field_custom_fonts::get( 'my_options', 'my_fonts' );
 *     $css   = UPF_Field_custom_fonts::face_css( $faces );
 *
 * The row chrome, sorting and cloning are the `repeater` field's: this field
 * renders the same DOM contract and hands it to `$.fn.upf_field_repeater`, so
 * ordering, re-indexing and nested-field re-initialisation stay in one place
 * instead of being reimplemented here.
 *
 * @since 1.3.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_custom_fonts' ) ) {
  class UPF_Field_custom_fonts extends UPF_Fields {

    /**
     * Extension => the string CSS `format()` expects for it.
     *
     * Ordered best-first: `src` lists them in this order so a browser stops at
     * the smallest file it understands.
     */
    public static $formats = array(
      'woff2' => 'woff2',
      'woff'  => 'woff',
      'ttf'   => 'truetype',
      'otf'   => 'opentype',
    );

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    /**
     * Defaults for the field args, resolved once per render/enqueue.
     */
    private function args() {

      return wp_parse_args( $this->field, array(
        'max'          => 0,
        'min'          => 0,
        'display'      => 'swap',
        'formats'      => self::$formats,
        'button_title' => esc_html__( 'Add font', 'upf' ),
        'weights'      => array(
          '100' => esc_html__( 'Thin 100', 'upf' ),
          '200' => esc_html__( 'Extra-Light 200', 'upf' ),
          '300' => esc_html__( 'Light 300', 'upf' ),
          '400' => esc_html__( 'Regular 400', 'upf' ),
          '500' => esc_html__( 'Medium 500', 'upf' ),
          '600' => esc_html__( 'Semi-Bold 600', 'upf' ),
          '700' => esc_html__( 'Bold 700', 'upf' ),
          '800' => esc_html__( 'Extra-Bold 800', 'upf' ),
          '900' => esc_html__( 'Black 900', 'upf' ),
        ),
        'styles'       => array(
          'normal' => esc_html__( 'Normal', 'upf' ),
          'italic' => esc_html__( 'Italic', 'upf' ),
        ),
      ) );

    }

    /**
     * The controls that make up one row.
     *
     * Every one of them is a stock UPF field, so the media picker, the remove
     * button and the clone-time re-initialisation all come from the framework
     * rather than from this file.
     */
    private function sub_fields( $args ) {

      $extensions = implode( ', ', array_keys( $args['formats'] ) );

      return array(
        array(
          'id'          => 'family',
          'type'        => 'text',
          'title'       => esc_html__( 'Font family', 'upf' ),
          'placeholder' => esc_html__( 'e.g. Inter', 'upf' ),
          'desc'        => esc_html__( 'Rows that share a name become one family. Type the same name for the bold or italic cut of a typeface.', 'upf' ),
          'attributes'  => array( 'class' => 'upf-custom-fonts--family' ),
        ),
        array(
          'id'      => 'weight',
          'type'    => 'select',
          'title'   => esc_html__( 'Weight', 'upf' ),
          'options' => $args['weights'],
          'default' => '400',
        ),
        array(
          'id'      => 'style',
          'type'    => 'select',
          'title'   => esc_html__( 'Style', 'upf' ),
          'options' => $args['styles'],
          'default' => 'normal',
        ),
        array(
          'id'      => 'file',
          'type'    => 'upload',
          'title'   => esc_html__( 'Font file', 'upf' ),
          /* translators: %s: comma separated list of file extensions. */
          'desc'    => sprintf( esc_html__( 'Accepted: %s. WOFF2 is the smallest and is understood by every current browser.', 'upf' ), $extensions ),
          'library' => array( 'font' ),
        ),
        array(
          'id'      => 'file_fallback',
          'type'    => 'upload',
          'title'   => esc_html__( 'Fallback file', 'upf' ),
          'desc'    => esc_html__( 'Optional. Only needed for browsers too old to read the file above.', 'upf' ),
          'library' => array( 'font' ),
        ),
      );

    }

    public function render() {

      $args = $this->args();

      // Same guard the repeater carries: a field whose id already appears in
      // the unique would produce names that collide on save.
      if ( preg_match( '/'. preg_quote( '['. $this->field['id'] .']' ) .'/', $this->unique ) ) {

        echo '<div class="upf-notice upf-notice-danger">'. esc_html__( 'Error: Field ID conflict.', 'upf' ) .'</div>';

        return;

      }

      echo $this->field_before();

      /*
       * The repeater DOM goes inside an element that also carries
       * `upf-field-repeater`.
       *
       * Every rule that styles that DOM — including the one that hides the
       * template row — is scoped to `.upf-field-repeater`, and the wrapper
       * UPF::field() prints around a field is named after the field's own
       * type, which this is not. Without the class the template row renders as
       * a real, empty row whose inputs are prefixed `___` and therefore never
       * submit: an admin could fill it in and lose the lot.
       *
       * Carrying the class is the honest fix rather than restating sixty lines
       * of repeater CSS under a second name. The JS is handed this element,
       * not the field wrapper, so `children()` still finds what it expects.
       */
      echo '<div class="upf-custom-fonts upf-field-repeater">';

      $fields = $this->sub_fields( $args );
      $value  = ( is_array( $this->value ) ) ? $this->value : array();

      // Hidden template. The '___' prefix keeps its inputs out of the POST
      // until the JS clones it and strips the prefix.
      $template_unique = ( ! empty( $this->unique ) ) ? $this->unique .'['. $this->field['id'] .'][0]' : $this->field['id'] .'[0]';

      echo '<div class="upf-repeater-item upf-repeater-hidden" data-depend-id="'. esc_attr( $this->field['id'] ) .'">';
      echo '<div class="upf-repeater-content upf-custom-fonts__row">';
      foreach ( $fields as $field ) {
        UPF::field( $field, ( isset( $field['default'] ) ? $field['default'] : '' ), '___'. $template_unique, 'field/custom_fonts' );
      }
      echo '</div>';
      echo $this->row_helper();
      echo '</div>';

      echo '<div class="upf-repeater-wrapper upf-data-wrapper upf-custom-fonts__list" data-field-id="['. esc_attr( $this->field['id'] ) .']" data-max="'. esc_attr( $args['max'] ) .'" data-min="'. esc_attr( $args['min'] ) .'">';

      $num = 0;

      foreach ( $value as $key => $row ) {

        $row = ( is_array( $row ) ) ? $row : array();

        // A row with no family and no file is a leftover from an emptied
        // template; printing it would give the admin a phantom entry.
        if ( '' === trim( (string) ( isset( $row['family'] ) ? $row['family'] : '' ) ) && empty( $row['file'] ) ) {
          continue;
        }

        $row_unique = ( ! empty( $this->unique ) ) ? $this->unique .'['. $this->field['id'] .']['. $num .']' : $this->field['id'] .'['. $num .']';

        echo '<div class="upf-repeater-item">';
        echo '<div class="upf-repeater-content upf-custom-fonts__row">';
        foreach ( $fields as $field ) {
          $field_value = ( isset( $row[ $field['id'] ] ) ) ? $row[ $field['id'] ] : ( isset( $field['default'] ) ? $field['default'] : '' );
          UPF::field( $field, $field_value, $row_unique, 'field/custom_fonts' );
        }
        echo '</div>';
        echo $this->row_helper();
        echo '</div>';

        $num++;

      }

      echo '</div>';

      echo '<div class="upf-repeater-alert upf-repeater-max upf-notice upf-notice-danger hidden">'. esc_html__( 'You cannot add more.', 'upf' ) .'</div>';
      echo '<div class="upf-repeater-alert upf-repeater-min upf-notice upf-notice-danger hidden">'. esc_html__( 'You cannot remove more.', 'upf' ) .'</div>';

      echo '<a href="#" class="upf-repeater-add upf-custom-fonts__add button button-primary">'. esc_html( $args['button_title'] ) .'</a>';

      echo '</div>';

      echo $this->field_after();

    }

    /**
     * The drag/clone/remove strip every repeater row carries.
     */
    private function row_helper() {

      $output  = '<div class="upf-repeater-helper">';
      $output .= '<div class="upf-repeater-helper-inner">';
      $output .= '<i class="upf-repeater-sort fas fa-arrows-alt"></i>';
      $output .= '<i class="upf-repeater-clone far fa-clone"></i>';
      $output .= '<i class="upf-repeater-remove upf-confirm fas fa-times" data-confirm="'. esc_attr__( 'Are you sure to delete this font?', 'upf' ) .'"></i>';
      $output .= '</div>';
      $output .= '</div>';

      return $output;

    }

    public function enqueue() {

      if ( ! wp_script_is( 'jquery-ui-sortable' ) ) {
        wp_enqueue_script( 'jquery-ui-sortable' );
      }

      if ( wp_style_is( 'upf-field-custom-fonts', 'enqueued' ) ) {
        return;
      }

      // UPF::$version only moves on framework releases, so a field-level
      // asset fix would sit behind browser caches until the next bump.
      // Each file's own mtime tracks every edit.
      $css = UPF::$dir . '/fields/custom_fonts/custom_fonts.css';
      $js  = UPF::$dir . '/fields/custom_fonts/custom_fonts.js';

      wp_enqueue_style(
        'upf-field-custom-fonts',
        UPF::include_plugin_url( 'fields/custom_fonts/custom_fonts.css' ),
        array( 'upf-hubu-tokens' ),
        file_exists( $css ) ? (string) filemtime( $css ) : UPF::$version
      );

      wp_enqueue_script(
        'upf-field-custom-fonts',
        UPF::include_plugin_url( 'fields/custom_fonts/custom_fonts.js' ),
        array( 'jquery', 'jquery-ui-sortable', 'upf' ),
        file_exists( $js ) ? (string) filemtime( $js ) : UPF::$version,
        true
      );

      wp_localize_script( 'upf-field-custom-fonts', 'upfCustomFonts', array(
        'i18n' => array(
          'unnamed'     => esc_html__( 'Untitled font', 'upf' ),
          'pick'        => esc_html__( 'Choose a font file to preview it.', 'upf' ),
          'unsupported' => esc_html__( 'That file is not a font this browser can load.', 'upf' ),
        ),
      ) );

    }

    /*
     * ---------------------------------------------------------------------
     * Static API — everything below is what consumers call.
     *
     * Naming note: `by_family()` and `list_families()` read a little oddly
     * next to `faces()`. They are named that way because PHPCompatibility's
     * `RemovedExtensions` sniff matches any call whose name begins with `fam`
     * against the FAM extension dropped in PHP 5.1, and reports it as an
     * ERROR — which fails CI in every consumer that lints. `families()` and
     * `family_names()` were the first names and both tripped it. Please do
     * not rename them back.
     * ---------------------------------------------------------------------
     */

    /**
     * The saved faces of a `custom_fonts` field, normalised.
     *
     * @param string $unique   The options id passed to UPF::createOptions().
     * @param string $field_id The field id.
     *
     * @return array Normalised faces, see ::faces().
     */
    public static function get( $unique, $field_id ) {

      $options = get_option( $unique );
      $value   = ( is_array( $options ) && isset( $options[ $field_id ] ) ) ? $options[ $field_id ] : array();

      return self::faces( $value );

    }

    /**
     * Normalise a stored value into faces that are safe to print.
     *
     * Anything that cannot become a valid `@font-face` is dropped rather than
     * escaped into something meaningless: a face with no usable file cannot
     * load, and a family name carrying CSS punctuation could only ever break
     * out of the rule it is written into.
     *
     * @param mixed $value Raw stored value.
     *
     * @return array List of array( family, weight, style, files ).
     */
    public static function faces( $value ) {

      $faces = array();

      if ( ! is_array( $value ) ) {
        return $faces;
      }

      foreach ( $value as $row ) {

        if ( ! is_array( $row ) ) {
          continue;
        }

        $family = self::sanitize_family( isset( $row['family'] ) ? $row['family'] : '' );

        if ( '' === $family ) {
          continue;
        }

        $files = array();

        foreach ( array( 'file', 'file_fallback' ) as $key ) {

          $url = ( ! empty( $row[ $key ] ) && is_scalar( $row[ $key ] ) ) ? trim( (string) $row[ $key ] ) : '';

          if ( '' === $url ) {
            continue;
          }

          $format = self::format_of( $url );

          // An unknown extension is not a font this browser could parse, and
          // a `url()` we cannot label is worse than no `src` at all.
          if ( '' === $format || isset( $files[ $format ] ) ) {
            continue;
          }

          $files[ $format ] = esc_url_raw( $url );

        }

        if ( empty( $files ) ) {
          continue;
        }

        $weight = ( ! empty( $row['weight'] ) && preg_match( '/^[1-9]00$/', (string) $row['weight'] ) ) ? (string) $row['weight'] : '400';
        $style  = ( ! empty( $row['style'] ) && 'italic' === $row['style'] ) ? 'italic' : 'normal';

        $faces[] = array(
          'family' => $family,
          'weight' => $weight,
          'style'  => $style,
          'files'  => $files,
        );

      }

      return $faces;

    }

    /**
     * Faces grouped by family, in the order the admin arranged them.
     *
     * @param mixed $value Raw stored value, or the output of ::faces().
     *
     * @return array family name => list of faces.
     */
    public static function by_family( $value ) {

      $families = array();

      foreach ( self::normalized( $value ) as $face ) {
        $families[ $face['family'] ][] = $face;
      }

      return $families;

    }

    /**
     * Just the family names, deduplicated.
     *
     * @param mixed $value Raw stored value, or the output of ::faces().
     *
     * @return string[]
     */
    public static function list_families( $value ) {
      return array_keys( self::by_family( $value ) );
    }

    /**
     * Add a value's families to a `typography` picker list.
     *
     * The picker's custom group accepts either a plain family name or a
     * `family => styles` pair, and it needs the pair for the Font Style
     * dropdown to offer anything: `main.js` reads
     * `webfonts.custom.fonts[family]` for that list, and a name on its own
     * leaves the admin able to pick the family but not the cut. The styles are
     * the weights and italics actually uploaded, in Google's own token shape
     * (`400`, `700italic`) so the framework's existing labels apply.
     *
     * Entries already in the list are left alone — another producer may have
     * described the same family in more detail.
     *
     * @param mixed $fonts Whatever the filter has collected so far.
     * @param mixed $value Raw stored value, or the output of ::faces().
     *
     * @return array Mixed list of names and family => styles pairs.
     */
    public static function merge_into_picker( $fonts, $value ) {

      $fonts = ( is_array( $fonts ) ) ? $fonts : array();

      foreach ( self::by_family( $value ) as $family => $faces ) {

        if ( isset( $fonts[ $family ] ) || in_array( $family, $fonts, true ) ) {
          continue;
        }

        $styles = array();

        foreach ( $faces as $face ) {
          $styles[] = self::style_token( $face );
        }

        $fonts[ $family ] = array_values( array_unique( $styles ) );

      }

      return $fonts;

    }

    /**
     * The `@font-face` rules for a stored value.
     *
     * @param mixed $value Raw stored value, or the output of ::faces().
     * @param array $args  'display' (font-display descriptor) and 'families'
     *                     (limit the output to these family names).
     *
     * @return string CSS, or '' when there is nothing to load.
     */
    public static function face_css( $value, $args = array() ) {

      $args = wp_parse_args( $args, array(
        'display'  => 'swap',
        'families' => array(),
      ) );

      $display = ( in_array( $args['display'], array( 'auto', 'block', 'swap', 'fallback', 'optional' ), true ) ) ? $args['display'] : 'swap';
      $only    = array_filter( (array) $args['families'] );
      $css     = '';

      foreach ( self::normalized( $value ) as $face ) {

        if ( ! empty( $only ) && ! in_array( $face['family'], $only, true ) ) {
          continue;
        }

        $src = array();

        foreach ( $face['files'] as $format => $url ) {
          $src[] = 'url("'. $url .'") format("'. $format .'")';
        }

        $css .= '@font-face{'
          . 'font-family:"'. $face['family'] .'";'
          . 'font-style:'. $face['style'] .';'
          . 'font-weight:'. $face['weight'] .';'
          . 'font-display:'. $display .';'
          . 'src:'. implode( ',', $src ) .';'
          . '}';

      }

      return $css;

    }

    /**
     * Put a field's saved families in the `typography` picker.
     *
     * Call once, from anywhere that runs in wp-admin. The names then appear
     * under "Custom Web Fonts" in every typography field of that screen.
     *
     * @param string $unique   The options id.
     * @param string $field_id The `custom_fonts` field id.
     */
    public static function attach( $unique, $field_id ) {

      add_filter(
        'upf_field_typography_customwebfonts',
        static function ( $fonts ) use ( $unique, $field_id ) {
          return self::merge_into_picker( $fonts, self::get( $unique, $field_id ) );
        }
      );

    }

    /**
     * A face as the `typography` field spells a style.
     *
     * The vocabulary is the framework's own `upf_field_typography_googlestyles`
     * map, which labels weight 400 as `normal` / `italic` rather than `400` /
     * `400italic`. Emitting the numeric form for those two would still select
     * and save correctly — main.js splits any `<weight>[italic]` token — but
     * the dropdown would show the raw token instead of "Normal", because
     * `sanitize_style()` falls through to the value when the map has no entry.
     *
     * @param array $face One entry from ::faces().
     *
     * @return string e.g. 'normal', 'italic', '700', '300italic'.
     */
    private static function style_token( $face ) {

      $italic = ( 'italic' === $face['style'] );

      if ( '400' === $face['weight'] ) {
        return $italic ? 'italic' : 'normal';
      }

      return $face['weight'] . ( $italic ? 'italic' : '' );

    }

    /**
     * Accept either a raw stored value or an already-normalised face list, so
     * a consumer that normalised once does not pay for it again.
     */
    private static function normalized( $value ) {

      if ( is_array( $value ) && isset( $value[0] ) && is_array( $value[0] ) && isset( $value[0]['files'] ) ) {
        return $value;
      }

      return self::faces( $value );

    }

    /**
     * A family name reduced to what may appear inside a quoted CSS string.
     */
    private static function sanitize_family( $family ) {

      if ( ! is_scalar( $family ) ) {
        return '';
      }

      // A denylist, not an allowlist: family names are routinely Persian,
      // Arabic or CJK, and any allowlist wide enough for those is no filter
      // at all. What goes is every character that means something to the CSS
      // parser — the quote and backslash that would end the quoted name, the
      // punctuation that would end the declaration or rule, the comma that
      // would turn one name into a stack, the comment and at-rule markers —
      // plus control characters.
      $family = preg_replace( '/[\x00-\x1f\x7f"\'\\\\;:,{}<>()@\/*]/u', '', (string) $family );

      return trim( preg_replace( '/\s+/', ' ', $family ) );

    }

    /**
     * The CSS `format()` for a URL, from its extension. '' when unknown.
     */
    private static function format_of( $url ) {

      $path = (string) wp_parse_url( $url, PHP_URL_PATH );
      $ext  = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );

      return ( isset( self::$formats[ $ext ] ) ) ? self::$formats[ $ext ] : '';

    }

  }
}

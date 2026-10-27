<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Get icons from admin ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_get_icons' ) ) {
  function upf_get_icons() {

    $nonce = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';

    if ( ! wp_verify_nonce( $nonce, 'upf_icon_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'upf' ) ) );
    }

    ob_start();

    UPF::include_plugin_file( 'fields/icon/tabler-icons.php' );

    $icon_lists = apply_filters( 'upf_field_icon_add_icons', upf_get_default_icons() );

    if ( ! empty( $icon_lists ) ) {

      foreach ( $icon_lists as $list ) {

        echo ( count( $icon_lists ) >= 2 ) ? '<div class="upf-icon-title">'. esc_attr( $list['title'] ) .'</div>' : '';

        foreach ( $list['icons'] as $icon ) {
          echo '<i title="'. esc_attr( $icon ) .'" class="'. esc_attr( $icon ) .'"></i>';
        }

      }

    } else {

      echo '<div class="upf-error-text">'. esc_html__( 'No data available.', 'upf' ) .'</div>';

    }

    $content = ob_get_clean();

    wp_send_json_success( array( 'content' => $content ) );

  }
  add_action( 'wp_ajax_upf-get-icons', 'upf_get_icons' );
}

/**
 *
 * Export
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_export' ) ) {
  function upf_export() {

    $nonce  = ( ! empty( $_GET[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_GET[ 'unique' ] ) ) ? sanitize_text_field( wp_unslash( $_GET[ 'unique' ] ) ) : '';

    if ( ! wp_verify_nonce( $nonce, 'upf_backup_nonce' ) ) {
      die( esc_html__( 'Error: Invalid nonce verification.', 'upf' ) );
    }

    if ( empty( $unique ) ) {
      die( esc_html__( 'Error: Invalid key.', 'upf' ) );
    }

    // Export
    header('Content-Type: application/json');
    header('Content-disposition: attachment; filename=backup-'. gmdate( 'd-m-Y' ) .'.json');
    header('Content-Transfer-Encoding: binary');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo json_encode( get_option( $unique ) );

    die();

  }
  add_action( 'wp_ajax_upf-export', 'upf_export' );
}

/**
 *
 * Import Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_import_ajax' ) ) {
  function upf_import_ajax() {

    $nonce  = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_POST[ 'unique' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'unique' ] ) ) : '';
    $data   = ( ! empty( $_POST[ 'data' ] ) ) ? wp_kses_post_deep( json_decode( wp_unslash( trim( $_POST[ 'data' ] ) ), true ) ) : array();

    if ( ! wp_verify_nonce( $nonce, 'upf_backup_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'upf' ) ) );
    }

    if ( empty( $unique ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid key.', 'upf' ) ) );
    }

    if ( empty( $data ) || ! is_array( $data ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: The response is not a valid JSON response.', 'upf' ) ) );
    }

    // Success
    update_option( $unique, $data );

    wp_send_json_success();

  }
  add_action( 'wp_ajax_upf-import', 'upf_import_ajax' );
}

/**
 *
 * Reset Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_reset_ajax' ) ) {
  function upf_reset_ajax() {

    $nonce  = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $unique = ( ! empty( $_POST[ 'unique' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'unique' ] ) ) : '';

    if ( ! wp_verify_nonce( $nonce, 'upf_backup_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'upf' ) ) );
    }

    // Success
    delete_option( $unique );

    wp_send_json_success();

  }
  add_action( 'wp_ajax_upf-reset', 'upf_reset_ajax' );
}

/**
 *
 * Chosen Ajax
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_chosen_ajax' ) ) {
  function upf_chosen_ajax() {

    $nonce = ( ! empty( $_POST[ 'nonce' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'nonce' ] ) ) : '';
    $type  = ( ! empty( $_POST[ 'type' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'type' ] ) ) : '';
    $term  = ( ! empty( $_POST[ 'term' ] ) ) ? sanitize_text_field( wp_unslash( $_POST[ 'term' ] ) ) : '';
    $query = ( ! empty( $_POST[ 'query_args' ] ) ) ? wp_kses_post_deep( $_POST[ 'query_args' ] ) : array();

    if ( ! wp_verify_nonce( $nonce, 'upf_chosen_ajax_nonce' ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid nonce verification.', 'upf' ) ) );
    }

    if ( empty( $type ) || empty( $term ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: Invalid term ID.', 'upf' ) ) );
    }

    $capability = apply_filters( 'upf_chosen_ajax_capability', 'manage_options' );

    if ( ! current_user_can( $capability ) ) {
      wp_send_json_error( array( 'error' => esc_html__( 'Error: You do not have permission to do that.', 'upf' ) ) );
    }

    // Success
    $options = UPF_Fields::field_data( $type, $term, $query );

    wp_send_json_success( $options );

  }
  add_action( 'wp_ajax_upf-chosen', 'upf_chosen_ajax' );
}

/**
 *
 * Font uploads
 *
 * The `custom_fonts` field picks its files out of the media library, and
 * WordPress ships no font mime types at all — so without this the picker can
 * only ever offer files that are not fonts.
 *
 * These filters live here, not in the field, because the upload itself is a
 * separate request (async-upload.php): a filter added while the settings
 * screen renders is long gone by the time the file arrives.
 *
 * The allowance is not a privilege escalation: it is gated on a capability
 * whose holder can already install plugins and edit files. Sites that want it
 * narrower can move the capability or switch the whole thing off.
 *
 * @since 1.3.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_font_mime_types' ) ) {
  function upf_font_mime_types() {
    return apply_filters( 'upf_font_mime_types', array(
      'woff2' => 'font/woff2',
      'woff'  => 'font/woff',
      'ttf'   => 'font/ttf',
      'otf'   => 'font/otf',
    ) );
  }
}

if ( ! function_exists( 'upf_font_uploads_allowed' ) ) {
  /**
   * Whether a user may upload font files.
   *
   * @param int|WP_User|null $user The user to test. Null means the current one.
   */
  function upf_font_uploads_allowed( $user = null ) {

    $capability = apply_filters( 'upf_font_upload_capability', 'manage_options' );

    $allowed = ( null === $user )
      ? current_user_can( $capability )
      : user_can( $user, $capability );

    return (bool) apply_filters( 'upf_allow_font_uploads', $allowed, $user );

  }
}

if ( ! function_exists( 'upf_font_upload_mimes' ) ) {
  /**
   * @param array            $mimes Allowed extension => mime type.
   * @param int|WP_User|null $user  The user the list is being built for.
   *                                get_allowed_mime_types() passes it; testing
   *                                the current user instead would answer for
   *                                the wrong person whenever it is given.
   */
  function upf_font_upload_mimes( $mimes, $user = null ) {

    if ( ! is_array( $mimes ) || ! upf_font_uploads_allowed( $user ) ) {
      return $mimes;
    }

    foreach ( upf_font_mime_types() as $ext => $mime ) {
      if ( ! isset( $mimes[ $ext ] ) ) {
        $mimes[ $ext ] = $mime;
      }
    }

    return $mimes;

  }
  add_filter( 'upload_mimes', 'upf_font_upload_mimes', 10, 2 );
}

if ( ! function_exists( 'upf_font_check_filetype_and_ext' ) ) {
  /**
   * Re-assert the extension and type for font files.
   *
   * `wp_check_filetype_and_ext()` sniffs the file with finfo and blanks both
   * when the sniffed mime disagrees with the extension. libmagic reports woff2
   * and otf as application/octet-stream on most builds, so every font upload
   * would be rejected on a check that never actually looked at a font.
   *
   * The sniffed value is still honoured when it is a real, different format —
   * a .woff2 that is actually a PNG stays rejected.
   */
  function upf_font_check_filetype_and_ext( $checked, $file, $filename, $mimes, $real_mime = '' ) {

    if ( ! empty( $checked['ext'] ) && ! empty( $checked['type'] ) ) {
      return $checked;
    }

    if ( ! upf_font_uploads_allowed() ) {
      return $checked;
    }

    $fonts = upf_font_mime_types();
    $ext   = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );

    if ( ! isset( $fonts[ $ext ] ) ) {
      return $checked;
    }

    // Only the "could not identify it" answers are overridden. Anything
    // libmagic positively recognised as something else is left rejected.
    $unknown = array( '', 'application/octet-stream', 'application/x-font-woff', 'application/font-woff', 'application/font-sfnt', 'application/vnd.ms-opentype' );

    if ( ! in_array( (string) $real_mime, $unknown, true ) && 0 !== strpos( (string) $real_mime, 'font/' ) ) {
      return $checked;
    }

    $checked['ext']  = $ext;
    $checked['type'] = $fonts[ $ext ];

    return $checked;

  }
  add_filter( 'wp_check_filetype_and_ext', 'upf_font_check_filetype_and_ext', 10, 5 );
}

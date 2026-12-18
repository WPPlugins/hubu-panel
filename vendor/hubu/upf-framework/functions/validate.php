<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Email validate
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_validate_email' ) ) {
  function upf_validate_email( $value ) {

    if ( ! filter_var( $value, FILTER_VALIDATE_EMAIL ) ) {
      return esc_html__( 'Please enter a valid email address.', 'upf' );
    }

  }
}

/**
 *
 * Numeric validate
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_validate_numeric' ) ) {
  function upf_validate_numeric( $value ) {

    if ( ! is_numeric( $value ) ) {
      return esc_html__( 'Please enter a valid number.', 'upf' );
    }

  }
}

/**
 *
 * Required validate
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_validate_required' ) ) {
  function upf_validate_required( $value ) {

    if ( empty( $value ) ) {
      return esc_html__( 'This field is required.', 'upf' );
    }

  }
}

/**
 *
 * URL validate
 *
 * Refuses a link that esc_url() would drop: a protocol outside
 * wp_allowed_protocols() such as `javascript:`, `data:` or `vbscript:`.
 * Accepts everything a link field is used for: absolute URLs, `mailto:` and
 * `tel:`, site-relative paths, anchors and non-ASCII (e.g. Persian) paths,
 * which FILTER_VALIDATE_URL refused. An empty value passes: pair it with
 * upf_validate_required when the field must be filled.
 *
 * @since 1.0.0
 * @version 1.1.0
 *
 */
if ( ! function_exists( 'upf_validate_url' ) ) {
  function upf_validate_url( $value ) {

    if ( null === $value ) {
      return;
    }

    if ( ! is_string( $value ) && ! is_numeric( $value ) ) {
      return esc_html__( 'Please enter a valid URL.', 'upf' );
    }

    $value = trim( (string) $value );

    if ( '' !== $value && '' === esc_url_raw( $value ) ) {
      return esc_html__( 'Please enter a valid URL.', 'upf' );
    }

  }
}

/**
 *
 * Email validate for Customizer
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_customize_validate_email' ) ) {
  function upf_customize_validate_email( $validity, $value, $wp_customize ) {

    if ( ! sanitize_email( $value ) ) {
      $validity->add( 'required', esc_html__( 'Please enter a valid email address.', 'upf' ) );
    }

    return $validity;

  }
}

/**
 *
 * Numeric validate for Customizer
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_customize_validate_numeric' ) ) {
  function upf_customize_validate_numeric( $validity, $value, $wp_customize ) {

    if ( ! is_numeric( $value ) ) {
      $validity->add( 'required', esc_html__( 'Please enter a valid number.', 'upf' ) );
    }

    return $validity;

  }
}

/**
 *
 * Required validate for Customizer
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_customize_validate_required' ) ) {
  function upf_customize_validate_required( $validity, $value, $wp_customize ) {

    if ( empty( $value ) ) {
      $validity->add( 'required', esc_html__( 'This field is required.', 'upf' ) );
    }

    return $validity;

  }
}

/**
 *
 * URL validate for Customizer
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! function_exists( 'upf_customize_validate_url' ) ) {
  function upf_customize_validate_url( $validity, $value, $wp_customize ) {

    if ( ! filter_var( $value, FILTER_VALIDATE_URL ) ) {
      $validity->add( 'required', esc_html__( 'Please enter a valid URL.', 'upf' ) );
    }

    return $validity;

  }
}

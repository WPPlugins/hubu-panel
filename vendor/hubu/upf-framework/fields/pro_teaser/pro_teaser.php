<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: pro_teaser
 *
 * A showcase card for a paid tier: eyebrow, headline, benefit list and one call
 * to action. Meant as the single CTA for a section whose fields are locked, so
 * the individual rows can stay quiet and carry only a badge.
 *
 * The field stores nothing. It has no `id`, so it is invisible to every save,
 * reset and default-seeding path in the framework.
 *
 * Arguments:
 *   eyebrow  string  Small label above the headline.
 *   heading  string  Benefit-framed headline.
 *   content  string  Supporting paragraph. Allows inline HTML.
 *   benefits array   Benefit lines, rendered as a checked list.
 *   cta      string  Button label.
 *   url      string  Button destination.
 *   note     string  Small print under the button.
 *   media    string  Optional image URL, shown as a preview beside the copy.
 *
 * @since 2.3.0
 * @version 2.3.0
 *
 */
if ( ! class_exists( 'UPF_Field_pro_teaser' ) ) {
  class UPF_Field_pro_teaser extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      $defaults = ( class_exists( 'UPF_Pro_Lock' ) ) ? UPF_Pro_Lock::defaults() : array( 'label' => '', 'cta' => '', 'url' => '' );

      $eyebrow  = ( ! empty( $this->field['eyebrow'] ) ) ? $this->field['eyebrow'] : $defaults['label'];
      $heading  = ( ! empty( $this->field['heading'] ) ) ? $this->field['heading'] : '';
      $content  = ( ! empty( $this->field['content'] ) ) ? $this->field['content'] : '';
      $benefits = ( ! empty( $this->field['benefits'] ) && is_array( $this->field['benefits'] ) ) ? $this->field['benefits'] : array();
      $cta      = ( ! empty( $this->field['cta'] ) ) ? $this->field['cta'] : $defaults['cta'];
      $url      = ( ! empty( $this->field['url'] ) ) ? $this->field['url'] : $defaults['url'];
      $note     = ( ! empty( $this->field['note'] ) ) ? $this->field['note'] : '';
      $media    = ( ! empty( $this->field['media'] ) ) ? $this->field['media'] : '';

      $has_media = ( ! empty( $media ) ) ? ' upf-pro-teaser-has-media' : '';

      echo '<div class="upf-pro-teaser'. esc_attr( $has_media ) .'">';

        echo '<div class="upf-pro-teaser__glow" aria-hidden="true"></div>';

        echo '<div class="upf-pro-teaser__body">';

          if ( ! empty( $eyebrow ) ) {
            echo '<span class="upf-pro-teaser__eyebrow">';
            echo ( class_exists( 'UPF_Pro_Lock' ) ) ? UPF_Pro_Lock::lock_icon() : '';
            echo esc_html( $eyebrow );
            echo '</span>';
          }

          echo ( ! empty( $heading ) ) ? '<h3 class="upf-pro-teaser__heading">'. esc_html( $heading ) .'</h3>' : '';
          echo ( ! empty( $content ) ) ? '<p class="upf-pro-teaser__text">'. wp_kses_post( $content ) .'</p>' : '';

          if ( ! empty( $benefits ) ) {

            echo '<ul class="upf-pro-teaser__benefits">';

            foreach ( $benefits as $benefit ) {
              if ( ! is_string( $benefit ) || $benefit === '' ) {
                continue;
              }
              echo '<li>'. esc_html( $benefit ) .'</li>';
            }

            echo '</ul>';

          }

          if ( ! empty( $url ) && ! empty( $cta ) ) {
            echo '<a class="upf-pro-teaser__cta" href="'. esc_url( $url ) .'" target="_blank" rel="noopener noreferrer">'. esc_html( $cta ) .'</a>';
          }

          echo ( ! empty( $note ) ) ? '<p class="upf-pro-teaser__note">'. wp_kses_post( $note ) .'</p>' : '';

        echo '</div>';

        if ( ! empty( $media ) ) {
          echo '<div class="upf-pro-teaser__media">';
          echo '<img src="'. esc_url( $media ) .'" alt="" loading="lazy" decoding="async">';
          echo '</div>';
        }

      echo '</div>';

    }

  }
}

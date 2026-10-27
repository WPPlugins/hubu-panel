<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Upsell links for group_extend and form_builder.
 *
 * A host plugin can list row types or form elements it does not offer, under
 * a field's `pro_upsell` key, to show where an upgrade adds them:
 *
 *   'pro_upsell' => array(
 *     'items'   => array( array( 'title' => 'Add Link' ), array( 'title' => 'Website', 'icon' => 'fas fa-globe' ) ),
 *     'url'     => 'https://example.com/pricing/',
 *     'label'   => 'Pro',
 *     'tooltip' => 'Available in the Pro version',
 *     'heading' => 'Available in the Pro version',
 *   )
 *
 * Each item is drawn as a link to `url` and nothing else: it has no fields,
 * no template to clone and no switch that enables it, so it cannot add,
 * store or unlock anything. The framework supplies no vendor content; badge,
 * tooltip and URL fall back to the `upf_pro_lock_defaults` filter.
 *
 * @since 1.3.0
 *
 */
if ( ! class_exists( 'UPF_Extended_Upsell' ) ) {
  class UPF_Extended_Upsell {

    /**
     * The field's upsell configuration, validated.
     *
     * @param array $field Field arguments.
     * @return array{items: array, url: string, label: string, tooltip: string, heading: string}
     */
    public static function normalize( $field ) {

      $config   = ( isset( $field['pro_upsell'] ) && is_array( $field['pro_upsell'] ) ) ? $field['pro_upsell'] : array();
      $defaults = class_exists( 'UPF_Pro_Lock' ) ? UPF_Pro_Lock::defaults() : array();
      $items    = array();

      foreach ( (array) ( $config['items'] ?? array() ) as $item ) {
        if ( ! is_array( $item ) || empty( $item['title'] ) || ! is_string( $item['title'] ) ) {
          continue;
        }

        $items[] = array(
          'title'   => $item['title'],
          'icon'    => ( isset( $item['icon'] ) && is_string( $item['icon'] ) ) ? $item['icon'] : '',
          'divider' => ! empty( $item['divider'] ),
        );
      }

      $text = static function ( $key ) use ( $config, $defaults ) {
        if ( isset( $config[ $key ] ) && is_string( $config[ $key ] ) ) {
          return $config[ $key ];
        }
        return ( isset( $defaults[ $key ] ) && is_string( $defaults[ $key ] ) ) ? $defaults[ $key ] : '';
      };

      return array(
        'items'   => $items,
        'url'     => $text( 'url' ),
        'label'   => $text( 'label' ),
        'tooltip' => $text( 'tooltip' ),
        'heading' => ( isset( $config['heading'] ) && is_string( $config['heading'] ) ) ? $config['heading'] : '',
      );

    }

    /**
     * One upgrade link in a group_extend tab bar.
     *
     * @param array $item   A normalized item.
     * @param array $upsell The normalized configuration.
     * @return string
     */
    public static function tab_button( $item, $upsell ) {

      if ( ! empty( $item['divider'] ) ) {
        return '';
      }

      $inner  = '<span class="upf-group-extend-tab-button__icon dashicons dashicons-lock" aria-hidden="true"></span>';
      $inner .= '<span class="upf-group-extend-tab-button__label">'. esc_html( $item['title'] ) .'</span>';
      $inner .= self::badge( $upsell );

      return self::link( 'upf-group-extend-tab-button upf-group-extend-tab-button--pro', $inner, $upsell );

    }

    /**
     * The upgrade links under a form_builder palette.
     *
     * @param array $upsell The normalized configuration.
     * @return string
     */
    public static function palette( $upsell ) {

      if ( empty( $upsell['items'] ) ) {
        return '';
      }

      $output = '<div class="upf-form-builder-pro">';

      if ( '' !== $upsell['heading'] ) {
        $output .= '<h3 class="upf-form-builder-divider-title upf-form-builder-pro__heading">'. esc_html( $upsell['heading'] ) .'</h3>';
      }

      foreach ( $upsell['items'] as $item ) {
        if ( ! empty( $item['divider'] ) ) {
          $output .= '<h3 class="upf-form-builder-divider-title">'. esc_html( $item['title'] ) .'</h3>';
          continue;
        }

        $inner  = '<span class="upf-form-builder-element-title">';
        $inner .= '<span class="upf-form-builder-element-icon"><i class="'. esc_attr( $item['icon'] ) .'" aria-hidden="true"></i></span>';
        $inner .= '<strong>'. esc_html( $item['title'] ) .'</strong>';
        $inner .= self::badge( $upsell );
        $inner .= '</span>';

        $output .= self::link( 'upf-form-builder-element upf-form-builder-element--pro', $inner, $upsell );
      }

      return $output .'</div>';

    }

    /**
     * The badge beside an item's title.
     *
     * @param array $upsell The normalized configuration.
     * @return string
     */
    private static function badge( $upsell ) {

      if ( class_exists( 'UPF_Pro_Lock' ) ) {
        return UPF_Pro_Lock::badge( array( 'label' => $upsell['label'] ) );
      }

      return '' !== $upsell['label'] ? '<span class="upf-pro-lock-badge"><span class="upf-pro-lock-badge__label">'. esc_html( $upsell['label'] ) .'</span></span>' : '';

    }

    /**
     * Wrap an item: a link to the upgrade page, or inert text without one.
     *
     * @param string $class  CSS classes.
     * @param string $inner  Escaped inner markup.
     * @param array  $upsell The normalized configuration.
     * @return string
     */
    private static function link( $class, $inner, $upsell ) {

      $title = '' !== $upsell['tooltip'] ? ' title="'. esc_attr( $upsell['tooltip'] ) .'"' : '';

      if ( '' === $upsell['url'] ) {
        return '<span class="'. esc_attr( $class ) .'"'. $title .'>'. $inner .'</span>';
      }

      return '<a class="'. esc_attr( $class ) .'" href="'. esc_url( $upsell['url'] ) .'" target="_blank" rel="noopener noreferrer"'. $title .'>'. $inner .'</a>';

    }

  }
}

<?php if ( ! defined( 'ABSPATH' ) ) { die; } // Cannot access directly.
/**
 *
 * Field: form_builder
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if ( ! class_exists( 'UPF_Field_form_builder' ) ) {
  class UPF_Field_form_builder extends UPF_Fields {

    public function __construct( $field, $value = '', $unique = '', $where = '', $parent = '' ) {
      parent::__construct( $field, $value, $unique, $where, $parent );
    }

    public function render() {

      echo $this->field_before();

      if ( ! empty( $this->field['elements'] ) ) {

        echo '<div class="upf-form-builder-wrapper">';

          echo '<div class="upf-form-builder-elements">';

            foreach ( $this->field['elements'] as $key => $element ) {

              if ( $element['type'] === 'divider' ) {

                echo '<h3 class="upf-form-builder-divider-title">'. esc_html( $element['title'] ) .'</h3>';

              } else {

                $element_icon  = ( isset( $element['icon'] ) ) ? $element['icon'] : '';
                $element_title = ( isset( $element['title'] ) ) ? $element['title'] : '';

                echo '<div class="upf-form-builder-element">';

                echo '<div class="upf-form-builder-element-title"><span class="upf-form-builder-element-icon"><i class="'. esc_attr( $element_icon ) .'"></i></span><strong>'. esc_html( $element_title ) .'</strong></div>';

                echo '<div class="upf-form-builder-item upf-form-builder-item-hidden" data-depend-id="'. esc_attr( $this->field['id'] ) .'">';

                echo '<div class="upf-form-builder-item-helper">';
                echo '<span class="upf-form-builder-item-type upf-form-builder-item-sortable"><i class="'. esc_attr( $element_icon ) .'"></i>'. esc_html( $element_title ) .'</span>';
                echo '<i class="upf-form-builder-item-sort upf-form-builder-item-sortable fas fa-arrows-alt"></i>';
                echo '<button type="button" class="upf-form-builder-item-remove" aria-label="'. esc_attr__( 'Remove item', 'upf' ) .'" data-confirm="'. esc_attr__( 'Are you sure to delete this item?', 'upf' ) .'"><i class="fas fa-trash-alt" aria-hidden="true"></i></button>';
                echo '</div>';

                echo '<h4 class="upf-form-builder-item-title upf-form-builder-item-sortable">';
                echo '<span class="upf-form-builder-item-title-by" data-title-by="'. esc_attr( $element['title_by'] ) .'"></span>';
                echo '</h4>';

                echo '<div class="upf-form-builder-item-content">';

                $field_unique = $this->unique .'['. $this->field['id'] .']['. $key .']';

                foreach ( $element['fields'] as $field ) {

                  $field_default = ( isset( $field['default'] ) ) ? $field['default'] : '';

                  UPF::field( $field, $field_default, '___'. $field_unique, 'field/form-builder' );

                }

                UPF::field( array( 'id' => '_type', 'type' => 'text', 'class' => 'hidden' ), $element['type'], '___'. $field_unique, 'field/form-builder' );

                echo '</div>';

                echo '</div>';

                echo '</div>';

              }

            }

            // Upgrade links the host plugin passes for elements it does not
            // offer. Not draggable and carrying no fields: nothing to add.
            echo UPF_Extended_Upsell::palette( UPF_Extended_Upsell::normalize( $this->field ) ); // Escaped as it is built.

          echo '</div>';

          $kept = array();

          echo '<div class="upf-form-builder-items" data-unique-id="'. esc_attr( $this->unique ) .'" data-field-id="'. esc_attr( '['. $this->field['id'] .']' ) .'" data-empty-text="'. esc_attr__( 'Drag a field and drop it here', 'upf' ) .'">';

            if ( ! empty( $this->value ) ) {

              $num = 0;

              foreach ( $this->value as $value ) {

                $found_type = ( is_array( $value ) && isset( $value['_type'] ) )
                  ? array_search( $value['_type'], array_column( $this->field['elements'], 'type' ), true )
                  : false;

                // An item of a type no element here describes — one an add-on
                // offered and is no longer active — is kept, not drawn with
                // another element's form.
                if ( false === $found_type ) {
                  if ( is_array( $value ) ) {
                    $kept[] = $value;
                  }
                  continue;
                }

                $found_element       = $this->field['elements'][ $found_type ];

                $found_element_icon  = ( isset( $found_element['icon'] ) ) ? $found_element['icon'] : '';
                $found_element_title = ( isset( $found_element['title'] ) ) ? $found_element['title'] : '';

                echo '<div class="upf-form-builder-item" data-depend-id="'. esc_attr( $this->field['id'] ) .'">';

                  echo '<div class="upf-form-builder-item-helper">';
                    echo '<span class="upf-form-builder-item-type upf-form-builder-item-sortable"><i class="'. esc_attr( $found_element_icon ) .'"></i>'. esc_html( $found_element_title ) .'</span>';
                    echo '<i class="upf-form-builder-item-sort upf-form-builder-item-sortable fas fa-arrows-alt"></i>';
                    echo '<button type="button" class="upf-form-builder-item-remove" aria-label="'. esc_attr__( 'Remove item', 'upf' ) .'" data-confirm="'. esc_attr__( 'Are you sure to delete this item?', 'upf' ) .'"><i class="fas fa-trash-alt" aria-hidden="true"></i></button>';
                  echo '</div>';

                  $title_by = ( isset( $value[ $found_element['title_by'] ] ) ) ? $value[ $found_element['title_by'] ] : '';

                  echo '<h4 class="upf-form-builder-item-title upf-form-builder-item-sortable">';
                    echo '<span class="upf-form-builder-item-title-by" data-title-by="'. esc_attr( $found_element['title_by'] ) .'">'. esc_html( $title_by ) .'</span>';
                  echo '</h4>';

                  echo '<div class="upf-form-builder-item-content">';

                  $field_unique = $this->unique .'['. $this->field['id'] .']['. $num .']';

                  foreach ( $found_element['fields'] as $field ) {

                    $field_value = ( isset( $field['id'] ) && isset( $value[ $field['id'] ] ) ) ? $value[ $field['id'] ] : '';

                    UPF::field( $field, $field_value, $field_unique, 'field/form-builder' );

                  }

                  $found_type_value = ( isset( $value['_type'] ) ) ? $value['_type'] : $found_element['type'];

                  UPF::field( array( 'id' => '_type', 'type' => 'text', 'class' => 'hidden' ), $found_type_value, $field_unique, 'field/form-builder' );

                  echo '</div>';

                echo '</div>';

                $num++;

              }

            }

          echo '</div>';

          $this->render_kept( $kept );

        echo '</div>';

      }

      echo $this->field_after();

    }

    /**
     * Carry kept items through a save as hidden inputs.
     *
     * Their keys are not numeric, so the sortable's renumbering never touches
     * them, and saving without the add-on that offered them keeps them.
     *
     * @param array $kept Items of a type no element here describes.
     */
    protected function render_kept( $kept ) {

      foreach ( $kept as $index => $item ) {
        $this->hidden_inputs( $this->unique .'['. $this->field['id'] .'][kept_'. $index .']', $item );
      }

    }

    /**
     * One hidden input per scalar, nested arrays flattened into the name.
     *
     * @param string $name  Input name.
     * @param mixed  $value Value to carry.
     */
    protected function hidden_inputs( $name, $value ) {

      if ( is_array( $value ) ) {
        foreach ( $value as $key => $child ) {
          $this->hidden_inputs( $name .'['. $key .']', $child );
        }
        return;
      }

      if ( is_scalar( $value ) ) {
        echo '<input type="hidden" name="'. esc_attr( $name ) .'" value="'. esc_attr( (string) $value ) .'" />';
      }

    }

    public function enqueue() {

      if ( ! wp_script_is( 'jquery-ui-accordion' ) ) {
        wp_enqueue_script( 'jquery-ui-accordion' );
      }

      if ( ! wp_script_is( 'jquery-ui-sortable' ) ) {
        wp_enqueue_script( 'jquery-ui-sortable' );
      }

      if ( ! wp_script_is( 'jquery-ui-draggable' ) ) {
        wp_enqueue_script( 'jquery-ui-draggable' );
      }

    }

  }
}

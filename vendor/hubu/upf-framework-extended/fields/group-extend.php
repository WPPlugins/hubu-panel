<?php if (!defined('ABSPATH')) {
    die;
} // Cannot access directly.
/**
 *
 * Field: group_extend
 *
 * @since 1.0.0
 * @version 1.0.0
 *
 */
if (!class_exists('UPF_Field_group_extend')) {
    class UPF_Field_group_extend extends UPF_Fields
    {

        public function __construct($field, $value = '', $unique = '', $where = '', $parent = '')
        {
            parent::__construct($field, $value, $unique, $where, $parent);
        }

        private function remove_button_markup()
        {
            return sprintf(
                '<button type="button" class="upf-group-extend-remove upf-confirm" aria-label="%1$s" data-confirm="%2$s"><i class="fas fa-trash-alt" aria-hidden="true"></i></button>',
                esc_attr__('Remove item', 'upf'),
                esc_attr__('Are you sure to delete this item?', 'upf')
            );
        }

        public function render()
        {
            echo $this->field_before();

            /*
             * A tab with 'addable' => false describes rows that already exist
             * (built-in ones, or ones an add-on created) without offering an
             * Add button for new ones. Its rows still render and save below.
             */
            $addable_tabs = array();

            foreach ((array) ($this->field['tabs'] ?? array()) as $key => $tab) {
                if (!isset($tab['addable']) || false !== $tab['addable']) {
                    $addable_tabs[$key] = $tab;
                }
            }

            // Upgrade links the host plugin passes for row types it does not
            // offer. Each is a plain link: no tab, no fields, nothing to add.
            $upsell = UPF_Extended_Upsell::normalize($this->field);

            if (!empty($addable_tabs) || !empty($upsell['items'])) {
                echo '<div class="upf-group-extend-tabs">';

                foreach ($addable_tabs as $tab) {
                    echo sprintf(
                        '<a href="#" class="upf-group-extend-tab-button" data-tab-id="%s"><span class="upf-group-extend-tab-button__icon dashicons dashicons-plus-alt2" aria-hidden="true"></span><span class="upf-group-extend-tab-button__label">%s</span></a>',
                        esc_attr($tab['id']),
                        esc_html($tab['title'])
                    );
                }

                foreach ($upsell['items'] as $item) {
                    echo UPF_Extended_Upsell::tab_button($item, $upsell); // Escaped as it is built.
                }

                echo '</div>';
            }

            if (!empty($addable_tabs)) {
                echo '<div class="upf-group-extend-tab-contents">';

                foreach ($addable_tabs as $key => $tab) {
                    echo '<div class="upf-group-extend-tab-content" data-field-id="' . esc_attr('[' . $this->field['id'] . '][' . $key . ']') . '">';

                    echo '<div class="upf-group-extend-item">';

                    echo '<div class="upf-group-extend-enable">';
                    echo '<label><input type="checkbox" checked /><i></i></label>';
                    echo '</div>';

                    echo '<h4 class="upf-group-extend-title">';

                    echo '<span class="upf-group-extend-title-by" data-title-by="' . esc_attr($tab['title_by']) . '"></span>';

                    echo '<span class="upf-group-extend-helper">';
                    echo '<span class="upf-group-extend-sort" title="' . esc_attr__('Drag to reorder', 'upf') . '"><span class="upf-group-extend-id">' . esc_html($tab['id']) . '</span> <i class="fas fa-arrows-alt" aria-hidden="true"></i></span>';
                    echo $this->remove_button_markup();
                    echo '</span>';

                    echo '</h4>';

                    echo '<div class="upf-group-extend-content">';

                    $field_unique = $this->unique . '[' . $this->field['id'] . '][' . $key . ']';

                    foreach ($tab['fields'] as $field) {
                        $field_default = (isset($field['default'])) ? $field['default'] : '';

                        UPF::field($field, $field_default, '___' . $field_unique, 'field/group-extend');
                    }

                    $id_value = $tab['id'];
                    $key_value = '';
                    $plugin_value = '';
                    $group_value = (!empty($tab['group'])) ? 'yes' : 'no';
                    $depend_value = 'no';
                    $remove_value = 'yes';
                    $enable_value = 'yes';
                    $feature_value = 'default';

                    UPF::field(array('id' => '_id', 'type' => 'text', 'class' => 'upf--id hidden'), $id_value, '___' . $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_key', 'type' => 'text', 'class' => 'upf--key hidden'), $key_value, '___' . $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_plugin', 'type' => 'text', 'class' => 'upf--plugin hidden'), $plugin_value, '___' . $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_group', 'type' => 'text', 'class' => 'upf--group hidden'), $group_value, '___' . $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_depend', 'type' => 'text', 'class' => 'upf--depend hidden'), $depend_value, '___' . $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_remove', 'type' => 'text', 'class' => 'upf--remove hidden'), $remove_value, '___' . $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_enable', 'type' => 'text', 'class' => 'upf--enable hidden'), $enable_value, '___' . $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_feature', 'type' => 'text', 'class' => 'upf--feature hidden'), $feature_value, '___' . $field_unique, 'field/group-extend');

                    if ($group_value === 'yes') {
                        echo '<div class="upf-group-extend-nested"></div>';
                    }

                    echo '</div>';

                    echo '</div>';

                    echo sprintf(
                        '<div class="upf-group-extend-add-wrapper"><a href="#" class="upf-group-extend-tab-button upf-group-extend-add-item"><span class="upf-group-extend-tab-button__icon dashicons dashicons-plus-alt2" aria-hidden="true"></span><span class="upf-group-extend-tab-button__label">%s</span></a></div>',
                        esc_html__('Add Item', 'upf')
                    );

                    echo '</div>';
                }

                echo '</div>';
            }

            echo '<div class="upf-group-extend-wrapper" data-field-id="' . esc_attr('[' . $this->field['id'] . ']') . '" data-empty-text="' . esc_attr__('No items added yet', 'upf') . '">';

            $this->value = apply_filters('upf_group_extend_items_' . $this->field['id'], $this->value);

            $kept = array();

            if (!empty($this->value) && is_array($this->value)) {
                $num = 0;

                $key = 0;

                $fields = array();

                foreach ($this->value as $value) {
                    // A row must be an array carrying the id of the tab that
                    // renders it. Saved data can hold stray scalars — an empty
                    // row left by a partial save, a value written when the
                    // field had a different shape — and one of those must not
                    // fatal the whole settings screen.
                    if (!is_array($value) || !isset($value['_id'])) {
                        continue;
                    }

                    $found_key = array_search($value['_id'], array_column($this->field['tabs'], 'id'), true);

                    // A row of a type no tab here describes — one an add-on
                    // created and is no longer active — is kept, not drawn
                    // with another tab's form.
                    if (false === $found_key) {
                        $kept[] = $value;
                        continue;
                    }

                    $found_tab = $this->field['tabs'][$found_key];

                    $title = (isset($value[$found_tab['title_by']])) ? $value[$found_tab['title_by']] : '';

                    $id_value = (isset($value['_id'])) ? $value['_id'] : '';
                    $key_value = (isset($value['_key'])) ? $value['_key'] : '';
                    // Owner of the row, for consumers that register group items on
                    // behalf of a module or plugin. Like every other control key it
                    // has to be posted back, or the save drops it and the owner
                    // looks unregistered on the next request.
                    $plugin_value = (isset($value['_plugin'])) ? $value['_plugin'] : '';
                    $show_value = (isset($value['_show'])) ? $value['_show'] : '';
                    $hide_value = (isset($value['_hide'])) ? $value['_hide'] : '';
                    $group_value = (isset($value['_group'])) ? $value['_group'] : '';
                    $depend_value = (isset($value['_depend'])) ? $value['_depend'] : '';
                    $enable_value = (isset($value['_enable'])) ? $value['_enable'] : '';
                    $remove_value = (isset($value['_remove'])) ? $value['_remove'] : '';
                    $feature_value = (isset($value['_feature'])) ? $value['_feature'] : '';

                    ob_start();

                    echo '<div class="upf-group-extend-enable">';
                    $is_checked = (isset($value['_enable']) && $value['_enable'] === 'yes') ? ' checked' : '';
                    echo '<label><input type="checkbox"' . esc_attr($is_checked) . ' /><i></i></label>';
                    echo '</div>';

                    echo '<h4 class="upf-group-extend-title">';

                    echo '<span class="upf-group-extend-title-by" data-title-by="' . esc_attr($found_tab['title_by']) . '">' . esc_html($title) . '</span>';

                    echo '<span class="upf-group-extend-helper">';

                    echo '<span class="upf-group-extend-sort" title="' . esc_attr__('Drag to reorder', 'upf') . '"><span class="upf-group-extend-id">' . esc_html($found_tab['id']) . '</span> <i class="fas fa-arrows-alt" aria-hidden="true"></i></span>';

                    $remove_value = apply_filters('upf_group_extend_' . $this->field['id'], $remove_value, $value);

                    if ($remove_value === 'yes') {
                        echo $this->remove_button_markup();
                    }

                    echo '</span>';

                    echo '</h4>';

                    echo '<div class="upf-group-extend-content">';

                    $field_unique = $this->unique . '[' . $this->field['id'] . '][' . $num . ']';

                    $show_fields = (!empty($value['_show'])) ? explode(',', $value['_show']) : array();

                    $hidden_fields = (!empty($value['_hide'])) ? explode(',', $value['_hide']) : array();

                    foreach ($found_tab['fields'] as $field) {
                        if (!empty($field['id']) && in_array($field['id'], $show_fields)) {
                            $field['class'] = '';
                        } else if (!empty($field['class']) && $field['class'] === 'hidden') {
                            continue;
                        }

                        if (isset($field['id']) && in_array($field['id'], $hidden_fields)) {
                            continue;
//                          $field['class'] = 'hidden';
                        }
                        $field_value = (isset($field['id']) && isset($value[$field['id']])) ? $value[$field['id']] : '';

                        UPF::field($field, $field_value, $field_unique, 'field/group-extend');
                    }

                    UPF::field(array('id' => '_id', 'type' => 'text', 'class' => 'upf--id hidden'), $id_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_key', 'type' => 'text', 'class' => 'upf--key hidden'), $key_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_plugin', 'type' => 'text', 'class' => 'upf--plugin hidden'), $plugin_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_show', 'type' => 'text', 'class' => 'upf--show hidden'), $show_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_hide', 'type' => 'text', 'class' => 'upf--hide hidden'), $hide_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_group', 'type' => 'text', 'class' => 'upf--group hidden'), $group_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_depend', 'type' => 'text', 'class' => 'upf--depend hidden'), $depend_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_remove', 'type' => 'text', 'class' => 'upf--remove hidden'), $remove_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_enable', 'type' => 'text', 'class' => 'upf--enable hidden'), $enable_value, $field_unique, 'field/group-extend');
                    UPF::field(array('id' => '_feature', 'type' => 'text', 'class' => 'upf--feature hidden'), $feature_value, $field_unique, 'field/group-extend');

                    if ($group_value === 'yes') {
                        echo '<div class="upf-group-extend-nested"></div>';
                    }

                    echo '</div>';

                    $content = ob_get_clean();

                    if ($depend_value === 'no') {
                        $fields[$key]['content'] = $content;

                        if ($group_value === 'yes') {
                            $fields[$key]['depends'] = array();
                        }

                        $key++;
                    } else {
                        $fields[max(0, $key - 1)]['depends'][] = $content;
                    }

                    $num++;
                }

                // var_dump( $fields );

                if (!empty($fields)) {
                    foreach ($fields as $field) {
                        echo '<div class="upf-group-extend-item">';

                        $content = $field['content'];

                        if (!empty($field['depends'])) {
                            $depends_html = '';

                            foreach ($field['depends'] as $depend) {
                                $depends_html .= '<div class="upf-group-extend-item">' . $depend . '</div>';
                            }

                            $content = preg_replace(
                                '/(<div class="upf-group-extend-nested">)(\s*)(<\/div>)/',
                                '$1' . $depends_html . '$3',
                                $content,
                                1
                            );
                        }

                        echo $content;

                        echo '</div>';
                    }
                }
            }

            echo '</div>';

            $this->render_kept($kept);

            echo $this->field_after();
        }

        /**
         * Carry kept rows through a save as hidden inputs.
         *
         * Their keys are not numeric, so the sortable's renumbering never
         * touches them, and saving without the add-on keeps them.
         *
         * @param array $kept Rows of a type no tab here describes.
         */
        protected function render_kept($kept)
        {
            foreach ($kept as $index => $row) {
                $this->hidden_inputs($this->unique . '[' . $this->field['id'] . '][kept_' . $index . ']', $row);
            }
        }

        /**
         * One hidden input per scalar, nested arrays flattened into the name.
         *
         * @param string $name  Input name.
         * @param mixed  $value Value to carry.
         */
        protected function hidden_inputs($name, $value)
        {
            if (is_array($value)) {
                foreach ($value as $key => $child) {
                    $this->hidden_inputs($name . '[' . $key . ']', $child);
                }
                return;
            }

            if (is_scalar($value)) {
                echo '<input type="hidden" name="' . esc_attr($name) . '" value="' . esc_attr((string) $value) . '" />';
            }
        }

        public function enqueue()
        {
            if (!wp_script_is('jquery-ui-accordion')) {
                wp_enqueue_script('jquery-ui-accordion');
            }

            if (!wp_script_is('jquery-ui-sortable')) {
                wp_enqueue_script('jquery-ui-sortable');
            }
        }

    }
}

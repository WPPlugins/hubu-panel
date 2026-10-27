<?php if (!defined('ABSPATH')) {
    die;
} // Cannot access directly.
/**
 *
 * Group Extend Feature Class.
 *
 */
if (!class_exists('UPF_Group_Extend_Feature')) {
    class UPF_Group_Extend_Feature
    {

        public $file;

        public $args;

        public function __construct($file, $args)
        {
            $this->args = $args;

            $this->file = $file;

            add_filter('upf_group_extend_items_' . $this->args['group_field_name'], array($this, 'add_feature_group_items'), 10, 2);

            add_action('upf_' . $this->args['option_name'] . '_save_after', array($this, 'add_feature_group_items_in_activation'), 10, 2);

            register_activation_hook($this->file, array($this, 'add_feature_group_items_in_activation'));

            register_deactivation_hook($this->file, array($this, 'remove_feature_group_items_in_deactivation'));
        }

        public function add_feature_group_items($items)
        {
            if (empty($items)) {
                return $this->get_feature_items();
            }

            $founds = in_array($this->args['feature_name'], array_column($items, '_feature'));
            if (empty($founds)) {
                $items = array_merge($items, $this->get_feature_items());
            }
            return $items;
        }

        public function add_feature_group_items_in_activation()
        {

            $options = get_option($this->args['option_name'], array());

            if (empty($options[$this->args['group_field_name']])) {
                return;
            }

            $founds = in_array($this->args['feature_name'], array_column($options[$this->args['group_field_name']], '_feature'));

            if (!empty($founds)) {
                return;
            }

            $options[$this->args['group_field_name']] = array_merge($options[$this->args['group_field_name']], $this->get_feature_items());

            update_option($this->args['option_name'], $options);
        }

        public function remove_feature_group_items_in_deactivation()
        {

            $options = get_option($this->args['option_name'], array());

            if (empty($options[$this->args['group_field_name']])) {
                return;
            }

            $founds = in_array($this->args['feature_name'], array_column($options[$this->args['group_field_name']], '_feature'));

            if (empty($founds)) {
                return;
            }

            foreach ($options[$this->args['group_field_name']] as $key => $value) {
                if (!empty($value['_feature']) && $value['_feature'] === $this->args['feature_name']) {
                    unset($options[$this->args['group_field_name']][$key]);
                }
            }
            update_option($this->args['option_name'], $options);
        }

        public function get_feature_items()
        {
            $items = array();

            foreach ($this->args['feature_items'] as $key => $value) {
                $value = array_merge(array('_feature' => $this->args['feature_name']), $value);
                $items[$key] = $value;
            }

            return $items;
        }

    }
}

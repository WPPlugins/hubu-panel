<?php
/**
 * Code related to the load template of any part.
 *
 * @since      1.0.57
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

defined( 'ABSPATH' ) || exit;
if ( class_exists( 'Gamajo_Template_Loader' ) ) {

	/**
	 * Template Loader class.
	 */
	class Template_Loader extends \Gamajo_Template_Loader {


		/**
		 * Constructor method.
		 *
		 * @param string $theme_template_directory  Directory name where custom templates for this plugin should be found in the theme.
		 * @param string $module_template_directory  Directory name where templates are found in this module, e.g. 'modulename/templates' or 'modulename/views', etc.
		 * @param string $plugin_directory            Root directory path of the plugin. Defaults to HUBU_PATH.
		 */
		public function __construct( string $theme_template_directory, string $module_template_directory, string $plugin_directory = HUBU_PATH ) {
			$this->theme_template_directory  = 'hubu/' . $theme_template_directory;
			$this->plugin_template_directory = 'includes/modules/' . $module_template_directory;
			$this->plugin_directory          = $plugin_directory;
		}

		/**
		 * Prefix for filter names.
		 *
		 * @since 1.0.0
		 *
		 * @var string
		 */
		protected $filter_prefix = 'hubu';

		/**
		 * Reference to the root directory path of this plugin.
		 *
		 * Can either be a defined constant, or a relative reference from where the subclass lives.
		 *
		 * @since 1.0.0
		 *
		 * @var string
		 */
		protected $plugin_directory = HUBU_PATH;
	}
}

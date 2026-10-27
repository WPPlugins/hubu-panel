<?php
/**
 * Knowledgebase links.
 *
 * @since      0.9.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

defined( 'ABSPATH' ) || exit;

/**
 * KB class.
 *
 * Every link here is used somewhere in Hubu or Hubu Panel Pro, and every one
 * resolves: WordPress.org reviewers open the URLs a plugin declares. Add a key
 * only together with the page it points at.
 */
class KB {

	/**
	 * Hold links.
	 *
	 * @var array
	 */
	private $links = [
		'changelog'              => 'https://hubu.pro/changelog/',
		'import-export-settings' => 'https://hubu.pro/reference/',
		'logo'                   => 'https://hubu.pro/',
		'pro'                    => 'https://hubu.pro/pricing/?utm_source=plugin&utm_campaign=hubu-panel',
		'seo-suite'              => 'https://hubu.pro/',
		'unable-to-encrypt'      => 'https://hubu.pro/reference/',
	];

	/**
	 * Echo the link.
	 *
	 * @param string $id Id of the link to get.
	 */
	public static function the( $id ) {
		echo esc_url( self::get( $id ) );
	}

	/**
	 * Return the link.
	 *
	 * @param  string $id Id of the link to get.
	 * @return string
	 */
	public static function get( $id ) {
		static $manager = null;

		if ( null === $manager ) {
			$manager = new self();
		}

		return isset( $manager->links[ $id ] ) ? $manager->links[ $id ] : '#';
	}
}

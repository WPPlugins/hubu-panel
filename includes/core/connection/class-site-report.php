<?php
/**
 * Site_Report — what this site tells the store about itself.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Connection
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core\Connection;

defined( 'ABSPATH' ) || exit;

/**
 * The minimum: the site's address, name and language and the versions of
 * WordPress, PHP and Hubu. Nothing about visitors, users or content, and
 * nothing that is sent unless the site is connected.
 *
 * The report is filterable so a site owner can see, and cut, exactly what
 * leaves.
 */
final class Site_Report {

	/**
	 * Collect the report.
	 *
	 * @return array<string, string>
	 */
	public static function collect(): array {
		$report = array(
			'url'          => home_url(),
			'name'         => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'locale'       => get_locale(),
			'wp_version'   => get_bloginfo( 'version' ),
			'php_version'  => PHP_VERSION,
			'hubu_version' => HUBU_VERSION,
			'pro_version'  => defined( 'HUBU_PRO_VERSION' ) ? HUBU_PRO_VERSION : '',
		);

		/**
		 * Filter what this site reports to hubu.pro.
		 *
		 * Drop a key to stop sharing it. The store accepts only these keys.
		 *
		 * @since 1.0.0
		 *
		 * @param array<string, string> $report Field => value.
		 */
		$report = (array) apply_filters( 'hubu/connection/site_report', $report );

		return array_filter( array_map( 'strval', array_filter( $report, 'is_scalar' ) ), 'strlen' );
	}
}

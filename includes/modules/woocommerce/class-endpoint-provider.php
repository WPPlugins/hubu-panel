<?php
/**
 * WooCommerce endpoint provider.
 *
 * Declares the panel endpoints that mirror WooCommerce's My-Account menu items.
 * Registration, deregistration and user-customization handling are owned by
 * {@see \Hubu\Panel\Application\Endpoint_Lifecycle}; this class only describes the defaults.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\WooCommerce
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\WooCommerce;

use Hubu\Panel\Domain\Endpoint_Provider_Interface;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Woo_Endpoint_Provider class.
 */
class Woo_Endpoint_Provider implements Endpoint_Provider_Interface {

	use Hooker;

	/**
	 * Owner id — must match the WooCommerce module id so `hubu/module_changed`
	 * routes deactivation to this provider's endpoints.
	 */
	public const OWNER = 'woocommerce';

	/**
	 * {@inheritDoc}
	 */
	public function get_owner(): string {
		return self::OWNER;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_default_endpoints(): array {
		if ( ! function_exists( 'wc_get_account_menu_items' ) ) {
			return [];
		}

		$items = wc_get_account_menu_items();
		unset( $items['dashboard'], $items['customer-logout'] );

		$endpoints = [];
		foreach ( $items as $key => $name ) {
			$endpoints[] = [
				'_id'              => 'endpoint',
				'_group'           => 'no',
				'_depend'          => 'no',
				'_remove'          => 'no',
				'_enable'          => 'yes',
				'_key'             => $key,
				'_plugin'          => self::OWNER,
				'_show'            => 'content_position',
				// wc_get_account_menu_items() already returns translated labels,
				// so this only needs escaping — passing a variable through
				// esc_html__() was a no-op the .pot scanner could never see.
				'label'            => esc_html( $name ),
				'slug'             => $key,
				'icon'             => 'default',
				'choose_icon'      => $this->get_endpoint_icon( $key ),
				'upload_icon'      => '',
				'visibility'       => 'all',
				'content_for'      => 'all',
				'roles'            => array(),
				'content'          => '',
				'content_position' => 'before',
				'classes'          => '',
			];
		}

		return $endpoints;
	}

	/**
	 * Icon class for a given endpoint key.
	 *
	 * @param string $key Endpoint key.
	 *
	 * @return string
	 */
	private function get_endpoint_icon( string $key ): string {
		$icons = $this->default_endpoints_icons();
		return ! empty( $icons[ $key ] ) ? $icons[ $key ] : 'ti ti-point';
	}

	/**
	 * Default icon map, filterable so themes/plugins can adjust it.
	 *
	 * @return array<string, string>
	 */
	private function default_endpoints_icons(): array {
		$icons = [
			'orders'          => 'ti ti-basket',
			'downloads'       => 'ti ti-cloud-download',
			'edit-address'    => 'ti ti-address-book',
			'edit-account'    => 'ti ti-edit',
			'payment-methods' => 'ti ti-credit-card',
		];
		return $this->do_filter( 'woocommerce/default_endpoints_icons', $icons );
	}
}

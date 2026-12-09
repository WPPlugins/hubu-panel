<?php
/**
 * Tab strip that joins sibling admin pages into one section.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Admin
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Admin;

use MyThemeShop\Helpers\Param;

defined( 'ABSPATH' ) || exit;

/**
 * Page_Tabs class.
 *
 * The two form builders — the sign-up/profile form and the account form — are
 * one tool with two scopes, and they took two of the six rows in the Hubu menu
 * to say so. They are now one row, "Forms", with this strip switching between
 * them.
 *
 * They stay two UPF option screens behind it. Each saves to its own option
 * (`hubu_auth_form`, `hubu_panel_account_form`) and has its own readers, so merging
 * them into a single screen would be a storage migration, not a menu change.
 * A shared tab strip gets the navigation right without touching the data.
 *
 * @codeCoverageIgnore
 */
class Page_Tabs {

	/**
	 * Render the strip for the page being viewed, if it belongs to a group.
	 *
	 * @return void
	 */
	public function display(): void {
		$current = (string) Param::get( 'page', '' );

		if ( '' === $current ) {
			return;
		}

		foreach ( $this->groups() as $group ) {
			$tabs = isset( $group['tabs'] ) && is_array( $group['tabs'] ) ? $group['tabs'] : [];

			if ( ! isset( $tabs[ $current ] ) ) {
				continue;
			}

			$icons = isset( $group['icons'] ) && is_array( $group['icons'] ) ? $group['icons'] : [];

			$this->render( $tabs, $current, $icons );

			return;
		}
	}

	/**
	 * The page groups that share a tab strip.
	 *
	 * @return array<string, array{tabs: array<string, string|array{label: string, url: string}>}>
	 */
	private function groups(): array {
		$groups = [
			'forms' => [
				'tabs'  => [
					'hubu-auth-form'    => esc_html__( 'Auth Form', 'hubu-panel' ),
					'hubu-account-form' => esc_html__( 'Account Form', 'hubu-panel' ),
				],
				// Dashicon per tab. An icon gives each tab the weight of a
				// destination, so the inactive one reads as a second page
				// rather than plain text beside the active pill.
				'icons' => [
					'hubu-auth-form'    => 'dashicons-lock',
					'hubu-account-form' => 'dashicons-id-alt',
				],
			],
		];

		/**
		 * Filters the admin pages that are presented as tabs of one section.
		 *
		 * Each group is `[ 'tabs' => [ page_slug => label ] ]`. A page that
		 * appears in a group renders the whole group as a tab strip under the
		 * breadcrumbs, with itself marked active.
		 *
		 * A tab may instead be `[ 'label' => string, 'url' => string ]`: a
		 * link to somewhere outside the group, such as one tab of the
		 * settings screen. Its key is only an id; it is never marked active.
		 *
		 * @since 1.0.0
		 *
		 * @param array $groups Groups of admin pages, keyed by group id.
		 */
		$groups = apply_filters( 'hubu/admin/page_tab_groups', $groups );

		return is_array( $groups ) ? $groups : [];
	}

	/**
	 * Print the strip.
	 *
	 * @param array<string, string|array{label: string, url: string}> $tabs    Page slug => label, or id => link.
	 * @param string                                                  $current Slug of the page being viewed.
	 * @param array<string, string>                                   $icons   Optional page slug => dashicon class.
	 *
	 * @return void
	 */
	private function render( array $tabs, string $current, array $icons = [] ): void {
		?>
		<div class="hubu-page-tabs-wrap">
			<nav class="hubu-page-tabs" aria-label="<?php esc_attr_e( 'Section pages', 'hubu-panel' ); ?>">
				<?php foreach ( $tabs as $slug => $tab ) : ?>
					<?php
					$slug   = (string) $slug;
					$link   = is_array( $tab );
					$label  = (string) ( $link ? ( $tab['label'] ?? '' ) : $tab );
					$url    = $link ? (string) ( $tab['url'] ?? '' ) : admin_url( 'admin.php?page=' . rawurlencode( $slug ) );
					$active = ! $link && $slug === $current;
					$icon   = isset( $icons[ $slug ] ) ? (string) $icons[ $slug ] : '';

					if ( '' === $label || '' === $url ) {
						continue;
					}
					?>
					<a
						class="hubu-page-tab<?php echo $active ? ' is-active' : ''; ?>"
						href="<?php echo esc_url( $url ); ?>"
						<?php echo $active ? ' aria-current="page"' : ''; ?>
					>
						<?php if ( '' !== $icon ) : ?>
							<span class="hubu-page-tab__icon dashicons <?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
						<?php endif; ?>
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>
		</div>
		<?php
	}
}

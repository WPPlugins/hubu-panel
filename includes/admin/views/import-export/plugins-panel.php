<?php
/**
 * Plugins panel template.
 *
 * @package    Hubu
 * @subpackage Hubu\Admin
 */

use Hubu\Admin\Importers\Detector;

defined( 'ABSPATH' ) || exit;

/*
 * The variables below are file-scope, not global: this file is only ever
 * included by MyThemeShop\Admin\Page::display() via `include_once $this->render`,
 * so every name here lives in that function's scope and is discarded with it.
 * Nothing reaches $GLOBALS, so there is no cross-plugin collision to prefix
 * away — phpcs simply cannot see which scope a template is included into.
 */
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound


$detector = new Detector();
$plugins  = $detector->detect();
$first    = empty( $plugins ) ? '' : array_keys( $plugins )[0];
?>
<h2><?php esc_html_e( 'Other Plugins', 'hubu-panel' ); ?></h2>

<p class="description">
	<?php
	printf(
		/* translators: %s: link to the Import/Export knowledge-base article. */
		esc_html__( 'If you were using another plugin to add important SEO information to your website before switching to Hubu, you can import the settings and data here. %s', 'hubu-panel' ),
		wp_kses_post(
			'<a href="' . esc_url( \Hubu\KB::get( 'import-export-settings' ) ) . '" target="_blank" rel="noopener noreferrer">'
			. esc_html__( 'Learn more about the Import/Export options.', 'hubu-panel' )
			. '</a>'
		)
	);
	?>
</p>

<form class="hubu-box no-padding hubu-export-form cmb2-form" action="" method="post">
	<div class="with-action at-top">

		<?php if ( empty( $plugins ) ) : ?>
			<p class="empty-notice"><?php echo esc_html__( 'No plugin detected with importable data.', 'hubu-panel' ); ?></p>
		<?php else : ?>
			<div class="hubu-box-tabs wp-clearfix">
				<?php foreach ( $plugins as $slug => $importer ) : ?>
					<a href="#import-plugin-<?php echo esc_attr( $slug ); ?>"
						class="<?php echo $slug === $first ? 'active-tab' : ''; ?>">
						<i class="hubu-icon hubu-icon-import"></i>
						<span class="hubu-tab-text"><?php echo esc_html( $importer['name'] ); ?></span>
					</a>
				<?php endforeach; ?>
			</div>

			<div class="hubu-box-content">
				<div class="hubu-box-inner">
					<?php foreach ( $plugins as $slug => $importer ) : ?>
						<div id="import-plugin-<?php echo esc_attr( $slug ); ?>"
							class="<?php echo $slug === $first ? ' active-tab' : ''; ?>">
							<table class="form-table cmb2-wrap">
								<tbody>
								<tr class="choices">
									<td colspan="2">
										<ul class="cmb2-checkbox-list cmb2-list no-select-all">
											<?php
											foreach ( $importer['choices'] as $key => $label ) :
												$id = "{$slug}_{$key}";
												?>
												<li>
													<input type="checkbox" class="cmb2-option"
															name="<?php echo esc_attr( $slug ); ?>[]" id="<?php echo esc_attr( $id ); ?>"
															value="<?php echo esc_attr( $key ); ?>" checked="checked">
													<label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $label ); ?></label>
												</li>
											<?php endforeach; ?>
										</ul>
									</td>
								</tr>
								</tbody>
							</table>

							<footer>
								<button type="button" class="button button-primary hubu-action"
										data-action="importPlugin" data-slug="<?php echo esc_attr( $slug ); ?>"
										data-active="<?php echo esc_attr( is_plugin_active( $importer['file'] ) ); ?>"><?php esc_html_e( 'Import', 'hubu-panel' ); ?></button>
								<button type="button" class="button button-link-delete hubu-action"
										data-action="cleanPlugin"
										data-slug="<?php echo esc_attr( $slug ); ?>"><?php esc_html_e( 'Clean', 'hubu-panel' ); ?></button>
							</footer>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>

</form>

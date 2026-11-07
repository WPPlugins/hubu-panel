<?php
/**
 * Translations in Settings ▸ Backup (spec 2026-11-06 R12).
 *
 * UPF's backup field exports and imports `hubu_options` only, so a restore
 * silently dropped every translation, per-language value and per-language
 * form. This adds a second block to the same tab with the layer's own
 * options: `hubu_i18n_*` and the registration form copies.
 *
 * Import replaces only those options, after checking every name against the
 * same allow-list, so a pasted file cannot write anything else.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Translation_Backup class.
 */
final class Translation_Backup {

	/** The admin-post action of the import. */
	public const IMPORT_ACTION = 'hubu_i18n_import';

	/** Format marker of an export. */
	public const FORMAT = 'hubu-i18n-backup';

	/**
	 * Constructor.
	 *
	 * @param Translation_Layer $layer The translation layer.
	 */
	public function __construct( private Translation_Layer $layer ) {
	}

	/**
	 * Wire WordPress hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'hubu/settings/section/backup', array( $this, 'add_field' ), 20 );
		add_action( 'admin_post_' . self::IMPORT_ACTION, array( $this, 'handle_import' ) );
	}

	/**
	 * Add the block to the Backup tab (presentational: no id, nothing saved).
	 *
	 * @param mixed $fields Fields of the Backup section.
	 * @return mixed
	 */
	public function add_field( $fields ) {
		if ( ! is_array( $fields ) ) {
			return $fields;
		}

		$fields[] = array(
			'type'     => 'callback',
			'function' => array( $this, 'render' ),
		);

		return $fields;
	}

	/**
	 * The export of every translation option, as JSON.
	 *
	 * @return array{format: string, version: int, options: array<string, mixed>}
	 */
	public function export(): array {
		$options = array();

		foreach ( $this->option_names() as $name ) {
			$options[ $name ] = get_option( $name );
		}

		return array(
			'format'  => self::FORMAT,
			'version' => 1,
			'options' => $options,
		);
	}

	/**
	 * Restore an export. Returns how many options were written, or -1 for
	 * a file that is not a translations export.
	 *
	 * @param mixed $data Decoded JSON.
	 * @return int
	 */
	public function import( $data ): int {
		if ( ! is_array( $data ) || self::FORMAT !== ( $data['format'] ?? '' ) || ! is_array( $data['options'] ?? null ) ) {
			return -1;
		}

		$written = 0;

		foreach ( $data['options'] as $name => $value ) {
			$name = (string) $name;

			if ( ! self::is_ours( $name ) || ! is_array( $value ) ) {
				continue;
			}

			// Autoloaded only for the small meta option, as when created.
			$autoload = Translation_Store::META_OPTION === $name;

			delete_option( $name );
			add_option( $name, $value, '', $autoload );
			++$written;
		}

		$this->layer->store()->flush();
		$this->layer->overlay()->flush();

		return $written;
	}

	/**
	 * Render the block.
	 *
	 * @return void
	 */
	public function render(): void {
		$json = wp_json_encode( $this->export(), JSON_UNESCAPED_UNICODE );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display of the import's own result.
		$result = isset( $_GET['hubu_i18n_import'] ) ? sanitize_key( wp_unslash( $_GET['hubu_i18n_import'] ) ) : '';
		?>
		<div class="hubu-i18n-backup">
			<h4><?php esc_html_e( 'Translations', 'hubu-panel' ); ?></h4>
			<p class="description">
				<?php esc_html_e( 'The backup above holds the main settings only. Translations, per-language settings and per-language forms are kept here: export them with the settings, and import them after restoring.', 'hubu-panel' ); ?>
			</p>
			<?php if ( 'done' === $result ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Translations imported.', 'hubu-panel' ); ?></p></div>
			<?php elseif ( 'invalid' === $result ) : ?>
				<div class="notice notice-error inline"><p><?php esc_html_e( 'That is not a Hubu translations export.', 'hubu-panel' ); ?></p></div>
			<?php endif; ?>
			<p><label for="hubu-i18n-export"><?php esc_html_e( 'Export', 'hubu-panel' ); ?></label></p>
			<textarea id="hubu-i18n-export" class="large-text code" rows="5" readonly="readonly"><?php echo esc_textarea( (string) $json ); ?></textarea>
			<p><label for="hubu-i18n-import"><?php esc_html_e( 'Import', 'hubu-panel' ); ?></label></p>
			<textarea id="hubu-i18n-import" class="large-text code" rows="5" form="hubu-i18n-import-form" name="hubu_i18n_import_data"></textarea>
			<p>
				<button type="submit" class="button button-primary" form="hubu-i18n-import-form"><?php esc_html_e( 'Import translations', 'hubu-panel' ); ?></button>
			</p>
		</div>
		<?php
		// The import posts to admin-post, outside UPF's own settings form.
		add_action(
			'admin_footer',
			static function () {
				?>
				<form id="hubu-i18n-import-form" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" hidden>
					<input type="hidden" name="action" value="<?php echo esc_attr( self::IMPORT_ACTION ); ?>">
					<?php wp_nonce_field( self::IMPORT_ACTION ); ?>
				</form>
				<?php
			}
		);
	}

	/**
	 * The import endpoint.
	 *
	 * @return void
	 */
	public function handle_import(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'hubu-panel' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::IMPORT_ACTION );

		$raw    = isset( $_POST['hubu_i18n_import_data'] ) ? wp_unslash( $_POST['hubu_i18n_import_data'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and validated name by name in import().
		$result = $this->import( json_decode( (string) $raw, true ) );

		wp_safe_redirect( add_query_arg( 'hubu_i18n_import', $result < 0 ? 'invalid' : 'done', admin_url( 'admin.php?page=hubu-options' ) ) );
		exit;
	}

	/**
	 * The options this block owns.
	 *
	 * @return string[]
	 */
	private function option_names(): array {
		global $wpdb;

		$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A listing of our own option names.
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( 'hubu_i18n_' ) . '%',
				$wpdb->esc_like( Form_Translations::AUTH_OPTION . '__' ) . '%'
			)
		);

		return array_values( array_filter( (array) $names, array( self::class, 'is_ours' ) ) );
	}

	/**
	 * Whether an option name belongs to this block (the import allow-list).
	 *
	 * @param string $name Option name.
	 * @return bool
	 */
	public static function is_ours( string $name ): bool {
		if ( Translation_Layer::SWAP_BACKUP_OPTION === $name ) {
			return false;
		}

		return 1 === preg_match( '/^(hubu_i18n_(meta|[a-z]{2,3}(-[a-z0-9]{2,8})?)|hubu_auth_form__[a-z]{2,3}(-[a-z0-9]{2,8})?)$/', $name );
	}
}

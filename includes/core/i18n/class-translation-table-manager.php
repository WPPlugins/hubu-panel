<?php
/**
 * Schema of the content translations table (spec 2026-11-06 §4.6, T3).
 *
 * One row per object, language and field. Content that grows (announcements,
 * …) lives here rather than in an option, so a list page reads only the rows
 * it shows instead of unserialising every translation of every record.
 *
 * Created on first use (Content_Translations::save()), never on activation:
 * a site that never translates content has no such table.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Core\I18n
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\I18n;

use Hubu\Database\Abstract_Table_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Translation_Table_Manager class.
 */
final class Translation_Table_Manager extends Abstract_Table_Manager {

	/** Table name without prefix. */
	public const TABLE = 'hubu_translations';

	/** Schema version. */
	public const DB_VERSION = '1.0';

	/** Option holding the installed version. */
	public const VERSION_OPTION = 'hubu_translations_db_version';

	/**
	 * {@inheritDoc}
	 */
	public function version(): string {
		return self::DB_VERSION;
	}

	/**
	 * {@inheritDoc}
	 */
	protected function version_option(): string {
		return self::VERSION_OPTION;
	}

	/**
	 * Whether the table has been installed on this site.
	 *
	 * @return bool
	 */
	public function is_installed(): bool {
		return false !== get_option( self::VERSION_OPTION, false );
	}

	/**
	 * {@inheritDoc}
	 */
	protected function statements(): array {
		$table   = $this->wpdb->prefix . self::TABLE;
		$collate = $this->wpdb->get_charset_collate();

		return array(
			"CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			object_type varchar(32) NOT NULL,
			object_id bigint(20) unsigned NOT NULL,
			lang varchar(12) NOT NULL,
			field varchar(40) NOT NULL,
			value longtext NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY object_lang_field (object_type,object_id,lang,field),
			KEY lang_type (lang,object_type)
			) ENGINE=InnoDB {$collate};",
		);
	}
}

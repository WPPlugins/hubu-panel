<?php
/**
 * Query builder factory.
 *
 * Convenience entry point for non-DI contexts. **Repositories SHOULD prefer
 * constructing the builder with their injected `$wpdb`** (`new Query_Builder(
 * $this->wpdb, $this->table )`, guide R3.10) so they stay unit-testable; this
 * facade is for one-off/admin calls where injection is impractical.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Database
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Database facade.
 */
class Database {

	/**
	 * Start a query on a Hubu table.
	 *
	 * @param string $table Unprefixed table name, e.g. `hubu_otp`.
	 * @return Query_Builder
	 */
	public static function table( string $table ): Query_Builder {
		global $wpdb;
		return new Query_Builder( $wpdb, $wpdb->prefix . $table );
	}
}

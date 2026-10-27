<?php
/**
 * Custom tables that are verified before their version is recorded.
 *
 * Why this base exists: every table manager in Hubu used to end with
 * `dbDelta(); update_option( $version )`, and two separate defects shipped
 * because of it (MODULE-ARCHITECTURE-GUIDE.md R3.17, ADR-0007 B6):
 *
 *  - dbDelta() fails silently. It never rewrites an existing column, never
 *    drops one, and treats an SQL comment inside a statement as a column. The
 *    version option was recorded anyway, so the next request believed the
 *    schema was current and the write path died with "Unknown column".
 *  - The version gate is one-shot. Once a half-applied schema was recorded as
 *    current, nothing ever looked at it again.
 *
 * So install() here ends with verify(), which checks information_schema for
 * what the CREATE statements declare:
 *  - every column;
 *  - every index, with its columns in order and its uniqueness;
 *  - the InnoDB engine on every table, because transactions depend on it.
 * Only then is the version recorded.
 * On failure the version is left unrecorded and the gap is logged, so the
 * next request tries again instead of trusting a broken table.
 *
 * Subclasses declare their statements in dbDelta's format (one definition per
 * line, `PRIMARY KEY  (…)` with two spaces, `KEY` rather than `INDEX`, no
 * comments) and, for anything dbDelta cannot do, explicit idempotent ALTERs in
 * align(). The expected shape is parsed from the same statements, so there is
 * no second list to keep in sync.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Database
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract_Table_Manager class.
 */
abstract class Abstract_Table_Manager {

	/**
	 * The WordPress database connection.
	 *
	 * @var \wpdb
	 */
	protected $wpdb;

	/**
	 * Constructor.
	 *
	 * @param \wpdb $wpdb WordPress database connection.
	 */
	public function __construct( \wpdb $wpdb ) {
		$this->wpdb = $wpdb;
	}

	/**
	 * The schema version. Bump it with EVERY schema edit, however small.
	 *
	 * @return string
	 */
	abstract public function version(): string;

	/**
	 * The option the applied version is stored in.
	 *
	 * @return string
	 */
	abstract protected function version_option(): string;

	/**
	 * The CREATE TABLE statements, in dbDelta's format.
	 *
	 * @return string[]
	 */
	abstract protected function statements(): array;

	/**
	 * Explicit, idempotent ALTERs for what dbDelta cannot express.
	 *
	 * Runs after dbDelta on every install. Each change must check the current
	 * state first (see column_exists()) so running it twice changes nothing.
	 *
	 * @return void
	 */
	protected function align(): void {
	}

	/**
	 * Whether the stored version differs from version().
	 *
	 * One option read — cheap enough for every request.
	 *
	 * @return bool
	 */
	public function needs_update(): bool {
		return get_option( $this->version_option() ) !== $this->version();
	}

	/**
	 * Install or upgrade when the version changed.
	 *
	 * @return bool Whether the schema is current afterwards.
	 */
	public function maybe_upgrade(): bool {
		return $this->needs_update() ? $this->install() : true;
	}

	/**
	 * Create or upgrade every table, verify, then record the version.
	 *
	 * @return bool Whether the schema verified.
	 */
	public function install(): bool {
		foreach ( $this->statements() as $statement ) {
			$this->apply( $statement );
		}

		$this->align();

		$missing = $this->verify();

		if ( array() !== $missing ) {
			do_action(
				'hubu/log',
				sprintf(
					'Schema %1$s did not verify; version left unrecorded so the next request retries. Missing: %2$s',
					$this->version(),
					implode( ', ', $missing )
				),
				'ERROR',
				'database'
			);

			return false;
		}

		// Autoloaded: needs_update() reads this on every request, and outside
		// the autoloaded set each read would cost its own query.
		update_option( $this->version_option(), $this->version(), true );

		return true;
	}

	/**
	 * Hand one CREATE statement to dbDelta().
	 *
	 * A seam rather than an inline call: unit tests cannot load
	 * wp-admin/includes/upgrade.php, and install()'s verify-before-record logic
	 * is exactly what they need to exercise.
	 *
	 * @param string $statement CREATE TABLE statement.
	 * @return void
	 */
	protected function apply( string $statement ): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $statement );
	}

	/**
	 * Every declared column, index and engine requirement the database lacks.
	 *
	 * @return string[] Human-readable gaps, e.g. `wp_hubu_tickets.number (column)`. Empty when sound.
	 */
	public function verify(): array {
		$wpdb    = $this->wpdb;
		$missing = array();

		foreach ( $this->expected() as $table => $shape ) {
			$engine = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
					$table
				)
			);

			if ( null === $engine ) {
				$missing[] = $table . ' (table)';
				continue;
			}

			if ( 'innodb' !== strtolower( (string) $engine ) ) {
				$missing[] = $table . ' (InnoDB engine, found ' . $engine . ')';
			}

			$columns = array_map(
				'strtolower',
				(array) $wpdb->get_col(
					$wpdb->prepare(
						'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
						$table
					)
				)
			);

			foreach ( $shape['columns'] as $column ) {
				if ( ! in_array( strtolower( $column ), $columns, true ) ) {
					$missing[] = $table . '.' . $column . ' (column)';
				}
			}

			$indexes = $this->indexes_of( $table );

			foreach ( $shape['indexes'] as $name => $declared ) {
				$gap = $this->index_gap( $declared, $indexes[ strtolower( $name ) ] ?? null );

				if ( null !== $gap ) {
					$missing[] = $table . '.' . $name . ' (' . $gap . ')';
				}
			}
		}

		return $missing;
	}

	/**
	 * The indexes a table has, by lower-case name, each with its columns in order.
	 *
	 * @param string $table Full table name.
	 * @return array<string, array{columns: string[], unique: bool}>
	 */
	private function indexes_of( string $table ): array {
		$wpdb = $this->wpdb;
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT INDEX_NAME, COLUMN_NAME, NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s ORDER BY INDEX_NAME, SEQ_IN_INDEX',
				$table
			),
			ARRAY_A
		);

		$indexes = array();

		foreach ( $rows as $row ) {
			$name                          = strtolower( (string) $row['INDEX_NAME'] );
			$indexes[ $name ]['columns'][] = strtolower( (string) $row['COLUMN_NAME'] );
			$indexes[ $name ]['unique']    = '0' === (string) $row['NON_UNIQUE'];
		}

		return $indexes;
	}

	/**
	 * How an index differs from its declaration.
	 *
	 * The name alone is not enough. dbDelta never changes an index that
	 * already exists: its attempt to add one under the same name fails, and
	 * the failure is only logged. So a changed definition lands through
	 * align() or not at all.
	 *
	 * @param array{columns: string[], unique: bool}      $declared What the statement says.
	 * @param array{columns: string[], unique: bool}|null $actual   What the table has, or null.
	 * @return string|null The gap, or null when the index matches.
	 */
	private function index_gap( array $declared, ?array $actual ): ?string {
		if ( null === $actual ) {
			return 'index';
		}

		if ( array_map( 'strtolower', $declared['columns'] ) !== $actual['columns'] ) {
			return sprintf( 'index on %1$s; found %2$s', implode( ', ', $declared['columns'] ), implode( ', ', $actual['columns'] ) );
		}

		if ( $declared['unique'] !== $actual['unique'] ) {
			return $declared['unique'] ? 'unique index, found non-unique' : 'non-unique index, found unique';
		}

		return null;
	}

	/**
	 * The shape the statements declare: table => columns, and indexes by name.
	 *
	 * @return array<string, array{columns: string[], indexes: array<string, array{columns: string[], unique: bool}>}>
	 */
	public function expected(): array {
		$shapes = array();

		foreach ( $this->statements() as $statement ) {
			if ( 1 !== preg_match( '/CREATE\s+TABLE\s+`?([A-Za-z0-9_]+)`?\s*\((.*)\)[^)]*$/s', $statement, $matches ) ) {
				continue;
			}

			$columns = array();
			$indexes = array();

			foreach ( preg_split( '/\R/', $matches[2] ) as $line ) {
				$line = trim( rtrim( trim( $line ), ',' ) );

				if ( '' === $line ) {
					continue;
				}

				if ( 1 === preg_match( '/^PRIMARY\s+KEY\s*\((.+)\)$/i', $line, $index ) ) {
					$indexes['PRIMARY'] = array(
						'columns' => $this->index_columns( $index[1] ),
						'unique'  => true,
					);
				} elseif ( 1 === preg_match( '/^(UNIQUE\s+|FULLTEXT\s+)?KEY\s+`?([A-Za-z0-9_]+)`?\s*\((.+)\)$/i', $line, $index ) ) {
					$indexes[ $index[2] ] = array(
						'columns' => $this->index_columns( $index[3] ),
						'unique'  => 1 === preg_match( '/^UNIQUE/i', $index[1] ),
					);
				} elseif ( 1 === preg_match( '/^`?([A-Za-z0-9_]+)`?\s+[A-Za-z]/', $line, $column ) ) {
					$columns[] = $column[1];
				}
			}

			$shapes[ $matches[1] ] = array(
				'columns' => $columns,
				'indexes' => $indexes,
			);
		}

		return $shapes;
	}

	/**
	 * The column names of an index definition, in order.
	 *
	 * Drops what a definition may add to a name: backticks, a prefix length
	 * `(191)`, or an `ASC`/`DESC` direction.
	 *
	 * @param string $definition The part between the parentheses, e.g. `owner_id,state`.
	 * @return string[]
	 */
	private function index_columns( string $definition ): array {
		$columns = array();

		foreach ( explode( ',', $definition ) as $part ) {
			if ( 1 === preg_match( '/^`?([A-Za-z0-9_]+)/', trim( $part ), $column ) ) {
				$columns[] = $column[1];
			}
		}

		return $columns;
	}

	/**
	 * The table names this manager owns.
	 *
	 * @return string[]
	 */
	public function tables(): array {
		return array_keys( $this->expected() );
	}

	/**
	 * Add this manager's tables to the list WordPress drops with a site.
	 *
	 * Hook to `wpmu_drop_tables` (not `wp_drop_tables`, which WordPress never
	 * fires — ADR-0007 A6).
	 *
	 * @param string[] $tables Tables WordPress will drop.
	 * @return string[]
	 */
	public function on_delete_blog( $tables ): array {
		return array_values( array_unique( array_merge( (array) $tables, $this->tables() ) ) );
	}

	/**
	 * Drop every table and forget the version. Uninstall only.
	 *
	 * @return void
	 */
	public function drop(): void {
		foreach ( $this->tables() as $table ) {
			$this->wpdb->query( 'DROP TABLE IF EXISTS `' . str_replace( '`', '', $table ) . '`' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- identifier from our own schema, not input.
		}

		delete_option( $this->version_option() );
	}

	/**
	 * Whether a column exists — the guard every align() change needs.
	 *
	 * @param string $table  Full table name.
	 * @param string $column Column name.
	 * @return bool
	 */
	protected function column_exists( string $table, string $column ): bool {
		$wpdb = $this->wpdb;

		return null !== $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND COLUMN_NAME = %s',
				$table,
				$column
			)
		);
	}

	/**
	 * Whether an index exists: the guard an align() needs before dropping an
	 * index the statements no longer declare. dbDelta adds indexes but never
	 * drops one.
	 *
	 * @param string $table Full table name.
	 * @param string $index Index name.
	 * @return bool
	 */
	protected function index_exists( string $table, string $index ): bool {
		$wpdb = $this->wpdb;

		return null !== $wpdb->get_var(
			$wpdb->prepare(
				'SELECT INDEX_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s AND INDEX_NAME = %s LIMIT 1',
				$table,
				$index
			)
		);
	}
}

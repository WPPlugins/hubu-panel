<?php
/**
 * Notification delivery-log table manager.
 *
 * Infrastructure layer: schema versioning, creation, and cleanup for the
 * `hubu_notification_log` table. Additive and dark for now — nothing
 * instantiates this yet, and no table is created until a later task wires
 * `maybe_install()` into the composition root.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Notification\Infrastructure
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Notification\Infrastructure;

use Hubu\Core\Exceptions\Storage_Exception;
use wpdb;

defined( 'ABSPATH' ) || exit;

/*
 * Exception messages in this file interpolate internal values (a column
 * name, a class name, a version string) for whoever reads the log or the
 * stack trace. They are never echoed to a browser, so there is nothing to
 * escape against — and esc_html() is not available to reach for here: this
 * layer is deliberately WordPress-free, which is what lets tests/bootstrap.php
 * exercise it with no WordPress runtime loaded at all.
 *
 * Scoped to ExceptionNotEscaped on purpose. That sniff only ever fires on
 * throw statements, so this cannot mask an unescaped echo — those are
 * reported as EscapeOutput.OutputNotEscaped, which stays enabled.
 */
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped

/**
 * Notification_Table_Manager class.
 *
 * Mirrors the house pattern set by `HubuPro\Announcement\Infrastructure\
 * Announcement_Table_Manager`: the CREATE TABLE statement is the single
 * source of truth, `dbDelta()` handles creation, an explicit
 * `information_schema`-guarded alignment pass handles what `dbDelta()` will
 * not (it reliably adds missing columns/indexes but does not rewrite an
 * existing column's definition), a `DB_VERSION` option gates re-installation,
 * and a `WP_DEBUG`-only sentinel re-check lets a half-applied dev-site schema
 * self-repair instead of being locked out by a version gate that already
 * (wrongly) reports itself satisfied.
 */
final class Notification_Table_Manager {

	public const TABLE             = 'hubu_notification_log';
	public const DB_VERSION        = '1.0';
	public const DB_VERSION_OPTION = 'hubu_notification_db_version';

	/**
	 * The DB_VERSION whose alignment requirements have actually been worked out
	 * and encoded in {@see self::COLUMN_ALIGNMENTS}.
	 *
	 * BUMP THIS IN THE SAME EDIT THAT BUMPS DB_VERSION. Leaving it behind is
	 * caught two ways, both deliberate — by the unit suite unconditionally, and
	 * at runtime under WP_DEBUG by {@see self::assert_alignments_reviewed()}.
	 */
	private const ALIGNMENTS_REVIEWED_FOR = '1.0';

	/**
	 * Column alignments `dbDelta()` will not perform on its own.
	 *
	 * Declarative on purpose: filling this list is the entire job of a future
	 * schema edit, so nobody has to reinvent the `information_schema`-guarded,
	 * idempotent ALTER mechanism (and nobody can quietly forget to write one).
	 * {@see self::align_column()} owns the mechanism.
	 *
	 * Each entry:
	 *   - `column`     — column name, also the `information_schema` guard subject.
	 *   - `definition` — ORDINARY MySQL DDL, exactly as it would be written
	 *                    after `MODIFY COLUMN <name>`: e.g. `DATETIME NULL`,
	 *                    `BIGINT UNSIGNED NOT NULL DEFAULT 0`,
	 *                    `VARCHAR(191) NOT NULL DEFAULT '' COLLATE utf8mb4_unicode_ci`.
	 *                    It is parsed into components and compared against
	 *                    `information_schema` component by component — see
	 *                    {@see self::parse_definition()} for the exact grammar
	 *                    and for which clauses participate in the comparison.
	 *                    A definition the parser cannot model is a hard suite
	 *                    failure, never a silent mis-comparison.
	 *   - `mode`       — `add` (only when the column is missing) or `modify`
	 *                    (whenever the live definition differs from `definition`).
	 *
	 * Empty at DB_VERSION 1.0 because the table is brand new: there is no
	 * earlier shape to align to, and every timestamp column is declared without
	 * a `CURRENT_TIMESTAMP` default from day one rather than relying on a later
	 * alignment pass to strip one.
	 *
	 * @var array<int, array{column: string, definition: string, mode: string}>
	 */
	private const COLUMN_ALIGNMENTS = array();

	public const ALIGN_ADD    = 'add';
	public const ALIGN_MODIFY = 'modify';

	/**
	 * Columns whose presence proves the schema actually applied.
	 *
	 * Checked only under WP_DEBUG — see needs_update().
	 */
	private const SENTINEL_COLUMNS = array( 'provider_message_id' );

	/**
	 * Whether the site is in debug mode.
	 *
	 * Injected (not read from the WP_DEBUG constant inline) for the same reason
	 * `Action_Scheduler_Queue` injects its availability check: a constant is
	 * process-global and cannot be flipped per test, so a guard that only reads
	 * it directly is a guard no test can prove still fires.
	 *
	 * @var callable(): bool
	 */
	private $is_debug;

	/**
	 * Injected wpdb instance (guide R3.10).
	 *
	 * @var wpdb
	 */
	private wpdb $wpdb;

	/**
	 * Constructor.
	 *
	 * @param wpdb|null     $wpdb     Injected wpdb instance; defaults to the global.
	 * @param callable|null $is_debug Debug-mode probe; defaults to the WP_DEBUG constant.
	 */
	public function __construct( ?wpdb $wpdb = null, ?callable $is_debug = null ) {
		$this->wpdb     = $wpdb ?? $GLOBALS['wpdb'];
		$this->is_debug = $is_debug ?? static function (): bool {
			return defined( 'WP_DEBUG' ) && WP_DEBUG;
		};
	}

	/**
	 * Fully-prefixed table name.
	 *
	 * @return string
	 */
	public function table_name(): string {
		return $this->wpdb->prefix . self::TABLE;
	}

	/**
	 * The single source of truth for the CREATE TABLE statement — consumed by
	 * install() (dbDelta).
	 *
	 * No column here carries a `CURRENT_TIMESTAMP` default. MySQL evaluates
	 * that default in the *database server's* timezone, while every other
	 * timestamp this codebase writes goes through `current_time( 'mysql' )`,
	 * in the *site's* timezone. Mixing the two clocks on one table is exactly
	 * what broke the announcement tables (see `Announcement_Table_Manager`'s
	 * DB 1.8 note) — a UTC database with a UTC+3:30 site rendered
	 * just-created rows as hours old. Every timestamp on this table is
	 * written explicitly from PHP instead; see
	 * `Delivery_Log_Repository::record()`/`mark()`.
	 *
	 * `KEY action_id` was added (Task 3d fix round 1) alongside
	 * `Delivery_Log_Repository::find_by_action_id()`, which `cancel()` uses
	 * to look up a scheduled notification's `queued` rows — without an
	 * index that query is a full table scan on a table that only ever
	 * grows. Normally a schema change here would need a `DB_VERSION` bump,
	 * but as of this change nothing has ever called `maybe_install()` (Task
	 * 4 wires that up), so this table has never been installed anywhere —
	 * adding the index directly to DB_VERSION 1.0 is free and correct;
	 * there is no shipped 1.0 schema to migrate away from.
	 *
	 * @return string dbDelta-ready CREATE TABLE statement.
	 */
	private function get_schema(): string {
		$table   = $this->table_name();
		$collate = $this->wpdb->get_charset_collate();

		return "CREATE TABLE $table (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			notification_uid CHAR(32) NOT NULL,
			event VARCHAR(64) NOT NULL,
			channel VARCHAR(32) NOT NULL,
			recipient VARCHAR(191) NOT NULL,
			user_id BIGINT UNSIGNED NULL,
			template_id VARCHAR(64) NULL,
			status VARCHAR(16) NOT NULL,
			attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1,
			max_attempts SMALLINT UNSIGNED NOT NULL DEFAULT 3,
			error_code VARCHAR(64) NULL,
			error_message TEXT NULL,
			provider_message_id VARCHAR(191) NULL,
			action_id BIGINT UNSIGNED NULL,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY notification_uid (notification_uid),
			KEY status_channel (status, channel),
			KEY created_at (created_at),
			KEY action_id (action_id)
		) $collate;";
	}

	/**
	 * Whether the schema needs to be (re)installed.
	 *
	 * @return bool
	 */
	public function needs_update(): bool {
		$current = get_option( self::DB_VERSION_OPTION, '0' );

		if ( version_compare( (string) $current, self::DB_VERSION, '<' ) ) {
			return true;
		}

		// The version gate is one-shot: a request that recorded the version
		// against a half-applied schema would otherwise never look again —
		// exactly how the announcement table shipped DB 1.8 half-created and
		// broke every save until 1.9 added this same re-check. Two
		// information_schema lookups per request is too costly for
		// production, so this only runs under WP_DEBUG, where it turns a
		// silent, hours-long mystery into a self-repair.
		if ( ( $this->is_debug )() ) {
			foreach ( self::SENTINEL_COLUMNS as $column ) {
				if ( ! $this->column_exists( $column ) ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Create (or upgrade) the table and stamp the current version.
	 *
	 * @return void
	 */
	public function install(): void {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		dbDelta( $this->get_schema() );

		$this->maybe_align_columns();

		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Install only when the schema is actually behind.
	 *
	 * @return void
	 */
	public function maybe_install(): void {
		if ( ! $this->needs_update() ) {
			return;
		}

		$this->install();
	}

	/**
	 * Apply the schema changes `dbDelta()` will not make on its own.
	 *
	 * `dbDelta()` reliably adds missing columns and indexes; it does not
	 * reliably rewrite an existing column whose definition changed (see
	 * `Announcement_Table_Manager::maybe_align_columns()` for the earlier,
	 * costlier lesson — that is why every timestamp column above is declared
	 * without a `CURRENT_TIMESTAMP` default from day one instead of relying
	 * on a later alignment pass to strip one).
	 *
	 * ITEM 6 — READ THIS BEFORE CHANGING THE SCHEMA. The hazard here is not
	 * that this method is empty; at DB_VERSION 1.0 it correctly has nothing to
	 * do. The hazard is that it would STAY empty after a schema edit and
	 * silently do nothing, which is exactly how the announcement module shipped
	 * a half-applied schema. Two things make that trap impossible rather than
	 * merely commented:
	 *
	 * 1. This method is written entirely in terms of
	 *    {@see self::COLUMN_ALIGNMENTS} and {@see self::align_column()}. A
	 *    future author fills in a declarative list; they never write the ALTER
	 *    or its `information_schema` guard, so they cannot get either wrong or
	 *    quietly omit it.
	 * 2. {@see self::ALIGNMENTS_REVIEWED_FOR} must be bumped alongside
	 *    DB_VERSION. If it is not, the unit suite fails unconditionally
	 *    (`Notification_Table_Manager_Test`) and, under WP_DEBUG, this method
	 *    throws instead of returning. A schema edit that forgets this produces
	 *    a red suite and a loud dev-site failure, never a silent no-op.
	 *
	 * @throws Storage_Exception When the alignment list has not been reviewed
	 *                           for the current DB_VERSION, or carries a
	 *                           definition {@see self::parse_definition()}
	 *                           cannot model (WP_DEBUG only).
	 * @return void
	 */
	public function maybe_align_columns(): void {
		$this->assert_alignments_reviewed( self::DB_VERSION );
		$this->assert_alignments_parseable( self::COLUMN_ALIGNMENTS );

		foreach ( self::COLUMN_ALIGNMENTS as $alignment ) {
			$this->align_column(
				(string) $alignment['column'],
				(string) $alignment['definition'],
				(string) ( $alignment['mode'] ?? self::ALIGN_ADD )
			);
		}
	}

	/**
	 * Fail loudly when DB_VERSION has moved past the alignment list.
	 *
	 * Deliberately throws rather than logging: the whole point is that a
	 * developer who bumps DB_VERSION and forgets the alignment pass finds out
	 * immediately. Gated on debug mode because a half-reviewed schema is a
	 * development-time mistake, and turning it into a fatal on a production
	 * site would be a worse outcome than the stale alignment it is warning
	 * about — production keeps the old, silent-but-harmless behaviour of
	 * applying whatever the list does contain.
	 *
	 * The unit suite asserts the two constants agree with no gate at all, so
	 * this runtime guard is the second line, not the only one.
	 *
	 * @param string $db_version The schema version being installed.
	 * @throws Storage_Exception When debug mode is on and the list is stale.
	 * @return void
	 */
	private function assert_alignments_reviewed( string $db_version ): void {
		// Debug probe first, unconditionally, so a test can prove
		// maybe_align_columns() actually routes through this guard rather than
		// merely having one available. Ordering is otherwise irrelevant: both
		// conditions must hold for the throw.
		$debug = ( $this->is_debug )();

		if ( ! $debug || self::ALIGNMENTS_REVIEWED_FOR === $db_version ) {
			return;
		}

		throw new Storage_Exception(
			sprintf(
				'Notification_Table_Manager: DB_VERSION is %1$s but COLUMN_ALIGNMENTS was last reviewed for %2$s. Work out which columns dbDelta() cannot align for this schema change, add them to COLUMN_ALIGNMENTS, then set ALIGNMENTS_REVIEWED_FOR to %1$s. Leaving the list stale is how a half-applied schema ships.',
				$db_version,
				self::ALIGNMENTS_REVIEWED_FOR
			)
		);
	}

	/**
	 * Fail loudly when a declared definition is in a shape the comparison
	 * cannot model.
	 *
	 * The comparison in {@see self::column_definition_differs()} is only as
	 * good as its ability to read the wanted definition. If it cannot, both
	 * available fallbacks are defects this class has already been bitten by:
	 * treating an unreadable definition as "matches" is the silent no-op that
	 * shipped a half-applied announcement schema, and treating it as "differs"
	 * issues the same `ALTER` on every request forever. So neither is chosen
	 * silently — the list is validated up front, as a list, before any of it
	 * runs.
	 *
	 * Takes the list as an argument rather than reading the constant, for the
	 * same reason {@see self::assert_alignments_reviewed()} takes a version: a
	 * guard whose input cannot be varied is a guard no test can prove fires on
	 * the failing input.
	 *
	 * Debug-gated, mirroring its sibling: this runs from `install()`, which is
	 * reached from an `init` callback, so an uncaught throw is a white screen.
	 * A definition the parser rejects can only come from this class's own
	 * constant, and the unit suite asserts every entry parses with no gate at
	 * all — so production never reaches this on a build whose suite is green.
	 *
	 * @param array<int, array<string, mixed>> $alignments Declared alignments.
	 * @throws Storage_Exception When debug mode is on and an entry is unparseable.
	 * @return void
	 */
	private function assert_alignments_parseable( array $alignments ): void {
		if ( ! ( $this->is_debug )() ) {
			return;
		}

		foreach ( $alignments as $alignment ) {
			$definition = (string) ( $alignment['definition'] ?? '' );

			if ( null !== $this->parse_definition( $definition ) ) {
				continue;
			}

			throw new Storage_Exception(
				sprintf(
					'Notification_Table_Manager: the COLUMN_ALIGNMENTS entry for column "%1$s" declares a definition this class cannot compare against information_schema: "%2$s". Write it as ordinary MySQL DDL (see parse_definition() for the supported grammar), or extend the parser to model the clause it is missing. An uncomparable definition would either never align or re-ALTER on every request.',
					(string) ( $alignment['column'] ?? '?' ),
					$definition
				)
			);
		}
	}

	/**
	 * Apply one declared alignment, guarded and idempotent.
	 *
	 * The guard is what makes it safe to run on every install pass: `add` only
	 * fires when the column is genuinely absent, `modify` only when the live
	 * definition differs from the wanted one. Both read
	 * `information_schema` — never a cached version option, which is precisely
	 * what a half-applied schema has already lied about.
	 *
	 * @param string $column     Column name.
	 * @param string $definition Column definition the ALTER should produce.
	 * @param string $mode       self::ALIGN_ADD or self::ALIGN_MODIFY.
	 * @return bool Whether an ALTER was actually issued.
	 */
	private function align_column( string $column, string $definition, string $mode ): bool {
		$table  = $this->table_name();
		$exists = $this->column_exists( $column );

		if ( self::ALIGN_ADD === $mode ) {
			if ( $exists ) {
				return false;
			}

			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->query( "ALTER TABLE `$table` ADD COLUMN `$column` $definition" );

			return true;
		}

		if ( ! $exists || ! $this->column_definition_differs( $column, $definition ) ) {
			return false;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
		$this->wpdb->query( "ALTER TABLE `$table` MODIFY COLUMN `$column` $definition" );

		return true;
	}

	/**
	 * Whether the live column differs from the wanted definition.
	 *
	 * Compared COMPONENT BY COMPONENT, never as a concatenated string.
	 *
	 * A string comparison was the first shape of this method and it carried
	 * the announcement module's original bug into its replacement: it built
	 * `COLUMN_TYPE + nullability + default` and never read `EXTRA`. That is
	 * the only place `ON UPDATE CURRENT_TIMESTAMP` appears, so a timestamp
	 * column carrying one compared EQUAL to a definition without one, the
	 * `MODIFY` never fired, and the migration silently did nothing — which is
	 * exactly the defect this whole mechanism exists to make impossible.
	 * `Announcement_Table_Manager::column_needs_datetime_reset()` selects
	 * `IS_NULLABLE, COLUMN_DEFAULT, EXTRA` precisely because of it.
	 *
	 * The second reason for components is that a string comparison imposes an
	 * unstated format contract: the wanted definition would have to be spelled
	 * in `information_schema`-concat form for anything to ever match. Natural
	 * DDL — `datetime NULL`, or anything carrying `unsigned`, `COLLATE` or
	 * `COMMENT` — could never compare equal, so the `ALTER` would be issued on
	 * every request, forever. Parsing both sides into components lets a caller
	 * write the DDL they would write by hand.
	 *
	 * Returns true (align it) when the definition cannot be parsed. That
	 * branch is unreachable on a green build — `maybe_align_columns()` rejects
	 * an unparseable list up front under debug, and the unit suite asserts
	 * every declared entry parses unconditionally — but of the two possible
	 * fallbacks, a repeated idempotent `MODIFY` is a visible performance smell
	 * while skipping it is the invisible half-applied schema.
	 *
	 * @param string $column     Column name.
	 * @param string $definition Wanted definition, as ordinary MySQL DDL.
	 * @return bool
	 */
	private function column_definition_differs( string $column, string $definition ): bool {
		$wanted = $this->parse_definition( $definition );

		if ( null === $wanted ) {
			return true;
		}

		$live = $this->live_column_components( $column );

		if ( null === $live ) {
			return false;
		}

		if (
			$live['type'] !== $wanted['type']
			|| $live['nullable'] !== $wanted['nullable']
			|| $live['default'] !== $wanted['default']
			|| $live['on_update'] !== $wanted['on_update']
			|| $live['auto_increment'] !== $wanted['auto_increment']
		) {
			return true;
		}

		// Charset, collation and comment are compared ONLY when the wanted
		// definition names them. Omitting them from a `MODIFY` makes MySQL
		// apply the table defaults rather than "nothing", so treating an
		// omission as "must be absent live" would compare unequal against
		// every real column and re-ALTER forever — the very failure mode this
		// method was rewritten to remove. An omitted COMMENT is likewise not
		// worth a perpetual ALTER; it is cosmetic, and this is recorded rather
		// than left for the next author to rediscover.
		foreach ( array( 'charset', 'collation', 'comment' ) as $optional ) {
			if ( null !== $wanted[ $optional ] && $live[ $optional ] !== $wanted[ $optional ] ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The live column's definition, read as components.
	 *
	 * `EXTRA` is selected deliberately and is the single most important column
	 * here — see {@see self::column_definition_differs()}.
	 *
	 * @param string $column Column name.
	 * @return array<string, mixed>|null Components, or null when the column is absent.
	 */
	private function live_column_components( string $column ): ?array {
		$table = $this->table_name();

		$row = $this->wpdb->get_row(
			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->prepare(
				'SELECT COLUMN_TYPE, IS_NULLABLE, COLUMN_DEFAULT, EXTRA, CHARACTER_SET_NAME, COLLATION_NAME, COLUMN_COMMENT FROM information_schema.columns WHERE table_schema = %s AND table_name = %s AND column_name = %s',
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				DB_NAME,
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				$table,
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				$column
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) || array() === $row ) {
			return null;
		}

		$extra = strtolower( (string) ( $row['EXTRA'] ?? '' ) );

		return array(
			'type'           => $this->normalize_type( (string) ( $row['COLUMN_TYPE'] ?? '' ) ),
			'nullable'       => 'no' !== strtolower( (string) ( $row['IS_NULLABLE'] ?? 'YES' ) ),
			'default'        => $this->normalize_default( $row['COLUMN_DEFAULT'] ?? null ),
			'on_update'      => false !== strpos( $extra, 'on update' ),
			'auto_increment' => false !== strpos( $extra, 'auto_increment' ),
			'charset'        => $this->normalize_optional( $row['CHARACTER_SET_NAME'] ?? null ),
			'collation'      => $this->normalize_optional( $row['COLLATION_NAME'] ?? null ),
			'comment'        => (string) ( $row['COLUMN_COMMENT'] ?? '' ),
		);
	}

	/**
	 * Parse ordinary MySQL DDL into the same component shape
	 * {@see self::live_column_components()} produces.
	 *
	 * Supported grammar, in the order the clauses are consumed (each optional,
	 * and each removed from the string before the next is looked for, so a
	 * keyword inside a COMMENT or a DEFAULT literal cannot be mistaken for a
	 * clause of its own):
	 *
	 *     COMMENT '…'
	 *     ON UPDATE CURRENT_TIMESTAMP[(n)]
	 *     AUTO_INCREMENT
	 *     DEFAULT <literal | NULL | CURRENT_TIMESTAMP[(n)]>
	 *     NOT NULL | NULL
	 *     COLLATE <name>
	 *     CHARACTER SET <name> | CHARSET <name>
	 *     <type>[(args)] [UNSIGNED] [ZEROFILL]        ← whatever remains
	 *
	 * Anything left over that is not a plausible type is REJECTED with null
	 * rather than guessed at. That is the whole point: a definition the parser
	 * silently mis-reads produces either a migration that never runs or an
	 * ALTER on every request, and both have already cost this project a
	 * release. A rejection is loud (see
	 * {@see self::assert_alignments_parseable()} and the unit suite) and tells
	 * the author to extend the grammar.
	 *
	 * Defaults follow MySQL's own rules: a column with no `NULL`/`NOT NULL`
	 * clause is nullable, and a nullable column with no `DEFAULT` clause
	 * defaults to NULL — so `datetime NULL` and `datetime NULL DEFAULT NULL`
	 * are the same column and compare equal.
	 *
	 * @param string $definition Column definition as ordinary DDL.
	 * @return array<string, mixed>|null Components, or null when unparseable.
	 */
	private function parse_definition( string $definition ): ?array {
		$rest = trim( (string) preg_replace( '/\s+/', ' ', $definition ) );

		if ( '' === $rest ) {
			return null;
		}

		$comment = null;

		if ( preg_match( "/\bCOMMENT\s+('(?:[^'\\\\]|\\\\.|'')*')/i", $rest, $m ) ) {
			$comment = $this->unquote( $m[1] );
			$rest    = trim( str_replace( $m[0], ' ', $rest ) );
		}

		$on_update = 0 !== preg_match( '/\bON\s+UPDATE\s+CURRENT_TIMESTAMP(\s*\(\s*\d*\s*\))?/i', $rest, $m );

		if ( $on_update ) {
			$rest = trim( str_replace( $m[0], ' ', $rest ) );
		}

		$auto_increment = 0 !== preg_match( '/\bAUTO_INCREMENT\b/i', $rest, $m );

		if ( $auto_increment ) {
			$rest = trim( str_replace( $m[0], ' ', $rest ) );
		}

		$default     = null;
		$has_default = 0 !== preg_match( "/\bDEFAULT\s+('(?:[^'\\\\]|\\\\.|'')*'|\"(?:[^\"\\\\]|\\\\.|\"\")*\"|\S+)/i", $rest, $m );

		if ( $has_default ) {
			$default = $this->normalize_default( $this->unquote( $m[1] ) );
			$rest    = trim( str_replace( $m[0], ' ', $rest ) );
		}

		$nullable = true;

		if ( preg_match( '/\bNOT\s+NULL\b/i', $rest, $m ) ) {
			$nullable = false;
			$rest     = trim( str_replace( $m[0], ' ', $rest ) );
		} elseif ( preg_match( '/\bNULL\b/i', $rest, $m ) ) {
			$rest = trim( str_replace( $m[0], ' ', $rest ) );
		}

		$collation = null;

		if ( preg_match( '/\bCOLLATE\s+(\S+)/i', $rest, $m ) ) {
			$collation = $this->normalize_optional( $m[1] );
			$rest      = trim( str_replace( $m[0], ' ', $rest ) );
		}

		$charset = null;

		if ( preg_match( '/\b(?:CHARACTER\s+SET|CHARSET)\s+(\S+)/i', $rest, $m ) ) {
			$charset = $this->normalize_optional( $m[1] );
			$rest    = trim( str_replace( $m[0], ' ', $rest ) );
		}

		$rest = trim( (string) preg_replace( '/\s+/', ' ', $rest ) );

		if ( ! preg_match( '/^[a-z][a-z0-9_]*(?:\s+precision)?(?:\s*\([^()]*\))?(?:\s+unsigned)?(?:\s+zerofill)?$/i', $rest ) ) {
			return null;
		}

		return array(
			'type'           => $this->normalize_type( $rest ),
			'nullable'       => $nullable,
			'default'        => $default,
			'on_update'      => $on_update,
			'auto_increment' => $auto_increment,
			'charset'        => $charset,
			'collation'      => $collation,
			'comment'        => $comment,
		);
	}

	/**
	 * Case-fold a type and drop the noise MySQL itself drops.
	 *
	 * Integer display widths are the trap worth naming: MySQL 8.0.19 stopped
	 * reporting them, so a hand-written `BIGINT(20) UNSIGNED` would never
	 * match a live `bigint unsigned` and would re-ALTER on every request. They
	 * have no semantic effect, so both sides lose them.
	 *
	 * @param string $type Raw type text.
	 * @return string
	 */
	private function normalize_type( string $type ): string {
		$type = strtolower( trim( (string) preg_replace( '/\s+/', ' ', $type ) ) );
		// Only whitespace INSIDE the argument list is normalized away —
		// collapsing the space AFTER `)` would weld the closing paren onto
		// `unsigned`, and stripping the display width would then leave
		// `smallintunsigned`.
		$type = (string) preg_replace( '/\s+\(/', '(', $type );
		$type = (string) preg_replace( '/\(\s+/', '(', $type );
		$type = (string) preg_replace( '/\s+\)/', ')', $type );
		$type = (string) preg_replace( '/\s*,\s*/', ',', $type );
		$type = (string) preg_replace( '/^(tinyint|smallint|mediumint|int|integer|bigint)\(\d+\)/', '$1', $type );

		return trim( (string) preg_replace( '/\s+/', ' ', $type ) );
	}

	/**
	 * Reduce a default — from either side — to one comparable value.
	 *
	 * `NULL` (the keyword, quoted or not) and "no DEFAULT clause at all" are
	 * the same column to MySQL, so both become PHP null. `CURRENT_TIMESTAMP`
	 * is folded across its spellings, including the fractional-second form
	 * MariaDB reports as `current_timestamp()`.
	 *
	 * @param mixed $default Raw default.
	 * @return string|null
	 */
	private function normalize_default( $default ): ?string {
		if ( null === $default ) {
			return null;
		}

		$value = $this->unquote( (string) $default );

		if ( 'null' === strtolower( $value ) ) {
			return null;
		}

		if ( preg_match( '/^current_timestamp(\s*\(\s*\d*\s*\))?$/i', $value ) ) {
			return 'CURRENT_TIMESTAMP';
		}

		return $value;
	}

	/**
	 * Case-fold an optional identifier (charset/collation), mapping "absent"
	 * and "empty" onto the same null.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	private function normalize_optional( $value ): ?string {
		$value = strtolower( trim( (string) $value ) );

		return '' === $value ? null : $value;
	}

	/**
	 * Strip one layer of SQL quoting, if present.
	 *
	 * MariaDB reports string defaults quoted in `COLUMN_DEFAULT` while MySQL
	 * does not, so both sides go through this rather than only the DDL side.
	 *
	 * @param string $value Possibly-quoted literal.
	 * @return string
	 */
	private function unquote( string $value ): string {
		$value = trim( $value );

		if ( strlen( $value ) >= 2 ) {
			$first = $value[0];
			$last  = $value[ strlen( $value ) - 1 ];

			if ( ( "'" === $first || '"' === $first ) && $first === $last ) {
				$inner = substr( $value, 1, -1 );

				return str_replace( array( $first . $first, '\\' . $first ), $first, $inner );
			}
		}

		return $value;
	}

	/**
	 * Drop the table and forget the recorded version (uninstall support).
	 *
	 * @return void
	 */
	public function drop(): void {
		$table = $this->table_name();

		// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
		$this->wpdb->query( "DROP TABLE IF EXISTS `$table`" );

		delete_option( self::DB_VERSION_OPTION );
	}

	/**
	 * Whether the table currently exists in the database.
	 *
	 * @return bool
	 */
	public function table_exists(): bool {
		$table = $this->table_name();

		return (int) $this->wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = %s AND table_name = %s',
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				DB_NAME,
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				$table
			)
		) > 0;
	}

	/**
	 * Whether a column currently exists on this table.
	 *
	 * @param string $column Column name.
	 * @return bool
	 */
	private function column_exists( string $column ): bool {
		$table = $this->table_name();

		return (int) $this->wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			$this->wpdb->prepare(
				'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = %s AND table_name = %s AND column_name = %s',
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				DB_NAME,
				// phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound through wpdb::prepare(); the only interpolated identifier is $wpdb->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
				$table,
				$column // phpcs:ignore WordPress.DB.PreparedSQL -- Values bound via wpdb::prepare(); the only interpolated identifier is ->prefix . self::TABLE, and ALTER definitions come from the COLUMN_ALIGNMENTS class constant.
			)
		) > 0;
	}

	/**
	 * Register table cleanup for multisite blog deletion (guide R3.17).
	 *
	 * @param string[] $tables Tables already queued for deletion.
	 * @return string[]
	 */
	public function on_delete_blog( array $tables ): array {
		$tables[] = $this->table_name();

		return $tables;
	}
}

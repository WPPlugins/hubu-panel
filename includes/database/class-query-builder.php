<?php
/**
 * Lightweight, safe SQL query builder.
 *
 * A small fluent wrapper around `$wpdb` for use **inside** Infrastructure
 * repositories (guide R3.10). It removes the repetitive hand-written
 * `prepare()` + format-array boilerplate while keeping safety guarantees:
 *
 *   - Identifiers (table, columns) are whitelisted against a strict pattern
 *     and back-quoted; they can never carry injected SQL.
 *   - Values are ALWAYS bound through `$wpdb->prepare()` placeholders —
 *     never concatenated.
 *   - Operators are whitelisted; `LIKE` values are escaped via `esc_like()`.
 *   - `delete()` refuses to run without a WHERE clause.
 *
 * The builder returns rows (arrays); the repository maps them to DTOs/VOs
 * before they cross the Application boundary (guide R3.12).
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Database
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Database;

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
 * Fluent query builder over wpdb.
 */
class Query_Builder {

	/**
	 * Allowed comparison operators.
	 */
	private const OPERATORS = array( '=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE' );

	/**
	 * Injected database handle.
	 *
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * Fully-qualified (prefixed) table name.
	 *
	 * @var string
	 */
	private string $table;

	/**
	 * Selected columns (already quoted) or raw expressions.
	 *
	 * @var string[]
	 */
	private array $columns = array( '*' );

	/**
	 * WHERE fragments: each ['boolean'=>'AND', 'sql'=>'`c` = %s', 'args'=>[v]].
	 *
	 * @var array<int, array{boolean:string, sql:string, args:array}>
	 */
	private array $wheres = array();

	/**
	 * ORDER BY fragments (already safe).
	 *
	 * @var string[]
	 */
	private array $orders = array();

	/**
	 * LIMIT, or null.
	 *
	 * @var int|null
	 */
	private ?int $limit = null;

	/**
	 * OFFSET, or null.
	 *
	 * @var int|null
	 */
	private ?int $offset = null;

	/**
	 * Constructor.
	 *
	 * @param \wpdb  $wpdb  Injected database handle.
	 * @param string $table Prefixed table name, e.g. `$wpdb->prefix . 'hubu_otp'`.
	 *
	 * @throws \InvalidArgumentException When the table name is not a safe identifier.
	 */
	public function __construct( \wpdb $wpdb, string $table ) {
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $table ) ) {
			throw new \InvalidArgumentException( "Unsafe table name: {$table}" );
		}
		$this->wpdb  = $wpdb;
		$this->table = $table;
	}

	/**
	 * Choose columns. No argument (or `*`) selects everything.
	 *
	 * @param string ...$columns Column names.
	 * @return self
	 */
	public function select( string ...$columns ): self {
		$this->columns = empty( $columns ) ? array( '*' ) : array_map( array( $this, 'identifier' ), $columns );
		return $this;
	}

	/**
	 * Add an AND WHERE. Two-arg form means equality: where('id', 5).
	 *
	 * @param string $column        Column.
	 * @param mixed  $operator_or_v Operator, or the value in the 2-arg form.
	 * @param mixed  $value         Value (3-arg form).
	 * @return self
	 */
	public function where( string $column, $operator_or_v, $value = null ): self {
		if ( func_num_args() === 2 ) {
			$value    = $operator_or_v;
			$operator = '=';
		} else {
			$operator = $operator_or_v;
		}

		$op  = $this->operator( (string) $operator );
		$col = $this->identifier( $column );
		$ph  = $this->placeholder( $value );

		$this->wheres[] = array(
			'boolean' => 'AND',
			'sql'     => "{$col} {$op} {$ph}",
			'args'    => array( $value ),
		);
		return $this;
	}

	/**
	 * Add an AND WHERE column IN (...).
	 *
	 * @param string $column Column.
	 * @param array  $values Values.
	 * @return self
	 */
	public function where_in( string $column, array $values ): self {
		$col = $this->identifier( $column );

		if ( empty( $values ) ) {
			// IN () is invalid SQL; an empty set matches nothing.
			$this->wheres[] = array(
				'boolean' => 'AND',
				'sql'     => '1 = 0',
				'args'    => array(),
			);
			return $this;
		}

		$placeholders = array();
		$args         = array();
		foreach ( $values as $value ) {
			$placeholders[] = $this->placeholder( $value );
			$args[]         = $value;
		}

		$this->wheres[] = array(
			'boolean' => 'AND',
			'sql'     => "{$col} IN (" . implode( ', ', $placeholders ) . ')',
			'args'    => $args,
		);
		return $this;
	}

	/**
	 * Add an AND WHERE column LIKE %value% (value escaped via esc_like).
	 *
	 * @param string $column Column.
	 * @param string $value  Raw value (will be esc_like-d and wildcard-wrapped).
	 * @return self
	 */
	public function where_like( string $column, string $value ): self {
		$col  = $this->identifier( $column );
		$like = '%' . $this->wpdb->esc_like( $value ) . '%';

		$this->wheres[] = array(
			'boolean' => 'AND',
			'sql'     => "{$col} LIKE %s",
			'args'    => array( $like ),
		);
		return $this;
	}

	/**
	 * Add an ORDER BY. Direction is whitelisted to ASC/DESC.
	 *
	 * @param string $column    Column.
	 * @param string $direction ASC|DESC.
	 * @return self
	 */
	public function order_by( string $column, string $direction = 'ASC' ): self {
		$dir            = strtoupper( $direction ) === 'DESC' ? 'DESC' : 'ASC';
		$this->orders[] = $this->identifier( $column ) . ' ' . $dir;
		return $this;
	}

	/**
	 * Set LIMIT.
	 *
	 * @param int $limit Row count.
	 * @return self
	 */
	public function limit( int $limit ): self {
		$this->limit = max( 0, $limit );
		return $this;
	}

	/**
	 * Set OFFSET.
	 *
	 * @param int $offset Offset.
	 * @return self
	 */
	public function offset( int $offset ): self {
		$this->offset = max( 0, $offset );
		return $this;
	}

	/**
	 * Page helper. Page is 1-based.
	 *
	 * @param int $page     1-based page number.
	 * @param int $per_page Page size.
	 * @return self
	 */
	public function page( int $page, int $per_page ): self {
		$this->limit  = max( 0, $per_page );
		$this->offset = max( 0, ( max( 1, $page ) - 1 ) * max( 0, $per_page ) );
		return $this;
	}

	/**
	 * Run the SELECT and return all rows.
	 *
	 * @param string $output ARRAY_A|ARRAY_N|OBJECT|OBJECT_K.
	 * @return array
	 */
	public function get( string $output = ARRAY_A ): array {
		return (array) $this->wpdb->get_results( $this->to_sql(), $output ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.
	}

	/**
	 * Run the SELECT and return the first row, or null.
	 *
	 * @param string $output ARRAY_A|ARRAY_N|OBJECT.
	 * @return array|object|null
	 */
	public function first( string $output = ARRAY_A ) {
		$this->limit( 1 );
		$row = $this->wpdb->get_row( $this->to_sql(), $output ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.
		return $row ?: null;
	}

	/**
	 * Return a single column value from the first matching row.
	 *
	 * @param string $column Column.
	 * @return mixed
	 */
	public function value( string $column ) {
		$this->select( $column )->limit( 1 );
		return $this->wpdb->get_var( $this->to_sql() ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.
	}

	/**
	 * COUNT(*) for the current WHERE (ignores select/order/limit).
	 *
	 * @return int
	 */
	public function count(): int {
		list( $where, $args ) = $this->compile_where();
		$sql                  = "SELECT COUNT(*) FROM `{$this->table}`" . $where;
		$sql                  = empty( $args ) ? $sql : $this->wpdb->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.

		return (int) $this->wpdb->get_var( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.
	}

	/**
	 * Whether any row matches the current WHERE.
	 *
	 * @return bool
	 */
	public function exists(): bool {
		return $this->count() > 0;
	}

	/**
	 * Insert a row.
	 *
	 * @param array      $data   Column => value.
	 * @param array|null $format Optional wpdb formats.
	 * @return int|false Inserted id, or false on failure.
	 */
	public function insert( array $data, ?array $format = null ) {
		$ok = $this->wpdb->insert( $this->table, $data, $format );
		return false === $ok ? false : (int) $this->wpdb->insert_id;
	}

	/**
	 * Update rows matching the current WHERE.
	 *
	 * @param array $data Column => value.
	 * @return int|false Rows affected, or false on failure.
	 *
	 * @throws \RuntimeException When called without a WHERE clause.
	 */
	public function update( array $data ) {
		if ( empty( $this->wheres ) ) {
			throw new \RuntimeException( 'Refusing to UPDATE without a WHERE clause.' );
		}

		$set  = array();
		$args = array();
		foreach ( $data as $column => $value ) {
			$set[]  = $this->identifier( $column ) . ' = ' . $this->placeholder( $value );
			$args[] = $value;
		}

		list( $where, $where_args ) = $this->compile_where();
		$sql                        = "UPDATE `{$this->table}` SET " . implode( ', ', $set ) . $where;

		return $this->wpdb->query( $this->wpdb->prepare( $sql, array_merge( $args, $where_args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.
	}

	/**
	 * Delete rows matching the current WHERE.
	 *
	 * @return int|false Rows affected, or false on failure.
	 *
	 * @throws \RuntimeException When called without a WHERE clause.
	 */
	public function delete() {
		if ( empty( $this->wheres ) ) {
			throw new \RuntimeException( 'Refusing to DELETE without a WHERE clause.' );
		}

		list( $where, $args ) = $this->compile_where();
		$sql                  = "DELETE FROM `{$this->table}`" . $where;

		return $this->wpdb->query( empty( $args ) ? $sql : $this->wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.
	}

	/**
	 * Build the prepared SELECT statement (also handy for tests/debugging).
	 *
	 * @return string
	 */
	public function to_sql(): string {
		$sql = 'SELECT ' . implode( ', ', $this->columns ) . " FROM `{$this->table}`";

		list( $where, $args ) = $this->compile_where();
		$sql                 .= $where;

		if ( ! empty( $this->orders ) ) {
			$sql .= ' ORDER BY ' . implode( ', ', $this->orders );
		}

		if ( null !== $this->limit ) {
			$sql   .= ' LIMIT %d';
			$args[] = $this->limit;
			if ( null !== $this->offset ) {
				$sql   .= ' OFFSET %d';
				$args[] = $this->offset;
			}
		}

		return empty( $args ) ? $sql : $this->wpdb->prepare( $sql, $args ); // phpcs:ignore WordPress.DB.PreparedSQL -- Values are bound via wpdb::prepare(); identifiers are regex-validated and back-quoted by identifier(). See the class docblock.
	}

	/**
	 * Compile the WHERE clause to a [sql, args] pair.
	 *
	 * @return array{0:string, 1:array}
	 */
	private function compile_where(): array {
		if ( empty( $this->wheres ) ) {
			return array( '', array() );
		}

		$sql  = '';
		$args = array();
		foreach ( $this->wheres as $i => $clause ) {
			$sql .= ( 0 === $i ? '' : " {$clause['boolean']} " ) . $clause['sql'];
			$args = array_merge( $args, $clause['args'] );
		}

		return array( ' WHERE ' . $sql, $args );
	}

	/**
	 * Validate and back-quote a SQL identifier (column name).
	 *
	 * @param string $name Identifier.
	 * @return string
	 *
	 * @throws \InvalidArgumentException When the identifier is unsafe.
	 */
	private function identifier( string $name ): string {
		if ( '*' === $name ) {
			return '*';
		}
		if ( ! preg_match( '/^[A-Za-z_][A-Za-z0-9_]*$/', $name ) ) {
			throw new \InvalidArgumentException( "Unsafe SQL identifier: {$name}" );
		}
		return "`{$name}`";
	}

	/**
	 * Validate a comparison operator.
	 *
	 * @param string $operator Operator.
	 * @return string
	 *
	 * @throws \InvalidArgumentException When the operator is not allowed.
	 */
	private function operator( string $operator ): string {
		$operator = strtoupper( trim( $operator ) );
		if ( ! in_array( $operator, self::OPERATORS, true ) ) {
			throw new \InvalidArgumentException( "Unsupported SQL operator: {$operator}" );
		}
		return $operator;
	}

	/**
	 * Pick the wpdb placeholder for a value by PHP type.
	 *
	 * @param mixed $value Value.
	 * @return string %d|%f|%s
	 */
	private function placeholder( $value ): string {
		if ( is_int( $value ) || is_bool( $value ) ) {
			return '%d';
		}
		if ( is_float( $value ) ) {
			return '%f';
		}
		return '%s';
	}
}

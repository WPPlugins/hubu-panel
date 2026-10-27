<?php
/**
 * The two SQL-building helpers hand-written repository queries need.
 *
 * R3.10 (ADR-0007 B1) allows a repository to write SQL the query builder
 * cannot express — joins, grouping, keyset pagination, compare-and-set
 * updates — on two conditions: every value is bound through
 * `$wpdb->prepare()`, and every identifier comes from a whitelist. These are
 * the two places those conditions are easiest to get wrong, so they live here
 * once instead of in every repository:
 *
 * - `in()` builds the placeholder list for an IN (…) clause. It refuses an
 *   empty list, because `IN ()` is a syntax error and "match nothing" is a
 *   decision the caller must make explicitly before building any SQL.
 * - `identifier()` turns a column or sort key that came from input into a
 *   back-ticked identifier, and only if it is on the caller's whitelist.
 *
 * @since      1.1.0
 * @package    Hubu
 * @subpackage Hubu\Database
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Database;

use InvalidArgumentException;

defined( 'ABSPATH' ) || exit;

/**
 * Sql class.
 */
final class Sql {

	/**
	 * The placeholder list for `IN ( … )`, e.g. `%d,%d,%d`.
	 *
	 * Pass the same values to `$wpdb->prepare()` in the same order.
	 *
	 * @param array  $values The values the list will bind. Only the count is used.
	 * @param string $format One of `%d`, `%s`, `%f`.
	 * @return string
	 * @throws InvalidArgumentException On an empty list or an unknown format.
	 */
	public static function in( array $values, string $format = '%d' ): string {
		if ( ! in_array( $format, array( '%d', '%s', '%f' ), true ) ) {
			throw new InvalidArgumentException( sprintf( 'Unknown placeholder format "%s"; use %%d, %%s or %%f.', esc_html( $format ) ) );
		}

		if ( array() === $values ) {
			throw new InvalidArgumentException( 'An IN () list needs at least one value. Decide what "match nothing" means before building SQL.' );
		}

		return implode( ',', array_fill( 0, count( $values ), $format ) );
	}

	/**
	 * A back-ticked identifier, if and only if it is whitelisted.
	 *
	 * The whitelist is the security boundary; the character check is a second
	 * line of defence that also rejects a whitelist accidentally built from
	 * input.
	 *
	 * @param string   $name    The identifier, e.g. a sort key from a request.
	 * @param string[] $allowed The identifiers the caller accepts.
	 * @return string
	 * @throws InvalidArgumentException When the name is not whitelisted or not a plain identifier.
	 */
	public static function identifier( string $name, array $allowed ): string {
		if ( ! in_array( $name, $allowed, true ) || 1 !== preg_match( '/\A[A-Za-z0-9_]{1,64}\z/', $name ) ) {
			throw new InvalidArgumentException( sprintf( 'The identifier "%s" is not allowed here.', esc_html( $name ) ) );
		}

		return '`' . $name . '`';
	}
}

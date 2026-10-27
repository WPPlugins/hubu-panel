<?php
/**
 * The production clock: real time, always UTC.
 *
 * Deliberately does NOT call `current_time( 'mysql' )`. That function returns
 * site-local time, and a stored timestamp compared against it is only correct
 * on a site whose `gmt_offset` happens to be zero — see
 * {@see \Hubu\Core\Clock_Interface} for what that cost.
 *
 * @since      1.10.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * System_Clock class.
 */
final class System_Clock implements Clock_Interface {

	/**
	 * Now, as a Unix timestamp.
	 *
	 * `time()` rather than `current_time( 'timestamp' )`: a Unix timestamp is
	 * an absolute instant, and the "local timestamp" WordPress can return is a
	 * shifted integer that no longer means what a timestamp means.
	 *
	 * @return int
	 */
	public function timestamp(): int {
		return time();
	}

	/**
	 * Now, in UTC, formatted for a MySQL `DATETIME` column.
	 *
	 * @return string
	 */
	public function now(): string {
		return gmdate( self::MYSQL, $this->timestamp() );
	}

	/**
	 * A UTC MySQL datetime `$seconds` from now.
	 *
	 * @param int $seconds Offset in seconds.
	 * @return string
	 */
	public function offset( int $seconds ): string {
		return gmdate( self::MYSQL, $this->timestamp() + $seconds );
	}
}

<?php
/**
 * The current time, as a collaborator rather than a global call.
 *
 * Why this exists: the OTP table was written with `gmdate()` (UTC) and read
 * back against `current_time( 'mysql' )` (site-local). On a site at
 * `gmt_offset = 0` the two agree and the bug is invisible; at UTC+3:30 every
 * one-time code was written with an expiry three and a quarter hours in the
 * past and could never be verified. No test could catch that, because the code
 * asked a global function for the time and a test cannot answer it.
 *
 * So R3.33 (ADR-0003) makes time an injected dependency for any service whose
 * behaviour depends on it — expiry, cooldown, scheduling, rate windows — and
 * fixes the storage format at UTC. `System_Clock` is production; tests inject
 * a frozen clock and assert expiry without sleeping.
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
 * Clock_Interface interface.
 */
interface Clock_Interface {

	/**
	 * The MySQL datetime format every Hubu table stores timestamps in.
	 *
	 * @var string
	 */
	public const MYSQL = 'Y-m-d H:i:s';

	/**
	 * Now, as a Unix timestamp.
	 *
	 * @return int
	 */
	public function timestamp(): int;

	/**
	 * Now, in UTC, formatted for a MySQL `DATETIME` column.
	 *
	 * This is the ONLY value that may be written to or compared against a
	 * timestamp column (R3.33).
	 *
	 * @return string
	 */
	public function now(): string;

	/**
	 * A UTC MySQL datetime `$seconds` from now.
	 *
	 * Negative values are permitted and address the past, which is what a
	 * "requests in the last hour" window needs.
	 *
	 * @param int $seconds Offset in seconds.
	 * @return string
	 */
	public function offset( int $seconds ): string;
}

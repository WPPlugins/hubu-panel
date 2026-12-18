<?php
/**
 * Logger functionality
 *
 * @since      1.0.0
 * @package    Hubu
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu;

use Hubu\Core\Site_Secret;

defined( 'ABSPATH' ) || exit;

/**
 * Logger class
 *
 * Log files live in the uploads directory, under a folder named after the
 * plugin (uploads/hubu-panel/logs/), resolved at runtime with wp_upload_dir().
 * They are not public: an .htaccess denies them on Apache, an index.php stops
 * directory listings, and every file name carries a per-site random token so
 * a file cannot be fetched by guessing its name on servers that ignore
 * .htaccess.
 */
class Logger {
	/**
	 * Log levels
	 */
	const ERROR   = 'error';
	const WARNING = 'warning';
	const INFO    = 'info';
	const DEBUG   = 'debug';

	/**
	 * Folder inside the uploads directory.
	 */
	private const SUBDIR = 'hubu-panel/logs';

	/**
	 * The daily clean-up event.
	 */
	public const CLEANUP_HOOK = 'hubu/logger/cleanup';

	/**
	 * Days a log file is kept, unless `hubu/logger/retention_days` says otherwise.
	 */
	public const RETENTION_DAYS = 30;

	/**
	 * Where earlier versions wrote their logs, inside wp-content, under
	 * guessable names (`sms-2025-08-22.log`).
	 */
	private const LEGACY_SUBDIR = 'hubu-logs';

	/**
	 * Files that keep the folder private, and their contents.
	 */
	private const GUARD_FILES = [
		'.htaccess' => "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n",
		'index.php' => "<?php\n// Silence is golden.\n",
	];

	/**
	 * Initialize the logger: create the folder and its guard files.
	 *
	 * @return bool Whether the folder exists and is writable.
	 */
	public static function init(): bool {
		$dir = self::get_log_dir();

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		self::guard( $dir );

		return wp_is_writable( $dir );
	}

	/**
	 * Write the guard files a folder is missing, each checked on its own.
	 *
	 * An `.htaccess` that does not deny Apache 2.4 (`Require all denied`) is
	 * replaced: the bare `Deny from all` earlier versions wrote needs a module
	 * Apache 2.4 does not load by default.
	 *
	 * @param string $dir Folder, without a trailing slash.
	 * @return void
	 */
	private static function guard( string $dir ): void {
		foreach ( self::GUARD_FILES as $name => $contents ) {
			$path = $dir . '/' . $name;

			if ( file_exists( $path ) && ( '.htaccess' !== $name || false !== strpos( (string) file_get_contents( $path ), 'Require all denied' ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
				continue;
			}

			file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP_Filesystem may need credentials, which a logger cannot ask for.
		}
	}

	/**
	 * Whether every guard file of the log folder is in place.
	 *
	 * @return bool
	 */
	private static function is_guarded(): bool {
		$dir = self::get_log_dir();

		foreach ( array_keys( self::GUARD_FILES ) as $name ) {
			if ( ! file_exists( $dir . '/' . $name ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Bridge the `hubu/log` action to this logger, and run the daily clean-up.
	 *
	 * Lets modules log through a decoupled hook instead of a hard dependency:
	 *   do_action( 'hubu/log', $message, $level, $module );
	 * Direct calls to Logger::log() remain the canonical path (guide §5.3).
	 * The clean-up event is scheduled by the Installer (`logger/cleanup`).
	 */
	public static function register(): void {
		add_action( 'hubu/log', array( self::class, 'log' ), 10, 3 );
		add_action( self::CLEANUP_HOOK, array( self::class, 'cleanup' ) );
	}

	/**
	 * The daily clean-up: drop logs past the retention period, and keep the
	 * legacy log folder private.
	 *
	 * @return void
	 */
	public static function cleanup(): void {
		/**
		 * Filter how many days a Hubu log file is kept. 0 keeps them forever.
		 *
		 * @since 1.3.1
		 *
		 * @param int $days Days. Default 30.
		 */
		$days = (int) apply_filters( 'hubu/logger/retention_days', self::RETENTION_DAYS );

		if ( $days > 0 ) {
			self::clear_old_logs( $days );
		}

		self::secure_legacy_dir();
	}

	/**
	 * Make the legacy `wp-content/hubu-logs` folder private, keeping its logs.
	 *
	 * Its files were named `{module}-{date}.log`, which anyone can guess, and
	 * a server that ignores `.htaccess` (nginx) would serve them. Each such
	 * file gets a random suffix, and the folder gets the same guard files as
	 * the current one. Nothing is deleted: these are the site owner's logs.
	 *
	 * @return int How many files were renamed.
	 */
	public static function secure_legacy_dir(): int {
		$dir = self::get_legacy_log_dir();

		if ( ! is_dir( $dir ) ) {
			return 0;
		}

		self::guard( $dir );

		$renamed = 0;

		foreach ( glob( $dir . '/*.log' ) ?: array() as $file ) {
			$name = basename( $file, '.log' );

			if ( ! is_file( $file ) || 1 === preg_match( '/-[a-f0-9]{16}$/', $name ) ) {
				continue;
			}

			if ( rename( $file, $dir . '/' . $name . '-' . bin2hex( random_bytes( 8 ) ) . '.log' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Same folder; WP_Filesystem may need credentials.
				++$renamed;
			}
		}

		return $renamed;
	}

	/**
	 * The legacy log folder.
	 *
	 * @return string Path, without a trailing slash.
	 */
	public static function get_legacy_log_dir(): string {
		return untrailingslashit( WP_CONTENT_DIR ) . '/' . self::LEGACY_SUBDIR;
	}

	/**
	 * One line of a log: no line break may survive, or a message could
	 * forge entries of its own (security audit FP-12).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function single_line( string $text ): string {
		return str_replace( array( "\r\n", "\r", "\n" ), ' ', $text );
	}

	/**
	 * Log a message
	 *
	 * @param string $message Message to log
	 * @param string $level   Log level (error, warning, info, debug)
	 * @param string $module  Module name (e.g., 'sms', 'woocommerce', etc.)
	 */
	public static function log( string $message, string $level = self::INFO, string $module = 'general' ): void {
		if ( ! self::is_guarded() && ! self::init() ) {
			return;
		}

		$log_entry = sprintf(
			'[%s] [%s] [%s] %s' . PHP_EOL,
			current_time( 'mysql' ),
			strtoupper( self::single_line( $level ) ),
			self::single_line( $module ),
			self::single_line( $message )
		);

		$log_file = sprintf(
			'%s/%s-%s-%s.log',
			self::get_log_dir(),
			sanitize_file_name( $module ),
			current_time( 'Y-m-d' ),
			self::file_token()
		);

		file_put_contents( $log_file, $log_entry, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP_Filesystem cannot append.
	}

	/**
	 * Clear old logs
	 *
	 * @param int $days Number of days to keep logs
	 */
	public static function clear_old_logs( int $days = self::RETENTION_DAYS ): void {
		$files = glob( self::get_log_dir() . '/*.log' );
		if ( ! $files ) {
			return;
		}

		$now = time();
		foreach ( $files as $file ) {
			if ( is_file( $file ) && $now - filemtime( $file ) >= $days * DAY_IN_SECONDS ) {
				wp_delete_file( $file );
			}
		}
	}

	/**
	 * Get log directory path
	 *
	 * @return string Log directory path, without a trailing slash.
	 */
	public static function get_log_dir(): string {
		$uploads = wp_upload_dir( null, false );

		return trailingslashit( $uploads['basedir'] ) . self::SUBDIR;
	}

	/**
	 * The unguessable part of every log file name.
	 *
	 * @return string
	 */
	private static function file_token(): string {
		return substr( bin2hex( Site_Secret::derive( 'log-files' ) ), 0, 16 );
	}
}

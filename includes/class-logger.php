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

		foreach ( self::GUARD_FILES as $name => $contents ) {
			$path = $dir . '/' . $name;
			if ( ! file_exists( $path ) ) {
				file_put_contents( $path, $contents ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- WP_Filesystem may need credentials, which a logger cannot ask for.
			}
		}

		return wp_is_writable( $dir );
	}

	/**
	 * Bridge the `hubu/log` action to this logger.
	 *
	 * Lets modules log through a decoupled hook instead of a hard dependency:
	 *   do_action( 'hubu/log', $message, $level, $module );
	 * Direct calls to Logger::log() remain the canonical path (guide §5.3).
	 */
	public static function register(): void {
		add_action( 'hubu/log', array( self::class, 'log' ), 10, 3 );
	}

	/**
	 * Log a message
	 *
	 * @param string $message Message to log
	 * @param string $level   Log level (error, warning, info, debug)
	 * @param string $module  Module name (e.g., 'sms', 'woocommerce', etc.)
	 */
	public static function log( string $message, string $level = self::INFO, string $module = 'general' ): void {
		if ( ! file_exists( self::get_log_dir() . '/index.php' ) && ! self::init() ) {
			return;
		}

		$log_entry = sprintf(
			'[%s] [%s] [%s] %s' . PHP_EOL,
			current_time( 'mysql' ),
			strtoupper( $level ),
			$module,
			$message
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
	public static function clear_old_logs( int $days = 30 ): void {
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

<?php
/**
 * Raised when a filesystem operation Hubu depends on fails.
 *
 * Creating a directory, writing a processed image, or encoding through the WP
 * image editor are infrastructure concerns: when they fail there is nothing the
 * user did wrong and nothing to branch on, so they throw rather than returning
 * a business outcome (R3.24). The edge maps this to a server_error envelope.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Exceptions
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Exceptions;

defined( 'ABSPATH' ) || exit;

/**
 * Storage_Exception class.
 */
final class Storage_Exception extends Hubu_Exception {
}

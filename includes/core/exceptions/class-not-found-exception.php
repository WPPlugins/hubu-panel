<?php
/**
 * Exception thrown when a service is not found in the container.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Exceptions
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core\Exceptions;

use Psr\Container\NotFoundExceptionInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Not_Found_Exception class.
 */
class Not_Found_Exception extends Hubu_Exception implements NotFoundExceptionInterface {
}

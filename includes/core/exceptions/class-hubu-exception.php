<?php
/**
 * Base class for every Hubu-thrown exception.
 *
 * Catching this type catches any failure Hubu itself raised, without also
 * swallowing unrelated SPL or third-party exceptions. The edge layer
 * (Rest/Admin) relies on that distinction when mapping uncaught failures to a
 * server_error envelope.
 *
 * Exceptions signal the *exceptional* only: infrastructure faults and violated
 * invariants. Expected business outcomes (invalid password, rate limited, user
 * already exists) are `Hubu\Response` values, never exceptions.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core\Exceptions
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Exceptions;

use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * Hubu_Exception class.
 */
class Hubu_Exception extends Exception {
}

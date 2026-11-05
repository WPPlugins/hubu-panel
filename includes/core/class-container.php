<?php
/**
 * A simple PSR-11 dependency injection container.
 *
 * Canonical composition-root container shared by Free and Pro modules
 * (guide R2.1). Promoted from HubuPro\Core\Container.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Core;

use Psr\Container\ContainerInterface;
use Hubu\Core\Exceptions\Not_Found_Exception;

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
 * Simple service container with lazy, cached resolution.
 */
class Container implements ContainerInterface {

	/**
	 * Service factories keyed by id.
	 *
	 * @var array<string, callable>
	 */
	private array $services = array();

	/**
	 * Resolved singleton instances keyed by id.
	 *
	 * @var array<string, mixed>
	 */
	private array $instances = array();

	/**
	 * Resolve a service. Factories run once, then the result is cached.
	 *
	 * @param string $id Service id.
	 *
	 * @return mixed
	 * @throws Not_Found_Exception When the service is not registered.
	 */
	public function get( string $id ) {
		if ( ! $this->has( $id ) ) {
			throw new Not_Found_Exception( sprintf( 'Service not found: %s', $id ) );
		}

		if ( ! isset( $this->instances[ $id ] ) ) {
			$this->instances[ $id ] = $this->services[ $id ]( $this );
		}

		return $this->instances[ $id ];
	}

	/**
	 * Whether a service is registered.
	 *
	 * @param string $id Service id.
	 *
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->services[ $id ] );
	}

	/**
	 * Register a service factory (lazy).
	 *
	 * @param string   $id      Service id.
	 * @param callable $closure Factory receiving the container.
	 *
	 * @return void
	 */
	public function set( string $id, callable $closure ): void {
		$this->services[ $id ] = $closure;
	}
}

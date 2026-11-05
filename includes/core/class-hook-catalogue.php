<?php
/**
 * A module's hook tags, declared once as constants.
 *
 * Why this exists: hooks are the API other developers build on (R2.9), yet a
 * tag written as a string literal at each call site can drift, be misspelt,
 * or be fired without ever being documented. Private messages alone shipped
 * with two prefixes and no stability tags (ADR-0007 B9).
 *
 * A module subclasses this and declares every tag it fires as a constant:
 *
 *     final class Ticket_Hooks extends Hook_Catalogue {
 *         public const CREATED = 'hubu_pro/ticket/created';
 *     }
 *     Ticket_Hooks::fire( Ticket_Hooks::CREATED, $event );
 *
 * Third parties reference the same constants, so a rename is a compile-time
 * reference rather than a silent string mismatch. tags() lists every declared
 * tag, which is what the module's lock test compares with its README (R2.11).
 *
 * fire()/filter() are thin on purpose: they are do_action()/apply_filters()
 * with the tag taken from the catalogue, and add no runtime cost beyond that.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Core
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Hook_Catalogue class.
 */
abstract class Hook_Catalogue {

	/**
	 * Every hook tag the catalogue declares, keyed by constant name.
	 *
	 * A constant counts as a tag when its value is a string containing `/`,
	 * which every Hubu tag does (R3.5); other constants are left alone.
	 *
	 * @return array<string, string>
	 */
	public static function tags(): array {
		$tags = array();

		foreach ( ( new \ReflectionClass( static::class ) )->getConstants() as $name => $value ) {
			if ( is_string( $value ) && false !== strpos( $value, '/' ) ) {
				$tags[ $name ] = $value;
			}
		}

		return $tags;
	}

	/**
	 * Fire an action declared on this catalogue.
	 *
	 * @param string $tag     One of the catalogue's constants.
	 * @param mixed  ...$args Listener arguments.
	 * @return void
	 */
	public static function fire( string $tag, ...$args ): void {
		do_action( $tag, ...$args );
	}

	/**
	 * Apply a filter declared on this catalogue.
	 *
	 * @param string $tag     One of the catalogue's constants.
	 * @param mixed  $value   Value to filter.
	 * @param mixed  ...$args Extra listener arguments.
	 * @return mixed
	 */
	public static function filter( string $tag, $value, ...$args ) {
		return apply_filters( $tag, $value, ...$args );
	}
}

<?php
/**
 * Backward-compatible names for the classes Phase 4 renamed.
 *
 * Phase 4 moved this module onto the canonical R1.3 layout and renamed every
 * class to WPCS (`Login_Handler`, not `LoginHandler`). The old names are public
 * in the PHP sense — a site or a third-party plugin may reference any of them —
 * so they keep resolving for one minor version.
 *
 * WHY AN AUTOLOADER RATHER THAN A FILE FULL OF `class_alias()` CALLS.
 *
 * The precedent in this codebase is
 * `hubu-panel-pro/includes/core/exceptions/class-not-found-exception.php`, which
 * calls `class_alias()` at the bottom of the file that declares the canonical
 * class. That works there because the alias sits beside a class Composer's
 * classmap already knows, so loading one loads the other.
 *
 * It cannot work here. After the rename, `Hubu\Authentication\Services\ValidationService`
 * is in no classmap and no file — Composer only ever sees the new names — so
 * nothing would trigger the file that defines the alias. Registering the
 * aliases eagerly at boot would work, but `class_alias()` autoloads its target,
 * so declaring the fourteen below would load fourteen classes on every request
 * -- twenty-eight across both plugins -- to satisfy references almost nobody
 * has.
 *
 * An autoloader is the right shape: PHP asks for the old name, this callback
 * answers by aliasing it to the new one, and nothing is loaded until something
 * actually asks. Cost when unused is one array lookup per unresolved class.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Authentication\Compat
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Authentication\Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the pre-Phase-4 class names.
 */
final class Deprecated_Classes {

	/**
	 * The version these aliases are removed in.
	 *
	 * R2.9 requires a deprecation to name its removal version rather than
	 * leaving it open. Kept as a constant so the notice, the README and any
	 * test all read the same value.
	 */
	public const REMOVED_IN = '1.4.0';

	/**
	 * Old fully-qualified name => new fully-qualified name.
	 *
	 * Free's names only. Pro registers its own map from its own module, so
	 * neither plugin has to know the other's layout — which is the whole point
	 * of the SPI this refactor is building.
	 */
	private const MAP = array(
		// handlers/ + services/ -> application/
		'Hubu\\Authentication\\Handlers\\BaseHandler'     => 'Hubu\\Authentication\\Application\\Abstract_Auth_Handler',
		'Hubu\\Authentication\\Handlers\\LoginHandler'    => 'Hubu\\Authentication\\Application\\Login_Handler',
		'Hubu\\Authentication\\Handlers\\RegisterHandler' => 'Hubu\\Authentication\\Application\\Register_Handler',
		'Hubu\\Authentication\\Handlers\\ResetHandler'    => 'Hubu\\Authentication\\Application\\Reset_Handler',
		'Hubu\\Authentication\\Services\\ResponseService' => 'Hubu\\Authentication\\Application\\Response_Service',
		'Hubu\\Authentication\\Services\\UserLookupService' => 'Hubu\\Authentication\\Application\\User_Lookup_Service',
		'Hubu\\Authentication\\Services\\ValidationService' => 'Hubu\\Authentication\\Application\\Validation_Service',
		'Hubu\\Authentication\\Services\\RateLimiter'     => 'Hubu\\Authentication\\Application\\Rate_Limiter',

		// repositories/ -> infrastructure/ (implementation) + domain/ (contract)
		'Hubu\\Authentication\\Repositories\\UserRepository' => 'Hubu\\Authentication\\Infrastructure\\User_Repository',
		'Hubu\\Authentication\\Repositories\\UserRepositoryInterface' => 'Hubu\\Authentication\\Domain\\User_Repository_Interface',

		// dto/ -> domain/dto/
		'Hubu\\Authentication\\DTO\\LoginRequest'         => 'Hubu\\Authentication\\Domain\\Dto\\Login_Request',
		'Hubu\\Authentication\\DTO\\RegisterRequest'      => 'Hubu\\Authentication\\Domain\\Dto\\Register_Request',
		'Hubu\\Authentication\\DTO\\ResetRequest'         => 'Hubu\\Authentication\\Domain\\Dto\\Reset_Request',

		// rest/
		'Hubu\\Authentication\\Rest\\RestController'      => 'Hubu\\Authentication\\Rest\\Auth_Rest_Controller',
	);

	/**
	 * Register the resolver.
	 *
	 * Idempotent: calling it twice registers one autoloader. The module's
	 * composition root calls it, and so do the test bootstraps — the second is
	 * not a convenience, it is what makes the shim's behaviour asserted rather
	 * than assumed.
	 *
	 * @return void
	 */
	public static function register(): void {
		static $registered = false;

		if ( $registered ) {
			return;
		}

		$registered = true;

		spl_autoload_register( array( self::class, 'resolve' ) );
	}

	/**
	 * Alias one deprecated name onto its replacement.
	 *
	 * Registered as an autoloader, so PHP calls this only for a class nothing
	 * else could resolve. `class_alias()` autoloads its first argument, which
	 * is how the replacement gets loaded through Composer's classmap.
	 *
	 * @param string $class The class PHP is trying to load.
	 * @return void
	 */
	public static function resolve( string $class ): void {
		if ( ! isset( self::MAP[ $class ] ) ) {
			return;
		}

		self::warn( $class, self::MAP[ $class ] );

		class_alias( self::MAP[ $class ], $class );
	}

	/**
	 * The full map, for documentation and for the test that asserts every
	 * entry resolves.
	 *
	 * @return array<string, string>
	 */
	public static function map(): array {
		return self::MAP;
	}

	/**
	 * Tell whoever is using the old name what to use instead.
	 *
	 * `_doing_it_wrong()` is the WordPress-native channel: it surfaces as a
	 * PHP notice under `WP_DEBUG` and fires `doing_it_wrong_run`, which logging
	 * plugins already listen to. Guarded by `function_exists()` so the unit
	 * runner — which never boots WordPress — can load this class.
	 *
	 * @param string $old The deprecated name.
	 * @param string $new Its replacement.
	 * @return void
	 */
	private static function warn( string $old, string $new ): void {
		if ( ! function_exists( '_doing_it_wrong' ) ) {
			return;
		}

		_doing_it_wrong(
			esc_html( $old ),
			sprintf(
				/* translators: 1: deprecated class name, 2: replacement class name, 3: version it is removed in. */
				esc_html__( '%1$s was renamed to %2$s and will be removed in %3$s.', 'hubu-panel' ),
				esc_html( $old ),
				esc_html( $new ),
				esc_html( self::REMOVED_IN )
			),
			'1.2.0'
		);
	}
}

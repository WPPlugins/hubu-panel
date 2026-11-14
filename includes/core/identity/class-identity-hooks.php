<?php
/**
 * Identity verification hook catalogue — every tag the verification records
 * fire or apply.
 *
 * Public API (guide R2.9). Each tag has a row in this folder's README.md with
 * its arguments, `@since` and `@stability`.
 *
 * @since      1.2.0
 * @package    Hubu
 * @subpackage Hubu\Core\Identity
 * @author     Hubu <support@hubu.pro>
 */

declare( strict_types=1 );

namespace Hubu\Core\Identity;

use Hubu\Core\Hook_Catalogue;

defined( 'ABSPATH' ) || exit;

/**
 * Identity_Hooks class.
 */
final class Identity_Hooks extends Hook_Catalogue {

	/**
	 * Action. An identifier was marked verified.
	 * Args: `int $user_id, string $channel, string $source`.
	 */
	public const VERIFIED = 'hubu/identity/verified';

	/**
	 * Action. A verification record was removed: by hand, or because the
	 * identifier it proved has changed. Args: `int $user_id, string $channel,
	 * string $reason`.
	 */
	public const REVOKED = 'hubu/identity/revoked';

	/**
	 * Filter. Whether an identifier counts as verified, for a site with its
	 * own trust model. Args: `bool $verified, int $user_id, string $channel`.
	 */
	public const IS_VERIFIED = 'hubu/identity/is_verified';

	/**
	 * Filter. The capability the wp-admin verification controls (profile
	 * screen and Users-list bulk actions) require. Args: `string $capability`.
	 */
	public const MANAGE_CAPABILITY = 'hubu/identity/manage_capability';

	/**
	 * Filter. The gate that holds a changed email or phone until the new
	 * value is proven (`Identity_Change_Gate_Interface`). Args:
	 * `Identity_Change_Gate_Interface|null $gate`; null saves at once.
	 */
	public const CHANGE_GATE = 'hubu/identity/change_gate';
}

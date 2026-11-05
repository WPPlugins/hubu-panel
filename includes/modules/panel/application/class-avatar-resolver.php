<?php
/**
 * Avatar resolver.
 *
 * The single answer to "what image does this user get". Everything that renders
 * an avatar — the panel header, the dashboard, the account screen, and (when
 * the policy says so) the whole of WordPress — goes through here, so the
 * fallback chain is defined exactly once.
 *
 * Chain: uploaded image → Gravatar → admin default → fallback style.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Application;

use Hubu\Core\Identity\Email_Address;
use Hubu\Traits\Hooker;
use Hubu\Panel\Domain\Avatar_Repository_Interface;
use Hubu\Panel\Domain\Avatar_Storage_Interface;
use Hubu\Panel\Domain\Value_Objects\Avatar_Policy;
use Hubu\Panel\Domain\Value_Objects\Avatar_Source;
use WP_Comment;
use WP_Post;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Avatar_Resolver class.
 */
class Avatar_Resolver {

	use Hooker;

	/**
	 * Guards against re-entering our own `pre_get_avatar_data` filter when the
	 * chain falls through to WordPress's own avatar lookup.
	 *
	 * @var bool
	 */
	private bool $resolving = false;

	/**
	 * Resolved sources for this request, keyed by "{user_id}:{size}".
	 *
	 * @var array<string,Avatar_Source>
	 */
	private array $memo = [];

	/**
	 * Whether each user's stored files were found on disk this request.
	 *
	 * A page renders the same person at several display sizes (26px in the
	 * toolbar, 32px in a list, 96px on a card); each is a separate entry in
	 * `$memo`, so without this the existence check would stat the same files
	 * once per size.
	 *
	 * @var array<int,bool>
	 */
	private array $on_disk = [];

	/**
	 * Constructor.
	 *
	 * @param Avatar_Repository_Interface $repository Persistence.
	 * @param Avatar_Storage_Interface    $storage    Filesystem.
	 * @param Avatar_Policy               $policy     Active policy.
	 */
	public function __construct(
		private Avatar_Repository_Interface $repository,
		private Avatar_Storage_Interface $storage,
		private Avatar_Policy $policy
	) {
	}

	/**
	 * Hook into WordPress's avatar pipeline, if the policy allows it.
	 *
	 * @return void
	 */
	public function register(): void {
		if ( ! $this->policy->overrides_wp() ) {
			return;
		}

		add_filter( 'pre_get_avatar_data', [ $this, 'filter_avatar_data' ], 10, 2 );

		// Rendering a comment list otherwise costs one meta query per row.
		add_filter( 'the_comments', [ $this, 'prime_from_comments' ] );
	}

	/**
	 * Resolve one user's avatar.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Requested display size in pixels.
	 * @return Avatar_Source
	 */
	public function resolve( int $user_id, int $size = 96 ): Avatar_Source {
		$size = max( 1, $size );
		$key  = $user_id . ':' . $size;

		if ( isset( $this->memo[ $key ] ) ) {
			return $this->memo[ $key ];
		}

		$source = $this->build( $user_id, $size );

		/**
		 * Filter the fully resolved avatar for a user.
		 *
		 * @param Avatar_Source $source  Resolved source.
		 * @param int           $user_id User ID.
		 * @param int           $size    Requested size.
		 */
		$source = apply_filters( 'hubu/panel/avatar/resolved', $source, $user_id, $size );

		$this->memo[ $key ] = $source;

		return $source;
	}

	/**
	 * Convenience accessor for templates.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Requested display size in pixels.
	 * @return string
	 */
	public function url( int $user_id, int $size = 96 ): string {
		return $this->resolve( $user_id, $size )->url();
	}

	/**
	 * Short-circuit WordPress's avatar lookup with the Hubu chain.
	 *
	 * Returning `$args` untouched (no `url` key) lets WordPress carry on with
	 * its own Gravatar handling, which is exactly what we want when the policy
	 * permits Gravatar and the user has no upload.
	 *
	 * @param array $args         Avatar data arguments.
	 * @param mixed $id_or_email  User ID, email, WP_User, WP_Post or WP_Comment.
	 * @return array
	 */
	public function filter_avatar_data( $args, $id_or_email ) {
		if ( $this->resolving || ! is_array( $args ) ) {
			return $args;
		}

		$user_id = $this->user_id_from( $id_or_email );

		if ( ! $user_id ) {
			return $args;
		}

		$size   = isset( $args['size'] ) ? (int) $args['size'] : 96;
		$source = $this->resolve( $user_id, $size );

		// Nothing of ours applies — let WordPress do what it always does, rather
		// than short-circuiting the pipeline with core's own answer (which would
		// skip every other get_avatar_data filter on the site).
		//
		// An inline source counts as "nothing of ours" here even though we did
		// produce it. Core renders avatars with
		// `esc_url( $url ) . "' srcset='" . esc_url( $url2x ) . ' 2x'`, and
		// `esc_url()` drops any scheme outside `wp_allowed_protocols()` — which
		// has never included `data`. Handing it a data URI therefore yields
		// `src=''` and `srcset=' 2x'`, and the browser resolves that bare `2x`
		// against the current path and fetches it: a 404 on every page load.
		// Deferring costs core the generated badge, but gets it a URL it can
		// actually render; the panel's own templates draw the badge themselves
		// from `initials()` and `hue()`.
		if ( $source->defers_to_wordpress() || ! $source->is_renderable_url() ) {
			return $args;
		}

		$args['url']          = $source->url();
		$args['found_avatar'] = true;

		return $args;
	}

	/**
	 * Warm the meta cache for every author in a comment list.
	 *
	 * @param array $comments Comments about to be rendered.
	 * @return array Unmodified.
	 */
	public function prime_from_comments( $comments ) {
		if ( ! is_array( $comments ) ) {
			return $comments;
		}

		$this->repository->prime(
			array_map(
				static fn( $comment ): int => (int) ( $comment->user_id ?? 0 ),
				$comments
			)
		);

		return $comments;
	}

	/**
	 * Walk the fallback chain.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Requested display size.
	 * @return Avatar_Source
	 */
	private function build( int $user_id, int $size ): Avatar_Source {
		if ( ! $this->policy->is_enabled() ) {
			return new Avatar_Source( $this->wordpress_url( $user_id, $size ), $size, Avatar_Source::ORIGIN_WORDPRESS );
		}

		// 1. The user's own upload.
		$upload = $this->from_upload( $user_id, $size );

		if ( $upload ) {
			return $upload;
		}

		// 2. Gravatar. Pro supplies a locally mirrored URL through this filter;
		// without Pro the value stays empty and WordPress handles Gravatar
		// itself further down.
		if ( $this->policy->uses_gravatar() ) {
			/**
			 * Filter the Gravatar URL used for a user.
			 *
			 * @param string $url     Empty by default.
			 * @param int    $user_id User ID.
			 * @param int    $size    Requested size.
			 */
			$gravatar = (string) apply_filters( 'hubu/panel/avatar/gravatar_url', '', $user_id, $size );

			if ( '' !== $gravatar ) {
				return new Avatar_Source( $gravatar, $size, Avatar_Source::ORIGIN_GRAVATAR );
			}

			/**
			 * Whether this address is known to have no Gravatar at all.
			 *
			 * Distinguishes "we do not know yet" from "we asked and there is
			 * none". Only the latter may skip ahead: handing a known-absent
			 * address back to WordPress just produces a gravatar.com URL the
			 * browser then fetches, which is what the local mirror exists to
			 * avoid.
			 *
			 * @param bool $absent  False by default.
			 * @param int  $user_id User ID.
			 */
			if ( ! apply_filters( 'hubu/panel/avatar/gravatar_absent', false, $user_id ) ) {
				// Unknown — let WordPress handle Gravatar this time round.
				return new Avatar_Source( $this->wordpress_url( $user_id, $size ), $size, Avatar_Source::ORIGIN_WORDPRESS );
			}
		}

		// 3. The admin's default image.
		if ( '' !== $this->policy->default_image() ) {
			return new Avatar_Source( $this->policy->default_image(), $size, Avatar_Source::ORIGIN_DEFAULT );
		}

		// 4. A generated fallback. Pro renders initials locally; without Pro
		// this stays empty and WordPress's built-in style is used.
		/**
		 * Filter the generated fallback avatar URL.
		 *
		 * @param string $url     Empty by default.
		 * @param int    $user_id User ID.
		 * @param int    $size    Requested size.
		 * @param string $style   Configured fallback style.
		 */
		$fallback = (string) apply_filters(
			'hubu/panel/avatar/fallback_url',
			'',
			$user_id,
			$size,
			$this->policy->fallback_style()
		);

		if ( '' !== $fallback ) {
			/**
			 * Filter the parts a caller needs to draw the fallback itself.
			 *
			 * The generated fallback is an inline SVG data URI, and `esc_url()`
			 * strips the `data:` scheme, so a template cannot put it in an
			 * `<img src>`. Supplying the initials and hue alongside the URI
			 * lets it render the theme's own badge instead of a broken image.
			 *
			 * @param array $parts   Empty by default; `initials` and `hue`.
			 * @param int   $user_id User ID.
			 */
			$parts = apply_filters( 'hubu/panel/avatar/fallback_parts', [], $user_id );

			return new Avatar_Source(
				$fallback,
				$size,
				Avatar_Source::ORIGIN_FALLBACK,
				[],
				is_array( $parts ) ? $parts : []
			);
		}

		return new Avatar_Source( $this->wordpress_url( $user_id, $size ), $size, Avatar_Source::ORIGIN_WORDPRESS );
	}

	/**
	 * Build a source from a stored upload, or null when there is none.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Requested display size.
	 * @return Avatar_Source|null
	 */
	private function from_upload( int $user_id, int $size ): ?Avatar_Source {
		if ( ! $this->policy->allows_upload() ) {
			return null;
		}

		$avatar = $this->repository->find( $user_id );

		if ( ! $avatar ) {
			return null;
		}

		if ( ! isset( $this->on_disk[ $user_id ] ) ) {
			$this->on_disk[ $user_id ] = $this->storage->exists( $user_id, $avatar );
		}

		if ( ! $this->on_disk[ $user_id ] ) {
			return null;
		}

		$srcset = [];

		foreach ( $avatar->sizes() as $stored ) {
			$srcset[ $stored ] = $this->storage->url_for( $user_id, $avatar, $stored );
		}

		return new Avatar_Source(
			$this->storage->url_for( $user_id, $avatar, $size ),
			$size,
			Avatar_Source::ORIGIN_UPLOAD,
			$srcset
		);
	}

	/**
	 * WordPress's own answer, with our filter temporarily stood down so the
	 * call cannot recurse.
	 *
	 * @param int $user_id User ID.
	 * @param int $size    Requested display size.
	 * @return string
	 */
	private function wordpress_url( int $user_id, int $size ): string {
		$this->resolving = true;

		$url = get_avatar_url( $user_id, [ 'size' => $size ] );

		$this->resolving = false;

		return is_string( $url ) ? $url : '';
	}

	/**
	 * Resolve WordPress's polymorphic avatar subject into a user ID.
	 *
	 * @param mixed $id_or_email User ID, email, WP_User, WP_Post or WP_Comment.
	 * @return int Zero when the subject is not a registered user.
	 */
	private function user_id_from( $id_or_email ): int {
		if ( is_numeric( $id_or_email ) ) {
			return (int) $id_or_email;
		}

		if ( $id_or_email instanceof WP_User ) {
			return (int) $id_or_email->ID;
		}

		if ( $id_or_email instanceof WP_Post ) {
			return (int) $id_or_email->post_author;
		}

		if ( $id_or_email instanceof WP_Comment ) {
			return (int) ( $id_or_email->user_id ?? 0 );
		}

		// try_from() answers the is_string()/is_email() pair in one call, and
		// hands back the trimmed address to look up with.
		$email = Email_Address::try_from( $id_or_email );

		if ( null !== $email ) {
			$user = get_user_by( 'email', $email->value() );

			return $user ? (int) $user->ID : 0;
		}

		return 0;
	}
}

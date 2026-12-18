<?php
/**
 * Panel frontend presentation controller.
 *
 * Turns application data into rendered endpoint templates. It holds no business
 * rules and runs no queries of its own: the services answer "what", this class
 * only decides "which template, with which data".
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Panel\Application;

use Hubu\Helpers\Kses;
use Hubu\Panel\Avatar;
use Hubu\Panel\Domain\Dto\Endpoint;
use Hubu\Template_Loader;
use Hubu\Traits\Hooker;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend class.
 */
class Frontend {

	use Hooker;

	/**
	 * Theme-overridable loader for `views/endpoints/`.
	 *
	 * @var Template_Loader
	 */
	private Template_Loader $loader;

	/**
	 * Endpoint read side.
	 *
	 * @var Endpoint_Service
	 */
	private Endpoint_Service $endpoints;

	/**
	 * Account form field provider.
	 *
	 * @var Account_Form_Service
	 */
	private Account_Form_Service $account_form;

	/**
	 * @param Endpoint_Service     $endpoints    Endpoint read side.
	 * @param Account_Form_Service $account_form Account form field provider.
	 * @param Template_Loader|null $loader       Endpoint template loader.
	 */
	public function __construct(
		Endpoint_Service $endpoints,
		Account_Form_Service $account_form,
		?Template_Loader $loader = null
	) {
		$this->endpoints    = $endpoints;
		$this->account_form = $account_form;
		$this->loader       = $loader ?? new Template_Loader( 'endpoints', 'panel/views/endpoints' );
	}

	/**
	 * Render the dashboard endpoint.
	 *
	 * @return void
	 */
	public function dashboard_endpoint(): void {
		$account_url  = Panel_Helper::get_endpoint_url( 'account' );
		$security_url = Panel_Helper::get_endpoint_url( 'account', 'security' );

		$data = ( new Dashboard_Service() )->present( $account_url, $security_url );

		// The template renders nested parts through the same loader.
		$data['loader'] = $this->loader;

		$this->loader->set_template_data( $data, 'dashboard' )->get_template_part( 'dashboard' );
	}

	/**
	 * Render the account endpoint.
	 *
	 * @param string $value Sub-value from the URL, e.g. `security`.
	 *
	 * @return void
	 */
	public function account_endpoint( $value ): void {
		$user   = wp_get_current_user();
		$tabs   = [
			'account'  => [
				'slug'  => 'account',
				'title' => esc_html__( 'Account', 'hubu-panel' ),
				'icon'  => 'tabler-users',
			],
			'security' => [
				'slug'  => 'security',
				'title' => esc_html__( 'Security', 'hubu-panel' ),
				'icon'  => 'tabler-lock',
			],
		];
		$tabs   = $this->do_filter( 'panel/account_settings/tabs', $tabs );
		$avatar = Avatar::get();
		$policy = $avatar->policy();

		$data = [
			'tabs'          => $tabs,
			'current_tab'   => $value ?: array_key_first( $tabs ),
			'form'          => $this->account_form->fields(),
			'avatar'        => $avatar->resolver()->resolve( $user->ID, $policy->largest_size() ),
			// The upload UI is rendered from the policy so the copy can never
			// drift from what the server actually accepts.
			'avatar_upload' => [
				'enabled'    => $policy->allows_upload() && $policy->permits_roles( (array) $user->roles ),
				'max_bytes'  => min( $policy->max_bytes(), wp_max_upload_size() ),
				'formats'    => $policy->formats(),
				'mimes'      => $policy->allowed_mimes(),
				'extensions' => $policy->allowed_extensions(),
				'min_edge'   => $policy->min_dimension(),
				'has_upload' => $avatar->resolver()->resolve( $user->ID )->is_upload(),
			],
		];

		$this->loader->set_template_data( $data, 'account' )->get_template_part( 'account' );
	}

	/**
	 * Print an endpoint's admin-authored body.
	 *
	 * @return void
	 */
	public function print_endpoint_content(): void {
		// The endpoint's admin-authored body, run through the same pipeline as
		// post content (wpautop, shortcodes, oEmbed) inside
		// render_endpoint_content(), then through kses on the way out. The
		// allow-list is post HTML plus what that pipeline legitimately adds:
		// oEmbed iframes and shortcode form controls.
		echo wp_kses( $this->render_endpoint_content(), Kses::endpoint_content() );
	}

	/**
	 * The current endpoint's body, run through the content pipeline.
	 *
	 * @param Endpoint|null $endpoint Endpoint to render; defaults to the current one.
	 *
	 * @return string
	 */
	public function render_endpoint_content( ?Endpoint $endpoint = null ): string {
		global $wp_embed;

		$endpoint = $endpoint ?? $this->endpoints->find( Panel_Helper::current_endpoint_slug() );
		if ( null === $endpoint ) {
			return '';
		}

		$content = Kses::authored_endpoint_content( stripslashes( $this->endpoints->content_for_current_user( $endpoint ) ) );
		$row     = $endpoint->to_array();

		if ( $this->do_filter( 'panel/wpautop_content', true, $row ) ) {
			$content = wpautop( $content );
		}

		$content = $this->do_filter( 'panel/endpoint_content', $content, $row );

		return do_shortcode( $wp_embed->autoembed( $content ) );
	}
}

<?php
/**
 * The panel's part of WordPress' personal data export and erasure.
 *
 * Tools ▸ Export Personal Data and Erase Personal Data only cover what a
 * plugin declares, and Hubu declared nothing (security audit FP-11): the
 * phone number, the verification records, the uploaded profile picture and
 * the answers to custom account fields were missing from an export and
 * survived an erasure.
 *
 * Export lists all of them. Erasure removes the profile picture and the
 * custom answers. The phone number and the verification records are
 * retained, with a message, as WordPress keeps the email address: they are
 * how the account signs in, and deleting the account is how they go.
 *
 * @since      1.3.1
 * @package    Hubu
 * @subpackage Hubu\Panel\Application
 * @author     Hubu <support@hubu.pro>
 */

declare(strict_types=1);

namespace Hubu\Panel\Application;

use Hubu\Core\Identity\Identity_Verification;
use Hubu\Core\User_Meta_Keys;
use Hubu\Panel\Avatar;
use Hubu\Panel\Infrastructure\Avatar_Repository;

defined( 'ABSPATH' ) || exit;

/**
 * Personal_Data class.
 */
class Personal_Data {

	/**
	 * Exporter and eraser id, and the export group id.
	 */
	public const ID = 'hubu-panel';

	/**
	 * Account form, for the custom fields.
	 *
	 * @var Account_Form_Service
	 */
	private Account_Form_Service $form;

	/**
	 * Constructor.
	 *
	 * @param Account_Form_Service|null $form Account form; a new one by default.
	 */
	public function __construct( ?Account_Form_Service $form = null ) {
		$this->form = $form ?? new Account_Form_Service();
	}

	/**
	 * Declare the exporter and the eraser.
	 *
	 * @return void
	 */
	public function register(): void {
		add_filter( 'wp_privacy_personal_data_exporters', [ $this, 'add_exporter' ] );
		add_filter( 'wp_privacy_personal_data_erasers', [ $this, 'add_eraser' ] );
	}

	/**
	 * Filter callback: add the exporter.
	 *
	 * @param mixed $exporters Registered exporters.
	 * @return array
	 */
	public function add_exporter( $exporters ): array {
		$exporters             = is_array( $exporters ) ? $exporters : [];
		$exporters[ self::ID ] = [
			'exporter_friendly_name' => __( 'Hubu Panel', 'hubu-panel' ),
			'callback'               => [ $this, 'export' ],
		];

		return $exporters;
	}

	/**
	 * Filter callback: add the eraser.
	 *
	 * @param mixed $erasers Registered erasers.
	 * @return array
	 */
	public function add_eraser( $erasers ): array {
		$erasers             = is_array( $erasers ) ? $erasers : [];
		$erasers[ self::ID ] = [
			'eraser_friendly_name' => __( 'Hubu Panel', 'hubu-panel' ),
			'callback'             => [ $this, 'erase' ],
		];

		return $erasers;
	}

	/**
	 * Exporter callback: what the panel holds about the account with this email.
	 *
	 * @param string $email_address Requester's email address.
	 * @param int    $page          Page (one is enough).
	 * @return array{data: array, done: bool}
	 */
	public function export( $email_address, $page = 1 ): array {
		$user = get_user_by( 'email', (string) $email_address );

		if ( ! $user ) {
			return [
				'data' => [],
				'done' => true,
			];
		}

		$user_id = (int) $user->ID;
		$data    = [];

		$this->add( $data, __( 'Phone number', 'hubu-panel' ), (string) get_user_meta( $user_id, User_Meta_Keys::phone(), true ) );

		foreach ( $this->verification( $user_id ) as $channel => $record ) {
			if ( empty( $record['verified'] ) || empty( $record['at'] ) ) {
				continue;
			}

			$label = Identity_Verification::CHANNEL_PHONE === $channel
				? __( 'Phone number verified on', 'hubu-panel' )
				: __( 'Email address verified on', 'hubu-panel' );

			$this->add( $data, $label, $this->date( (int) $record['at'] ) );
		}

		$this->add( $data, __( 'Profile picture', 'hubu-panel' ), $this->avatar_url( $user_id ) );

		foreach ( $this->form->custom_fields() as $meta_key => $label ) {
			$value = get_user_meta( $user_id, $meta_key, true );
			$this->add( $data, $label, is_array( $value ) ? implode( ', ', array_map( 'strval', array_filter( $value, 'is_scalar' ) ) ) : (string) $value );
		}

		if ( [] === $data ) {
			return [
				'data' => [],
				'done' => true,
			];
		}

		return [
			'data' => [
				[
					'group_id'    => self::ID,
					'group_label' => __( 'Hubu Panel', 'hubu-panel' ),
					'item_id'     => self::ID . '-' . $user_id,
					'data'        => $data,
				],
			],
			'done' => true,
		];
	}

	/**
	 * Eraser callback: remove what the panel can remove without closing the
	 * account; keep and explain the rest.
	 *
	 * @param string $email_address Requester's email address.
	 * @param int    $page          Page (one is enough).
	 * @return array{items_removed: bool, items_retained: bool, messages: string[], done: bool}
	 */
	public function erase( $email_address, $page = 1 ): array {
		$outcome = [
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => [],
			'done'           => true,
		];

		$user = get_user_by( 'email', (string) $email_address );

		if ( ! $user ) {
			return $outcome;
		}

		$user_id = (int) $user->ID;

		if ( $this->forget_avatar( $user_id ) ) {
			$outcome['items_removed'] = true;
		}

		foreach ( array_keys( $this->form->custom_fields() ) as $meta_key ) {
			if ( '' !== $this->meta_text( $user_id, $meta_key ) && delete_user_meta( $user_id, $meta_key ) ) {
				$outcome['items_removed'] = true;
			}
		}

		if ( '' !== $this->meta_text( $user_id, User_Meta_Keys::phone() ) ) {
			$outcome['items_retained'] = true;
			$outcome['messages'][]     = __( 'The phone number was kept, with its verification record, because the account signs in with it. It is removed when the account is deleted.', 'hubu-panel' );
		}

		return $outcome;
	}

	/**
	 * Verification records, by channel.
	 *
	 * @param int $user_id Account.
	 * @return array<string, array>
	 */
	protected function verification( int $user_id ): array {
		$verification = function_exists( 'hubu' ) ? hubu()->identity_verification : null;

		return $verification instanceof Identity_Verification ? $verification->status( $user_id ) : [];
	}

	/**
	 * The uploaded profile picture's address, or '' when there is none.
	 *
	 * @param int $user_id Account.
	 * @return string
	 */
	protected function avatar_url( int $user_id ): string {
		if ( null === ( new Avatar_Repository() )->find( $user_id ) ) {
			return '';
		}

		return Avatar::url( $user_id, 192 );
	}

	/**
	 * Remove the uploaded profile picture.
	 *
	 * @param int $user_id Account.
	 * @return bool Whether there was one.
	 */
	protected function forget_avatar( int $user_id ): bool {
		if ( null === ( new Avatar_Repository() )->find( $user_id ) ) {
			return false;
		}

		Avatar::get()->forget( $user_id );

		return true;
	}

	/**
	 * Append one name/value pair when the value is not empty.
	 *
	 * @param array  $data  Pairs.
	 * @param string $name  Label.
	 * @param string $value Value.
	 * @return void
	 */
	private function add( array &$data, string $name, string $value ): void {
		if ( '' !== $value ) {
			$data[] = [
				'name'  => $name,
				'value' => $value,
			];
		}
	}

	/**
	 * A user meta value as text.
	 *
	 * @param int    $user_id  Account.
	 * @param string $meta_key Key.
	 * @return string
	 */
	private function meta_text( int $user_id, string $meta_key ): string {
		$value = get_user_meta( $user_id, $meta_key, true );

		return is_scalar( $value ) ? (string) $value : ( empty( $value ) ? '' : '1' );
	}

	/**
	 * A timestamp in the site's date format and timezone.
	 *
	 * @param int $timestamp Unix time.
	 * @return string
	 */
	private function date( int $timestamp ): string {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		return function_exists( 'wp_date' ) ? (string) wp_date( trim( $format ) ?: 'Y-m-d H:i', $timestamp ) : gmdate( 'Y-m-d H:i', $timestamp );
	}
}

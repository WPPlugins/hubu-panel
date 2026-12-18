<?php
/**
 * The Token generator.
 *
 * @since      1.0.0
 * @package    Hubu
 * @subpackage Hubu\Helpers
 * @author     Hubu <support@hubu.pro>
 */

namespace Hubu\Helpers;

defined( 'ABSPATH' ) || exit;

/**
 * Class Token
 */
class Token {

	/** @var string */
	protected $alphabet;

	/** @var int */
	protected $alphabetLength;


	/**
	 * @param string $alphabet
	 */
	public function __construct( $alphabet = '' ) {
		if ( '' !== $alphabet ) {
			$this->set_alphabet( $alphabet );
		} else {
			$this->set_alphabet(
				implode( range( 'a', 'z' ) )
				. implode( range( 'A', 'Z' ) )
				. implode( range( 0, 9 ) )
			);
		}
	}

	/**
	 * @param string $alphabet
	 */
	public function set_alphabet( $alphabet ) {
		$this->alphabet       = $alphabet;
		$this->alphabetLength = strlen( $alphabet );
	}

	/**
	 * @param int $length
	 * @return string
	 */
	public function generate( $length ) {
		$token = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$randomKey = $this->get_random_integer( 0, $this->alphabetLength );
			$token    .= $this->alphabet[ $randomKey ];
		}

		return $token;
	}

	/**
	 * @param int $min
	 * @param int $max
	 * @return int
	 */
	protected function get_random_integer( $min, $max ) {
		$range = ( $max - $min );

		if ( $range < 0 ) {
			// Not so random...
			return $min;
		}

		$log = log( $range, 2 );

		// Length in bytes.
		$bytes = (int) ( $log / 8 ) + 1;

		// Length in bits.
		$bits = (int) $log + 1;

		// Set all lower bits to 1.
		$filter = (int) ( 1 << $bits ) - 1;

		do {
			$rnd = hexdec( bin2hex( openssl_random_pseudo_bytes( $bytes ) ) );

			// Discard irrelevant bits.
			$rnd = $rnd & $filter;

		} while ( $rnd >= $range );

		return ( $min + $rnd );
	}
}

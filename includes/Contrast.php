<?php
/**
 * WCAG contrast ratio of two hex colours.
 *
 * @package RM\A11yToolkit
 */

namespace RM\A11yToolkit;

defined( 'ABSPATH' ) || exit;

/**
 * Contrast helper.
 */
final class Contrast {

	/**
	 * Contrast ratio (1 to 21); 21 when a colour cannot be read, so nothing is flagged.
	 *
	 * @param string $a Hex colour.
	 * @param string $b Hex colour.
	 */
	public static function ratio( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		if ( null === $la || null === $lb ) {
			return 21.0;
		}
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Relative luminance of a hex colour.
	 *
	 * @param string $hex Colour.
	 */
	private static function luminance( string $hex ): ?float {
		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/i', trim( $hex ), $m ) ) {
			return null;
		}
		$h = 3 === strlen( $m[1] ) ? preg_replace( '/(.)/', '$1$1', $m[1] ) : $m[1];
		$c = array();
		foreach ( array( 0, 2, 4 ) as $i ) {
			$v   = hexdec( substr( $h, $i, 2 ) ) / 255;
			$c[] = $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
		}
		return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
	}
}

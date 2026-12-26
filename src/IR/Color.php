<?php
/**
 * CSS color helpers for IR values (hex and rgb()/rgba() colors).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\IR;

defined( 'ABSPATH' ) || exit;

/**
 * Parses hex and rgb()/rgba() colors; other values (variables, names) are not parsed.
 */
final class Color {

	/**
	 * Red, green, blue (0–255) and alpha (0–1) of a color, or null.
	 *
	 * @param string $color CSS color.
	 * @return array{0: float, 1: float, 2: float, 3: float}|null
	 */
	public static function channels( string $color ): ?array {
		$color  = strtolower( trim( $color ) );
		$is_hex = (bool) preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/', $color, $hex );
		$is_rgb = (bool) preg_match( '/^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+%?)\s*)?\)$/', $color, $rgb );
		if ( $is_hex ) {
			$digits = $hex[1];
			if ( strlen( $digits ) <= 4 ) {
				$digits = implode( '', array_map( static fn( string $digit ): string => $digit . $digit, str_split( $digits ) ) );
			}
			$values = array_map( static fn( string $pair ): float => (float) hexdec( $pair ), str_split( $digits, 2 ) );
			return array( $values[0], $values[1], $values[2], isset( $values[3] ) ? $values[3] / 255 : 1.0 );
		}
		if ( $is_rgb ) {
			$alpha    = $rgb[4] ?? '';
			$is_share = str_ends_with( $alpha, '%' );
			$alpha    = '' === $alpha ? 1.0 : (float) rtrim( $alpha, '%' ) / ( $is_share ? 100 : 1 );
			return array( (float) $rgb[1], (float) $rgb[2], (float) $rgb[3], max( 0.0, min( 1.0, $alpha ) ) );
		}
		return null;
	}

	/**
	 * Opaque hex form of a parsed color.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $channels Channels.
	 */
	public static function hex( array $channels ): string {
		return sprintf( '#%02x%02x%02x', (int) round( $channels[0] ), (int) round( $channels[1] ), (int) round( $channels[2] ) );
	}

	/**
	 * Hex form of a parsed color, with its transparency if it has one.
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $channels Channels.
	 */
	public static function hex_alpha( array $channels ): string {
		$is_opaque = $channels[3] >= 1.0;
		return self::hex( $channels ) . ( $is_opaque ? '' : sprintf( '%02x', (int) round( $channels[3] * 255 ) ) );
	}

	/**
	 * Whether a color is dark (relative luminance below one half, as the
	 * cover block decides it).
	 *
	 * @param array{0: float, 1: float, 2: float, 3: float} $channels Channels.
	 */
	public static function is_dark( array $channels ): bool {
		$luminance = ( 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2] ) / 255;
		return $luminance < 0.5;
	}
}

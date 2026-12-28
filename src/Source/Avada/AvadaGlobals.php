<?php
/**
 * Resolves Avada global references: palette colors (var(--awb-colorN)) and
 * typography sets (var(--awb-typographyN-font-size), …).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Global value resolver backed by fusion_options (color_palette, typography_sets).
 * Unresolvable variables stay as written; the style mapper drops them later.
 */
final class AvadaGlobals {

	/**
	 * CSS variable suffix → typography set key.
	 */
	private const TYPOGRAPHY_FIELDS = array(
		'font-family'    => 'font-family',
		'font-size'      => 'font-size',
		'line-height'    => 'line-height',
		'letter-spacing' => 'letter-spacing',
		'text-transform' => 'text-transform',
	);

	/**
	 * Palette slug → color.
	 *
	 * @var array<string, string>
	 */
	private array $palette = array();

	/**
	 * Typography set slug → values.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $typography = array();

	/**
	 * Global options this plugin reads (column widths per viewport, breakpoints, icon defaults).
	 *
	 * @var array<string, string>
	 */
	private array $layout = array();

	/**
	 * Loads palette and typography sets.
	 *
	 * @param array<string, mixed>|null $options fusion_options; read from the database when null.
	 */
	public function __construct( ?array $options = null ) {
		$options = $options ?? (array) get_option( 'fusion_options', array() );
		foreach ( (array) ( $options['color_palette'] ?? array() ) as $slug => $entry ) {
			$color = is_array( $entry ) ? (string) ( $entry['color'] ?? '' ) : '';
			if ( '' !== $color ) {
				$this->palette[ (string) $slug ] = $color;
			}
		}
		foreach ( array( 'col_width_medium', 'col_width_small', 'visibility_small', 'visibility_medium', 'icon_color', 'icon_size' ) as $key ) {
			$value = $options[ $key ] ?? '';
			if ( is_scalar( $value ) && '' !== (string) $value ) {
				$this->layout[ $key ] = (string) $value;
			}
		}
		foreach ( (array) ( $options['typography_sets'] ?? array() ) as $slug => $set ) {
			if ( is_array( $set ) ) {
				$this->typography[ (string) $slug ] = array_map( 'strval', array_filter( $set, 'is_scalar' ) );
			}
		}
	}

	/**
	 * Default column width on tablet ('medium') or phone ('small'): a fraction
	 * such as 1_1, or inherit_from_large. Avada's default is 1_1 (full width).
	 *
	 * @param string $size medium or small.
	 */
	public function column_width( string $size ): string {
		return $this->layout[ 'col_width_' . $size ] ?? '1_1';
	}

	/**
	 * Default icon color (resolved) and size in px.
	 *
	 * @return array{color: string, size: int}
	 */
	public function icon_defaults(): array {
		return array(
			'color' => $this->resolve( $this->layout['icon_color'] ?? '' ),
			'size'  => (int) ( $this->layout['icon_size'] ?? 32 ),
		);
	}

	/**
	 * Avada's breakpoints in px: mobile (visibility_small) and tablet (visibility_medium).
	 *
	 * @return array{mobile: int, tablet: int}
	 */
	public function breakpoints(): array {
		return array(
			'mobile' => (int) ( $this->layout['visibility_small'] ?? 640 ),
			'tablet' => (int) ( $this->layout['visibility_medium'] ?? 1024 ),
		);
	}

	/**
	 * Avada's global CSS variables: palette colors (--awb-colorN) and the
	 * typography sets' fields (--awb-typographyN-font-family, …).
	 *
	 * @return array<string, string>
	 */
	public function variables(): array {
		$variables = array();
		foreach ( $this->palette as $slug => $color ) {
			$variables[ '--awb-' . $slug ] = $color;
		}
		foreach ( $this->typography as $slug => $set ) {
			foreach ( self::TYPOGRAPHY_FIELDS as $suffix => $key ) {
				$value = (string) ( $set[ $key ] ?? '' );
				if ( '' !== $value ) {
					$variables[ '--awb-' . $slug . '-' . $suffix ] = $value;
				}
			}
		}
		return $variables;
	}

	/**
	 * Resolves a value. Anything that is not a plain global reference is returned as is.
	 *
	 * @param string $value Attribute value.
	 */
	public function resolve( string $value ): string {
		$value  = trim( $value );
		$is_var = preg_match( '/^var\(\s*--awb-([a-z0-9_]+?)(?:-([a-z-]+))?\s*\)$/', $value, $var );
		if ( $is_var ) {
			return $this->variable( $var[1], $var[2] ?? '' ) ?? $value;
		}
		$is_plain_hsla = preg_match( '/^hsla\(\s*var\(--awb-([a-z0-9_]+)-h\)\s*,\s*var\(--awb-\1-s\)\s*,\s*var\(--awb-\1-l\)\s*,\s*var\(--awb-\1-a\)\s*\)$/', $value, $hsla );
		if ( $is_plain_hsla ) {
			return $this->palette[ $hsla[1] ] ?? $value;
		}
		$is_hsla = str_starts_with( $value, 'hsla(' ) && str_contains( $value, 'var(--awb-' );
		if ( $is_hsla ) {
			return $this->adjusted_color( $value ) ?? $value;
		}
		return $value;
	}

	/**
	 * A palette color with Avada's adjustments: hsla() whose parts are the
	 * color's -h/-s/-l/-a variables, each optionally shifted by calc()
	 * (e.g. calc(var(--awb-color8-a) - 83%)). Null when it cannot be computed.
	 *
	 * @param string $value hsla() value.
	 */
	private function adjusted_color( string $value ): ?string {
		$inner = substr( $value, 5, -1 );
		$parts = array_map( 'trim', explode( ',', (string) preg_replace( '/\s+/', ' ', $inner ) ) );
		if ( 4 !== count( $parts ) ) {
			return null;
		}
		$channels = array();
		foreach ( $parts as $index => $part ) {
			$channel = $this->channel( $part, 'hsla'[ $index ] );
			if ( null === $channel ) {
				return null;
			}
			$channels[] = $channel;
		}
		[ $hue, $saturation, $lightness, $alpha ] = $channels;
		[ $red, $green, $blue ]                   = self::hsl_to_rgb( $hue, $saturation, $lightness );
		$alpha                                    = max( 0.0, min( 100.0, $alpha ) ) / 100;
		if ( $alpha >= 1.0 ) {
			return sprintf( '#%02x%02x%02x', $red, $green, $blue );
		}
		return sprintf( 'rgba(%d,%d,%d,%s)', $red, $green, $blue, rtrim( rtrim( number_format( $alpha, 2, '.', '' ), '0' ), '.' ) );
	}

	/**
	 * One hsla() channel: var(--awb-colorN-x), optionally in calc() with an
	 * offset. Hue in degrees, the others in percent (alpha 0–100).
	 *
	 * @param string $part    Channel expression.
	 * @param string $channel h, s, l or a.
	 */
	private function channel( string $part, string $channel ): ?float {
		$pattern = '/^(?:calc\(\s*)?var\(\s*--awb-([a-z0-9_]+)-' . $channel . '\s*\)\s*(?:([+-])\s*([\d.]+)\s*%?\s*)?\)?$/';
		if ( ! preg_match( $pattern, $part, $found ) ) {
			return null;
		}
		$base = self::to_hsla( $this->palette[ $found[1] ] ?? '' );
		if ( null === $base ) {
			return null;
		}
		$value  = $base[ array_search( $channel, array( 'h', 's', 'l', 'a' ), true ) ];
		$offset = isset( $found[3] ) && '' !== $found[3] ? (float) $found[3] : 0.0;
		$value += '-' === ( $found[2] ?? '' ) ? -$offset : $offset;
		return 'h' === $channel ? $value : max( 0.0, min( 100.0, $value ) );
	}

	/**
	 * Hue (degrees), saturation, lightness and alpha (percent) of a hex or
	 * rgb()/rgba() color.
	 *
	 * @param string $color Color.
	 * @return array{0: float, 1: float, 2: float, 3: float}|null
	 */
	private static function to_hsla( string $color ): ?array {
		$color = strtolower( trim( $color ) );
		$alpha = 1.0;
		if ( preg_match( '/^#([0-9a-f]{3,8})$/', $color, $hex ) ) {
			$digits = $hex[1];
			if ( 3 === strlen( $digits ) || 4 === strlen( $digits ) ) {
				$digits = implode( '', array_map( static fn( string $digit ): string => $digit . $digit, str_split( $digits ) ) );
			}
			$rgb = array_map( 'hexdec', str_split( substr( $digits, 0, 6 ), 2 ) );
			if ( 8 === strlen( $digits ) ) {
				$alpha = hexdec( substr( $digits, 6, 2 ) ) / 255;
			}
		} elseif ( preg_match( '/^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/', $color, $rgba ) ) {
			$rgb   = array( (float) $rgba[1], (float) $rgba[2], (float) $rgba[3] );
			$alpha = isset( $rgba[4] ) ? (float) $rgba[4] : 1.0;
		} else {
			return null;
		}
		[ $red, $green, $blue ] = array_map( static fn( $channel ): float => (float) $channel / 255, $rgb );
		$max                    = max( $red, $green, $blue );
		$min                    = min( $red, $green, $blue );
		$lightness              = ( $max + $min ) / 2;
		$delta                  = $max - $min;
		$hue                    = 0.0;
		$saturation             = 0.0;
		if ( $delta > 0 ) {
			$saturation = $delta / ( 1 - abs( 2 * $lightness - 1 ) );
			$hue        = match ( $max ) {
				$red    => 60 * fmod( ( $green - $blue ) / $delta, 6 ),
				$green  => 60 * ( ( $blue - $red ) / $delta + 2 ),
				default => 60 * ( ( $red - $green ) / $delta + 4 ),
			};
		}
		$hue = $hue < 0 ? $hue + 360 : $hue;
		return array( $hue, $saturation * 100, $lightness * 100, $alpha * 100 );
	}

	/**
	 * RGB (0–255) of a hue (degrees), saturation and lightness (percent).
	 *
	 * @param float $hue        Hue.
	 * @param float $saturation Saturation.
	 * @param float $lightness  Lightness.
	 * @return array{0: int, 1: int, 2: int}
	 */
	private static function hsl_to_rgb( float $hue, float $saturation, float $lightness ): array {
		$saturation /= 100;
		$lightness  /= 100;
		$chroma      = ( 1 - abs( 2 * $lightness - 1 ) ) * $saturation;
		$hue         = fmod( fmod( $hue, 360 ) + 360, 360 ) / 60;
		$second      = $chroma * ( 1 - abs( fmod( $hue, 2 ) - 1 ) );
		$rgb         = match ( (int) floor( $hue ) ) {
			0       => array( $chroma, $second, 0.0 ),
			1       => array( $second, $chroma, 0.0 ),
			2       => array( 0.0, $chroma, $second ),
			3       => array( 0.0, $second, $chroma ),
			4       => array( $second, 0.0, $chroma ),
			default => array( $chroma, 0.0, $second ),
		};
		$match = $lightness - $chroma / 2;
		return array_map( static fn( float $channel ): int => (int) round( ( $channel + $match ) * 255 ), $rgb );
	}

	/**
	 * Value of one global variable, or null.
	 *
	 * @param string $slug  colorN, typographyN, custom_typography_N.
	 * @param string $field Suffix after the slug ('' for the color / font weight).
	 */
	private function variable( string $slug, string $field ): ?string {
		// Palette slugs: color1–color8 and the user's own (custom_color_2, …).
		$is_color = str_starts_with( $slug, 'color' ) || isset( $this->palette[ $slug ] );
		if ( $is_color ) {
			return '' === $field ? ( $this->palette[ $slug ] ?? null ) : null;
		}
		$set = $this->typography[ $slug ] ?? null;
		if ( null === $set ) {
			return null;
		}
		if ( '' === $field ) {
			$weight = (string) preg_replace( '/[^0-9]/', '', $set['variant'] ?? '' );
			return '' !== $weight ? $weight : null;
		}
		$key   = self::TYPOGRAPHY_FIELDS[ $field ] ?? null;
		$found = null !== $key ? trim( $set[ $key ] ?? '' ) : '';
		return '' !== $found ? $found : null;
	}
}

<?php
/**
 * Font Awesome icons → inline SVG from the SVG font a builder ships.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Builders show Font Awesome icons with their own copy of the icon font,
 * which goes with the builder. The glyphs of the SVG font files
 * (fa-solid-900.svg, …) become inline SVG, so the icons show without it.
 */
final class FontAwesomeFont {

	/**
	 * Parsed fonts by style (null until read).
	 *
	 * @var array<string, array{units: int, ascent: float, glyphs: array<string, array{width: int, d: string}>}>
	 */
	private array $fonts = array();

	/**
	 * Creates the resolver.
	 *
	 * @param array<string, string> $files SVG font file per style (solid, regular, brands).
	 */
	public function __construct( private readonly array $files ) {}

	/**
	 * Inline SVG for Font Awesome classes ('fa-phone-alt fas', 'fab fa-instagram'), '' when unknown.
	 *
	 * @param string $classes Icon classes.
	 */
	public function svg( string $classes ): string {
		$tokens = preg_split( '/\s+/', strtolower( trim( $classes ) ) );
		$tokens = false === $tokens ? array() : $tokens;
		$style  = 'solid';
		$name   = '';
		foreach ( $tokens as $token ) {
			$is_brands  = in_array( $token, array( 'fab', 'fa-brands' ), true );
			$is_regular = in_array( $token, array( 'far', 'fa-regular' ), true );
			$is_style   = in_array( $token, array( 'fa', 'fas', 'fa-solid' ), true ) || $is_brands || $is_regular;
			if ( $is_brands ) {
				$style = 'brands';
			}
			if ( $is_regular ) {
				$style = 'regular';
			}
			$is_name = ! $is_style && str_starts_with( $token, 'fa-' ) && '' === $name;
			if ( $is_name ) {
				$name = substr( $token, 3 );
			}
		}
		$font  = '' !== $name ? $this->font( $style ) : null;
		$glyph = null !== $font ? ( $font['glyphs'][ $name ] ?? null ) : null;
		if ( null === $glyph ) {
			return '';
		}
		// Font glyphs point up from the baseline; SVG points down from the top.
		return sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %2$d" aria-hidden="true" focusable="false"><path transform="matrix(1 0 0 -1 0 %3$s)" d="%4$s"></path></svg>',
			$glyph['width'],
			$font['units'],
			self::number( $font['ascent'] ),
			$glyph['d']
		);
	}

	/**
	 * Parsed font of a style, or null.
	 *
	 * @param string $style Style.
	 * @return array{units: int, ascent: float, glyphs: array<string, array{width: int, d: string}>}|null
	 */
	private function font( string $style ): ?array {
		if ( isset( $this->fonts[ $style ] ) ) {
			return $this->fonts[ $style ];
		}
		$file = $this->files[ $style ] ?? '';
		$svg  = '' !== $file && is_readable( $file ) ? (string) file_get_contents( $file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local font file.
		$font = '' !== $svg ? self::parse( $svg ) : null;
		if ( null !== $font ) {
			$this->fonts[ $style ] = $font;
		}
		return $font;
	}

	/**
	 * Parses an SVG font: units per em, ascent and glyphs by name (only well-formed path data).
	 *
	 * @param string $svg SVG font.
	 * @return array{units: int, ascent: float, glyphs: array<string, array{width: int, d: string}>}|null
	 */
	public static function parse( string $svg ): ?array {
		$has_font = (bool) preg_match( '/<font\b[^>]*\bhoriz-adv-x="(\d+)"/', $svg, $font );
		$has_face = (bool) preg_match( '/<font-face\b[^>]*\bunits-per-em="(\d+)"[^>]*\bascent="(-?[\d.]+)"/s', $svg, $face );
		if ( ! $has_font || ! $has_face ) {
			return null;
		}
		$glyphs = array();
		preg_match_all( '/<glyph\b([^>]*?)\/?>/s', $svg, $found );
		foreach ( $found[1] as $attributes ) {
			$has_name  = (bool) preg_match( '/\bglyph-name="([a-z0-9-]+)"/', $attributes, $name );
			$has_path  = (bool) preg_match( '/\bd="([MmLlHhVvCcSsQqTtAaZz0-9eE.,\s+-]+)"/', $attributes, $path );
			$has_width = (bool) preg_match( '/\bhoriz-adv-x="(\d+)"/', $attributes, $width );
			if ( $has_name && $has_path ) {
				$glyphs[ $name[1] ] = array(
					'width' => $has_width ? (int) $width[1] : (int) $font[1],
					'd'     => trim( (string) preg_replace( '/\s+/', ' ', $path[1] ) ),
				);
			}
		}
		return array(
			'units'  => (int) $face[1],
			'ascent' => (float) $face[2],
			'glyphs' => $glyphs,
		);
	}

	/**
	 * Number without trailing zeros.
	 *
	 * @param float $value Value.
	 */
	private static function number( float $value ): string {
		return rtrim( rtrim( number_format( $value, 3, '.', '' ), '0' ), '.' );
	}
}

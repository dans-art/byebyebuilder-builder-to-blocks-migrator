<?php
/**
 * Fonts of an Avada site (D42, D93).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Fonts;

defined( 'ABSPATH' ) || exit;

/**
 * Finds used fonts in the Global Options and the shortcodes, and the font
 * files Avada keeps on the site.
 */
final class AvadaFonts {

	/**
	 * Adds every font of the Global Options (typography options and sets).
	 *
	 * @param array<mixed> $options Options.
	 * @param FontUsage    $usage   Collection (extended).
	 */
	public static function collect_options( array $options, FontUsage $usage ): void {
		$family = $options['font-family'] ?? null;
		if ( is_string( $family ) ) {
			$variant = $options['variant'] ?? $options['font-weight'] ?? '';
			$style   = $options['font-style'] ?? '';
			$usage->add( $family, is_scalar( $variant ) ? (string) $variant : '', is_scalar( $style ) ? (string) $style : '' );
			return;
		}
		foreach ( $options as $value ) {
			if ( is_array( $value ) ) {
				self::collect_options( $value, $usage );
			}
		}
	}

	/**
	 * Adds every font named in content: shortcode attributes
	 * (fusion_font_family_x with fusion_font_variant_x) and text styled in the
	 * editor (data-fusion-google-font).
	 *
	 * @param string    $content Post content.
	 * @param FontUsage $usage   Collection (extended).
	 */
	public static function collect_content( string $content, FontUsage $usage ): void {
		preg_match_all( '/\[[a-z_]+\s[^\]]*\bfusion_font_(?:family|variant)_[^\]]*\]/', $content, $tags );
		foreach ( $tags[0] as $tag ) {
			preg_match_all( '/\bfusion_font_(family|variant)_([a-z0-9_]+)="([^"]*)"/', $tag, $attributes, PREG_SET_ORDER );
			$fonts = array();
			foreach ( $attributes as $attribute ) {
				$fonts[ $attribute[2] ][ $attribute[1] ] = $attribute[3];
			}
			foreach ( $fonts as $font ) {
				$usage->add( $font['family'] ?? '', $font['variant'] ?? '' );
			}
		}
		preg_match_all( '/data-fusion-google-font="([^"]+)"(?:\s+data-fusion-google-variant="([^"]*)")?/', $content, $spans, PREG_SET_ORDER );
		foreach ( $spans as $span ) {
			$usage->add( $span[1], $span[2] ?? '' );
		}
	}

	/**
	 * Fonts stored on the site: custom fonts and locally hosted Google Fonts.
	 *
	 * @param array<string, mixed> $options fusion_options.
	 * @return array<string, array<int, array{weight: string, style: string, file: string, range: string}>>
	 */
	public static function local( array $options ): array {
		$uploads = wp_get_upload_dir()['basedir'];
		$sheets  = LocalFonts::sheets( $uploads . '/fusion-styles/*.css', 'fusion-gfonts' );
		return self::custom( (array) ( $options['custom_fonts'] ?? array() ) ) + LocalFonts::from_css( $sheets, $uploads . '/fusion-gfonts' );
	}

	/**
	 * Custom fonts uploaded in the Global Options (lists per field).
	 *
	 * @param array<string, mixed> $option custom_fonts.
	 * @return array<string, array<int, array{weight: string, style: string, file: string, range: string}>>
	 */
	private static function custom( array $option ): array {
		$fonts = array();
		foreach ( (array) ( $option['name'] ?? array() ) as $index => $name ) {
			$files = array_filter( array_map( static fn( string $type ): string => LocalFonts::upload_path( $option[ $type ][ $index ] ?? null ), LocalFonts::TYPES ) );
			if ( '' === (string) $name || array() === $files ) {
				continue;
			}
			$weight = (string) ( $option['font_weight'][ $index ] ?? '' );
			$style  = (string) ( $option['font_style'][ $index ] ?? '' );

			$fonts[ strtolower( (string) $name ) ][] = array(
				'weight' => '' !== $weight ? $weight : '400',
				'style'  => '' !== $style ? $style : 'normal',
				'file'   => (string) reset( $files ),
				'range'  => '',
			);
		}
		return $fonts;
	}
}

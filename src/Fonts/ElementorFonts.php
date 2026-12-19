<?php
/**
 * Fonts of an Elementor site (D42, D93).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Fonts;

defined( 'ABSPATH' ) || exit;

/**
 * Finds used fonts in the kit and the element data, and the font files
 * Elementor keeps on the site.
 */
final class ElementorFonts {

	/**
	 * Adds every font named in a settings tree: controls (*_font_family with
	 * its *_font_weight and *_font_style), atomic styles (font-family props)
	 * and global font variables.
	 *
	 * @param array<mixed> $data  Settings, elements or kit data.
	 * @param FontUsage    $usage Collection (extended).
	 */
	public static function collect( array $data, FontUsage $usage ): void {
		$is_variable = 'global-font-variable' === ( $data['type'] ?? '' );
		if ( $is_variable ) {
			$usage->add( self::text( $data['value'] ?? '' ) );
		}
		foreach ( $data as $key => $value ) {
			$key       = (string) $key;
			$is_family = str_ends_with( $key, 'font_family' ) || 'font-family' === $key;
			$is_weight = str_ends_with( $key, 'font_weight' ) || 'font-weight' === $key;
			if ( $is_family ) {
				$separator = substr( $key, -7, 1 );
				$prefix    = substr( $key, 0, -6 );
				$has_style = in_array( $separator, array( '_', '-' ), true );
				$weight    = $has_style ? self::text( $data[ $prefix . 'weight' ] ?? '' ) : '';
				$style     = $has_style ? self::text( $data[ $prefix . 'style' ] ?? '' ) : '';
				$usage->add( self::text( $value ), $weight, $style );
				continue;
			}
			if ( $is_weight ) {
				$family = self::text( $data[ substr( $key, 0, -6 ) . 'family' ] ?? '' );
				if ( '' === $family ) {
					$usage->add( '', self::text( $value ) );
				}
				continue;
			}
			if ( is_array( $value ) ) {
				self::collect( $value, $usage );
			}
		}
	}

	/**
	 * Fonts stored on the site: custom fonts (Elementor Pro) and locally
	 * hosted Google Fonts.
	 *
	 * @return array<string, array<int, array{weight: string, style: string, file: string, range: string}>>
	 */
	public static function local(): array {
		$dir    = wp_get_upload_dir()['basedir'] . '/elementor/google-fonts';
		$google = LocalFonts::from_css( LocalFonts::sheets( $dir . '/css/*.css', '@font-face' ), $dir . '/fonts' );
		return self::custom() + $google;
	}

	/**
	 * Custom fonts uploaded in Elementor Pro.
	 *
	 * @return array<string, array<int, array{weight: string, style: string, file: string, range: string}>>
	 */
	private static function custom(): array {
		$fonts = array();
		$posts = get_posts(
			array(
				'post_type'   => 'elementor_font',
				'post_status' => 'publish',
				'numberposts' => 200, // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_numberposts -- Custom fonts, a short list.
			)
		);
		foreach ( $posts as $post ) {
			foreach ( (array) get_post_meta( $post->ID, 'elementor_font_files', true ) as $variant ) {
				$files = is_array( $variant ) ? array_filter( array_map( static fn( string $type ): string => LocalFonts::upload_path( $variant[ $type ] ?? null ), LocalFonts::TYPES ) ) : array();
				if ( array() === $files ) {
					continue;
				}
				$fonts[ strtolower( $post->post_title ) ][] = array(
					'weight' => (string) ( $variant['font_weight'] ?? '400' ),
					'style'  => (string) ( $variant['font_style'] ?? 'normal' ),
					'file'   => (string) reset( $files ),
					'range'  => '',
				);
			}
		}
		return $fonts;
	}

	/**
	 * Text of a setting: a plain value or an atomic prop ({$$type, value}).
	 *
	 * @param mixed $value Setting.
	 */
	private static function text( mixed $value ): string {
		if ( is_array( $value ) ) {
			return self::text( $value['value'] ?? '' );
		}
		return is_scalar( $value ) ? (string) $value : '';
	}
}

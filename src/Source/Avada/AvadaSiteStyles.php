<?php
/**
 * Avada global options → site styles (D85).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Source\SiteStyles;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Avada's Global Options: content background, body typography and
 * color, link colors, heading typography and the default button (gradient,
 * accent color, border, radius, padding, typography). Palette and
 * typography-set references are resolved.
 */
final class AvadaSiteStyles {

	/**
	 * Typography option field → property.
	 */
	private const TYPOGRAPHY = array(
		'font-family'    => 'typography.fontFamily',
		'font-size'      => 'typography.fontSize',
		'font-weight'    => 'typography.fontWeight',
		'font-style'     => 'typography.fontStyle',
		'line-height'    => 'typography.lineHeight',
		'letter-spacing' => 'typography.letterSpacing',
		'text-transform' => 'typography.textTransform',
	);

	/**
	 * Site styles from fusion_options.
	 *
	 * @param array<string, mixed> $options fusion_options.
	 * @param AvadaGlobals         $globals Palette / typography resolver.
	 * @return array<string, array<string, string>>
	 */
	public static function from_options( array $options, AvadaGlobals $globals ): array {
		$value      = static fn( string $key ): string => self::resolved( $options[ $key ] ?? '', $globals );
		$styles     = array(
			'body'         => array( 'color.background' => $value( 'content_bg_color' ) )
				+ self::typography( $options['body_typography'] ?? null, $globals ),
			'link'         => array( 'color.text' => $value( 'link_color' ) ),
			'link:hover'   => array( 'color.text' => $value( 'link_hover_color' ) ),
			'button'       => self::button( $options, $globals, '' ),
			'button:hover' => self::button( $options, $globals, '_hover' ),
		);
		$underlines = in_array( strtolower( $value( 'link_decoration' ) ), array( '1', 'yes', 'on' ), true );
		foreach ( array(
			'link'       => 'link_decoration_line',
			'link:hover' => 'link_decoration_line_hover',
		) as $element => $option ) {
			$line = $underlines ? $value( $option ) : 'none';

			$styles[ $element ]['typography.textDecoration'] = '' !== $line ? $line : 'none';
		}
		// Avada puts no space between elements; its paragraphs have a margin below.
		$styles['body']['spacing.blockGap']           = '0px';
		$styles['paragraph']['spacing.margin.bottom'] = '20px';
		// Look of quotes in texts, from Avada's stylesheet.
		$styles['quote'] = array(
			'color.background'       => $value( 'testimonial_bg_color' ),
			'border.left.width'      => '4px',
			'border.left.style'      => 'solid',
			'border.left.color'      => $value( 'primary_color' ),
			'typography.fontStyle'   => 'italic',
			'spacing.padding.top'    => '15px',
			'spacing.padding.right'  => '15px',
			'spacing.padding.bottom' => '15px',
			'spacing.padding.left'   => '15px',
			'spacing.margin.top'     => '2em',
			'spacing.margin.bottom'  => '2em',
		) + array_intersect_key( $styles['body'], array_flip( array( 'typography.fontSize', 'typography.lineHeight', 'typography.fontWeight', 'typography.letterSpacing' ) ) );
		foreach ( array( 'left', 'right' ) as $side ) {
			$styles['body'][ 'spacing.padding.' . $side ] = '30px';
		}
		// Avada's responsive typography is for titles only; they bring their sizes with them.
		$styles[ SiteStyles::SCALING ] = array( 'fluid' => 'false' );

		$width    = $value( 'site_width' );
		$is_fixed = (bool) preg_match( '/^\d+(\.\d+)?(px|rem|em)$/', $width );
		if ( $is_fixed ) {
			$styles[ SiteStyles::LAYOUT ] = array(
				'contentSize' => $width,
				'wideSize'    => $width,
			);
		}
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $level ) {
			$styles[ $level ] = self::typography( $options[ $level . '_typography' ] ?? null, $globals );
			$size             = self::responsive_size(
				(string) ( $styles[ $level ]['typography.fontSize'] ?? '' ),
				(float) $value( 'typography_sensitivity' ),
				(float) $value( 'typography_factor' ) * (float) ( $styles['body']['typography.fontSize'] ?? 16 ),
				(float) $value( 'content_break_point' )
			);
			if ( '' !== $size ) {
				$styles[ $level ]['typography.fontSize'] = $size;
			}
		}
		$styles['input'] = self::input( $options, $globals );
		return SiteStyles::clean( $styles );
	}

	/**
	 * Heading size with Avada's responsive typography: full size from the
	 * breakpoint of the content on, shrinking towards the smallest size down to 360px.
	 *
	 * @param string $size        Size in px.
	 * @param float  $sensitivity How much of the way to the smallest size (0 = off).
	 * @param float  $smallest Sizes below are not scaled, in px.
	 * @param float  $full_from Window width with the full size, in px.
	 */
	public static function responsive_size( string $size, float $sensitivity, float $smallest, float $full_from = 800 ): string {
		$is_pixels = (bool) preg_match( '/^\d+(\.\d+)?px$/', $size );
		$full      = (float) $size;
		$shrinks   = ( $full - $smallest ) * $sensitivity;
		if ( ! $is_pixels || $smallest <= 0 || $shrinks < 1 ) {
			return $size;
		}
		$full_from = $full_from > 360 ? $full_from : 800;
		$slope     = $shrinks / ( $full_from - 360 );
		return sprintf( 'clamp(%spx, %spx + %svw, %spx)', round( $full - $shrinks, 2 ), round( $full - $full_from * $slope, 2 ), round( $slope * 100, 3 ), $full );
	}

	/**
	 * Form fields.
	 *
	 * @param array<string, mixed> $options fusion_options.
	 * @param AvadaGlobals         $globals Resolver.
	 * @return array<string, string>
	 */
	private static function input( array $options, AvadaGlobals $globals ): array {
		$value  = static fn( string $key ): string => self::resolved( $options[ $key ] ?? '', $globals );
		$unit   = static fn( string $size ): string => is_numeric( $size ) ? $size . 'px' : $size;
		$size   = $unit( $value( 'form_text_size' ) );
		$height = (float) $value( 'form_input_height' );
		$space  = max( 0.0, ( $height - 1.5 * (float) $size ) / 2 );
		$styles = array(
			'color.background'    => $value( 'form_bg_color' ),
			'color.text'          => $value( 'form_text_color' ),
			'border.color'        => $value( 'form_border_color' ),
			'border.radius'       => $unit( $value( 'form_border_radius' ) ),
			'typography.fontSize' => $size,
		);
		$styles = $styles + SiteStyles::border_width( array_map( 'strval', (array) ( $options['form_border_width'] ?? array() ) ) );
		$styles = array_filter( $styles, static fn( string $item ): bool => '' !== $item );
		if ( isset( $styles['border.color'] ) ) {
			$styles['border.style'] = 'solid';
		}
		if ( $height > 0 && '' !== $size ) {
			$styles += SiteStyles::padding(
				array(
					'top'    => $space . 'px',
					'right'  => '15px',
					'bottom' => $space . 'px',
					'left'   => '15px',
				)
			);
		}
		return $styles;
	}

	/**
	 * Default button (normal or hover).
	 *
	 * @param array<string, mixed> $options fusion_options.
	 * @param AvadaGlobals         $globals Resolver.
	 * @param string               $state   '' or _hover.
	 * @return array<string, string>
	 */
	private static function button( array $options, AvadaGlobals $globals, string $state ): array {
		$value   = static fn( string $key ): string => self::resolved( $options[ $key ] ?? '', $globals );
		$top     = $value( 'button_gradient_top_color' . $state );
		$bottom  = $value( 'button_gradient_bottom_color' . $state );
		$values  = array(
			'color.text'   => $value( '' === $state ? 'button_accent_color' : 'button_accent_hover_color' ),
			'border.color' => $value( '' === $state ? 'button_border_color' : 'button_border_hover_color' ),
		);
		$end     = $value( 'button_gradient_end' );
		$is_flat = '' === $bottom || $top === $bottom;
		if ( $is_flat ) {
			$values['color.background'] = $top;
		} else {
			$values['color.gradient'] = SiteStyles::gradient(
				$value( 'button_gradient_type' ),
				$value( 'button_gradient_angle' ) . 'deg',
				$value( 'button_radial_direction' ),
				array(
					array( $top, (int) $value( 'button_gradient_start' ) . '%' ),
					array( $bottom, ( '' !== $end ? (int) $end : 100 ) . '%' ),
				)
			);
		}
		if ( '' !== $state ) {
			return $values;
		}
		$width     = (array) ( $options['button_border_width'] ?? array() );
		$radius    = (array) ( $options['button_border_radius'] ?? array() );
		$padding   = (array) ( $options['button_padding'] ?? array() );
		$values   += SiteStyles::border_width( array_map( 'strval', $width ) );
		$values   += SiteStyles::radius(
			array(
				'topLeft'     => (string) ( $radius['top_left'] ?? '' ),
				'topRight'    => (string) ( $radius['top_right'] ?? '' ),
				'bottomRight' => (string) ( $radius['bottom_right'] ?? '' ),
				'bottomLeft'  => (string) ( $radius['bottom_left'] ?? '' ),
			)
		);
		$values   += SiteStyles::padding( array_map( 'strval', $padding ) );
		$values   += self::typography( $options['button_typography'] ?? null, $globals );
		$has_width = '' !== ( $values['border.width'] ?? '' ) && ! preg_match( '/^0[a-z%]*$/', $values['border.width'] );
		if ( $has_width ) {
			$values['border.style'] = 'solid';
		}
		return $values;
	}

	/**
	 * Typography option (font family, size, weight, …, color).
	 *
	 * @param mixed        $option  Typography option value.
	 * @param AvadaGlobals $globals Resolver.
	 * @return array<string, string>
	 */
	private static function typography( mixed $option, AvadaGlobals $globals ): array {
		if ( ! is_array( $option ) ) {
			return array();
		}
		$values = array( 'color.text' => self::resolved( $option['color'] ?? '', $globals ) );
		foreach ( self::TYPOGRAPHY as $field => $property ) {
			$values[ $property ] = self::resolved( $option[ $field ] ?? '', $globals );
		}
		return $values;
	}

	/**
	 * Resolved value; references that stay unresolved are left out.
	 *
	 * @param mixed        $value   Option value.
	 * @param AvadaGlobals $globals Resolver.
	 */
	private static function resolved( mixed $value, AvadaGlobals $globals ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$resolved    = $globals->resolve( (string) $value );
		$still_a_ref = str_contains( $resolved, 'var(--awb' );
		return $still_a_ref ? '' : $resolved;
	}
}

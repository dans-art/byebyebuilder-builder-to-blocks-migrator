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
		$value  = static fn( string $key ): string => self::resolved( $options[ $key ] ?? '', $globals );
		$styles = array(
			'body'         => array( 'color.background' => $value( 'content_bg_color' ) )
				+ self::typography( $options['body_typography'] ?? null, $globals ),
			'link'         => array( 'color.text' => $value( 'link_color' ) ),
			'link:hover'   => array( 'color.text' => $value( 'link_hover_color' ) ),
			'button'       => self::button( $options, $globals, '' ),
			'button:hover' => self::button( $options, $globals, '_hover' ),
		);
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $level ) {
			$styles[ $level ] = self::typography( $options[ $level . '_typography' ] ?? null, $globals );
		}
		return SiteStyles::clean( $styles );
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

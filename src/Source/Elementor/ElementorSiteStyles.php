<?php
/**
 * Elementor kit → site styles (D85).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\Source\SiteStyles;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the kit's Site Settings: background, body text, links, buttons and
 * headings (colors, typography, button border, radius, padding, shadow).
 */
final class ElementorSiteStyles {

	/**
	 * Typography group field → property.
	 */
	private const TYPOGRAPHY = array(
		'font_family'     => 'typography.fontFamily',
		'font_size'       => 'typography.fontSize',
		'font_weight'     => 'typography.fontWeight',
		'font_style'      => 'typography.fontStyle',
		'line_height'     => 'typography.lineHeight',
		'letter_spacing'  => 'typography.letterSpacing',
		'text_transform'  => 'typography.textTransform',
		'text_decoration' => 'typography.textDecoration',
	);

	/**
	 * Site styles from kit settings (globals already resolved).
	 *
	 * @param array<string, mixed>  $kit  Kit settings.
	 * @param string                $gap  Space between elements ('' = leave to the theme).
	 * @param array<string, string> $body Body styles where the kit sets none.
	 * @return array<string, array<string, string>>
	 */
	public static function from_kit( array $kit, string $gap = '', array $body = array() ): array {
		$styles = array(
			'body'         => self::background( $kit, 'body_background' )
				+ array( 'color.text' => self::value( $kit, 'body_color' ) )
				+ self::typography( $kit, 'body_typography' ),
			'link'         => array( 'color.text' => self::value( $kit, 'link_normal_color' ) )
				+ self::typography( $kit, 'link_normal_typography' ),
			'link:hover'   => array( 'color.text' => self::value( $kit, 'link_hover_color' ) )
				+ self::typography( $kit, 'link_hover_typography' ),
			'button'       => self::button( $kit, '' ),
			'button:hover' => self::button( $kit, 'hover_' ),
		);
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $level ) {
			$styles[ $level ] = array( 'color.text' => self::value( $kit, $level . '_color' ) )
				+ self::typography( $kit, $level . '_typography' );
		}
		$styles = SiteStyles::clean( $styles );
		if ( '' === $gap ) {
			return $styles;
		}
		$width          = self::value( $kit, 'container_width' );
		$width          = '' !== $width ? $width : '1140px';
		$styles['body'] = ( $styles['body'] ?? array() ) + $body + array( 'spacing.blockGap' => $gap );
		// Elementor takes the underline off every link and sets sizes per screen itself.
		foreach ( array( 'link', 'link:hover' ) as $element ) {
			$styles[ $element ] = ( $styles[ $element ] ?? array() ) + array( 'typography.textDecoration' => 'none' );
		}
		$styles[ SiteStyles::SCALING ] = array( 'fluid' => 'false' );
		$styles[ SiteStyles::LAYOUT ]  = array(
			'contentSize' => $width,
			'wideSize'    => $width,
		);
		return SiteStyles::clean( $styles );
	}

	/**
	 * Button colors, border, radius, padding, typography and shadow (normal or hover).
	 *
	 * @param array<string, mixed> $kit   Kit settings.
	 * @param string               $state '' or 'hover_'.
	 * @return array<string, string>
	 */
	private static function button( array $kit, string $state ): array {
		$prefix  = 'button_' . $state;
		$values  = array(
			'color.text'   => self::value( $kit, $prefix . 'text_color' ),
			'border.color' => self::value( $kit, $prefix . 'border_color' ),
		);
		$values += self::background( $kit, $prefix . 'background' );
		if ( '' !== $state ) {
			return $values;
		}
		$border = self::value( $kit, 'button_border_border' );
		if ( '' !== $border && 'none' !== $border ) {
			$values['border.style'] = $border;
		}
		$radius     = self::sides( $kit['button_border_radius'] ?? null );
		$values    += SiteStyles::border_width( self::sides( $kit['button_border_width'] ?? null ) );
		$values    += SiteStyles::radius(
			array(
				'topLeft'     => $radius['top'] ?? '',
				'topRight'    => $radius['right'] ?? '',
				'bottomRight' => $radius['bottom'] ?? '',
				'bottomLeft'  => $radius['left'] ?? '',
			)
		);
		$values    += SiteStyles::padding( self::sides( $kit['button_padding'] ?? null ) );
		$values    += self::typography( $kit, 'button_typography' );
		$has_shadow = 'yes' === ( $kit['button_box_shadow_box_shadow_type'] ?? '' );
		if ( $has_shadow ) {
			$values['shadow'] = self::shadow( (array) ( $kit['button_box_shadow_box_shadow'] ?? array() ), (string) ( $kit['button_box_shadow_box_shadow_position'] ?? '' ) );
		}
		return $values;
	}

	/**
	 * Background color or gradient of a background group (classic / gradient).
	 *
	 * @param array<string, mixed> $kit    Kit settings.
	 * @param string               $prefix Group prefix, e.g. body_background.
	 * @return array<string, string>
	 */
	private static function background( array $kit, string $prefix ): array {
		$kind  = self::value( $kit, $prefix . '_background' );
		$color = self::value( $kit, $prefix . '_color' );
		if ( 'gradient' !== $kind ) {
			return array( 'color.background' => $color );
		}
		$stop_a   = self::value( $kit, $prefix . '_color_stop' );
		$stop_b   = self::value( $kit, $prefix . '_color_b_stop' );
		$gradient = SiteStyles::gradient(
			self::value( $kit, $prefix . '_gradient_type' ),
			self::value( $kit, $prefix . '_gradient_angle' ),
			self::value( $kit, $prefix . '_gradient_position' ),
			array(
				array( $color, '' !== $stop_a ? $stop_a : '0%' ),
				array( self::value( $kit, $prefix . '_color_b' ), '' !== $stop_b ? $stop_b : '100%' ),
			)
		);
		return array( 'color.gradient' => $gradient );
	}

	/**
	 * Typography group fields (desktop values).
	 *
	 * @param array<string, mixed> $kit    Kit settings.
	 * @param string               $prefix Group prefix, e.g. body_typography.
	 * @return array<string, string>
	 */
	private static function typography( array $kit, string $prefix ): array {
		$is_custom = 'custom' === ( $kit[ $prefix . '_typography' ] ?? '' );
		if ( ! $is_custom ) {
			return array();
		}
		$values = array();
		foreach ( self::TYPOGRAPHY as $field => $property ) {
			$values[ $property ] = self::value( $kit, $prefix . '_' . $field );
		}
		return $values;
	}

	/**
	 * Box shadow CSS.
	 *
	 * @param array<string, mixed> $shadow   horizontal, vertical, blur, spread, color.
	 * @param string               $position '' or inset.
	 */
	private static function shadow( array $shadow, string $position ): string {
		$color = trim( (string) ( $shadow['color'] ?? '' ) );
		if ( '' === $color ) {
			return '';
		}
		$parts = array();
		foreach ( array( 'horizontal', 'vertical', 'blur', 'spread' ) as $field ) {
			$parts[] = (int) ( $shadow[ $field ] ?? 0 ) . 'px';
		}
		$inset = 'inset' === $position ? 'inset ' : '';
		return $inset . implode( ' ', $parts ) . ' ' . $color;
	}

	/**
	 * Four sides of a dimensions control as CSS values.
	 *
	 * @param mixed $box Dimensions value (unit, top, right, bottom, left).
	 * @return array<string, string>
	 */
	private static function sides( mixed $box ): array {
		if ( ! is_array( $box ) ) {
			return array();
		}
		$unit  = (string) ( $box['unit'] ?? 'px' );
		$sides = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$size           = trim( (string) ( $box[ $side ] ?? '' ) );
			$sides[ $side ] = '' === $size ? '' : ElementorStyles::with_unit( $size, $unit );
		}
		return $sides;
	}

	/**
	 * Scalar setting (sizes with their unit).
	 *
	 * @param array<string, mixed> $kit Kit settings.
	 * @param string               $key Key.
	 */
	private static function value( array $kit, string $key ): string {
		return ElementorStyles::scalar( $kit[ $key ] ?? null );
	}
}

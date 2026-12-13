<?php
/**
 * Elementor settings → StyleSet / Visibility.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\IR\Visibility;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes V3 settings: sliders {unit,size}, dimensions {top,…,unit},
 * responsive suffixes, typography groups and global (kit) references.
 */
final class ElementorStyles {

	/**
	 * Responsive suffix → state. Custom breakpoints fold into tablet/mobile (§5).
	 */
	private const SUFFIXES = array(
		''              => 'base',
		'_tablet'       => 'tablet',
		'_mobile'       => 'mobile',
		'_tablet_extra' => 'tablet',
		'_mobile_extra' => 'mobile',
	);

	/**
	 * Dimension settings → box property.
	 */
	private const BOXES = array(
		'_padding'       => 'spacing.padding',
		'padding'        => 'spacing.padding',
		'_margin'        => 'spacing.margin',
		'margin'         => 'spacing.margin',
		'border_width'   => 'border.width',
		'_border_width'  => 'border.width',
		'border_radius'  => 'border.radius',
		'_border_radius' => 'border.radius',
	);

	/**
	 * Simple settings → property.
	 */
	private const SCALARS = array(
		'title_color'             => 'color.text',
		'text_color'              => 'color.text',
		'color'                   => 'color.text',
		'button_text_color'       => 'color.text',
		'primary_color'           => 'color.text',
		'icon_color'              => 'color.text',
		'button_background_color' => 'color.background',
		'border_color'            => 'border.color',
		'_border_color'           => 'border.color',
		'border_border'           => 'border.style',
		'_border_border'          => 'border.style',
		'align'                   => 'typography.textAlign',
		'text_align'              => 'typography.textAlign',
		'min_height'              => 'dimensions.minHeight',
		'custom_height'           => 'dimensions.minHeight',
	);

	/**
	 * Typography group fields → property.
	 */
	private const TYPOGRAPHY = array(
		'font_size'       => 'typography.fontSize',
		'line_height'     => 'typography.lineHeight',
		'letter_spacing'  => 'typography.letterSpacing',
		'font_weight'     => 'typography.fontWeight',
		'text_transform'  => 'typography.textTransform',
		'font_style'      => 'typography.fontStyle',
		'font_family'     => 'typography.fontFamily',
		'text_decoration' => 'typography.textDecoration',
	);

	/**
	 * Builds the StyleSet.
	 *
	 * @param array<string, mixed> $settings Element settings (globals already resolved).
	 */
	public static function styles( array $settings ): StyleSet {
		$styles = new StyleSet();
		foreach ( self::SUFFIXES as $suffix => $state ) {
			$is_extra = str_ends_with( $suffix, '_extra' );
			foreach ( self::BOXES as $key => $property ) {
				$main_set = isset( $settings[ $key . str_replace( '_extra', '', $suffix ) ] );
				if ( $is_extra && $main_set ) {
					continue;
				}
				self::box( $styles, $state, $property, $settings[ $key . $suffix ] ?? null );
			}
			foreach ( self::SCALARS as $key => $property ) {
				$value = self::scalar( $settings[ $key . $suffix ] ?? null );
				if ( '' !== $value ) {
					$styles->set( $state, $property, $value );
				}
			}
		}
		self::typography( $settings, $styles );
		self::background( $settings, $styles );
		self::effects( $settings, $styles );
		// Element custom CSS is an Elementor Pro feature, added by ByeByeBuilder Pro (D64).
		return $styles;
	}

	/**
	 * Typography group values (any prefix, any breakpoint).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param StyleSet             $styles   Target.
	 */
	private static function typography( array $settings, StyleSet $styles ): void {
		foreach ( $settings as $key => $value ) {
			$matched = preg_match( '/(?:^|_)typography_(' . implode( '|', array_keys( self::TYPOGRAPHY ) ) . ')(_tablet|_mobile)?$/', (string) $key, $parts );
			if ( ! $matched ) {
				continue;
			}
			$state = match ( $parts[2] ?? '' ) {
				'_tablet' => 'tablet',
				'_mobile' => 'mobile',
				default   => 'base',
			};
			$scalar = self::scalar( $value );
			if ( '' !== $scalar ) {
				$styles->set( $state, self::TYPOGRAPHY[ $parts[1] ], $scalar );
			}
		}
	}

	/**
	 * Background color, gradient and image (classic / gradient background groups).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param StyleSet             $styles   Target.
	 */
	private static function background( array $settings, StyleSet $styles ): void {
		foreach ( array( 'background', '_background' ) as $prefix ) {
			$kind = (string) ( $settings[ $prefix . '_background' ] ?? '' );
			if ( 'classic' === $kind ) {
				$color = self::scalar( $settings[ $prefix . '_color' ] ?? null );
				if ( '' !== $color ) {
					$styles->set( 'base', 'color.background', $color );
				}
				$image = (array) ( $settings[ $prefix . '_image' ] ?? array() );
				if ( '' !== (string) ( $image['url'] ?? '' ) ) {
					$styles->set( 'base', 'background.image', (string) $image['url'] );
				}
			}
			if ( 'gradient' === $kind ) {
				$styles->set( 'base', 'color.gradient', 'linear-gradient' );
			}
			if ( 'video' === $kind ) {
				$styles->add_effect( 'background_video', 'background video' );
			}
			$hover_kind = (string) ( $settings[ $prefix . '_hover_background' ] ?? '' );
			if ( '' !== $hover_kind ) {
				$styles->set( 'hover', 'color.background', $hover_kind );
			}
		}
		foreach ( $settings as $key => $value ) {
			$is_hover_color = str_contains( (string) $key, 'hover' ) && str_ends_with( (string) $key, '_color' );
			$hover_value    = $is_hover_color ? self::scalar( $value ) : '';
			if ( '' !== $hover_value ) {
				$styles->set( 'hover', 'color.text', $hover_value );
			}
		}
	}

	/**
	 * Effects without a core equivalent.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param StyleSet             $styles   Target.
	 */
	private static function effects( array $settings, StyleSet $styles ): void {
		$checks = array(
			'animation'       => array( array( '_animation', 'animation' ), 'entrance animation' ),
			'hover_animation' => array( array( 'hover_animation', '_hover_animation' ), 'hover animation' ),
			'sticky'          => array( array( 'sticky' ), 'sticky' ),
			'shape_divider'   => array( array( 'shape_divider_top', 'shape_divider_bottom' ), 'shape divider' ),
			'overlay'         => array( array( 'background_overlay_background' ), 'background overlay' ),
		);
		foreach ( $checks as $effect => [ $keys, $label ] ) {
			foreach ( $keys as $key ) {
				$value = $settings[ $key ] ?? '';
				$is_on = is_string( $value ) && '' !== $value && 'none' !== $value;
				if ( $is_on ) {
					$styles->add_effect( $effect, $label );
				}
			}
		}
		foreach ( $settings as $key => $value ) {
			$key              = (string) $key;
			$is_motion        = str_contains( $key, 'motion_fx' ) && 'yes' === $value;
			$is_transform_key = str_starts_with( $key, '_transform_' );
			$has_size         = is_array( $value ) && ! empty( $value['size'] );
			$is_transform     = $is_transform_key && $has_size;
			$is_shadow        = str_ends_with( $key, 'box_shadow_type' ) && 'yes' === $value;
			$is_extra_device  = (bool) preg_match( '/_(laptop|widescreen)$/', $key );
			$is_set           = ! in_array( $value, array( null, '', array() ), true );
			$is_breakpoint    = $is_extra_device && $is_set;
			if ( $is_motion ) {
				$styles->add_effect( 'motion', 'motion effects' );
			}
			if ( $is_transform ) {
				$styles->add_effect( 'transform', 'transform' );
			}
			if ( $is_shadow ) {
				$styles->set( 'base', 'shadow', 'custom' );
			}
			if ( $is_breakpoint ) {
				$styles->add_effect( 'breakpoints', 'laptop/widescreen values' );
			}
		}
	}

	/**
	 * Visibility from hide_desktop / hide_tablet / hide_mobile.
	 *
	 * @param array<string, mixed> $settings Settings.
	 */
	public static function visibility( array $settings ): Visibility {
		return new Visibility(
			empty( $settings['hide_desktop'] ),
			empty( $settings['hide_tablet'] ),
			empty( $settings['hide_mobile'] )
		);
	}

	/**
	 * Adds a dimensions value as per-side properties.
	 *
	 * @param StyleSet $styles   Target.
	 * @param string   $state    State.
	 * @param string   $property Box property.
	 * @param mixed    $value    Dimensions array.
	 */
	private static function box( StyleSet $styles, string $state, string $property, mixed $value ): void {
		if ( ! is_array( $value ) ) {
			return;
		}
		$unit      = (string) ( $value['unit'] ?? 'px' );
		$is_radius = str_ends_with( $property, 'radius' );
		$sides     = $is_radius
			? array(
				'top'    => 'topLeft',
				'right'  => 'topRight',
				'bottom' => 'bottomRight',
				'left'   => 'bottomLeft',
			)
			: array(
				'top'    => 'top',
				'right'  => 'right',
				'bottom' => 'bottom',
				'left'   => 'left',
			);
		foreach ( $sides as $side => $key ) {
			$size   = $value[ $side ] ?? '';
			$is_set = is_scalar( $size ) && '' !== (string) $size;
			if ( $is_set ) {
				$styles->set( $state, $property . '.' . $key, self::with_unit( (string) $size, $unit ) );
			}
		}
	}

	/**
	 * Scalar value from a setting: strings, sliders {size, unit}, colors.
	 *
	 * @param mixed $value Setting value.
	 */
	public static function scalar( mixed $value ): string {
		if ( is_array( $value ) ) {
			$size      = $value['size'] ?? '';
			$is_slider = is_scalar( $size ) && '' !== (string) $size;
			return $is_slider ? self::with_unit( (string) $size, (string) ( $value['unit'] ?? '' ) ) : '';
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Size with its unit. Elementor's "custom" unit means the size is a CSS
	 * value of its own (e.g. calc(), 0, 2rem 1rem), written as is.
	 *
	 * @param string $size Size.
	 * @param string $unit Unit.
	 */
	public static function with_unit( string $size, string $unit ): string {
		return 'custom' === $unit ? trim( $size ) : $size . $unit;
	}
}

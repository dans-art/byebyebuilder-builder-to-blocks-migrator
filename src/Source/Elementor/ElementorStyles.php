<?php
/**
 * Elementor settings → StyleSet / Visibility.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\Source\SiteStyles;
use ByeByeBuilder\IR\Visibility;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes V3 settings: sliders {unit,size}, dimensions {top,…,unit},
 * responsive suffixes, typography groups and global (kit) references.
 */
final class ElementorStyles {

	/**
	 * Responsive suffix → state. Custom breakpoints fold into tablet/mobile.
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
		'title_color'                       => 'color.text',
		'text_color'                        => 'color.text',
		'color'                             => 'color.text',
		'button_text_color'                 => 'color.text',
		'primary_color'                     => 'color.text',
		'icon_color'                        => 'color.text',
		'color_menu_item'                   => 'color.text', // Nav menu.
		'menu_item_title_text_color_normal' => 'color.text', // Mega menu.
		'button_background_color'           => 'color.background',
		'border_color'                      => 'border.color',
		'_border_color'                     => 'border.color',
		'border_border'                     => 'border.style',
		'_border_border'                    => 'border.style',
		'align'                             => 'typography.textAlign',
		'text_align'                        => 'typography.textAlign',
		'min_height'                        => 'dimensions.minHeight',
		'custom_height'                     => 'dimensions.minHeight',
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
		self::overlay( $settings, $styles );
		self::effects( $settings, $styles );
		// Element custom CSS is an Elementor Pro feature, added by ByeByeBuilder Pro.
		return $styles;
	}

	/**
	 * Leaves out a padding of 0 where a block has none anyway: without a
	 * background or border, and with no other padding on smaller screens.
	 *
	 * @param StyleSet $styles Styles, changed in place.
	 */
	public static function drop_zero_padding( StyleSet $styles ): void {
		$base     = $styles->get( 'base' );
		$is_shown = array() !== array_filter( array_keys( $base ), static fn( string $property ): bool => (bool) preg_match( '/^(color\.(background|gradient)|background|border)/', $property ) );
		if ( $is_shown ) {
			return;
		}
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$property = 'spacing.padding.' . $side;
			$is_zero  = isset( $base[ $property ] ) && 0.0 === (float) $base[ $property ] && is_numeric( substr( $base[ $property ], 0, 1 ) );
			$changes  = isset( $styles->get( 'tablet' )[ $property ] ) || isset( $styles->get( 'mobile' )[ $property ] );
			if ( $is_zero && ! $changes ) {
				$styles->remove( 'base', $property );
			}
		}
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
			// A negative line height is not valid CSS: browsers drop it.
			$is_invalid = 'line_height' === $parts[1] && str_starts_with( $scalar, '-' );
			if ( '' !== $scalar && ! $is_invalid ) {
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
					self::background_image( $settings, $prefix, $styles );
				}
			}
			$gradient = 'gradient' === $kind ? self::gradient( $settings, $prefix ) : '';
			if ( '' !== $gradient ) {
				$styles->set( 'base', 'color.gradient', $gradient );
			}
			if ( 'video' === $kind ) {
				self::background_video( $settings, $prefix, $styles );
			}
			if ( 'slideshow' === $kind ) {
				self::background_slideshow( $settings, $prefix, $styles );
			}
			// The hover background group: its kind, then a color or a gradient like the normal one.
			$hover_kind  = (string) ( $settings[ $prefix . '_hover_background' ] ?? '' );
			$hover_color = 'classic' === $hover_kind ? self::scalar( $settings[ $prefix . '_hover_color' ] ?? null ) : '';
			if ( '' !== $hover_color ) {
				$styles->set( 'hover', 'color.background', $hover_color );
			}
			$hover_gradient = 'gradient' === $hover_kind ? self::gradient( $settings, $prefix . '_hover' ) : '';
			if ( '' !== $hover_gradient ) {
				$styles->set( 'hover', 'color.gradient', $hover_gradient );
			}
		}
		foreach ( $settings as $key => $value ) {
			$key            = (string) $key;
			$is_hover_color = str_contains( $key, 'hover' ) && str_ends_with( $key, '_color' );
			$hover_value    = $is_hover_color ? self::scalar( $value ) : '';
			// Background group fields are read above; border colors are not the text color.
			$is_group_field = (bool) preg_match( '/^_?background_hover_/', $key );
			$is_border      = str_contains( $key, 'border' );
			$is_background  = str_contains( $key, 'background' ) || str_contains( $key, '_bg_' );
			$is_kept        = '' !== $hover_value && ! $is_group_field && ! $is_border;
			if ( $is_kept ) {
				$styles->set( 'hover', $is_background ? 'color.background' : 'color.text', $hover_value );
			}
		}
	}

	/**
	 * Background video: a video file becomes background.video (a cover plays
	 * it), the fallback image the background image. Other links (YouTube,
	 * Vimeo) keep only the fallback image.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $prefix   background or _background.
	 * @param StyleSet             $styles   Target.
	 */
	private static function background_video( array $settings, string $prefix, StyleSet $styles ): void {
		$link     = trim( (string) ( $settings[ $prefix . '_video_link' ] ?? '' ) );
		$fallback = (array) ( $settings[ $prefix . '_video_fallback' ] ?? array() );
		$image    = (string) ( $fallback['url'] ?? '' );
		$path     = (string) wp_parse_url( $link, PHP_URL_PATH );
		$is_file  = (bool) preg_match( '/\.(mp4|m4v|webm|ogv|ogg|mov)$/i', $path );
		if ( '' !== $image ) {
			$styles->set( 'base', 'background.image', $image );
		}
		if ( $is_file ) {
			$styles->set( 'base', 'background.video', $link );
			return;
		}
		if ( '' !== $link ) {
			$styles->add_effect( 'background_video', 'background video' );
		}
	}

	/**
	 * Background slideshow: the first slide becomes a still background image
	 * with the slideshow's size and position; the slideshow itself is reported.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $prefix   background or _background.
	 * @param StyleSet             $styles   Target.
	 */
	private static function background_slideshow( array $settings, string $prefix, StyleSet $styles ): void {
		$gallery = (array) ( $settings[ $prefix . '_slideshow_gallery' ] ?? array() );
		$first   = (array) ( array() !== $gallery ? reset( $gallery ) : array() );
		$image   = (string) ( $first['url'] ?? '' );
		if ( '' === $image ) {
			return;
		}
		$styles->set( 'base', 'background.image', $image );
		$slides = array(
			$prefix . '_position' => $settings[ $prefix . '_slideshow_background_position' ] ?? 'center center',
			$prefix . '_size'     => $settings[ $prefix . '_slideshow_background_size' ] ?? 'cover',
		);
		self::background_image( $slides, $prefix, $styles );
		$has_more_slides = count( $gallery ) > 1;
		if ( $has_more_slides ) {
			$styles->add_effect( 'background_slideshow', 'background slideshow' );
		}
	}

	/**
	 * Background gradient of a background group (type, angle or position,
	 * two color stops; the second color defaults to Elementor's #f2295b).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $prefix   background or _background.
	 */
	private static function gradient( array $settings, string $prefix ): string {
		$stop_a  = self::scalar( $settings[ $prefix . '_color_stop' ] ?? null );
		$stop_b  = self::scalar( $settings[ $prefix . '_color_b_stop' ] ?? null );
		$color_b = self::scalar( $settings[ $prefix . '_color_b' ] ?? null );
		return SiteStyles::gradient(
			self::scalar( $settings[ $prefix . '_gradient_type' ] ?? null ),
			self::scalar( $settings[ $prefix . '_gradient_angle' ] ?? null ),
			self::scalar( $settings[ $prefix . '_gradient_position' ] ?? null ),
			array(
				array( self::scalar( $settings[ $prefix . '_color' ] ?? null ), '' !== $stop_a ? $stop_a : '0%' ),
				array( '' !== $color_b ? $color_b : '#f2295b', '' !== $stop_b ? $stop_b : '100%' ),
			)
		);
	}

	/**
	 * Position, size and fixed attachment of a background image (initial and
	 * custom values are left to the defaults).
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param string               $prefix   background or _background.
	 * @param StyleSet             $styles   Target.
	 */
	private static function background_image( array $settings, string $prefix, StyleSet $styles ): void {
		$position     = self::scalar( $settings[ $prefix . '_position' ] ?? null );
		$size         = self::scalar( $settings[ $prefix . '_size' ] ?? null );
		$attachment   = self::scalar( $settings[ $prefix . '_attachment' ] ?? null );
		$has_position = (bool) preg_match( '/^(top|center|bottom) (left|center|right)$/', $position );
		$has_size     = in_array( $size, array( 'cover', 'contain', 'auto' ), true );
		if ( $has_position ) {
			$styles->set( 'base', 'background.position', $position );
		}
		if ( $has_size ) {
			$styles->set( 'base', 'background.size', $size );
		}
		if ( 'fixed' === $attachment ) {
			$styles->set( 'base', 'background.attachment', 'fixed' );
		}
	}

	/**
	 * Background overlay (a color or gradient layer over the background, with
	 * its own opacity) → an overlay layer (background.gradient), the opacity
	 * folded into the colors: a cover over a background image, a
	 * background gradient layer otherwise (WP 7.1+), with its blend mode.
	 * Overlay images are reported.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @param StyleSet             $styles   Target.
	 */
	private static function overlay( array $settings, StyleSet $styles ): void {
		$kind = (string) ( $settings['background_overlay_background'] ?? '' );
		if ( '' === $kind ) {
			return;
		}
		$opacity_setting = $settings['background_overlay_opacity'] ?? null;
		$opacity_value   = is_array( $opacity_setting ) ? ( $opacity_setting['size'] ?? '' ) : '';
		$opacity         = is_numeric( $opacity_value ) ? (float) $opacity_value : 0.5;
		$color           = self::with_alpha( self::scalar( $settings['background_overlay_color'] ?? null ), $opacity );
		$layer           = '' === $color ? '' : 'linear-gradient(' . $color . ', ' . $color . ')';
		if ( 'gradient' === $kind ) {
			$stop_a = self::scalar( $settings['background_overlay_color_stop'] ?? null );
			$stop_b = self::scalar( $settings['background_overlay_color_b_stop'] ?? null );
			$layer  = SiteStyles::gradient(
				self::scalar( $settings['background_overlay_gradient_type'] ?? null ),
				self::scalar( $settings['background_overlay_gradient_angle'] ?? null ),
				self::scalar( $settings['background_overlay_gradient_position'] ?? null ),
				array(
					array( $color, '' !== $stop_a ? $stop_a : '0%' ),
					array( self::with_alpha( self::scalar( $settings['background_overlay_color_b'] ?? null ), $opacity ), '' !== $stop_b ? $stop_b : '100%' ),
				)
			);
		}
		if ( '' !== $layer ) {
			$styles->set( 'base', 'background.gradient', $layer );
		}
		$image     = (array) ( $settings['background_overlay_image'] ?? array() );
		$has_image = 'classic' === $kind && '' !== (string) ( $image['url'] ?? '' );
		$blend     = (string) ( $settings['overlay_blend_mode'] ?? '' );
		$has_blend = '' !== $blend && 'normal' !== $blend;
		$has_layer = '' !== $layer;
		if ( $has_blend && $has_layer ) {
			$styles->set( 'base', 'background.blendMode', $blend );
		}
		$is_reported = $has_image || ! $has_layer;
		if ( $is_reported ) {
			$styles->add_effect( 'overlay', 'background overlay' );
		}
	}

	/**
	 * A color with its alpha multiplied by $opacity: rgba() for hex and rgb(a) colors,
	 * other values (variables, names) as they are.
	 *
	 * @param string $color   CSS color.
	 * @param float  $opacity 0–1.
	 */
	public static function with_alpha( string $color, float $opacity ): string {
		$color  = trim( $color );
		$is_hex = (bool) preg_match( '/^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i', $color, $hex );
		$is_rgb = (bool) preg_match( '/^rgba?\(\s*([\d.]+)\s*,\s*([\d.]+)\s*,\s*([\d.]+)\s*(?:,\s*([\d.]+)\s*)?\)$/i', $color, $rgb );
		if ( $is_hex ) {
			$digits = $hex[1];
			if ( strlen( $digits ) <= 4 ) {
				$digits = implode( '', array_map( static fn( string $digit ): string => $digit . $digit, str_split( $digits ) ) );
			}
			$channels = array_map( 'hexdec', str_split( $digits, 2 ) );
			$alpha    = isset( $channels[3] ) ? $channels[3] / 255 : 1.0;
			return sprintf( 'rgba(%d, %d, %d, %s)', $channels[0], $channels[1], $channels[2], self::number( $alpha * $opacity ) );
		}
		if ( $is_rgb ) {
			$alpha = isset( $rgb[4] ) && '' !== $rgb[4] ? (float) $rgb[4] : 1.0;
			return sprintf( 'rgba(%s, %s, %s, %s)', $rgb[1], $rgb[2], $rgb[3], self::number( $alpha * $opacity ) );
		}
		return $color;
	}

	/**
	 * A number without trailing zeros.
	 *
	 * @param float $value Value.
	 */
	private static function number( float $value ): string {
		return rtrim( rtrim( sprintf( '%.3f', max( 0.0, min( 1.0, $value ) ) ), '0' ), '.' );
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

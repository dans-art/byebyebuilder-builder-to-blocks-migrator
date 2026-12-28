<?php
/**
 * Avada attributes → StyleSet / Visibility.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\IR\Color;
use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\IR\Visibility;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes Avada style attributes. Responsive values use the _medium (tablet)
 * and _small (mobile) suffixes.
 */
final class AvadaStyles {

	/**
	 * Attribute → StyleSet property.
	 */
	private const PROPERTIES = array(
		'padding_top'                    => 'spacing.padding.top',
		'padding_right'                  => 'spacing.padding.right',
		'padding_bottom'                 => 'spacing.padding.bottom',
		'padding_left'                   => 'spacing.padding.left',
		'margin_top'                     => 'spacing.margin.top',
		'margin_right'                   => 'spacing.margin.right',
		'margin_bottom'                  => 'spacing.margin.bottom',
		'margin_left'                    => 'spacing.margin.left',
		'background_color'               => 'color.background',
		'text_color'                     => 'color.text',
		'font_size'                      => 'typography.fontSize',
		'line_height'                    => 'typography.lineHeight',
		'letter_spacing'                 => 'typography.letterSpacing',
		'text_transform'                 => 'typography.textTransform',
		'border_color'                   => 'border.color',
		'border_style'                   => 'border.style',
		'border_size'                    => 'border.width',
		'border_sizes_top'               => 'border.top.width',
		'border_sizes_right'             => 'border.right.width',
		'border_sizes_bottom'            => 'border.bottom.width',
		'border_sizes_left'              => 'border.left.width',
		'border_radius'                  => 'border.radius',
		'border_radius_top_left'         => 'border.radius.topLeft',
		'border_radius_top_right'        => 'border.radius.topRight',
		'border_radius_bottom_left'      => 'border.radius.bottomLeft',
		'border_radius_bottom_right'     => 'border.radius.bottomRight',
		'min_height'                     => 'dimensions.minHeight',
		'background_image'               => 'background.image',
		'background_position'            => 'background.position',
		'background_size'                => 'background.size',
		'content_align'                  => 'typography.textAlign',
		'content_alignment'              => 'typography.textAlign',
		'fusion_font_family_title_font'  => 'typography.fontFamily',
		'fusion_font_family_text_font'   => 'typography.fontFamily',
		'fusion_font_variant_title_font' => 'typography.fontWeight',
		'fusion_font_variant_text_font'  => 'typography.fontWeight',
		'fusion_font_family_typography'  => 'typography.fontFamily',
		'fusion_font_variant_typography' => 'typography.fontWeight',
	);

	/**
	 * Values that mean "not set".
	 */
	private const NEUTRAL = array( '', '0', '0px', 'default', 'none', 'no', 'initial', 'inherit', 'auto' );

	/**
	 * Properties where 0 is a value of its own (a line height of 0), not "unset".
	 */
	private const ZERO_IS_SET = array( 'typography.lineHeight' );

	/**
	 * Properties whose neutral defaults are not the generic ones.
	 */
	private const NEUTRAL_BY_PROPERTY = array(
		'border.style'         => array( 'solid' ),
		'background.position'  => array( 'center center', 'left top' ),
		'typography.textAlign' => array( 'left' ),
	);

	/**
	 * Builds the StyleSet of an element.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaGlobals          $colors  Global value resolver.
	 * @return StyleSet
	 */
	public static function styles( array $atts, AvadaGlobals $colors ): StyleSet {
		$styles = new StyleSet();
		foreach ( array( '', '_medium', '_small' ) as $suffix ) {
			$has_own_size = 'custom' === ( $atts[ 'background_size' . $suffix ] ?? '' );
			if ( $has_own_size ) {
				$atts[ 'background_size' . $suffix ] = (string) ( $atts[ 'background_custom_size' . $suffix ] ?? '' );
			}
		}
		foreach ( self::PROPERTIES as $attribute => $property ) {
			foreach ( array(
				'base'   => '',
				'tablet' => '_medium',
				'mobile' => '_small',
			) as $state => $suffix ) {
				$value    = $atts[ $attribute . $suffix ] ?? null;
				$is_unset = null === $value || self::is_neutral( $property, (string) $value );
				if ( $is_unset ) {
					continue;
				}
				$styles->set( $state, $property, self::unit( $property, $colors->resolve( $value ) ) );
			}
		}
		self::border_sides( $styles );
		$has_shadow = 'yes' === ( $atts['box_shadow'] ?? '' );
		if ( $has_shadow ) {
			$styles->set( 'base', 'shadow', 'custom' );
		}
		$gradient = self::gradient( $atts, $colors );
		if ( '' !== $gradient ) {
			// Over an image the gradient is an overlay layer of the background.
			$has_image = '' !== trim( (string) ( $atts['background_image'] ?? '' ) );
			$styles->set( 'base', $has_image ? 'background.gradient' : 'color.gradient', $gradient );
		}
		self::color_overlay( $atts, $styles, false );
		self::effects( $atts, $styles );
		$hover_color = $atts['hover_color'] ?? $atts['link_hover_color'] ?? '';
		if ( '' !== $hover_color ) {
			$styles->set( 'hover', 'color.text', $colors->resolve( $hover_color ) );
		}
		return $styles;
	}

	/**
	 * A background slideshow without a background image of its own shows
	 * its first image (core has no background slideshow).
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return string Image URL, '' when there is no slideshow to stand in for.
	 */
	public static function first_slide( array $atts ): string {
		$has_image = '' !== trim( (string) ( $atts['background_image'] ?? '' ) );
		$ids       = array_filter( array_map( 'intval', explode( ',', (string) ( $atts['background_slider_images'] ?? '' ) ) ) );
		if ( $has_image || array() === $ids ) {
			return '';
		}
		$url = wp_get_attachment_url( (int) reset( $ids ) );
		return false !== $url ? $url : '';
	}

	/**
	 * Avada draws a border only where it has a width. Without any width the
	 * color and style are left out (core would draw a medium border); with
	 * widths on some sides only, color and style go to those sides.
	 *
	 * @param StyleSet $styles Target.
	 */
	private static function border_sides( StyleSet $styles ): void {
		$base        = $styles->get( 'base' );
		$has_all     = isset( $base['border.width'] );
		$sides       = array_values(
			array_filter(
				array( 'top', 'right', 'bottom', 'left' ),
				static fn( string $side ): bool => isset( $base[ 'border.' . $side . '.width' ] )
			)
		);
		$has_sides   = array() !== $sides;
		$has_drawing = isset( $base['border.color'] ) || isset( $base['border.style'] );
		if ( $has_all || ! $has_drawing ) {
			return;
		}
		foreach ( array( 'color', 'style' ) as $field ) {
			$value = $base[ 'border.' . $field ] ?? null;
			if ( null === $value ) {
				continue;
			}
			$styles->remove( 'base', 'border.' . $field );
			foreach ( $has_sides ? $sides : array() as $side ) {
				$styles->set( 'base', 'border.' . $side . '.' . $field, $value );
			}
		}
	}

	/**
	 * A semi-transparent background color under an image: Avada blends the
	 * two (blend mode overlay unless one is set, none hides the color) →
	 * an overlay layer over the image with that blend mode.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param StyleSet              $styles Target.
	 * @param bool                  $is_featured The image is the featured image of the shown post.
	 */
	public static function color_overlay( array $atts, StyleSet $styles, bool $is_featured ): void {
		$base     = $styles->get( 'base' );
		$color    = (string) ( $base['color.background'] ?? '' );
		$channels = Color::channels( $color );
		$gradient = (string) ( $base['color.gradient'] ?? '' );
		if ( $is_featured && '' !== $gradient ) {
			$styles->remove( 'base', 'color.gradient' );
			$styles->set( 'base', 'background.gradient', $gradient );
			return;
		}
		$has_image  = $is_featured || isset( $base['background.image'] );
		$has_layer  = isset( $base['background.gradient'] );
		$is_clear   = null !== $channels && $channels[3] < 1.0;
		$blend      = (string) ( $atts['background_blend_mode'] ?? '' );
		$is_covered = 'none' === $blend;
		$is_overlay = $has_image && ! $has_layer && $is_clear && ! $is_covered;
		if ( ! $is_overlay ) {
			return;
		}
		$styles->remove( 'base', 'color.background' );
		$styles->set( 'base', 'background.gradient', 'linear-gradient(' . $color . ', ' . $color . ')' );
		// Avada blends the picture onto the color; here the color lies on the picture.
		$turned = array(
			'overlay'    => 'hard-light',
			'hard-light' => 'overlay',
			'color'      => 'luminosity',
			'luminosity' => 'color',
		);
		$blend  = '' !== $blend ? $blend : 'overlay';
		$styles->set( 'base', 'background.blendMode', $turned[ $blend ] ?? $blend );
	}

	/**
	 * CSS gradient of an element, as Avada builds it
	 * (Fusion_Builder_Gradient_Helper::get_gradient_string()): a gradient
	 * exists once either stop is set; a missing stop is transparent. ''
	 * when there is none or a stop cannot be resolved.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param AvadaGlobals          $colors Global value resolver.
	 */
	private static function gradient( array $atts, AvadaGlobals $colors ): string {
		$start = trim( (string) ( $atts['gradient_start_color'] ?? '' ) );
		$end   = trim( (string) ( $atts['gradient_end_color'] ?? '' ) );
		if ( '' === $start && '' === $end ) {
			return '';
		}
		$transparent = 'rgba(255,255,255,0)';
		$start       = '' !== $start ? $colors->resolve( $start ) : $transparent;
		$end         = '' !== $end ? $colors->resolve( $end ) : $transparent;
		$unresolved  = str_contains( $start . $end, 'var(' );
		$both_clear  = $transparent === $start && $transparent === $end;
		if ( $unresolved || $both_clear ) {
			return '';
		}
		$start_position = (string) ( $atts['gradient_start_position'] ?? '0' );
		$end_position   = (string) ( $atts['gradient_end_position'] ?? '100' );
		$stops          = sprintf( '%s %s%%,%s %s%%', $start, '' !== $start_position ? $start_position : '0', $end, '' !== $end_position ? $end_position : '100' );
		$is_radial      = 'radial' === ( $atts['gradient_type'] ?? 'linear' );
		if ( $is_radial ) {
			$direction = (string) ( $atts['radial_direction'] ?? 'center center' );
			return sprintf( 'radial-gradient(circle at %s,%s)', '' !== $direction ? $direction : 'center center', $stops );
		}
		$angle = (string) ( $atts['linear_angle'] ?? '180' );
		return sprintf( 'linear-gradient(%sdeg,%s)', '' !== $angle ? $angle : '180', $stops );
	}

	/**
	 * Effects without a core equivalent.
	 *
	 * @param array<string, string> $atts   Attributes.
	 * @param StyleSet              $styles Target.
	 */
	private static function effects( array $atts, StyleSet $styles ): void {
		$animation = (string) ( $atts['animation_type'] ?? '' );
		if ( '' !== $animation && 'none' !== $animation ) {
			$styles->add_effect( 'animation', 'entrance animation' );
		}
		$parallax = (string) ( $atts['background_parallax'] ?? 'none' );
		$is_fixed = 'fixed' === $parallax;
		if ( $is_fixed ) {
			$styles->set( 'base', 'background.attachment', 'fixed' );
		}
		$is_moving = '' !== $parallax && 'none' !== $parallax && ! $is_fixed;
		if ( $is_moving ) {
			$styles->add_effect( 'parallax', 'parallax' );
		}
		if ( 'on' === ( $atts['sticky'] ?? '' ) ) {
			$styles->add_effect( 'sticky', 'sticky' );
		}
		$hover = (string) ( $atts['hover_type'] ?? 'none' );
		if ( '' !== $hover && 'none' !== $hover ) {
			$styles->add_effect( 'hover', 'hover effect' );
		}
		$has_mp4   = '' !== ( $atts['video_mp4'] ?? '' );
		$has_webm  = '' !== ( $atts['video_webm'] ?? '' );
		$has_url   = '' !== ( $atts['video_url'] ?? '' );
		$has_video = $has_mp4 || $has_webm || $has_url;
		if ( $has_video ) {
			$styles->add_effect( 'background_video', 'background video' );
		}
		$filter_hue   = (string) ( $atts['filter_hue'] ?? '0' );
		$filter_blur  = (string) ( $atts['filter_blur'] ?? '0' );
		$filter_satur = (string) ( $atts['filter_saturation'] ?? '100' );
		$has_filter   = '0' !== $filter_hue || '0' !== $filter_blur || '100' !== $filter_satur;
		if ( $has_filter ) {
			$styles->add_effect( 'filters', 'image filters' );
		}
		$blend      = (string) ( $atts['background_blend_mode'] ?? 'none' );
		$is_blended = '' !== $blend && 'none' !== $blend;
		$is_overlay = isset( $styles->get( 'base' )['background.blendMode'] );
		if ( $is_blended && ! $is_overlay ) {
			$styles->add_effect( 'blend', 'background blend mode' );
		}
	}

	/**
	 * Visibility from hide_on_mobile (list of devices the element is visible on).
	 *
	 * @param array<string, string> $atts Attributes.
	 */
	public static function visibility( array $atts ): Visibility {
		$value = $atts['hide_on_mobile'] ?? null;
		if ( null === $value || '' === $value || 'no' === $value ) {
			return new Visibility();
		}
		if ( 'yes' === $value ) {
			// Elements of older Avada versions: hidden on phones.
			return new Visibility( true, true, false );
		}
		$visible = array_map( 'trim', explode( ',', $value ) );
		return new Visibility(
			in_array( 'large-visibility', $visible, true ),
			in_array( 'medium-visibility', $visible, true ),
			in_array( 'small-visibility', $visible, true )
		);
	}

	/**
	 * Avada's publishing status of a container (Draft, Published Until a date,
	 * Publish After a date), evaluated now: whether it shows, and a note.
	 * Core has no scheduling, so a container keeps the state it has today.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @param int                   $now  Unix time.
	 * @return array{0: bool, 1: string}
	 */
	public static function publish_state( array $atts, int $now ): array {
		$status         = (string) ( $atts['status'] ?? '' );
		$date           = trim( (string) ( $atts['publish_date'] ?? '' ) );
		$moment         = '' === $date ? false : date_create_immutable( $date, wp_timezone() );
		$time           = false === $moment ? 0 : $moment->getTimestamp();
		$label          = false === $moment ? '' : $moment->format( 'Y-m-d H:i' );
		$is_dated_until = 'published_until' === $status && $time > 0;
		$is_dated_after = 'publish_after' === $status && $time > 0;
		if ( 'draft' === $status ) {
			return array( false, 'draft container kept hidden' );
		}
		if ( $is_dated_until ) {
			$has_ended = $now > $time;
			return $has_ended
				? array( false, sprintf( 'published until %s in Avada; kept hidden', $label ) )
				: array( true, sprintf( 'published until %s in Avada; stays visible (no scheduling in core)', $label ) );
		}
		if ( $is_dated_after ) {
			$is_waiting = $now < $time;
			return $is_waiting
				? array( false, sprintf( 'published after %s in Avada; kept hidden until shown by hand', $label ) )
				: array( true, '' );
		}
		return array( true, '' );
	}

	/**
	 * Whether a value means "not set".
	 *
	 * @param string $property Property.
	 * @param string $value    Value.
	 */
	private static function is_neutral( string $property, string $value ): bool {
		$value     = strtolower( trim( $value ) );
		$is_zero   = '0' === $value;
		$zero_kept = $is_zero && in_array( $property, self::ZERO_IS_SET, true );
		$neutral   = array_merge( self::NEUTRAL, self::NEUTRAL_BY_PROPERTY[ $property ] ?? array() );
		return ! $zero_kept && in_array( $value, $neutral, true );
	}

	/**
	 * Adds px to unitless lengths.
	 *
	 * @param string $property Property.
	 * @param string $value    Value.
	 */
	private static function unit( string $property, string $value ): string {
		$is_spacing     = str_starts_with( $property, 'spacing.' );
		$is_border      = str_starts_with( $property, 'border.' );
		$is_border_dim  = str_ends_with( $property, 'width' ) || str_contains( $property, 'radius' );
		$is_border_size = $is_border && $is_border_dim;
		$is_other_size  = in_array( $property, array( 'dimensions.minHeight', 'typography.fontSize', 'typography.letterSpacing' ), true );
		$is_length      = $is_spacing || $is_border_size || $is_other_size;
		$is_unitless    = (bool) preg_match( '/^-?\d+(\.\d+)?$/', $value );
		return $is_length && $is_unitless ? $value . 'px' : $value;
	}
}

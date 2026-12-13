<?php
/**
 * Decides which style values a target block keeps (D7, D22, D48).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Pro;

defined( 'ABSPATH' ) || exit;

/**
 * A style value is kept only if the target block declares support for it.
 */
final class StyleAnalyzer {

	/**
	 * Effects ByeByeBuilder Pro converts (D74); without it they are noted
	 * “Needs ByeByeBuilder Pro”.
	 */
	public const PRO_EFFECTS = array( 'animation', 'hover_animation', 'hover' );

	/**
	 * StyleSet property prefix → [ support paths (any), report label ].
	 */
	private const SUPPORT = array(
		'color.text'                => array( array( array( 'color', 'text' ) ), 'text color' ),
		'color.background'          => array( array( array( 'color', 'background' ) ), 'background color' ),
		'color.gradient'            => array( array( array( 'color', 'gradients' ) ), 'gradient' ),
		'typography.fontSize'       => array( array( array( 'typography', 'fontSize' ) ), 'font size' ),
		'typography.lineHeight'     => array( array( array( 'typography', 'lineHeight' ) ), 'line height' ),
		'typography.letterSpacing'  => array( array( array( 'typography', '__experimentalLetterSpacing' ), array( 'typography', 'letterSpacing' ) ), 'letter spacing' ),
		'typography.fontWeight'     => array( array( array( 'typography', '__experimentalFontWeight' ), array( 'typography', 'fontWeight' ) ), 'font weight' ),
		'typography.textTransform'  => array( array( array( 'typography', '__experimentalTextTransform' ), array( 'typography', 'textTransform' ) ), 'text transform' ),
		'typography.fontStyle'      => array( array( array( 'typography', '__experimentalFontStyle' ), array( 'typography', 'fontStyle' ) ), 'font style' ),
		'typography.fontFamily'     => array( array( array( 'typography', '__experimentalFontFamily' ), array( 'typography', 'fontFamily' ) ), 'font family' ),
		'typography.textDecoration' => array( array( array( 'typography', '__experimentalTextDecoration' ), array( 'typography', 'textDecoration' ) ), 'text decoration' ),
		'typography.textAlign'      => array( array( array( 'typography', 'textAlign' ) ), 'text alignment' ),
		'spacing.padding'           => array( array( array( 'spacing', 'padding' ) ), 'padding' ),
		'spacing.margin'            => array( array( array( 'spacing', 'margin' ) ), 'margin' ),
		'spacing.blockGap'          => array( array( array( 'spacing', 'blockGap' ) ), 'gap' ),
		'border.radius'             => array( array( array( '__experimentalBorder', 'radius' ), array( 'border', 'radius' ) ), 'border radius' ),
		'border.color'              => array( array( array( '__experimentalBorder', 'color' ), array( 'border', 'color' ) ), 'border' ),
		'border.style'              => array( array( array( '__experimentalBorder', 'style' ), array( 'border', 'style' ) ), 'border' ),
		'border'                    => array( array( array( '__experimentalBorder', 'width' ), array( 'border', 'width' ) ), 'border' ),
		'dimensions.minHeight'      => array( array( array( 'dimensions', 'minHeight' ) ), 'min height' ),
		'background.gradient'       => array( array( array( 'background', 'gradient' ) ), 'gradient' ),
		'background.attachment'     => array( array( array( 'background', 'backgroundImage' ) ), 'fixed background' ),
		'background.blendMode'      => array( array(), 'background blend mode' ),
		'background.video'          => array( array(), 'background video' ),
		'background'                => array( array( array( 'background', 'backgroundImage' ) ), 'background image' ),
		'shadow'                    => array( array( array( 'shadow' ) ), 'box shadow' ),
		'layout'                    => array( array(), 'element width' ),
	);

	/**
	 * Blocks that keep text alignment through an attribute before 7.0.
	 */
	private const TEXT_ALIGN_ATTRIBUTE = array( 'core/paragraph', 'core/heading', 'core/quote', 'core/verse', 'core/post-title', 'core/site-title' );

	/**
	 * Dropped settings for a node mapped to $block.
	 *
	 * @param Node         $node  Node.
	 * @param string       $block Target block.
	 * @param Capabilities $caps  Capabilities.
	 * @return array<int, array{label: string, unlock: string|null}>
	 */
	public static function dropped( Node $node, string $block, Capabilities $caps ): array {
		$type    = \WP_Block_Type_Registry::get_instance()->get_registered( $block );
		$dropped = array();
		$base    = $node->styles->get( 'base' );
		// Over an image the overlay layer always converts: a cover or an inner group (D87).
		$has_overlay = CoreBuilders::has_overlay( $node );
		foreach ( array_keys( $base ) as $property ) {
			$is_overlay = $has_overlay && 'background.gradient' === $property;
			if ( $is_overlay ) {
				continue;
			}
			[ $supported, $label ] = self::support( $type, $block, $property, $caps );
			if ( ! $supported ) {
				$dropped[ $label ] = null;
			}
		}
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			foreach ( array_keys( $node->styles->get( $state ) ) as $property ) {
				[ $supported, $label ] = self::support( $type, $block, $property, $caps );
				$full_label            = $state . ' ' . $label;
				if ( ! $supported ) {
					$dropped[ $full_label ] = null;
					continue;
				}
				if ( ! $caps->has_feature( 'responsive_styles' ) ) {
					$dropped[ $full_label ] = 'feature:responsive_styles';
				}
			}
		}
		if ( array() !== $node->styles->get( 'hover' ) ) {
			$dropped['hover styles'] = null;
		}
		/**
		 * Effect keys an extension converts itself, so they are not reported as
		 * dropped (e.g. ByeByeBuilder Pro's animations, D74).
		 *
		 * @param string[] $effects Effect keys (StyleSet::add_effect()).
		 */
		$handled = (array) apply_filters( 'byebyebuilder_handled_effects', array() );
		foreach ( $node->styles->effects() as $key => $label ) {
			$is_handled = in_array( $key, $handled, true );
			if ( $is_handled ) {
				continue;
			}
			$is_pro_effect          = in_array( $key, self::PRO_EFFECTS, true );
			$needs_pro              = $is_pro_effect && ! Pro::is_active();
			$full_label             = $needs_pro ? $label . ' (' . Pro::NOTE . ')' : $label;
			$dropped[ $full_label ] = null;
		}
		$has_css      = '' !== $node->styles->custom_css();
		$supports_css = $caps->has_feature( 'block_custom_css' );
		if ( $has_css && ! $supports_css ) {
			$dropped['custom CSS (reported)'] = 'feature:block_custom_css';
		}
		foreach ( self::visibility( $node, $caps ) as $label => $unlock ) {
			$dropped[ $label ] = $unlock;
		}
		$out = array();
		foreach ( $dropped as $label => $unlock ) {
			$out[] = array(
				'label'  => (string) $label,
				'unlock' => $unlock,
			);
		}
		return $out;
	}

	/**
	 * Dropped visibility rules (D22).
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 * @return array<string, string|null>
	 */
	private static function visibility( Node $node, Capabilities $caps ): array {
		$visibility = $node->visibility;
		if ( $visibility->is_default() ) {
			return array();
		}
		if ( $visibility->is_hidden_everywhere() ) {
			return $caps->has_feature( 'block_hidden' ) ? array() : array( 'hidden element (left out)' => 'feature:block_hidden' );
		}
		if ( $caps->has_feature( 'viewport_visibility' ) ) {
			return array();
		}
		$out = array();
		foreach ( $visibility->hidden_on() as $device ) {
			$out[ 'hide on ' . $device ] = 'feature:viewport_visibility';
		}
		return $out;
	}

	/**
	 * The custom color attribute of a block without color support (core/navigation
	 * keeps its colors in customTextColor / customBackgroundColor), else ''.
	 *
	 * @param \WP_Block_Type|null $type     Block type.
	 * @param string              $property StyleSet property.
	 */
	public static function color_attribute( ?\WP_Block_Type $type, string $property ): string {
		$attribute = match ( $property ) {
			'color.text'       => 'customTextColor',
			'color.background' => 'customBackgroundColor',
			default            => '',
		};
		if ( '' === $attribute || null === $type ) {
			return '';
		}
		$kind          = substr( $property, strlen( 'color.' ) );
		$has_support   = self::has_support( (array) $type->supports, array( 'color', $kind ) );
		$has_attribute = isset( $type->attributes[ $attribute ] );
		return ! $has_support && $has_attribute ? $attribute : '';
	}

	/**
	 * Whether a block keeps a StyleSet property, and the property's report label.
	 *
	 * @param string       $block    Block name.
	 * @param string       $property StyleSet property.
	 * @param Capabilities $caps     Capabilities.
	 * @return array{0: bool, 1: string}
	 */
	public static function supports( string $block, string $property, Capabilities $caps ): array {
		$type = \WP_Block_Type_Registry::get_instance()->get_registered( $block );
		return self::support( $type, $block, $property, $caps );
	}

	/**
	 * Whether the block supports a property, and its label.
	 *
	 * @param \WP_Block_Type|null $type     Block type.
	 * @param string              $block    Block name.
	 * @param string              $property StyleSet property.
	 * @param Capabilities        $caps     Capabilities.
	 * @return array{0: bool, 1: string}
	 */
	private static function support( ?\WP_Block_Type $type, string $block, string $property, Capabilities $caps ): array {
		$rule = null;
		foreach ( self::SUPPORT as $prefix => $candidate ) {
			$matches = $property === $prefix || str_starts_with( $property, $prefix . '.' );
			if ( $matches ) {
				$rule = $candidate;
				break;
			}
		}
		if ( null === $rule ) {
			return array( false, $property );
		}
		[ $paths, $label ] = $rule;
		$is_cover_style    = 'core/cover' === $block && in_array( $property, CoreBuilders::cover_styles( $caps ), true );
		if ( $is_cover_style ) {
			return array( true, $label );
		}
		$is_text_align  = 'typography.textAlign' === $property;
		$has_align_attr = in_array( $block, self::TEXT_ALIGN_ATTRIBUTE, true );
		if ( $is_text_align && $has_align_attr ) {
			return array( true, $label );
		}
		$is_background       = str_starts_with( $property, 'background.' );
		$supports_background = $caps->has_feature( 'background_image' );
		if ( $is_background && ! $supports_background ) {
			return array( false, $label );
		}
		$is_attachment = 'background.attachment' === $property;
		if ( $is_attachment && ! $caps->has_feature( 'background_attachment' ) ) {
			return array( false, $label );
		}
		$is_layered_gradient = 'background.gradient' === $property;
		if ( $is_layered_gradient && ! $caps->has_feature( 'background_gradient' ) ) {
			return array( false, $label );
		}
		// Child layout (width inside a flex row) applies to every block (layout support).
		$is_child_layout = str_starts_with( $property, 'layout.' );
		if ( $is_child_layout ) {
			return array( true, $label );
		}
		if ( null === $type ) {
			return array( false, $label );
		}
		$has_color_attribute = '' !== self::color_attribute( $type, $property );
		if ( $has_color_attribute ) {
			return array( true, $label );
		}
		foreach ( $paths as $path ) {
			if ( self::has_support( (array) $type->supports, $path ) ) {
				return array( true, $label );
			}
		}
		return array( false, $label );
	}

	/**
	 * Color features that are on unless a block sets them to false.
	 */
	private const COLOR_DEFAULTS = array( 'text', 'background' );

	/**
	 * Support lookup that treats `group: true` as "all of the group".
	 *
	 * @param array<string, mixed> $supports Block supports.
	 * @param array<int, string>   $path     Path.
	 */
	private static function has_support( array $supports, array $path ): bool {
		$value = $supports;
		foreach ( $path as $depth => $segment ) {
			if ( true === $value ) {
				return true;
			}
			$has_segment = is_array( $value ) && array_key_exists( $segment, $value );
			if ( ! $has_segment ) {
				// Core turns text and background color on whenever `color` is declared (wp_register_colors_support).
				$is_color_group  = 1 === $depth && 'color' === $path[0];
				$is_default_on   = in_array( $segment, self::COLOR_DEFAULTS, true );
				$is_declared_set = is_array( $value );
				return $is_color_group && $is_default_on && $is_declared_set;
			}
			$value = $value[ $segment ];
		}
		$is_on           = true === $value;
		$is_filled_list  = is_array( $value ) && array() !== $value;
		$is_filled_value = is_string( $value ) && '' !== $value;
		return $is_on || $is_filled_list || $is_filled_value;
	}
}

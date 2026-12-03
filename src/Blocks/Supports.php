<?php
/**
 * Renders block-support attributes (color, typography, spacing, border, …)
 * into the classes and inline styles the editor's save() would write.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Class and style output for block supports.
 */
final class Supports {

	public const ALL = array( 'border', 'color', 'dimensions', 'spacing', 'typography', 'shadow' );

	/**
	 * Color classes in the order getColorClassesAndStyles() emits them.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return array<int, string>
	 */
	public static function color_classes( array $attrs ): array {
		$style          = (array) ( $attrs['style']['color'] ?? array() );
		$text_preset    = (string) ( $attrs['textColor'] ?? '' );
		$background     = (string) ( $attrs['backgroundColor'] ?? '' );
		$gradient       = (string) ( $attrs['gradient'] ?? '' );
		$has_text       = '' !== $text_preset || ! empty( $style['text'] );
		$has_gradient   = '' !== $gradient || ! empty( $style['gradient'] );
		$has_background = '' !== $background || ! empty( $style['background'] ) || $has_gradient;
		$has_link_color = ! empty( $attrs['style']['elements']['link']['color'] );
		$show_bg_class  = '' !== $background && ! $has_gradient;
		$classes        = array();
		if ( '' !== $text_preset ) {
			$classes[] = 'has-' . $text_preset . '-color';
		}
		if ( '' !== $gradient ) {
			$classes[] = 'has-' . $gradient . '-gradient-background';
		}
		if ( $show_bg_class ) {
			$classes[] = 'has-' . $background . '-background-color';
		}
		if ( $has_text ) {
			$classes[] = 'has-text-color';
		}
		if ( $has_background ) {
			$classes[] = 'has-background';
		}
		if ( $has_link_color ) {
			$classes[] = 'has-link-color';
		}
		return $classes;
	}

	/**
	 * Font family preset class.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return array<int, string>
	 */
	public static function font_family_classes( array $attrs ): array {
		return empty( $attrs['fontFamily'] ) ? array() : array( 'has-' . $attrs['fontFamily'] . '-font-family' );
	}

	/**
	 * Font size preset class.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return array<int, string>
	 */
	public static function font_size_classes( array $attrs ): array {
		return empty( $attrs['fontSize'] ) ? array() : array( 'has-' . $attrs['fontSize'] . '-font-size' );
	}

	/**
	 * Border color classes.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 * @return array<int, string>
	 */
	public static function border_classes( array $attrs ): array {
		$preset    = (string) ( $attrs['borderColor'] ?? '' );
		$has_color = '' !== $preset || ! empty( $attrs['style']['border']['color'] );
		$classes   = array();
		if ( $has_color ) {
			$classes[] = 'has-border-color';
		}
		if ( '' !== $preset ) {
			$classes[] = 'has-' . $preset . '-border-color';
		}
		return $classes;
	}

	/**
	 * Inline style for the given support groups.
	 *
	 * @param array<string, mixed> $attrs  Block attributes.
	 * @param array<int, string>   $groups Support groups.
	 */
	public static function inline_style( array $attrs, array $groups = self::ALL ): string {
		return Css::compile( (array) ( $attrs['style'] ?? array() ), $groups );
	}

	/**
	 * Text alignment value, from the 7.0+ typography support or legacy attributes.
	 *
	 * @param array<string, mixed> $attrs Block attributes.
	 */
	public static function text_align( array $attrs ): string {
		return (string) ( $attrs['style']['typography']['textAlign'] ?? '' );
	}
}

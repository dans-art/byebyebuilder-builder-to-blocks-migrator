<?php
/**
 * Inline CSS for saved block markup, in the property order of the JS style
 * engine (@wordpress/style-engine), so the output matches save() exactly.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Compiles a block `style` attribute into a CSS declaration string.
 */
final class Css {

	private const SIDES   = array( 'top', 'right', 'bottom', 'left' );
	private const CORNERS = array(
		'topLeft'     => 'top-left',
		'topRight'    => 'top-right',
		'bottomLeft'  => 'bottom-left',
		'bottomRight' => 'bottom-right',
	);

	private const TYPOGRAPHY = array(
		'fontSize'       => 'font-size',
		'fontStyle'      => 'font-style',
		'fontWeight'     => 'font-weight',
		'fontFamily'     => 'font-family',
		'letterSpacing'  => 'letter-spacing',
		'lineHeight'     => 'line-height',
		'textColumns'    => 'column-count',
		'textDecoration' => 'text-decoration',
		'textTransform'  => 'text-transform',
		'writingMode'    => 'writing-mode',
	);

	/**
	 * Compiles the style attribute.
	 *
	 * @param array<string, mixed> $style  Block style attribute.
	 * @param array<int, string>   $groups Groups to include (border, color, dimensions, spacing, typography, shadow).
	 */
	public static function compile( array $style, array $groups ): string {
		$declarations = array();
		$wants        = array_flip( $groups );
		if ( isset( $wants['border'] ) ) {
			$declarations = array_merge( $declarations, self::border( (array) ( $style['border'] ?? array() ) ) );
		}
		if ( isset( $wants['color'] ) ) {
			$color = (array) ( $style['color'] ?? array() );
			self::add( $declarations, 'color', $color['text'] ?? null );
			self::add( $declarations, 'background', $color['gradient'] ?? null );
			self::add( $declarations, 'background-color', $color['background'] ?? null );
		}
		if ( isset( $wants['dimensions'] ) ) {
			$dimensions = (array) ( $style['dimensions'] ?? array() );
			self::add( $declarations, 'min-height', $dimensions['minHeight'] ?? null );
			self::add( $declarations, 'aspect-ratio', $dimensions['aspectRatio'] ?? null );
		}
		if ( isset( $wants['spacing'] ) ) {
			$spacing      = (array) ( $style['spacing'] ?? array() );
			$declarations = array_merge( $declarations, self::box( 'margin', $spacing['margin'] ?? null ), self::box( 'padding', $spacing['padding'] ?? null ) );
		}
		if ( isset( $wants['typography'] ) ) {
			$typography = (array) ( $style['typography'] ?? array() );
			foreach ( self::TYPOGRAPHY as $key => $property ) {
				self::add( $declarations, $property, $typography[ $key ] ?? null );
			}
		}
		if ( isset( $wants['shadow'] ) ) {
			self::add( $declarations, 'box-shadow', $style['shadow'] ?? null );
		}
		$parts = array();
		foreach ( $declarations as $property => $value ) {
			$parts[] = $property . ':' . $value;
		}
		return implode( ';', $parts );
	}

	/**
	 * Border: color, style, width, radius, then per-side borders.
	 *
	 * @param array<string, mixed> $border Border style.
	 * @return array<string, string>
	 */
	private static function border( array $border ): array {
		$out = array();
		self::add( $out, 'border-color', $border['color'] ?? null );
		self::add( $out, 'border-style', $border['style'] ?? null );
		self::add( $out, 'border-width', $border['width'] ?? null );
		$radius = $border['radius'] ?? null;
		if ( is_array( $radius ) ) {
			foreach ( self::CORNERS as $key => $corner ) {
				self::add( $out, 'border-' . $corner . '-radius', $radius[ $key ] ?? null );
			}
		} else {
			self::add( $out, 'border-radius', $radius );
		}
		foreach ( self::SIDES as $side ) {
			$values = (array) ( $border[ $side ] ?? array() );
			self::add( $out, "border-{$side}-color", $values['color'] ?? null );
			self::add( $out, "border-{$side}-style", $values['style'] ?? null );
			self::add( $out, "border-{$side}-width", $values['width'] ?? null );
		}
		return $out;
	}

	/**
	 * Box values (margin, padding): string shorthand or per side in TRBL order.
	 *
	 * @param string $property margin or padding.
	 * @param mixed  $value    String or side map.
	 * @return array<string, string>
	 */
	private static function box( string $property, mixed $value ): array {
		$out = array();
		if ( ! is_array( $value ) ) {
			self::add( $out, $property, $value );
			return $out;
		}
		foreach ( self::SIDES as $side ) {
			self::add( $out, $property . '-' . $side, $value[ $side ] ?? null );
		}
		return $out;
	}

	/**
	 * Adds one declaration when the value is set.
	 *
	 * @param array<string, string> $out      Declarations.
	 * @param string                $property CSS property.
	 * @param mixed                 $value    Value.
	 */
	private static function add( array &$out, string $property, mixed $value ): void {
		$is_set = is_scalar( $value ) && '' !== (string) $value;
		if ( $is_set ) {
			$out[ $property ] = self::value( (string) $value );
		}
	}

	/**
	 * Converts preset references (var:preset|spacing|40) into CSS variables.
	 *
	 * @param string $value Value.
	 */
	public static function value( string $value ): string {
		$is_preset = str_starts_with( $value, 'var:' );
		if ( ! $is_preset ) {
			return $value;
		}
		$path = explode( '|', substr( $value, 4 ) );
		return 'var(--wp--' . implode( '--', array_map( '_wp_to_kebab_case', $path ) ) . ')';
	}
}

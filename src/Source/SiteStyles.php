<?php
/**
 * Builder site styles in a neutral form (D85).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source;

defined( 'ABSPATH' ) || exit;

/**
 * Site-wide styles of a builder (Elementor kit, Avada global options), per
 * element: body, link, link:hover, button, button:hover, heading, h1 … h6.
 * Each element maps style properties (the IR's names, e.g. color.text,
 * typography.fontSize, border.radius, spacing.padding.top) to CSS values.
 * Font families are family names; the writer turns them into theme presets.
 */
final class SiteStyles {

	/**
	 * Elements and their path in theme.json styles.
	 */
	public const ELEMENTS = array(
		'body'         => array(),
		'link'         => array( 'elements', 'link' ),
		'link:hover'   => array( 'elements', 'link', ':hover' ),
		'button'       => array( 'elements', 'button' ),
		'button:hover' => array( 'elements', 'button', ':hover' ),
		'heading'      => array( 'elements', 'heading' ),
		'h1'           => array( 'elements', 'h1' ),
		'h2'           => array( 'elements', 'h2' ),
		'h3'           => array( 'elements', 'h3' ),
		'h4'           => array( 'elements', 'h4' ),
		'h5'           => array( 'elements', 'h5' ),
		'h6'           => array( 'elements', 'h6' ),
		'paragraph'    => array( 'blocks', 'core/paragraph' ),
		'quote'        => array( 'blocks', 'core/quote' ),
		'input'        => array( 'elements', 'textInput' ),
	);

	/**
	 * Element name of the content widths, which are a setting and not a style.
	 */
	public const LAYOUT = 'layout';

	/**
	 * Element name of the font scaling, also a setting: 'fluid' => 'false' turns
	 * it off, fluid.* set where texts start and stop shrinking.
	 */
	public const SCALING = 'scaling';

	/**
	 * Properties that are carried over (theme.json style paths).
	 */
	public const PROPERTIES = array(
		'color.text',
		'color.background',
		'color.gradient',
		'typography.fontFamily',
		'typography.fontSize',
		'typography.fontWeight',
		'typography.fontStyle',
		'typography.lineHeight',
		'typography.letterSpacing',
		'typography.textTransform',
		'typography.textDecoration',
		'border.width',
		'border.style',
		'border.color',
		'border.radius',
		'border.radius.topLeft',
		'border.radius.topRight',
		'border.radius.bottomRight',
		'border.radius.bottomLeft',
		'border.top.width',
		'border.right.width',
		'border.bottom.width',
		'border.left.width',
		'border.left.style',
		'border.left.color',
		'spacing.padding.top',
		'spacing.padding.right',
		'spacing.padding.bottom',
		'spacing.padding.left',
		'spacing.margin.top',
		'spacing.margin.bottom',
		'spacing.blockGap',
		'shadow',
		'fluid',
		'fluid.minViewportWidth',
		'fluid.maxViewportWidth',
		'fluid.minFontSize',
		'contentSize',
		'wideSize',
	);

	/**
	 * Keeps known elements and properties with a value.
	 *
	 * @param array<string, array<string, string>> $styles Styles per element.
	 * @return array<string, array<string, string>>
	 */
	public static function clean( array $styles ): array {
		$clean = array();
		foreach ( $styles as $element => $values ) {
			$is_known_element = isset( self::ELEMENTS[ $element ] ) || in_array( $element, array( self::LAYOUT, self::SCALING ), true );
			if ( ! $is_known_element ) {
				continue;
			}
			foreach ( $values as $property => $value ) {
				$value    = trim( (string) $value );
				$is_known = in_array( $property, self::PROPERTIES, true );
				$is_set   = '' !== $value;
				if ( $is_known && $is_set ) {
					$clean[ $element ][ $property ] = $value;
				}
			}
		}
		return $clean;
	}

	/**
	 * Padding from four sides.
	 *
	 * @param array<string, string> $sides top, right, bottom, left (CSS values, '' = not set).
	 * @return array<string, string>
	 */
	public static function padding( array $sides ): array {
		$values = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$values[ 'spacing.padding.' . $side ] = (string) ( $sides[ $side ] ?? '' );
		}
		return array_filter( $values, static fn( string $value ): bool => '' !== $value );
	}

	/**
	 * Border width from four sides: one value when all are equal.
	 *
	 * @param array<string, string> $sides top, right, bottom, left.
	 * @return array<string, string>
	 */
	public static function border_width( array $sides ): array {
		$values = array();
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$values[ $side ] = (string) ( $sides[ $side ] ?? '' );
		}
		$set = array_filter( $values, static fn( string $value ): bool => '' !== $value );
		if ( array() === $set ) {
			return array();
		}
		$is_uniform = 4 === count( $set ) && 1 === count( array_unique( $set ) );
		if ( $is_uniform ) {
			return array( 'border.width' => $set['top'] );
		}
		$result = array();
		foreach ( $set as $side => $value ) {
			$result[ 'border.' . $side . '.width' ] = $value;
		}
		return $result;
	}

	/**
	 * Border radius from four corners: one value when all are equal.
	 *
	 * @param array<string, string> $corners topLeft, topRight, bottomRight, bottomLeft.
	 * @return array<string, string>
	 */
	public static function radius( array $corners ): array {
		$values = array();
		foreach ( array( 'topLeft', 'topRight', 'bottomRight', 'bottomLeft' ) as $corner ) {
			$values[ $corner ] = (string) ( $corners[ $corner ] ?? '' );
		}
		$set = array_filter( $values, static fn( string $value ): bool => '' !== $value );
		if ( array() === $set ) {
			return array();
		}
		$is_uniform = 4 === count( $set ) && 1 === count( array_unique( $set ) );
		if ( $is_uniform ) {
			return array( 'border.radius' => $set['topLeft'] );
		}
		$result = array();
		foreach ( $set as $corner => $value ) {
			$result[ 'border.radius.' . $corner ] = $value;
		}
		return $result;
	}

	/**
	 * CSS gradient.
	 *
	 * @param string                            $type     linear or radial.
	 * @param string                            $angle    Linear angle, e.g. 180deg.
	 * @param string                            $position Radial position, e.g. center center.
	 * @param array<int, array{string, string}> $stops    Color and position (e.g. 0%) per stop.
	 */
	public static function gradient( string $type, string $angle, string $position, array $stops ): string {
		$parts = array();
		foreach ( $stops as [ $color, $at ] ) {
			if ( '' !== $color ) {
				$parts[] = trim( $color . ' ' . $at );
			}
		}
		if ( count( $parts ) < 2 ) {
			return '';
		}
		$is_radial = 'radial' === $type;
		$shape     = $is_radial ? 'radial-gradient(at ' . ( '' !== $position ? $position : 'center center' ) : 'linear-gradient(' . ( '' !== $angle ? $angle : '180deg' );
		return $shape . ', ' . implode( ', ', $parts ) . ')';
	}
}

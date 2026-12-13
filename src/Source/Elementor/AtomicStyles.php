<?php
/**
 * Elementor V4 atomic styles → StyleSet, layout and visibility (§5, §7).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\IR\Visibility;

defined( 'ABSPATH' ) || exit;

/**
 * An atomic element's look comes from style classes: the element type's base
 * styles, global classes and its own local classes, applied in that order.
 * Each style has variants per breakpoint and state with typed props
 * (`{$$type, value}`). Layout props (display, flex, grid) go to the container
 * props; `display: none` per breakpoint becomes visibility.
 */
final class AtomicStyles {

	/**
	 * Breakpoint → state. Laptop and widescreen have no core equivalent.
	 */
	private const BREAKPOINTS = array(
		''             => 'base',
		'desktop'      => 'base',
		'tablet'       => 'tablet',
		'tablet_extra' => 'tablet',
		'mobile'       => 'mobile',
		'mobile_extra' => 'mobile',
	);

	/**
	 * Props → StyleSet property (scalar values).
	 */
	private const SCALARS = array(
		'color'           => 'color.text',
		'font-size'       => 'typography.fontSize',
		'line-height'     => 'typography.lineHeight',
		'letter-spacing'  => 'typography.letterSpacing',
		'font-weight'     => 'typography.fontWeight',
		'text-transform'  => 'typography.textTransform',
		'font-style'      => 'typography.fontStyle',
		'font-family'     => 'typography.fontFamily',
		'text-decoration' => 'typography.textDecoration',
		'text-align'      => 'typography.textAlign',
		'border-color'    => 'border.color',
		'border-style'    => 'border.style',
		'min-height'      => 'dimensions.minHeight',
	);

	/**
	 * Props that shape a container's layout (read from the base state).
	 */
	private const LAYOUT = array( 'display', 'flex-direction', 'justify-content', 'align-items', 'flex-wrap', 'gap', 'grid-template-columns', 'width' );

	/**
	 * Props without a block style, reported as effects.
	 */
	private const EFFECTS = array(
		'box-shadow'      => 'box shadow',
		'opacity'         => 'opacity',
		'transform'       => 'transform',
		'transition'      => 'transition',
		'filter'          => 'filter',
		'backdrop-filter' => 'backdrop filter',
		'mix-blend-mode'  => 'blend mode',
		'position'        => 'position',
		'z-index'         => 'z-index',
		'clip-path'       => 'clip path',
		'overflow'        => 'overflow',
		'word-spacing'    => 'word spacing',
		'column-count'    => 'text columns',
		'stroke'          => 'SVG stroke',
	);

	/**
	 * Box sides: logical → physical.
	 */
	private const SIDES = array(
		'block-start'  => 'top',
		'inline-end'   => 'right',
		'block-end'    => 'bottom',
		'inline-start' => 'left',
	);

	/**
	 * Corners: logical → block attribute keys.
	 */
	private const CORNERS = array(
		'start-start' => 'topLeft',
		'start-end'   => 'topRight',
		'end-start'   => 'bottomLeft',
		'end-end'     => 'bottomRight',
	);

	/**
	 * Global variables by ID (kit meta), loaded once.
	 *
	 * @var array<string, array<string, mixed>>|null
	 */
	private static ?array $variables = null;

	/**
	 * Resolved look of an element.
	 *
	 * @var StyleSet
	 */
	public StyleSet $styles;

	/**
	 * Layout props per state (display, flex-direction, …) as CSS strings.
	 *
	 * @var array<string, array<string, string>>
	 */
	public array $layout = array();

	/**
	 * Notes (unresolved classes or variables, dropped variants).
	 *
	 * @var array<int, string>
	 */
	public array $notes = array();

	/**
	 * Hidden per device (display: none).
	 *
	 * @var array<string, bool>
	 */
	private array $hidden = array();

	/**
	 * Whether the element type's base styles are being applied.
	 *
	 * @var bool
	 */
	private bool $is_base = false;

	/**
	 * Resolves the styles of an element.
	 *
	 * @param array<string, mixed> $element Element data.
	 * @param string               $type    Element or widget type.
	 */
	public function __construct( array $element, string $type ) {
		$this->styles = new StyleSet();
		$classes      = (array) ( AtomicProps::value( $element['settings']['classes'] ?? null ) ?? array() );
		$local        = (array) ( $element['styles'] ?? array() );
		$globals      = self::global_classes( array_values( array_diff( array_map( 'strval', $classes ), array_keys( $local ) ) ) );
		$base         = array_values( self::base_styles( $type ) );
		$ordered      = array_values( $globals );
		foreach ( $classes as $class ) {
			if ( isset( $local[ $class ] ) ) {
				$ordered[] = $local[ $class ];
			} elseif ( ! isset( $globals[ $class ] ) ) {
				$this->notes[] = sprintf( 'style class %s not found', $class );
			}
		}
		$this->is_base = true;
		foreach ( $base as $style ) {
			foreach ( (array) ( $style['variants'] ?? array() ) as $variant ) {
				$this->variant( (array) $variant );
			}
		}
		$this->is_base = false;
		foreach ( $ordered as $style ) {
			foreach ( (array) ( $style['variants'] ?? array() ) as $variant ) {
				$this->variant( (array) $variant );
			}
		}
	}

	/**
	 * Visibility from display: none.
	 */
	public function visibility(): Visibility {
		return new Visibility( empty( $this->hidden['base'] ), empty( $this->hidden['tablet'] ), empty( $this->hidden['mobile'] ) );
	}

	/**
	 * Layout value of the base state (falling back to '').
	 *
	 * @param string $prop Prop.
	 */
	public function layout( string $prop ): string {
		return (string) ( $this->layout['base'][ $prop ] ?? '' );
	}

	/**
	 * Applies one variant.
	 *
	 * @param array<string, mixed> $variant Variant.
	 */
	private function variant( array $variant ): void {
		$breakpoint = (string) ( $variant['meta']['breakpoint'] ?? '' );
		$state      = (string) ( $variant['meta']['state'] ?? '' );
		$target     = self::BREAKPOINTS[ $breakpoint ] ?? null;
		if ( null === $target ) {
			$this->notes[] = sprintf( '%s styles dropped', $breakpoint );
			return;
		}
		if ( '' !== $state ) {
			$is_hover = 'hover' === $state && 'base' === $target;
			if ( ! $is_hover ) {
				$this->notes[] = sprintf( '%s styles dropped', $state );
				return;
			}
			$target = 'hover';
		}
		foreach ( (array) ( $variant['props'] ?? array() ) as $prop => $value ) {
			$this->prop( $target, (string) $prop, $value );
		}
		$css = AtomicProps::value( $variant['custom_css'] ?? null );
		$raw = is_array( $css ) ? (string) ( $css['raw'] ?? '' ) : (string) $css;
		if ( '' !== trim( $raw ) ) {
			$decoded = base64_decode( $raw, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Elementor stores custom CSS base64-encoded.
			$this->styles->set_custom_css( trim( $this->styles->custom_css() . "\n" . ( false !== $decoded ? $decoded : $raw ) ) );
		}
	}

	/**
	 * Applies one prop.
	 *
	 * @param string $state State.
	 * @param string $prop  Prop.
	 * @param mixed  $value Typed value.
	 */
	private function prop( string $state, string $prop, $value ): void {
		if ( in_array( $prop, self::LAYOUT, true ) ) {
			$css = self::css( $value );
			if ( 'display' === $prop && 'none' === $css ) {
				$this->hidden[ $state ] = true;
			}
			if ( '' !== $css ) {
				$this->layout[ $state ][ $prop ] = $css;
			}
			return;
		}
		if ( isset( self::SCALARS[ $prop ] ) ) {
			$this->set( $state, self::SCALARS[ $prop ], self::css( $value ) );
			return;
		}
		switch ( $prop ) {
			case 'padding':
			case 'margin':
				$this->box( $state, 'spacing.' . $prop, $value );
				return;
			case 'border-width':
				$this->box( $state, 'border.width', $value );
				return;
			case 'border-radius':
				$this->radius( $state, $value );
				return;
			case 'background':
				$this->background( $state, $value );
				return;
		}
		if ( isset( self::EFFECTS[ $prop ] ) ) {
			$this->styles->add_effect( $prop, self::EFFECTS[ $prop ] );
		}
	}

	/**
	 * Sets a non-empty value.
	 *
	 * @param string $state    State.
	 * @param string $property Property.
	 * @param string $value    Value.
	 */
	private function set( string $state, string $property, string $value ): void {
		$is_empty = '' === $value;
		// Base styles reset browser defaults (margin 0, border none); block themes handle those.
		$is_reset = $this->is_base && self::is_reset( $value );
		if ( $is_empty || $is_reset ) {
			return;
		}
		$this->styles->set( $state, $property, $value );
	}

	/**
	 * Whether a value only resets a browser default.
	 *
	 * @param string $value CSS value.
	 */
	private static function is_reset( string $value ): bool {
		$is_zero    = 1 === preg_match( '/^0(\.0+)?([a-z%]+)?$/', $value );
		$is_keyword = in_array( $value, array( 'none', 'transparent', 'normal', 'inherit', 'initial', 'unset' ), true );
		return $is_zero || $is_keyword;
	}

	/**
	 * Padding, margin or border width: one size or four sides.
	 *
	 * @param string $state    State.
	 * @param string $property Base property.
	 * @param mixed  $value    Typed value.
	 */
	private function box( string $state, string $property, $value ): void {
		$is_sides = is_array( $value ) && in_array( $value['$$type'] ?? '', array( 'dimensions', 'border-width' ), true );
		if ( ! $is_sides ) {
			$css = self::css( $value );
			if ( 'border.width' === $property ) {
				$this->set( $state, $property, $css );
				return;
			}
			foreach ( self::SIDES as $side ) {
				$this->set( $state, $property . '.' . $side, $css );
			}
			return;
		}
		foreach ( self::SIDES as $logical => $side ) {
			$this->set( $state, $property . '.' . $side, self::css( $value['value'][ $logical ] ?? null ) );
		}
	}

	/**
	 * Border radius: one size or four corners.
	 *
	 * @param string $state State.
	 * @param mixed  $value Typed value.
	 */
	private function radius( string $state, $value ): void {
		$is_corners = is_array( $value ) && str_starts_with( (string) ( $value['$$type'] ?? '' ), 'border-radius' );
		if ( ! $is_corners ) {
			$this->set( $state, 'border.radius', self::css( $value ) );
			return;
		}
		foreach ( self::CORNERS as $logical => $corner ) {
			$this->set( $state, 'border.radius.' . $corner, self::css( $value['value'][ $logical ] ?? null ) );
		}
	}

	/**
	 * Background color; image and gradient overlays are reported.
	 *
	 * @param string $state State.
	 * @param mixed  $value Typed value.
	 */
	private function background( string $state, $value ): void {
		$background = is_array( $value ) ? (array) ( $value['value'] ?? array() ) : array();
		$this->set( $state, 'color.background', self::css( $background['color'] ?? null ) );
		if ( ! empty( $background['background-overlay'] ) ) {
			$this->styles->add_effect( 'background-overlay', 'background image or gradient overlay' );
		}
	}

	/**
	 * CSS string of a typed value ('' when unknown).
	 *
	 * @param mixed $value Typed value.
	 */
	public static function css( $value ): string {
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? (string) $value : '';
		}
		$type  = (string) ( $value['$$type'] ?? '' );
		$inner = $value['value'] ?? null;
		if ( str_starts_with( $type, 'global-' ) && str_ends_with( $type, '-variable' ) ) {
			return self::variable( (string) $inner );
		}
		switch ( $type ) {
			case 'size':
			case 'grid-track-size':
				return self::size( (array) $inner, $type );
			case 'layout-direction':
				return self::css( $inner['row'] ?? $inner['column'] ?? null );
			case 'font-family':
			case 'color':
			case 'string':
			case 'number':
				return is_scalar( $inner ) ? (string) $inner : '';
		}
		return '';
	}

	/**
	 * Size value. A grid track size of n fr means n equal columns.
	 *
	 * @param array<string, mixed> $size Size.
	 * @param string               $type size or grid-track-size.
	 */
	private static function size( array $size, string $type ): string {
		$amount = $size['size'] ?? '';
		$unit   = (string) ( $size['unit'] ?? 'px' );
		if ( 'grid-track-size' === $type && 'fr' === $unit ) {
			return 'repeat(' . (int) $amount . ', 1fr)';
		}
		if ( 'custom' === $unit ) {
			return is_scalar( $amount ) ? (string) $amount : '';
		}
		if ( 'auto' === $unit ) {
			return 'auto';
		}
		$is_number = is_numeric( $amount );
		return $is_number ? ( 0 + $amount ) . $unit : '';
	}

	/**
	 * Value of a global variable, '' when it is missing or deleted.
	 *
	 * @param string $id Variable ID.
	 */
	private static function variable( string $id ): string {
		if ( null === self::$variables ) {
			$kit             = (int) get_option( 'elementor_active_kit', 0 );
			$stored          = $kit > 0 ? get_post_meta( $kit, '_elementor_global_variables', true ) : array();
			$stored          = is_string( $stored ) ? json_decode( $stored, true ) : $stored;
			self::$variables = is_array( $stored ) ? (array) ( $stored['data'] ?? array() ) : array();
		}
		$variable   = (array) ( self::$variables[ $id ] ?? array() );
		$is_deleted = ! empty( $variable['deleted'] );
		if ( $is_deleted ) {
			return '';
		}
		$value = $variable['value'] ?? '';
		return is_array( $value ) ? self::css( $value ) : (string) $value;
	}

	/**
	 * The element type's base styles (Elementor's own defaults). Falls back to
	 * the built-in layout defaults when Elementor is not loaded or does not
	 * register the type (e.g. its experiment was switched off after the page
	 * was built).
	 *
	 * @param string $type Type.
	 * @return array<string, array<string, mixed>>
	 */
	private static function base_styles( string $type ): array {
		$fallback = self::BASE_FALLBACK[ $type ] ?? array();
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return $fallback;
		}
		$elementor = \Elementor\Plugin::$instance;
		$object    = $elementor->widgets_manager->get_widget_types( $type ) ?? $elementor->elements_manager->get_element_types( $type );
		$has_base  = null !== $object && method_exists( $object, 'get_base_styles' );
		return $has_base ? (array) $object->get_base_styles() : $fallback;
	}

	/**
	 * Layout defaults used when Elementor is not loaded.
	 */
	private const BASE_FALLBACK = array(
		'e-flexbox' => array(
			array(
				'variants' => array(
					array(
						'meta'  => array( 'breakpoint' => null ),
						'props' => array(
							'display'        => array(
								'$$type' => 'string',
								'value'  => 'flex',
							),
							'flex-direction' => array(
								'$$type' => 'string',
								'value'  => 'row',
							),
						),
					),
				),
			),
		),
		'e-grid'    => array(
			array(
				'variants' => array(
					array(
						'meta'  => array( 'breakpoint' => null ),
						'props' => array(
							'display'               => array(
								'$$type' => 'string',
								'value'  => 'grid',
							),
							'grid-template-columns' => array(
								'$$type' => 'grid-track-size',
								'value'  => array(
									'size' => 3,
									'unit' => 'fr',
								),
							),
						),
					),
				),
			),
		),
	);

	/**
	 * Global classes by ID (needs Elementor's repository).
	 *
	 * @param array<int, string> $ids Class IDs.
	 * @return array<string, array<string, mixed>>
	 */
	private static function global_classes( array $ids ): array {
		if ( array() === $ids ) {
			return array();
		}
		if ( ! class_exists( '\Elementor\Modules\GlobalClasses\Global_Classes_Repository' ) ) {
			return array();
		}
		try {
			$found = \Elementor\Modules\GlobalClasses\Global_Classes_Repository::make()->get_by_ids( $ids );
		} catch ( \Throwable $error ) {
			return array();
		}
		$ordered = array();
		foreach ( $ids as $id ) {
			if ( isset( $found[ $id ] ) ) {
				$ordered[ $id ] = (array) $found[ $id ];
			}
		}
		return $ordered;
	}
}

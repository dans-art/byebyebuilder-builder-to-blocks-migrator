<?php
/**
 * Builder-neutral style values of an IR node.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\IR;

defined( 'ABSPATH' ) || exit;

/**
 * Normalized style values keyed by state (base, tablet, mobile, hover).
 *
 * Property keys follow the block `style` attribute paths, flattened with dots:
 * 'color.text', 'color.background', 'color.gradient', 'typography.fontSize',
 * 'spacing.padding.top', 'border.radius', 'dimensions.minHeight',
 * 'background.image', 'shadow', … Values are CSS strings with units.
 *
 * Effects (animation, parallax, sticky, …) and custom CSS have no block
 * equivalent before WP 7.0 and are kept apart.
 */
final class StyleSet {

	public const STATES = array( 'base', 'tablet', 'mobile', 'hover' );

	/**
	 * Values per state.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $values = array(
		'base'   => array(),
		'tablet' => array(),
		'mobile' => array(),
		'hover'  => array(),
	);

	/**
	 * Effects with a human label, e.g. [ 'animation' => 'entrance animation' ].
	 *
	 * @var array<string, string>
	 */
	private array $effects = array();

	/**
	 * User-written element CSS.
	 *
	 * @var string
	 */
	private string $custom_css = '';

	/**
	 * Sets one value.
	 *
	 * @param string $state    base, tablet, mobile, hover.
	 * @param string $property Flattened property path.
	 * @param string $value    CSS value.
	 */
	public function set( string $state, string $property, string $value ): self {
		$is_known_state = in_array( $state, self::STATES, true );
		$is_empty       = '' === trim( $value );
		if ( $is_known_state && ! $is_empty ) {
			$this->values[ $state ][ $property ] = trim( $value );
		}
		return $this;
	}

	/**
	 * Removes one value.
	 *
	 * @param string $state    base, tablet, mobile, hover.
	 * @param string $property Flattened property path.
	 */
	public function remove( string $state, string $property ): self {
		unset( $this->values[ $state ][ $property ] );
		return $this;
	}

	/**
	 * Records an effect that has no core equivalent.
	 *
	 * @param string $key   Machine key.
	 * @param string $label Report label.
	 */
	public function add_effect( string $key, string $label ): self {
		$this->effects[ $key ] = $label;
		return $this;
	}

	/**
	 * Sets the element's custom CSS.
	 *
	 * @param string $css CSS.
	 */
	public function set_custom_css( string $css ): self {
		$this->custom_css = trim( $css );
		return $this;
	}

	/**
	 * Values of one state.
	 *
	 * @param string $state State.
	 * @return array<string, string>
	 */
	public function get( string $state ): array {
		return $this->values[ $state ] ?? array();
	}

	/**
	 * Effects.
	 *
	 * @return array<string, string>
	 */
	public function effects(): array {
		return $this->effects;
	}

	/**
	 * Custom CSS.
	 */
	public function custom_css(): string {
		return $this->custom_css;
	}

	/**
	 * Top-level groups used in a state ('color', 'spacing', …).
	 *
	 * @param string $state State.
	 * @return array<int, string>
	 */
	public function groups( string $state ): array {
		$groups = array();
		foreach ( array_keys( $this->get( $state ) ) as $property ) {
			$groups[ strtok( $property, '.' ) ] = true;
		}
		return array_keys( $groups );
	}

	/**
	 * Whether nothing is set.
	 */
	public function is_empty(): bool {
		$has_values = array_filter( $this->values ) !== array();
		return ! $has_values && array() === $this->effects && '' === $this->custom_css;
	}

	/**
	 * Array form for reports and debugging.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array_filter(
			array(
				'values'     => array_filter( $this->values ),
				'effects'    => $this->effects,
				'custom_css' => $this->custom_css,
			)
		);
	}
}

<?php
/**
 * Resolves Avada global palette references (var(--awb-colorN)).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Global color resolver backed by fusion_options['color_palette'].
 */
final class AvadaColors {

	/**
	 * Palette slug → color.
	 *
	 * @var array<string, string>
	 */
	private array $palette;

	/**
	 * Loads the palette.
	 *
	 * @param array<string, mixed>|null $options fusion_options; read from the database when null.
	 */
	public function __construct( ?array $options = null ) {
		$options       = $options ?? (array) get_option( 'fusion_options', array() );
		$this->palette = array();
		foreach ( (array) ( $options['color_palette'] ?? array() ) as $slug => $entry ) {
			$color = is_array( $entry ) ? (string) ( $entry['color'] ?? '' ) : '';
			if ( '' !== $color ) {
				$this->palette[ (string) $slug ] = $color;
			}
		}
	}

	/**
	 * Resolves var(--awb-colorN) and hsla(var(--awb-colorN-h), …) without
	 * calc() offsets to the palette value. Anything else is returned as is.
	 *
	 * @param string $value Attribute value.
	 */
	public function resolve( string $value ): string {
		$value  = trim( $value );
		$is_var = preg_match( '/^var\(\s*--awb-(color\d+)\s*\)$/', $value, $var );
		if ( $is_var ) {
			return $this->palette[ $var[1] ] ?? $value;
		}
		$is_plain_hsla = preg_match( '/^hsla\(\s*var\(--awb-(color\d+)-h\)\s*,\s*var\(--awb-\1-s\)\s*,\s*var\(--awb-\1-l\)\s*,\s*var\(--awb-\1-a\)\s*\)$/', $value, $hsla );
		if ( $is_plain_hsla ) {
			return $this->palette[ $hsla[1] ] ?? $value;
		}
		return $value;
	}
}

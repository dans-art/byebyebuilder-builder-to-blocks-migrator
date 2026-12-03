<?php
/**
 * Resolves Avada global references: palette colors (var(--awb-colorN)) and
 * typography sets (var(--awb-typographyN-font-size), …).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Global value resolver backed by fusion_options (color_palette, typography_sets).
 * Unresolvable variables stay as written; the style mapper drops them later.
 */
final class AvadaGlobals {

	/**
	 * CSS variable suffix → typography set key.
	 */
	private const TYPOGRAPHY_FIELDS = array(
		'font-family'    => 'font-family',
		'font-size'      => 'font-size',
		'line-height'    => 'line-height',
		'letter-spacing' => 'letter-spacing',
		'text-transform' => 'text-transform',
	);

	/**
	 * Palette slug → color.
	 *
	 * @var array<string, string>
	 */
	private array $palette = array();

	/**
	 * Typography set slug → values.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $typography = array();

	/**
	 * Loads palette and typography sets.
	 *
	 * @param array<string, mixed>|null $options fusion_options; read from the database when null.
	 */
	public function __construct( ?array $options = null ) {
		$options = $options ?? (array) get_option( 'fusion_options', array() );
		foreach ( (array) ( $options['color_palette'] ?? array() ) as $slug => $entry ) {
			$color = is_array( $entry ) ? (string) ( $entry['color'] ?? '' ) : '';
			if ( '' !== $color ) {
				$this->palette[ (string) $slug ] = $color;
			}
		}
		foreach ( (array) ( $options['typography_sets'] ?? array() ) as $slug => $set ) {
			if ( is_array( $set ) ) {
				$this->typography[ (string) $slug ] = array_map( 'strval', array_filter( $set, 'is_scalar' ) );
			}
		}
	}

	/**
	 * Resolves a value. Anything that is not a plain global reference is returned as is.
	 *
	 * @param string $value Attribute value.
	 */
	public function resolve( string $value ): string {
		$value  = trim( $value );
		$is_var = preg_match( '/^var\(\s*--awb-([a-z0-9_]+?)(?:-([a-z-]+))?\s*\)$/', $value, $var );
		if ( $is_var ) {
			return $this->variable( $var[1], $var[2] ?? '' ) ?? $value;
		}
		$is_plain_hsla = preg_match( '/^hsla\(\s*var\(--awb-(color\d+)-h\)\s*,\s*var\(--awb-\1-s\)\s*,\s*var\(--awb-\1-l\)\s*,\s*var\(--awb-\1-a\)\s*\)$/', $value, $hsla );
		if ( $is_plain_hsla ) {
			return $this->palette[ $hsla[1] ] ?? $value;
		}
		return $value;
	}

	/**
	 * Value of one global variable, or null.
	 *
	 * @param string $slug  colorN, typographyN, custom_typography_N.
	 * @param string $field Suffix after the slug ('' for the color / font weight).
	 */
	private function variable( string $slug, string $field ): ?string {
		$is_color = str_starts_with( $slug, 'color' );
		if ( $is_color ) {
			return '' === $field ? ( $this->palette[ $slug ] ?? null ) : null;
		}
		$set = $this->typography[ $slug ] ?? null;
		if ( null === $set ) {
			return null;
		}
		if ( '' === $field ) {
			$weight = (string) preg_replace( '/[^0-9]/', '', $set['variant'] ?? '' );
			return '' !== $weight ? $weight : null;
		}
		$key   = self::TYPOGRAPHY_FIELDS[ $field ] ?? null;
		$found = null !== $key ? trim( $set[ $key ] ?? '' ) : '';
		return '' !== $found ? $found : null;
	}
}

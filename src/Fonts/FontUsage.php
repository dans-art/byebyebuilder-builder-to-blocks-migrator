<?php
/**
 * Font families a site uses, with their weights and styles (D42, D93).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Fonts;

defined( 'ABSPATH' ) || exit;

/**
 * Collects family names from builder settings. Weights set without a family
 * (e.g. only a bold weight on a heading) can meet any family, so they count
 * for all of them. 400 and 700 are always needed: text and <strong>.
 */
final class FontUsage {

	/**
	 * Values that are not font names.
	 */
	private const KEYWORDS = array( 'inherit', 'initial', 'unset', 'default', 'serif', 'sans-serif', 'monospace', 'cursive', 'fantasy', 'system-ui' );

	/**
	 * Lowercase name → name as written.
	 *
	 * @var array<string, string>
	 */
	private array $names = array();

	/**
	 * Lowercase name → weights of normal faces.
	 *
	 * @var array<string, array<int, int>>
	 */
	private array $weights = array();

	/**
	 * Lowercase name → weights of italic faces.
	 *
	 * @var array<string, array<int, int>>
	 */
	private array $italics = array();

	/**
	 * Weights used without naming a family.
	 *
	 * @var array<int, int>
	 */
	private array $loose_weights = array();

	/**
	 * Adds a use of a font.
	 *
	 * @param string $family Family name or stack ('' = only a weight is set).
	 * @param string $weight CSS weight, or Google variant such as "700italic".
	 * @param string $style  CSS font style.
	 */
	public function add( string $family, string $weight = '', string $style = '' ): void {
		$name       = self::first_family( $family );
		$number     = self::weight( $weight );
		$is_italic  = str_contains( strtolower( $weight . $style ), 'italic' );
		$is_keyword = in_array( strtolower( $name ), self::KEYWORDS, true );
		$is_unknown = str_contains( $name, '(' );
		$is_named   = '' !== $name && ! $is_keyword && ! $is_unknown;
		if ( ! $is_named ) {
			if ( $number > 0 ) {
				$this->loose_weights[ $number ] = $number;
			}
			return;
		}
		$key                   = strtolower( $name );
		$this->names[ $key ] ??= $name;
		$number                = $number > 0 ? $number : 400;
		if ( $is_italic ) {
			$this->italics[ $key ][ $number ] = $number;
		} else {
			$this->weights[ $key ][ $number ] = $number;
		}
	}

	/**
	 * Adds the uses of another collection.
	 *
	 * @param self $other Other collection.
	 */
	public function merge( self $other ): void {
		$this->names         += $other->names;
		$this->loose_weights += $other->loose_weights;
		foreach ( $other->weights as $key => $weights ) {
			$this->weights[ $key ] = ( $this->weights[ $key ] ?? array() ) + $weights;
		}
		foreach ( $other->italics as $key => $weights ) {
			$this->italics[ $key ] = ( $this->italics[ $key ] ?? array() ) + $weights;
		}
	}

	/**
	 * Used family names.
	 *
	 * @return array<int, string>
	 */
	public function families(): array {
		return array_values( $this->names );
	}

	/**
	 * The faces of a font that are needed. When none of the wanted weights
	 * exists, all faces are returned.
	 *
	 * @param string                           $family Family name.
	 * @param array<int, array<string, mixed>> $faces  Available faces (weight, style).
	 * @return array<int, array<string, mixed>>
	 */
	public function needed( string $family, array $faces ): array {
		$key     = strtolower( self::first_family( $family ) );
		$normal  = ( $this->weights[ $key ] ?? array() ) + $this->loose_weights + array(
			400 => 400,
			700 => 700,
		);
		$italic  = ( $this->italics[ $key ] ?? array() ) + array( 400 => 400 );
		$matches = array_filter(
			$faces,
			static function ( array $face ) use ( $normal, $italic ): bool {
				$is_italic = 'normal' !== (string) $face['style'];
				return self::covers( (string) $face['weight'], $is_italic ? $italic : $normal );
			}
		);
		return array_values( array() !== $matches ? $matches : $faces );
	}

	/**
	 * First family of a stack, without quotes.
	 *
	 * @param string $stack CSS font-family.
	 */
	public static function first_family( string $stack ): string {
		$first = explode( ',', $stack )[0];
		return trim( $first, " \t\n\"'" );
	}

	/**
	 * Weight as a number, 0 when none is given.
	 *
	 * @param string $value Weight or Google variant.
	 */
	private static function weight( string $value ): int {
		$value     = strtolower( trim( $value ) );
		$is_number = (bool) preg_match( '/^([1-9]00)(?:italic)?$/', $value, $match );
		if ( $is_number ) {
			return (int) $match[1];
		}
		return match ( $value ) {
			'bold'                        => 700,
			'normal', 'regular', 'italic' => 400,
			default                       => 0,
		};
	}

	/**
	 * Whether a face's weight ("400", or a variable range "100 900") covers one of the weights.
	 *
	 * @param string          $weight  Face weight.
	 * @param array<int, int> $weights Wanted weights.
	 */
	private static function covers( string $weight, array $weights ): bool {
		$range = array_map( array( self::class, 'face_weight' ), (array) preg_split( '/\s+/', trim( $weight ) ) );
		foreach ( $weights as $wanted ) {
			if ( $wanted >= min( $range ) && $wanted <= max( $range ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A face's weight as a number (400 when unknown).
	 *
	 * @param string $value Weight.
	 */
	private static function face_weight( string $value ): int {
		$number = self::weight( $value );
		return $number > 0 ? $number : max( 1, is_numeric( $value ) ? (int) $value : 400 );
	}
}

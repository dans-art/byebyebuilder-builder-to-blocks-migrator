<?php
/**
 * Text alignment moved from block attributes (align / textAlign) to the
 * typography support (style.typography.textAlign) in WordPress 7.0.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Capabilities\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Converts the canonical style.typography.textAlign to what the target version stores.
 */
final class TextAlign {

	/**
	 * Moves style.typography.textAlign into the legacy attribute before 7.0.
	 *
	 * @param array<string, mixed> $attrs      Attributes.
	 * @param Capabilities         $caps       Capabilities.
	 * @param string               $legacy_key 'align' (paragraph) or 'textAlign' (heading).
	 * @return array<string, mixed>
	 */
	public static function apply( array $attrs, Capabilities $caps, string $legacy_key ): array {
		$value          = (string) ( $attrs['style']['typography']['textAlign'] ?? '' );
		$saves_in_style = $caps->wp_at_least( '7.0' );
		$is_unset       = '' === $value;
		if ( $saves_in_style || $is_unset ) {
			return $attrs;
		}
		unset( $attrs['style']['typography']['textAlign'] );
		$attrs[ $legacy_key ] = $value;
		return $attrs;
	}

	/**
	 * The has-text-align-* class for the target version.
	 *
	 * @param array<string, mixed> $attrs      Attributes (after apply()).
	 * @param Capabilities         $caps       Capabilities.
	 * @param string               $legacy_key Legacy attribute key.
	 * @return array<int, string>
	 */
	public static function classes( array $attrs, Capabilities $caps, string $legacy_key ): array {
		$value = $caps->wp_at_least( '7.0' )
			? (string) ( $attrs['style']['typography']['textAlign'] ?? '' )
			: (string) ( $attrs[ $legacy_key ] ?? '' );
		return '' !== $value ? array( 'has-text-align-' . $value ) : array();
	}
}

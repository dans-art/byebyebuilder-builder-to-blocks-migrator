<?php
/**
 * Escaping that matches @wordpress/escape-html, so PHP output equals the
 * editor's save() output byte for byte.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * HTML helpers for markup classes.
 */
final class Html {

	/**
	 * Mirrors escapeAmpersand(): & not starting an entity becomes &amp;.
	 *
	 * @param string $value Raw value.
	 */
	public static function escape_ampersand( string $value ): string {
		return (string) preg_replace( '/&(?!([a-z0-9]+|#[0-9]+|#x[a-f0-9]+);)/i', '&amp;', $value );
	}

	/**
	 * Mirrors escapeAttribute(): ampersand, double quote and greater-than.
	 *
	 * @param string $value Raw value.
	 */
	public static function attr( string $value ): string {
		$value = self::escape_ampersand( $value );
		return str_replace( array( '"', '>' ), array( '&quot;', '&gt;' ), $value );
	}

	/**
	 * Mirrors escapeHTML(): ampersand and less-than (for plain text content).
	 *
	 * @param string $value Raw text.
	 */
	public static function text( string $value ): string {
		return str_replace( '<', '&lt;', self::escape_ampersand( $value ) );
	}

	/**
	 * Renders an opening tag. Attributes with null/false/'' values are skipped,
	 * true renders a bare attribute (e.g. open). Order is kept as given.
	 *
	 * @param string                              $tag        Tag name.
	 * @param array<string, string|int|bool|null> $attributes Attributes in output order.
	 * @param bool                                $self_closing Self-closing void element (<img/>).
	 * @param array<int, string>                  $keep_empty Attributes written even when '' (e.g. alt).
	 */
	public static function open( string $tag, array $attributes, bool $self_closing = false, array $keep_empty = array() ): string {
		$out = '<' . $tag;
		foreach ( $attributes as $name => $value ) {
			$is_kept_empty = '' === $value && in_array( $name, $keep_empty, true );
			$skip          = ! $is_kept_empty && ( null === $value || false === $value || '' === $value );
			if ( $skip ) {
				continue;
			}
			$out .= true === $value ? ' ' . $name : ' ' . $name . '="' . self::attr( (string) $value ) . '"';
		}
		return $out . ( $self_closing ? '/>' : '>' );
	}

	/**
	 * Joins class names, dropping empties and duplicates.
	 *
	 * @param array<int, string|null> $classes Class names.
	 */
	public static function classes( array $classes ): string {
		$classes = array_filter( array_map( 'trim', array_map( 'strval', $classes ) ) );
		return implode( ' ', array_values( array_unique( $classes ) ) );
	}
}

<?php
/**
 * Elementor V4 typed setting values (`{$$type, value}`).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Unwraps typed props into plain PHP values.
 */
final class AtomicProps {

	/**
	 * Plain value of a typed prop; null for empty, dynamic or unknown values.
	 *
	 * @param mixed $prop Typed prop.
	 * @return mixed
	 */
	public static function value( $prop ) {
		if ( ! is_array( $prop ) || ! array_key_exists( '$$type', $prop ) ) {
			return is_scalar( $prop ) ? $prop : null;
		}
		$type  = (string) $prop['$$type'];
		$value = $prop['value'] ?? null;
		switch ( $type ) {
			case 'string':
			case 'number':
			case 'boolean':
			case 'escaped-html':
			case 'html':
			case 'url':
			case 'color':
				return $value;
			case 'html-v2':
			case 'html-v3':
				return is_array( $value ) ? self::value( $value['content'] ?? null ) : null;
			case 'classes':
				return array_values( array_filter( array_map( 'strval', (array) $value ) ) );
			case 'link':
				return self::link( (array) $value );
			case 'image':
				return self::image( (array) $value );
			case 'string-array':
				return array_values( array_filter( array_map( array( self::class, 'value' ), (array) $value ), 'is_scalar' ) );
			case 'emails':
			case 'key-value':
				return array_map( array( self::class, 'value' ), (array) $value );
			case 'image-src':
			case 'svg-src':
			case 'video-src':
				return self::source( (array) $value );
			case 'image-attachment-id':
				return (int) $value;
		}
		return null;
	}

	/**
	 * Whether a prop holds a dynamic tag.
	 *
	 * @param mixed $prop Typed prop.
	 */
	public static function is_dynamic( $prop ): bool {
		return is_array( $prop ) && 'dynamic' === ( $prop['$$type'] ?? '' );
	}

	/**
	 * Plain string of a prop ('' for anything else).
	 *
	 * @param mixed $prop Typed prop.
	 */
	public static function text( $prop ): string {
		$value = self::value( $prop );
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Link: url and target.
	 *
	 * @param array<string, mixed> $link Link value.
	 * @return array{url: string, target: string}
	 */
	private static function link( array $link ): array {
		$destination = self::value( $link['destination'] ?? null );
		$url         = is_scalar( $destination ) ? (string) $destination : '';
		if ( is_int( $destination ) || ctype_digit( $url ) ) {
			$url = (string) get_permalink( (int) $destination );
		}
		return array(
			'url'    => $url,
			'target' => true === self::value( $link['isTargetBlank'] ?? null ) ? '_blank' : '',
		);
	}

	/**
	 * Image: attachment ID, URL and size.
	 *
	 * @param array<string, mixed> $image Image value.
	 * @return array{id: int, url: string, size: string}
	 */
	private static function image( array $image ): array {
		$source = (array) ( self::value( $image['src'] ?? null ) ?? array() );
		return array(
			'id'   => (int) ( $source['id'] ?? 0 ),
			'url'  => (string) ( $source['url'] ?? '' ),
			'size' => self::text( $image['size'] ?? null ),
		);
	}

	/**
	 * Image or SVG source: attachment ID and URL.
	 *
	 * @param array<string, mixed> $source Source value.
	 * @return array{id: int, url: string}
	 */
	private static function source( array $source ): array {
		$id  = (int) ( self::value( $source['id'] ?? null ) ?? 0 );
		$url = self::text( $source['url'] ?? null );
		if ( '' === $url && $id > 0 ) {
			$url = (string) wp_get_attachment_url( $id );
		}
		return array(
			'id'  => $id,
			'url' => $url,
		);
	}
}

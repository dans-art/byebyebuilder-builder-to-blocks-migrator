<?php
/**
 * Media handling (D16): keep attachment IDs, map builder sizes to registered sizes.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * Builds core/image attributes from builder image data.
 */
final class Media {

	/**
	 * Image alignments core/image supports.
	 */
	private const ALIGN = array( 'left', 'center', 'right', 'wide', 'full' );

	/**
	 * Attributes for core/image.
	 *
	 * @param array<string, mixed> $image id, url, size, alt, caption, link ('media', URL or ''), target, align.
	 * @return array<string, mixed>
	 */
	public static function image_attrs( array $image ): array {
		$id  = (int) ( $image['id'] ?? 0 );
		$url = trim( (string) ( $image['url'] ?? '' ) );
		if ( $id <= 0 && '' !== $url ) {
			$id = self::id_for_url( $url );
		}
		$is_attachment = $id > 0 && wp_attachment_is_image( $id );
		$id            = $is_attachment ? $id : 0;
		$size          = $is_attachment ? self::size_slug( $id, (string) ( $image['size'] ?? '' ) ) : '';
		if ( $is_attachment ) {
			$src = wp_get_attachment_image_src( $id, $size );
			$url = is_array( $src ) ? (string) $src[0] : $url;
		}
		$alt = (string) ( $image['alt'] ?? '' );
		if ( '' === $alt && $is_attachment ) {
			$alt = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
		}
		$attrs   = array(
			'id'              => $id > 0 ? $id : null,
			'url'             => $url,
			'alt'             => $alt,
			'sizeSlug'        => '' !== $size ? $size : null,
			'linkDestination' => 'none',
		);
		$attrs   = array_merge( $attrs, self::link_attrs( $image, $id, $url ) );
		$caption = trim( (string) ( $image['caption'] ?? '' ) );
		if ( '' !== $caption ) {
			$attrs['caption'] = $caption;
		}
		$align = (string) ( $image['align'] ?? '' );
		if ( in_array( $align, self::ALIGN, true ) ) {
			$attrs['align'] = $align;
		}
		return array_filter( $attrs, static fn( $value ): bool => null !== $value );
	}

	/**
	 * Link attributes: media file or custom URL.
	 *
	 * @param array<string, mixed> $image Image data.
	 * @param int                  $id    Attachment ID.
	 * @param string               $url   Image URL.
	 * @return array<string, string>
	 */
	private static function link_attrs( array $image, int $id, string $url ): array {
		$link = trim( (string) ( $image['link'] ?? '' ) );
		if ( '' === $link ) {
			return array();
		}
		$is_media = 'media' === $link;
		$href     = $is_media ? self::full_url( $id, $url ) : $link;
		$attrs    = array(
			'linkDestination' => $is_media ? 'media' : 'custom',
			'href'            => $href,
		);
		$new_tab  = '_blank' === ( $image['target'] ?? '' );
		if ( $new_tab ) {
			$attrs['linkTarget'] = '_blank';
			$attrs['rel']        = 'noreferrer noopener';
		}
		return $attrs;
	}

	/**
	 * Full-size URL of an attachment.
	 *
	 * @param int    $id  Attachment ID.
	 * @param string $url Fallback URL.
	 */
	private static function full_url( int $id, string $url ): string {
		$full = $id > 0 ? wp_get_attachment_url( $id ) : false;
		return false !== $full ? (string) $full : $url;
	}

	/**
	 * Attachment ID for a URL, also for sized copies (-300x200).
	 *
	 * @param string $url Image URL.
	 */
	public static function id_for_url( string $url ): int {
		$id = attachment_url_to_postid( $url );
		if ( $id > 0 ) {
			return $id;
		}
		$original = (string) preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $url );
		$scaled   = (string) preg_replace( '/(\.[a-z0-9]+)$/i', '-scaled$1', $original );
		foreach ( array( $original, $scaled ) as $candidate ) {
			$id = $candidate !== $url ? attachment_url_to_postid( $candidate ) : 0;
			if ( $id > 0 ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * Registered size for a builder size: as is when registered, else the closest
	 * registered size by width, preferring the next larger one; 'full' as last resort.
	 *
	 * @param int    $id   Attachment ID.
	 * @param string $size Builder size name.
	 */
	public static function size_slug( int $id, string $size ): string {
		$registered = array_merge( array_keys( wp_get_registered_image_subsizes() ), array( 'full' ) );
		$size       = '' === $size ? 'full' : $size;
		if ( in_array( $size, $registered, true ) ) {
			return $size;
		}
		$meta   = wp_get_attachment_metadata( $id );
		$sizes  = is_array( $meta ) ? (array) ( $meta['sizes'] ?? array() ) : array();
		$wanted = (int) ( $sizes[ $size ]['width'] ?? 0 );
		if ( $wanted <= 0 ) {
			return 'full';
		}
		$best = 'full';
		$gap  = PHP_INT_MAX;
		foreach ( $sizes as $name => $data ) {
			$width     = (int) ( $data['width'] ?? 0 );
			$is_usable = in_array( $name, $registered, true ) && $width >= $wanted;
			$is_closer = $width - $wanted < $gap;
			if ( $is_usable && $is_closer ) {
				$best = (string) $name;
				$gap  = $width - $wanted;
			}
		}
		return $best;
	}
}

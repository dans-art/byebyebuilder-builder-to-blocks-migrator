<?php
/**
 * Media handling: keep attachment IDs, map builder sizes to registered sizes.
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
		$natural       = 0;
		if ( $is_attachment ) {
			$src     = wp_get_attachment_image_src( $id, $size );
			$url     = is_array( $src ) ? (string) $src[0] : $url;
			$natural = is_array( $src ) ? (int) $src[1] : 0;
			// SVG sizes in the metadata are placeholders, not the drawing's size.
			$is_svg  = 'image/svg+xml' === get_post_mime_type( $id );
			$natural = $is_svg ? 0 : $natural;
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
		$attrs['width'] = self::shown_width( (string) ( $image['width'] ?? '' ), (string) ( $image['max_width'] ?? '' ), $natural );
		$height         = trim( (string) ( $image['height'] ?? '' ) );
		$fit            = (string) ( $image['object_fit'] ?? '' );
		$is_fitted      = '' !== $height && in_array( $fit, array( 'cover', 'contain' ), true );
		if ( '' !== $height ) {
			$attrs['height'] = $height;
		}
		if ( $is_fitted ) {
			$attrs['scale'] = $fit;
		}
		$own_ratio = (string) ( $image['ratio'] ?? '' );
		if ( '' !== $own_ratio ) {
			$attrs['aspectRatio'] = $own_ratio;
			$attrs['scale']       = 'cover';
		}
		$keeps_height = ! empty( $image['fixed_height'] );
		$ratio        = $is_fitted && ! $keeps_height ? self::ratio( (string) ( $attrs['width'] ?? '' ), $height ) : '';
		if ( '' !== $ratio ) {
			// The proportions keep the image in shape where a small screen narrows it.
			unset( $attrs['height'] );
			$attrs['aspectRatio'] = $ratio;
		}
		return array_filter( $attrs, static fn( $value ): bool => null !== $value );
	}

	/**
	 * Proportions of a size in px, '' for other units.
	 *
	 * @param string $width  Width.
	 * @param string $height Height.
	 */
	private static function ratio( string $width, string $height ): string {
		$has_width  = (bool) preg_match( '/^(\d+(?:\.\d+)?)px$/', $width, $across );
		$has_height = (bool) preg_match( '/^(\d+(?:\.\d+)?)px$/', $height, $down );
		$is_usable  = $has_width && $has_height && (float) $down[1] > 0;
		return $is_usable ? $across[1] . '/' . $down[1] : '';
	}

	/**
	 * Width the builder shows the image at, in px, or null (natural size):
	 * a px width (capped by the maximum), the px maximum when the image is
	 * stretched (% width) or wider than it; a viewport or font width capped
	 * by a px maximum is the smaller of both (min()).
	 *
	 * @param string $width     Builder width ('240px', '100%', '').
	 * @param string $max_width Builder maximum width.
	 * @param int    $natural   Width of the chosen image size (0: unknown).
	 */
	private static function shown_width( string $width, string $max_width, int $natural ): ?string {
		$width_px   = preg_match( '/^(\d+(?:\.\d+)?)px$/', trim( $width ), $found ) ? (float) $found[1] : 0.0;
		$max_px     = preg_match( '/^(\d+(?:\.\d+)?)(px)?$/', trim( $max_width ), $limit ) ? (float) $limit[1] : 0.0;
		$is_stretch = '' !== trim( $width ) && 0.0 === $width_px;
		// Viewport and font units are lengths of their own: core/image keeps them as they are.
		$is_length = (bool) preg_match( '/^[1-9]\d*(\.\d+)?(vw|em|rem)$/', trim( $width ) );
		if ( $is_length ) {
			// The maximum still holds: a px cap cannot be compared with these units before the page shows.
			return $max_px > 0 ? 'min(' . trim( $width ) . ', ' . self::px( $max_px ) . ')' : trim( $width );
		}
		if ( $width_px > 0 ) {
			$shown = $max_px > 0 ? min( $width_px, $max_px ) : $width_px;
			return self::px( $shown );
		}
		if ( $is_stretch && $max_px > 0 ) {
			return self::px( $max_px );
		}
		return self::limited_width( $max_width, $natural );
	}

	/**
	 * A px length without trailing zeros.
	 *
	 * @param float $size Size.
	 */
	private static function px( float $size ): string {
		return rtrim( rtrim( number_format( $size, 2, '.', '' ), '0' ), '.' ) . 'px';
	}

	/**
	 * Width of an image the builder shows at most $max_width wide: the limit
	 * in px when the image is wider (or its width is unknown), else null.
	 *
	 * @param string $max_width Builder maximum width ('160px', '160').
	 * @param int    $natural   Width of the chosen image size (0: unknown).
	 */
	private static function limited_width( string $max_width, int $natural ): ?string {
		$is_px = (bool) preg_match( '/^(\d+(?:\.\d+)?)(px)?$/', trim( $max_width ), $found );
		if ( ! $is_px ) {
			return null;
		}
		$limit    = (float) $found[1];
		$is_wider = 0 === $natural || $natural > $limit;
		return $limit > 0 && $is_wider ? $found[1] . 'px' : null;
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

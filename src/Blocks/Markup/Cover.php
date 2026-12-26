<?php
/**
 * Markup for core/cover with an image (or no) background, as the editor's
 * save() writes it: wrapper, background image, overlay span, inner container.
 * Video backgrounds are not built.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Html;

defined( 'ABSPATH' ) || exit;

/**
 * Builds core/cover.
 */
final class Cover extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/cover';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$tag          = (string) ( $attrs['tagName'] ?? 'div' );
		$url          = (string) ( $attrs['url'] ?? '' );
		$is_dark      = (bool) ( $attrs['isDark'] ?? true );
		$has_parallax = ! empty( $attrs['hasParallax'] );
		$is_repeated  = ! empty( $attrs['isRepeated'] );
		$min_height   = self::min_height( $attrs );

		$classes = array(
			$is_dark ? '' : 'is-light',
			$has_parallax ? 'has-parallax' : '',
			$is_repeated ? 'is-repeated' : '',
			self::position_class( $attrs ),
		);
		// The editor writes class before style on the wrapper.
		$save = array( 'class' => array() );
		if ( '' !== $min_height ) {
			$save['style'] = 'min-height:' . $min_height;
		}
		$props = $this->props(
			$save,
			$attrs,
			array(
				'generated'   => 'wp-block-cover',
				'after_align' => array_values( array_filter( $classes ) ),
			)
		);
		if ( 'div' === $tag ) {
			unset( $attrs['tagName'] );
		}
		// The editor marks a chosen overlay color so it is not recalculated from the image.
		$has_overlay_color = isset( $attrs['overlayColor'] ) || isset( $attrs['customOverlayColor'] );
		if ( $has_overlay_color ) {
			$attrs['isUserOverlayColor'] = true;
		}
		// A video's poster image is saved from 6.9.
		if ( ! $this->caps->wp_at_least( '6.9' ) ) {
			unset( $attrs['poster'] );
		}
		// Before 6.8 the overlay comes first and the image has no size class.
		$is_modern  = $this->caps->wp_at_least( '6.8' );
		$background = self::background( $attrs, $url, $is_modern );
		$overlay    = self::overlay( $attrs );
		$layers     = $is_modern ? $background . $overlay : $overlay . $background;
		if ( ! $is_modern ) {
			unset( $attrs['sizeSlug'] );
		}
		$open = self::tag( $tag, $props ) . $layers . '<div class="wp-block-cover__inner-container">';
		return $this->wrap( $attrs, $open, $inner, '</div></' . $tag . '>' );
	}

	/**
	 * Classes for a content position other than the center.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private static function position_class( array $attrs ): string {
		$position  = (string) ( $attrs['contentPosition'] ?? '' );
		$is_center = in_array( $position, array( '', 'center', 'center center' ), true );
		$is_known  = (bool) preg_match( '/^(top|center|bottom) (left|center|right)$/', $position );
		if ( $is_center || ! $is_known ) {
			return '';
		}
		return 'has-custom-content-position is-position-' . str_replace( ' ', '-', $position );
	}

	/**
	 * The background image element (img, or a div for parallax / repeated).
	 *
	 * @param array<string, mixed> $attrs     Attributes.
	 * @param string               $url       Image URL.
	 * @param bool                 $with_size Add the size-{slug} class (6.8+).
	 */
	private static function background( array $attrs, string $url, bool $with_size ): string {
		$type     = (string) ( $attrs['backgroundType'] ?? 'image' );
		$is_image = 'image' === $type;
		if ( '' !== $url && 'video' === $type ) {
			return self::video( $attrs, $url );
		}
		if ( '' === $url || ! $is_image ) {
			return '';
		}
		$id           = (int) ( $attrs['id'] ?? 0 );
		$size         = (string) ( $attrs['sizeSlug'] ?? '' );
		$alt          = (string) ( $attrs['alt'] ?? '' );
		$has_parallax = ! empty( $attrs['hasParallax'] );
		$is_repeated  = ! empty( $attrs['isRepeated'] );
		$has_size     = '' !== $size;
		$size_class   = $with_size && $has_size ? 'size-' . $size : '';
		$classes      = Html::classes(
			array(
				'wp-block-cover__image-background',
				$id > 0 ? 'wp-image-' . $id : '',
				$size_class,
				$has_parallax ? 'has-parallax' : '',
				$is_repeated ? 'is-repeated' : '',
			)
		);
		$position     = self::position( $attrs );
		if ( $has_parallax || $is_repeated ) {
			$style = 'background-position:' . ( '' !== $position ? $position : '50% 50%' ) . ';background-image:url(' . $url . ')';
			return Html::open(
				'div',
				array(
					'role'       => '' !== $alt ? 'img' : null,
					'aria-label' => '' !== $alt ? $alt : null,
					'class'      => $classes,
					'style'      => $style,
				)
			) . '</div>';
		}
		return Html::open(
			'img',
			array(
				'class'                => $classes,
				'alt'                  => $alt,
				'src'                  => $url,
				'style'                => '' !== $position ? 'object-position:' . $position : null,
				'data-object-fit'      => 'cover',
				'data-object-position' => '' !== $position ? $position : null,
			),
			true,
			array( 'alt' )
		);
	}

	/**
	 * The background video (muted, looping, inline; the poster while it loads).
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param string               $url   Video URL.
	 */
	private static function video( array $attrs, string $url ): string {
		$position = self::position( $attrs );
		return Html::open(
			'video',
			array(
				'class'                => 'wp-block-cover__video-background intrinsic-ignore',
				'autoplay'             => true,
				'muted'                => true,
				'loop'                 => true,
				'playsinline'          => true,
				'src'                  => $url,
				'poster'               => $attrs['poster'] ?? null,
				'style'                => '' !== $position ? 'object-position:' . $position : null,
				'data-object-fit'      => 'cover',
				'data-object-position' => '' !== $position ? $position : null,
			)
		) . '</video>';
	}

	/**
	 * The overlay span (dim ratio and overlay color).
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private static function overlay( array $attrs ): string {
		$dim_ratio    = (int) ( $attrs['dimRatio'] ?? 100 );
		$preset       = (string) ( $attrs['overlayColor'] ?? '' );
		$custom       = (string) ( $attrs['customOverlayColor'] ?? '' );
		$gradient     = (string) ( $attrs['customGradient'] ?? '' );
		$url          = (string) ( $attrs['url'] ?? '' );
		$has_gradient = '' !== $gradient;
		$dim_class    = 50 === $dim_ratio ? '' : 'has-background-dim-' . ( 10 * (int) round( $dim_ratio / 10 ) );
		$classes      = Html::classes(
			array(
				'wp-block-cover__background',
				'' !== $preset ? 'has-' . $preset . '-background-color' : '',
				$dim_class,
				'has-background-dim',
				'' !== $url && $has_gradient && 0 !== $dim_ratio ? 'wp-block-cover__gradient-background' : '',
				$has_gradient ? 'has-background-gradient' : '',
			)
		);
		$styles       = array_filter(
			array(
				'' === $preset && '' !== $custom ? 'background-color:' . $custom : '',
				$has_gradient ? 'background:' . $gradient : '',
			)
		);
		$style        = array() === $styles ? null : implode( ';', $styles );
		return Html::open(
			'span',
			array(
				'aria-hidden' => 'true',
				'class'       => $classes,
				'style'       => $style,
			)
		) . '</span>';
	}

	/**
	 * Minimum height with its unit ('' when none).
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private static function min_height( array $attrs ): string {
		$value = $attrs['minHeight'] ?? null;
		if ( null === $value || '' === $value ) {
			return '';
		}
		$unit = (string) ( $attrs['minHeightUnit'] ?? '' );
		return (string) $value . ( '' !== $unit ? $unit : 'px' );
	}

	/**
	 * Focal point as a CSS position ('' when none).
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	private static function position( array $attrs ): string {
		$point = $attrs['focalPoint'] ?? null;
		if ( ! is_array( $point ) ) {
			return '';
		}
		$x = round( (float) ( $point['x'] ?? 0.5 ) * 100 );
		$y = round( (float) ( $point['y'] ?? 0.5 ) * 100 );
		return $x . '% ' . $y . '%';
	}
}

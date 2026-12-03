<?php
/**
 * Markup for core/video.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Html;
use ByeByeBuilder\Blocks\Supports;

defined( 'ABSPATH' ) || exit;

/**
 * Builds core/video.
 */
final class Video extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/video';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'src', 'caption', 'autoplay', 'controls', 'loop', 'muted', 'poster', 'preload', 'playsInline' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$video   = Html::open(
			'video',
			array(
				'autoplay'    => ! empty( $attrs['autoplay'] ),
				'controls'    => (bool) ( $attrs['controls'] ?? true ),
				'loop'        => ! empty( $attrs['loop'] ),
				'muted'       => ! empty( $attrs['muted'] ),
				'poster'      => $attrs['poster'] ?? null,
				'preload'     => $attrs['preload'] ?? null,
				'src'         => (string) ( $attrs['src'] ?? '' ),
				'playsinline' => ! empty( $attrs['playsInline'] ),
			)
		) . '</video>';
		$caption = (string) ( $attrs['caption'] ?? '' );
		if ( '' !== $caption ) {
			$video .= '<figcaption class="wp-element-caption">' . $caption . '</figcaption>';
		}
		$props = $this->props( array(), $attrs, array( 'generated' => 'wp-block-video' ) );
		return $this->leaf( $attrs, self::tag( 'figure', $props ) . $video . '</figure>' );
	}
}

<?php
/**
 * Markup for core/gallery.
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
 * Builds core/gallery.
 */
final class Gallery extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/gallery';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'caption' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$columns = isset( $attrs['columns'] ) ? (int) $attrs['columns'] : 0;
		$crop    = (bool) ( $attrs['imageCrop'] ?? true );
		$save    = array(
			'class' => array(
				'has-nested-images',
				$columns > 0 ? 'columns-' . $columns : 'columns-default',
				$crop ? 'is-cropped' : '',
			),
		);
		$props   = $this->props( $save, $attrs, array( 'generated' => 'wp-block-gallery' ) );
		$caption = (string) ( $attrs['caption'] ?? '' );
		$close   = ( '' !== $caption ? '<figcaption class="blocks-gallery-caption wp-element-caption">' . $caption . '</figcaption>' : '' ) . '</figure>';
		return $this->wrap( $attrs, self::tag( 'figure', $props ), $inner, $close );
	}
}

<?php
/**
 * Builds core/comments.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Blocks\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Wrapper element around the comment blocks.
 */
final class Comments extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/comments';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$tag   = (string) ( $attrs['tagName'] ?? 'div' );
		$props = $this->props( array(), $attrs, array( 'generated' => 'wp-block-comments' ) );
		if ( 'div' === $tag ) {
			unset( $attrs['tagName'] );
		}
		return $this->wrap( $attrs, self::tag( $tag, $props ), $inner, '</' . $tag . '>' );
	}
}

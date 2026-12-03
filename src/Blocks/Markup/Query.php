<?php
/**
 * Markup of core/query.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Blocks\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Builds core/query: a wrapper element around the post template.
 */
final class Query extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/query';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$tag   = (string) ( $attrs['tagName'] ?? 'div' );
		$props = $this->props( array(), $attrs, array( 'generated' => 'wp-block-query' ) );
		if ( 'div' === $tag ) {
			unset( $attrs['tagName'] );
		}
		return $this->wrap( $attrs, self::tag( $tag, $props ), $inner, '</' . $tag . '>' );
	}
}

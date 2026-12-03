<?php
/**
 * Markup of core/post-template.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Blocks\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Builds core/post-template: saves only its inner blocks.
 */
final class PostTemplate extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/post-template';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		return $this->wrap( $attrs, '', $inner, '' );
	}
}

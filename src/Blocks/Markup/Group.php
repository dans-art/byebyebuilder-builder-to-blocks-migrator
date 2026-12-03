<?php
/**
 * Markup for core/group.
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
 * Builds core/group.
 */
final class Group extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/group';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$tag   = (string) ( $attrs['tagName'] ?? 'div' );
		$props = $this->props( array(), $attrs, array( 'generated' => 'wp-block-group' ) );
		if ( 'div' === $tag ) {
			unset( $attrs['tagName'] );
		}
		return $this->wrap( $attrs, self::tag( $tag, $props ), $inner, '</' . $tag . '>' );
	}
}

<?php
/**
 * Markup for core/list.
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
 * Builds core/list.
 */
final class ListBlock extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/list';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$ordered = ! empty( $attrs['ordered'] );
		$tag     = $ordered ? 'ol' : 'ul';
		$save    = array(
			'reversed' => $ordered && ! empty( $attrs['reversed'] ),
			'start'    => $ordered ? ( $attrs['start'] ?? null ) : null,
			// save.js passes a style object here, so the style attribute comes before the class.
			'style'    => null,
		);
		$props   = $this->props( $save, $attrs, array( 'generated' => 'wp-block-list' ) );
		if ( ! $ordered ) {
			unset( $attrs['ordered'], $attrs['start'], $attrs['reversed'] );
		}
		return $this->wrap( $attrs, self::tag( $tag, $props ), $inner, '</' . $tag . '>' );
	}
}

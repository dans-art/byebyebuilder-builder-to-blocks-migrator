<?php
/**
 * Markup for core/accordion-item.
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
 * Builds core/accordion-item.
 */
final class AccordionItem extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/accordion-item';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$save  = array( 'class' => array( ! empty( $attrs['openByDefault'] ) ? 'is-open' : '' ) );
		$props = $this->props( $save, $attrs, array( 'generated' => 'wp-block-accordion-item' ) );
		return $this->wrap( $attrs, self::tag( 'div', $props ), $inner, '</div>' );
	}
}

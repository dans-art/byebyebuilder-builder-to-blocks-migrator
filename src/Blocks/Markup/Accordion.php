<?php
/**
 * Markup for core/accordion.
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
 * Builds core/accordion.
 */
final class Accordion extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/accordion';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$props = $this->props( array( 'role' => 'group' ), $attrs, array( 'generated' => 'wp-block-accordion' ) );
		return $this->wrap( $attrs, self::tag( 'div', $props ), $inner, '</div>' );
	}
}

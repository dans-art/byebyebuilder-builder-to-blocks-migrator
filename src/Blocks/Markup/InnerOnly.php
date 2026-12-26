<?php
/**
 * Dynamic block that saves only its inner blocks (query pagination, comment template, …).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks\Markup;

use ByeByeBuilder\Blocks\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Block comment around the inner blocks, no HTML of its own.
 */
final class InnerOnly extends BlockMarkup {

	/**
	 * Creates the markup for one block name.
	 *
	 * @param string $block_name Block name.
	 */
	public function __construct( private readonly string $block_name ) {}

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return $this->block_name;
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

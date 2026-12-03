<?php
/**
 * Markup for core/list-item.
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
 * Builds core/list-item.
 */
final class ListItem extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/list-item';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'content' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$props = $this->props( array(), $attrs );
		return $this->wrap( $attrs, self::tag( 'li', $props ) . ( $attrs['content'] ?? '' ), $inner, '</li>' );
	}
}

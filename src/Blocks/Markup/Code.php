<?php
/**
 * Markup for core/code.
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
 * Builds core/code.
 */
final class Code extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/code';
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
		$props   = $this->props( array(), $attrs, array( 'generated' => 'wp-block-code' ) );
		$content = str_replace( "\n", '<br>', (string) ( $attrs['content'] ?? '' ) );
		return $this->leaf( $attrs, self::tag( 'pre', $props ) . '<code>' . $content . '</code></pre>' );
	}
}

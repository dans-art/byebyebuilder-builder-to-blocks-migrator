<?php
/**
 * Markup for core/column.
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
 * Builds core/column.
 */
final class Column extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/column';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$vertical = (string) ( $attrs['verticalAlignment'] ?? '' );
		$width    = (string) ( $attrs['width'] ?? '' );
		$save     = array(
			'class' => array( '' !== $vertical ? 'is-vertically-aligned-' . $vertical : '' ),
			'style' => '' !== $width ? 'flex-basis:' . $width : '',
		);
		$props    = $this->props( $save, $attrs, array( 'generated' => 'wp-block-column' ) );
		return $this->wrap( $attrs, self::tag( 'div', $props ), $inner, '</div>' );
	}
}

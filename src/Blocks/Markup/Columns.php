<?php
/**
 * Markup for core/columns.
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
 * Builds core/columns.
 */
final class Columns extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/columns';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$vertical = (string) ( $attrs['verticalAlignment'] ?? '' );
		$stacked  = (bool) ( $attrs['isStackedOnMobile'] ?? true );
		$save     = array(
			'class' => array(
				'' !== $vertical ? 'are-vertically-aligned-' . $vertical : '',
				$stacked ? '' : 'is-not-stacked-on-mobile',
			),
		);
		$props    = $this->props( $save, $attrs, array( 'generated' => 'wp-block-columns' ) );
		return $this->wrap( $attrs, self::tag( 'div', $props ), $inner, '</div>' );
	}
}

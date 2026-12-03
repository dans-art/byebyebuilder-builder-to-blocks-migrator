<?php
/**
 * Markup for core/spacer.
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
 * Builds core/spacer.
 */
final class Spacer extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/spacer';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$save  = array(
			'style'       => 'height:' . ( $attrs['height'] ?? '100px' ),
			'aria-hidden' => 'true',
		);
		$props = $this->props(
			$save,
			$attrs,
			array(
				'generated' => 'wp-block-spacer',
				'groups'    => array( 'spacing' ),
			)
		);
		return $this->leaf( $attrs, self::tag( 'div', $props ) . '</div>' );
	}
}

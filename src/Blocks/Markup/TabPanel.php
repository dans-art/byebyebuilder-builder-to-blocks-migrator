<?php
/**
 * Markup for core/tab-panel.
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
 * Builds core/tab-panel.
 */
final class TabPanel extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/tab-panel';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$save  = array(
			'role'     => 'tabpanel',
			'tabindex' => '0',
		);
		$props = $this->props( $save, $attrs, array( 'generated' => 'wp-block-tab-panel' ) );
		return $this->wrap( $attrs, self::tag( 'section', $props ), $inner, '</section>' );
	}
}

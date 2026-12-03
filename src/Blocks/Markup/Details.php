<?php
/**
 * Markup for core/details.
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
 * Builds core/details.
 */
final class Details extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/details';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'summary' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$props         = $this->props( array(), $attrs, array( 'generated' => 'wp-block-details' ) );
		$props['open'] = ! empty( $attrs['showContent'] );
		$open          = self::tag( 'details', $props ) . '<summary>' . ( $attrs['summary'] ?? '' ) . '</summary>';
		return $this->wrap( $attrs, $open, $inner, '</details>' );
	}
}

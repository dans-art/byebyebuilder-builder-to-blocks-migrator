<?php
/**
 * Markup for core/paragraph.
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
 * Builds core/paragraph.
 */
final class Paragraph extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/paragraph';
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
		$attrs = TextAlign::apply( $attrs, $this->caps, 'align' );
		$save  = array( 'class' => array_merge( ! empty( $attrs['dropCap'] ) ? array( 'has-drop-cap' ) : array(), TextAlign::classes( $attrs, $this->caps, 'align' ) ) );
		$props = $this->props( $save, $attrs, array( 'align' => false ) );
		return $this->leaf( $attrs, self::tag( 'p', $props ) . ( $attrs['content'] ?? '' ) . '</p>' );
	}
}

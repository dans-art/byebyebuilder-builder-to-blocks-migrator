<?php
/**
 * Markup for core/heading.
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
 * Builds core/heading.
 */
final class Heading extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/heading';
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
		$attrs  = TextAlign::apply( $attrs, $this->caps, 'textAlign' );
		$level  = max( 1, min( 6, (int) ( $attrs['level'] ?? 2 ) ) );
		$tag    = 'h' . $level;
		$align  = TextAlign::classes( $attrs, $this->caps, 'textAlign' );
		$modern = $this->caps->wp_at_least( '7.0' );
		// Before 7.0 save() always passes className and the text-align class follows align;
		// from 7.0 the text-align class comes from save() itself.
		$save  = $modern ? ( array() !== $align ? array( 'class' => $align ) : array() ) : array( 'class' => array() );
		$opts  = array(
			'generated'   => 'wp-block-heading',
			'after_align' => $modern ? array() : $align,
		);
		$props = $this->props( $save, $attrs, $opts );
		if ( 2 === $level ) {
			unset( $attrs['level'] );
		} else {
			$attrs['level'] = $level;
		}
		return $this->leaf( $attrs, self::tag( $tag, $props ) . ( $attrs['content'] ?? '' ) . '</' . $tag . '>' );
	}
}

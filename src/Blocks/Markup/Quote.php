<?php
/**
 * Markup for core/quote.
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
 * Builds core/quote.
 */
final class Quote extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/quote';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'citation' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		// Quotes keep their alignment in an attribute of their own.
		$align = (string) ( $attrs['style']['typography']['textAlign'] ?? $attrs['textAlign'] ?? '' );
		unset( $attrs['style']['typography']['textAlign'] );
		if ( '' !== $align ) {
			$attrs['textAlign'] = $align;
		}
		$classes  = '' !== $align ? array( 'has-text-align-' . $align ) : array();
		$props    = $this->props( array( 'class' => $classes ), $attrs, array( 'generated' => 'wp-block-quote' ) );
		$citation = (string) ( $attrs['citation'] ?? '' );
		$close    = ( '' !== $citation ? '<cite>' . $citation . '</cite>' : '' ) . '</blockquote>';
		return $this->wrap( $attrs, self::tag( 'blockquote', $props ), $inner, $close );
	}
}

<?php
/**
 * Markup for core/accordion-heading.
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
 * Builds core/accordion-heading.
 */
final class AccordionHeading extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/accordion-heading';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'title' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$level     = (int) ( $attrs['level'] ?? 3 );
		$tag       = 'h' . max( 1, min( 6, $level ) );
		$show_icon = (bool) ( $attrs['showIcon'] ?? true );
		$position  = (string) ( $attrs['iconPosition'] ?? 'right' );
		$icon_cls  = $show_icon && $this->caps->wp_at_least( '7.1' ) ? array( 'has-icon', 'has-icon-' . $position ) : array();
		$save      = array() !== $icon_cls ? array( 'class' => $icon_cls ) : array();
		$props     = $this->props( $save, $attrs, array( 'generated' => 'wp-block-accordion-heading' ) );
		$icon      = '<span class="wp-block-accordion-heading__toggle-icon" aria-hidden="true">+</span>';
		$left      = $show_icon && 'left' === $position ? $icon : '';
		$right     = $show_icon && 'left' !== $position ? $icon : '';
		$title     = '<span class="wp-block-accordion-heading__toggle-title">' . ( $attrs['title'] ?? '' ) . '</span>';
		$html      = self::tag( $tag, $props ) . '<button type="button" class="wp-block-accordion-heading__toggle">' . $left . $title . $right . '</button></' . $tag . '>';
		return $this->leaf( $attrs, $html );
	}
}

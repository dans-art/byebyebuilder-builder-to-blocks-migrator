<?php
/**
 * Markup for core/separator.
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
 * Builds core/separator.
 */
final class Separator extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/separator';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$background = (string) ( $attrs['backgroundColor'] ?? '' );
		$custom_bg  = (string) ( $attrs['style']['color']['background'] ?? '' );
		$has_color  = '' !== $background || '' !== $custom_bg;
		$classes    = array(
			$has_color ? 'has-text-color' : '',
			'' !== $background ? 'has-' . $background . '-color' : '',
			'has-alpha-channel-opacity',
			'' !== $background ? 'has-' . $background . '-background-color' : '',
			$has_color ? 'has-background' : '',
		);
		$style      = '' !== $custom_bg ? 'background-color:' . $custom_bg . ';color:' . $custom_bg : '';
		$save       = array(
			'class' => $classes,
			'style' => $style,
		);
		$props      = $this->props(
			$save,
			$attrs,
			array(
				'generated' => 'wp-block-separator',
				'groups'    => array( 'spacing' ),
			)
		);
		return $this->leaf( $attrs, self::tag( 'hr', $props, true ) );
	}
}

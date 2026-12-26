<?php
/**
 * Markup for core/button.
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
 * Builds core/button.
 */
final class Button extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/button';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'text', 'url', 'title', 'linkTarget', 'rel' );
	}

	/**
	 * WordPress version that moved the font-size classes from the wrapper to the link.
	 */
	private const FONT_SIZE_ON_LINK = '6.8';

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$has_font_size = ! empty( $attrs['fontSize'] ) || ! empty( $attrs['style']['typography']['fontSize'] );
		$on_link       = $this->caps->wp_at_least( self::FONT_SIZE_ON_LINK );
		$size_classes  = Supports::font_size_classes( $attrs );
		$custom_size   = $has_font_size ? array( 'has-custom-font-size' ) : array();
		$wrapper_save  = array( 'class' => $on_link ? array() : $custom_size );
		$wrapper       = $this->props(
			$wrapper_save,
			$attrs,
			array(
				'generated' => 'wp-block-button',
				'groups'    => $on_link ? array() : array( 'typography' ),
			)
		);
		$link_groups   = $on_link ? array( 'border', 'color', 'spacing', 'shadow', 'typography' ) : array( 'border', 'color', 'spacing', 'shadow' );
		$link_classes  = array_merge(
			array( 'wp-block-button__link' ),
			Supports::color_classes( $attrs ),
			Supports::border_classes( $attrs ),
			$on_link ? array_merge( Supports::font_family_classes( $attrs ), $size_classes, $custom_size ) : array(),
			array( 'wp-element-button' )
		);
		$url           = (string) ( $attrs['url'] ?? '' );
		$anchor        = Html::open(
			'a',
			array(
				'class'  => Html::classes( $link_classes ),
				'href'   => '' !== $url ? $url : null,
				'title'  => $attrs['title'] ?? null,
				'style'  => Supports::inline_style( $attrs, $link_groups ),
				'target' => $attrs['linkTarget'] ?? null,
				'rel'    => $attrs['rel'] ?? null,
			)
		) . ( $attrs['text'] ?? '' ) . '</a>';
		return $this->leaf( $attrs, self::tag( 'div', $wrapper ) . $anchor . '</div>' );
	}
}

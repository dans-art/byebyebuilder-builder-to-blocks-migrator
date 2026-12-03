<?php
/**
 * Markup for core/image.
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
 * Builds core/image.
 */
final class Image extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/image';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'url', 'alt', 'caption', 'href', 'rel', 'linkClass', 'linkTarget', 'title', 'width', 'height' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$id         = isset( $attrs['id'] ) ? (int) $attrs['id'] : 0;
		$size       = (string) ( $attrs['sizeSlug'] ?? '' );
		$align      = (string) ( $attrs['align'] ?? '' );
		$border_css = Supports::inline_style( $attrs, array( 'border', 'shadow' ) );
		$border_cls = Supports::border_classes( $attrs );
		$has_border = '' !== $border_css || array() !== $border_cls;
		$save       = array(
			'class' => array(
				'' !== $align ? 'align' . $align : '',
				'' !== $size ? 'size-' . $size : '',
				$has_border ? 'has-custom-border' : '',
			),
		);
		$figure     = $this->props(
			$save,
			$attrs,
			array(
				'generated' => 'wp-block-image',
				'groups'    => array( 'spacing' ),
				'align'     => false,
			)
		);
		$img        = Html::open(
			'img',
			array(
				'src'   => (string) ( $attrs['url'] ?? '' ),
				'alt'   => (string) ( $attrs['alt'] ?? '' ),
				'class' => Html::classes( array_merge( $border_cls, array( $id > 0 ? 'wp-image-' . $id : '' ) ) ),
				'style' => $border_css,
				'title' => $attrs['title'] ?? null,
			),
			true,
			array( 'alt' )
		);
		$href       = (string) ( $attrs['href'] ?? '' );
		if ( '' !== $href ) {
			$link = array(
				'class'  => $attrs['linkClass'] ?? null,
				'href'   => $href,
				'target' => $attrs['linkTarget'] ?? null,
				'rel'    => $attrs['rel'] ?? null,
			);
			$img  = Html::open( 'a', $link ) . $img . '</a>';
		}
		$caption = (string) ( $attrs['caption'] ?? '' );
		if ( '' !== $caption ) {
			$img .= '<figcaption class="wp-element-caption">' . $caption . '</figcaption>';
		}
		return $this->leaf( $attrs, self::tag( 'figure', $figure ) . $img . '</figure>' );
	}
}

<?php
/**
 * Markup for core/social-links.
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
 * Builds core/social-links.
 */
final class SocialLinks extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/social-links';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$save  = array(
			'class' => array(
				(string) ( $attrs['size'] ?? '' ),
				! empty( $attrs['showLabels'] ) ? 'has-visible-labels' : '',
				'' !== (string) ( $attrs['iconColorValue'] ?? '' ) ? 'has-icon-color' : '',
				'' !== (string) ( $attrs['iconBackgroundColorValue'] ?? '' ) ? 'has-icon-background-color' : '',
			),
		);
		$props = $this->props(
			$save,
			$attrs,
			array(
				'generated' => 'wp-block-social-links',
				'groups'    => array( 'border', 'spacing' ),
			)
		);
		return $this->wrap( $attrs, self::tag( 'ul', $props ), $inner, '</ul>' );
	}
}

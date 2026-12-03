<?php
/**
 * Markup for core/embed.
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
 * Builds core/embed.
 */
final class Embed extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/embed';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'caption' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$url      = (string) ( $attrs['url'] ?? '' );
		$type     = (string) ( $attrs['type'] ?? '' );
		$provider = (string) ( $attrs['providerNameSlug'] ?? '' );
		$save     = array(
			'class' => array(
				'wp-block-embed',
				'' !== $type ? 'is-type-' . $type : '',
				'' !== $provider ? 'is-provider-' . $provider : '',
				'' !== $provider ? 'wp-block-embed-' . $provider : '',
			),
		);
		$props    = $this->props( $save, $attrs );
		$caption  = (string) ( $attrs['caption'] ?? '' );
		$html     = self::tag( 'figure', $props )
			. '<div class="wp-block-embed__wrapper">' . "\n" . Html::escape_ampersand( $url ) . "\n" . '</div>'
			. ( '' !== $caption ? '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' : '' )
			. '</figure>';
		return $this->leaf( $attrs, $html );
	}
}

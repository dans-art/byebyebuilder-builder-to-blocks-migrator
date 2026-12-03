<?php
/**
 * Markup for core/tab-list.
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
 * Builds core/tab-list.
 */
final class TabList extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/tab-list';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'tabs' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$props   = $this->props( array( 'role' => 'tablist' ), $attrs, array( 'generated' => 'wp-block-tab-list' ) );
		$buttons = '';
		foreach ( (array) ( $attrs['tabs'] ?? array() ) as $tab ) {
			$buttons .= '<button type="button" role="tab">' . ( $tab['label'] ?? '' ) . '</button>';
		}
		return $this->leaf( $attrs, self::tag( 'div', $props ) . $buttons . '</div>' );
	}
}

<?php
/**
 * Markup for core/table.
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
 * Builds core/table.
 */
final class Table extends BlockMarkup {

	/**
	 * {@inheritDoc}
	 */
	public function name(): string {
		return 'core/table';
	}

	/**
	 * {@inheritDoc}
	 */
	protected function sourced(): array {
		return array( 'head', 'body', 'foot', 'caption' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	protected function render( array $attrs, array $inner ): Block {
		$fixed       = (bool) ( $attrs['hasFixedLayout'] ?? false );
		$table_props = array(
			'class' => Html::classes( array_merge( Supports::color_classes( $attrs ), Supports::border_classes( $attrs ), array( $fixed ? 'has-fixed-layout' : '' ) ) ),
			'style' => Supports::inline_style( $attrs, array( 'color', 'border' ) ),
		);
		$table       = Html::open( 'table', $table_props );
		foreach ( array(
			'head' => 'thead',
			'body' => 'tbody',
			'foot' => 'tfoot',
		) as $key => $section ) {
			$rows = (array) ( $attrs[ $key ] ?? array() );
			if ( array() === $rows ) {
				continue;
			}
			$table .= '<' . $section . '>';
			foreach ( $rows as $row ) {
				$table .= '<tr>';
				foreach ( (array) ( $row['cells'] ?? array() ) as $cell ) {
					$cell_tag   = 'th' === ( $cell['tag'] ?? '' ) ? 'th' : 'td';
					$align      = (string) ( $cell['align'] ?? '' );
					$cell_attrs = array(
						'class'      => '' !== $align ? 'has-text-align-' . $align : null,
						'data-align' => '' !== $align ? $align : null,
						'scope'      => $cell['scope'] ?? null,
						'colspan'    => $cell['colspan'] ?? null,
						'rowspan'    => $cell['rowspan'] ?? null,
					);
					$table     .= Html::open( $cell_tag, $cell_attrs ) . ( $cell['content'] ?? '' ) . '</' . $cell_tag . '>';
				}
				$table .= '</tr>';
			}
			$table .= '</' . $section . '>';
		}
		$table  .= '</table>';
		$caption = (string) ( $attrs['caption'] ?? '' );
		if ( '' !== $caption ) {
			$table .= '<figcaption class="wp-element-caption">' . $caption . '</figcaption>';
		}
		$figure                  = $this->props(
			array(),
			$attrs,
			array(
				'generated' => 'wp-block-table',
				'groups'    => array( 'spacing', 'typography' ),
			)
		);
		$attrs['hasFixedLayout'] = $fixed;
		return $this->leaf( $attrs, self::tag( 'figure', $figure ) . $table . '</figure>' );
	}
}

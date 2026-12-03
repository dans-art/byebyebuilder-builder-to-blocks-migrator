<?php
/**
 * One core block, ready for serialize_blocks().
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Value object mirroring the parsed-block array shape.
 */
final class Block {

	/**
	 * Builds a block.
	 *
	 * @param string                  $name          Block name.
	 * @param array<string, mixed>    $attrs         Comment attributes (already cleaned).
	 * @param array<int, Block>       $inner_blocks  Inner blocks.
	 * @param array<int, string|null> $inner_content HTML chunks; null marks an inner block position.
	 */
	public function __construct(
		public readonly string $name,
		public readonly array $attrs = array(),
		public readonly array $inner_blocks = array(),
		public readonly array $inner_content = array(),
	) {}

	/**
	 * Converts to the array shape used by serialize_block() and parse_blocks().
	 *
	 * @return array<string, mixed>
	 */
	public function to_parsed(): array {
		$html_chunks = array_filter( $this->inner_content, 'is_string' );
		return array(
			'blockName'    => $this->name,
			'attrs'        => $this->attrs,
			'innerBlocks'  => array_map( static fn( Block $block ): array => $block->to_parsed(), $this->inner_blocks ),
			'innerHTML'    => implode( '', $html_chunks ),
			'innerContent' => $this->inner_content,
		);
	}
}

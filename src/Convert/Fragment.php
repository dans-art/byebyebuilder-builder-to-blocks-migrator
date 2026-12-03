<?php
/**
 * Blocks produced from one piece of source, plus what happened on the way.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Blocks\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Result of HtmlToBlocks.
 */
final class Fragment {

	/**
	 * Notes for the report.
	 *
	 * @var array<int, string>
	 */
	public array $notes = array();

	/**
	 * Tags that became core/html chunks.
	 *
	 * @var array<int, string>
	 */
	public array $html_chunks = array();

	/**
	 * Creates the fragment.
	 *
	 * @param array<int, Block> $blocks Blocks.
	 */
	public function __construct( public array $blocks = array() ) {}

	/**
	 * Merges another fragment's report into this one (blocks are not merged).
	 *
	 * @param Fragment $other Other fragment.
	 */
	public function absorb( Fragment $other ): void {
		$this->notes       = array_values( array_unique( array_merge( $this->notes, $other->notes ) ) );
		$this->html_chunks = array_merge( $this->html_chunks, $other->html_chunks );
	}
}

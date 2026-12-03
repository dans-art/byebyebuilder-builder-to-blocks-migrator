<?php
/**
 * Parsed builder content of one post.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\IR;

defined( 'ABSPATH' ) || exit;

/**
 * IR document: top-level nodes plus page settings and parse notes.
 */
final class Document {

	/**
	 * Parse warnings (unclosed tags, unknown values, …).
	 *
	 * @var array<int, string>
	 */
	private array $warnings = array();

	/**
	 * Creates a document.
	 *
	 * @param int                  $post_id       Post ID.
	 * @param string               $builder       Builder ID.
	 * @param string               $version       Builder version that wrote the content.
	 * @param array<int, Node>     $nodes         Top-level nodes.
	 * @param array<string, mixed> $page_settings Normalized page settings (custom_css, template, …).
	 */
	public function __construct(
		public readonly int $post_id,
		public readonly string $builder,
		public readonly string $version,
		public readonly array $nodes,
		public readonly array $page_settings = array(),
	) {}

	/**
	 * Adds a parse warning.
	 *
	 * @param string $warning Warning.
	 */
	public function add_warning( string $warning ): void {
		$this->warnings[] = $warning;
	}

	/**
	 * Parse warnings.
	 *
	 * @return array<int, string>
	 */
	public function warnings(): array {
		return $this->warnings;
	}

	/**
	 * Visits every node depth-first.
	 *
	 * @param callable(Node): mixed $visitor Return false to skip a node's children.
	 */
	public function walk( callable $visitor ): void {
		$stack = array_reverse( $this->nodes );
		while ( array() !== $stack ) {
			$node    = array_pop( $stack );
			$descend = $visitor( $node );
			if ( false !== $descend ) {
				foreach ( array_reverse( $node->children ) as $child ) {
					$stack[] = $child;
				}
			}
		}
	}
}

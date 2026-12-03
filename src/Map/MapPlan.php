<?php
/**
 * What a mapper will do with one IR node (scan result per node).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

defined( 'ABSPATH' ) || exit;

/**
 * Planned result for one node.
 */
final class MapPlan {

	public const MAPPED      = 'mapped';
	public const DEGRADED    = 'degraded';
	public const HTML        = 'html';
	public const PLACEHOLDER = 'placeholder';

	/**
	 * Dropped settings: [ [ 'label' => 'tablet padding', 'unlock' => 'feature:responsive_styles'|null ], … ].
	 *
	 * @var array<int, array{label: string, unlock: string|null}>
	 */
	public array $dropped = array();

	/**
	 * Notes for the report.
	 *
	 * @var array<int, string>
	 */
	public array $notes = array();

	/**
	 * Creates a plan.
	 *
	 * @param string      $result  mapped | degraded | html | placeholder.
	 * @param string|null $block   Target block (null for HTML fallbacks rendered by the builder).
	 * @param string|null $needs   Capability the chosen target needs ('block:core/tabs').
	 */
	public function __construct(
		public readonly string $result,
		public readonly ?string $block = null,
		public readonly ?string $needs = null,
	) {}

	/**
	 * Adds a note.
	 *
	 * @param string $note Note.
	 */
	public function note( string $note ): self {
		$this->notes[] = $note;
		return $this;
	}

	/**
	 * Whether the node needs the builder to render (HTML fallback through the builder).
	 */
	public function needs_render(): bool {
		return self::HTML === $this->result;
	}
}

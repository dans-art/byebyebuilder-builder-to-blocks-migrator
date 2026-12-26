<?php
/**
 * What happened to one IR node during conversion (one report row).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Collects the result, dropped settings and notes of one node. The row has the
 * same keys as a scan row (Planner), so reports and exports read both.
 */
final class NodeReport {

	/**
	 * Final result (MapPlan constants, plus 'omitted').
	 *
	 * @var string
	 */
	public string $result;

	/**
	 * Target block.
	 *
	 * @var string|null
	 */
	public ?string $block;

	/**
	 * Dropped settings: label → unlocking capability or null.
	 *
	 * @var array<string, string|null>
	 */
	private array $dropped = array();

	/**
	 * Notes.
	 *
	 * @var array<int, string>
	 */
	private array $notes = array();

	/**
	 * Custom CSS that was not migrated.
	 *
	 * @var array<int, string>
	 */
	public array $css_reported = array();

	/**
	 * Creates the row from the node's plan.
	 *
	 * @param Node    $node Node.
	 * @param MapPlan $plan Plan.
	 */
	public function __construct( public readonly Node $node, public readonly MapPlan $plan ) {
		$this->result = $plan->result;
		$this->block  = $plan->block;
		foreach ( $plan->dropped as $item ) {
			$this->drop( (string) $item['label'], $item['unlock'] ?? null );
		}
		foreach ( array_merge( $node->notes(), $plan->notes ) as $note ) {
			$this->note( $note );
		}
	}

	/**
	 * Adds a dropped setting.
	 *
	 * @param string      $label  Label.
	 * @param string|null $unlock Capability that would keep it.
	 */
	public function drop( string $label, ?string $unlock = null ): void {
		$this->dropped[ $label ] = $this->dropped[ $label ] ?? $unlock;
	}

	/**
	 * Adds a note.
	 *
	 * @param string $note Note.
	 */
	public function note( string $note ): void {
		if ( ! in_array( $note, $this->notes, true ) ) {
			$this->notes[] = $note;
		}
	}

	/**
	 * Marks the node as rendered by the builder.
	 */
	public function fell_back(): void {
		$this->result = MapPlan::HTML;
		$this->block  = 'core/html';
	}

	/**
	 * Report row.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$node   = $this->node;
		$result = $this->result;
		$lossy  = MapPlan::MAPPED === $result && array() !== $this->dropped;
		if ( $lossy ) {
			$result = MapPlan::DEGRADED;
		}
		$dropped = array();
		foreach ( $this->dropped as $label => $unlock ) {
			$dropped[] = array(
				'label'  => (string) $label,
				'unlock' => $unlock,
			);
		}
		return array(
			'path'         => $node->path,
			'type'         => $node->type,
			'builder'      => $node->source->builder,
			'element'      => $node->source->element,
			'element_id'   => $node->source->id,
			'label'        => $node->label(),
			'result'       => $result,
			'block'        => $this->block,
			'needs'        => $this->plan->needs,
			'dropped'      => $dropped,
			'notes'        => $this->notes,
			'needs_js'     => ! empty( $node->props['needs_js'] ) && MapPlan::HTML === $result,
			'requires_pro' => ! empty( $node->props['requires_pro'] ),
			'needs_pro'    => ! empty( $node->props['needs_bbb_pro'] ),
			'custom_css'   => '' !== $node->styles->custom_css(),
			'css_reported' => $this->css_reported,
			'shortcode'    => 'shortcode' === $node->type ? (string) ( $node->props['tag'] ?? '' ) : '',
			'ref'          => 'global' === $node->type ? (int) ( $node->props['ref'] ?? 0 ) : 0,
			'form'         => 'form' === $node->type ? (string) ( $node->props['label'] ?? '' ) : '',
			'definition'   => 'form' === $node->type ? (array) ( $node->props['definition'] ?? array() ) : array(),
		);
	}
}

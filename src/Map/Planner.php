<?php
/**
 * Runs the mappers' plans over a document (pipeline up to Map, §3).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Produces a flat list of node plans for one document.
 */
final class Planner {

	/**
	 * Creates the planner.
	 *
	 * @param MapperRegistry $registry Mappers.
	 * @param Capabilities   $caps     Capabilities to plan for.
	 */
	public function __construct( private readonly MapperRegistry $registry, private readonly Capabilities $caps ) {}

	/**
	 * Plans every node. Children of HTML fallbacks and placeholders are not planned
	 * (the whole subtree is rendered as one fallback).
	 *
	 * @param Document $document Document.
	 * @return array<int, array<string, mixed>>
	 */
	public function plan( Document $document ): array {
		$rows = array();
		foreach ( $document->nodes as $node ) {
			$this->plan_node( $node, $rows );
		}
		return $rows;
	}

	/**
	 * Plans one node and its children.
	 *
	 * @param Node                             $node Node.
	 * @param array<int, array<string, mixed>> $rows Output rows.
	 */
	private function plan_node( Node $node, array &$rows ): void {
		$mapper       = $this->registry->find( $node, $this->caps );
		$plan         = null !== $mapper ? $mapper->plan( $node, $this->caps ) : new MapPlan( MapPlan::HTML );
		$keeps_styles = in_array( $plan->result, array( MapPlan::MAPPED, MapPlan::DEGRADED ), true ) && null !== $plan->block;
		if ( $keeps_styles ) {
			$plan->dropped = array_merge( $plan->dropped, StyleAnalyzer::dropped( $node, (string) $plan->block, $this->caps ) );
		}
		$result = $plan->result;
		$lossy  = MapPlan::MAPPED === $result && array() !== $plan->dropped;
		if ( $lossy ) {
			$result = MapPlan::DEGRADED;
		}
		$rows[]  = array(
			'path'         => $node->path,
			'type'         => $node->type,
			'builder'      => $node->source->builder,
			'element'      => $node->source->element,
			'element_id'   => $node->source->id,
			'label'        => $node->label(),
			'result'       => $result,
			'block'        => $plan->block,
			'needs'        => $plan->needs,
			'dropped'      => $plan->dropped,
			'notes'        => array_values( array_unique( array_merge( $node->notes(), $plan->notes ) ) ),
			'needs_js'     => ! empty( $node->props['needs_js'] ) && MapPlan::HTML === $result,
			'requires_pro' => ! empty( $node->props['requires_pro'] ),
			'needs_pro'    => ! empty( $node->props['needs_bbb_pro'] ),
			'custom_css'   => '' !== $node->styles->custom_css(),
			'shortcode'    => 'shortcode' === $node->type ? (string) ( $node->props['tag'] ?? '' ) : '',
			'text'         => in_array( $node->type, array( 'text', 'raw_html' ), true ) ? (string) ( $node->props['html'] ?? '' ) : '',
			'ref'          => 'global' === $node->type ? (int) ( $node->props['ref'] ?? 0 ) : 0,
			'form'         => 'form' === $node->type ? (string) ( $node->props['label'] ?? '' ) : '',
		);
		$descend = in_array( $plan->result, array( MapPlan::MAPPED, MapPlan::DEGRADED ), true );
		if ( $descend ) {
			foreach ( $node->children as $child ) {
				$this->plan_node( $child, $rows );
			}
		}
	}
}

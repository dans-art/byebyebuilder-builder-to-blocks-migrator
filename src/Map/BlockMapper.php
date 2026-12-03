<?php
/**
 * Contract for mappers (§3): plan() for the scan, map() for the conversion.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Turns one IR node into core blocks.
 */
interface BlockMapper {

	/**
	 * Whether this mapper handles the node.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function supports( Node $node, Capabilities $caps ): bool;

	/**
	 * What map() will produce, without building blocks (the scan uses this).
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function plan( Node $node, Capabilities $caps ): MapPlan;

	/**
	 * Builds the blocks. Only called when plan() returned mapped, degraded or placeholder.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Conversion context (factory, styles, children, fallback).
	 * @return array<int, Block>
	 */
	public function map( Node $node, MapContext $ctx ): array;
}

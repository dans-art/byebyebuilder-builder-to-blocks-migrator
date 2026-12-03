<?php
/**
 * Contract for mappers (§3). M1 plans (scan); map() to blocks arrives in M2.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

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
	 * What map() will produce for this node on these capabilities.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function plan( Node $node, Capabilities $caps ): MapPlan;
}

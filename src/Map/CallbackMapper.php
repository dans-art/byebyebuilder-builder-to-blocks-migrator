<?php
/**
 * Mapper built from a planning callback.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Handles every node of one IR type with a callback.
 */
final class CallbackMapper implements BlockMapper {

	/**
	 * Creates the mapper.
	 *
	 * @param string   $type IR type.
	 * @param \Closure $plan Planning callback: fn( Node, Capabilities ): MapPlan.
	 */
	public function __construct( private readonly string $type, private readonly \Closure $plan ) {}

	/**
	 * {@inheritDoc}
	 *
	 * @param Node         $node Source node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function supports( Node $node, Capabilities $caps ): bool {
		return $node->type === $this->type;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Node         $node Source node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function plan( Node $node, Capabilities $caps ): MapPlan {
		return ( $this->plan )( $node, $caps );
	}
}

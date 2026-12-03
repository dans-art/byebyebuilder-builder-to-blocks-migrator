<?php
/**
 * Mapper built from callbacks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Handles every node of one IR type with a planning and a building callback.
 */
final class CallbackMapper implements BlockMapper {

	/**
	 * Creates the mapper.
	 *
	 * @param string        $type IR type.
	 * @param \Closure      $plan Planning callback: fn( Node, Capabilities ): MapPlan.
	 * @param \Closure|null $map  Building callback: fn( Node, MapContext ): Block[]. Null: HTML fallback.
	 */
	public function __construct(
		private readonly string $type,
		private readonly \Closure $plan,
		private readonly ?\Closure $map = null,
	) {}

	/**
	 * {@inheritDoc}
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function supports( Node $node, Capabilities $caps ): bool {
		return $node->type === $this->type;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function plan( Node $node, Capabilities $caps ): MapPlan {
		return ( $this->plan )( $node, $caps );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 */
	public function map( Node $node, MapContext $ctx ): array {
		if ( null === $this->map ) {
			return $ctx->fallback( $node );
		}
		return ( $this->map )( $node, $ctx );
	}
}

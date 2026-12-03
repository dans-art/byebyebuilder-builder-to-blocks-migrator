<?php
/**
 * Ordered mappers per IR type (§3, filterable).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Picks the mapper for a node. Third parties add or replace mappers through
 * the byebyebuilder_register_mappers action.
 */
final class MapperRegistry {

	/**
	 * Mappers by type, each [ priority, mapper ].
	 *
	 * @var array<string, array<int, array{0: int, 1: BlockMapper}>>
	 */
	private array $mappers = array();

	/**
	 * Registry with the core mappers plus third-party registrations.
	 */
	public static function create(): self {
		$registry = new self();
		CoreMappers::register( $registry );
		/**
		 * Lets extensions add or replace mappers.
		 *
		 * @param MapperRegistry $registry The registry.
		 */
		do_action( 'byebyebuilder_register_mappers', $registry );
		return $registry;
	}

	/**
	 * Registers a mapper. Lower priority numbers are asked first.
	 *
	 * @param string      $type     IR type.
	 * @param BlockMapper $mapper   Mapper.
	 * @param int         $priority Priority (default 10).
	 */
	public function add( string $type, BlockMapper $mapper, int $priority = 10 ): void {
		$this->mappers[ $type ][] = array( $priority, $mapper );
		usort( $this->mappers[ $type ], static fn( array $a, array $b ): int => $a[0] <=> $b[0] );
	}

	/**
	 * Removes all mappers of a type (to replace them).
	 *
	 * @param string $type IR type.
	 */
	public function clear( string $type ): void {
		unset( $this->mappers[ $type ] );
	}

	/**
	 * First mapper that supports the node.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public function find( Node $node, Capabilities $caps ): ?BlockMapper {
		foreach ( $this->mappers[ $node->type ] ?? array() as [ , $mapper ] ) {
			if ( $mapper->supports( $node, $caps ) ) {
				return $mapper;
			}
		}
		return null;
	}
}

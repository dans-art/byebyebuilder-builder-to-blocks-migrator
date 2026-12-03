<?php
/**
 * Result of mapping one node's styles onto a block.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * Attributes plus what was dropped.
 */
final class StyleResult {

	/**
	 * Dropped setting labels (unique).
	 *
	 * @var array<string, true>
	 */
	private array $dropped = array();

	/**
	 * Notes.
	 *
	 * @var array<int, string>
	 */
	public array $notes = array();

	/**
	 * Custom CSS that was reported instead of migrated.
	 *
	 * @var array<int, string>
	 */
	public array $css_reported = array();

	/**
	 * The element must be left out (hidden everywhere on WP < 6.9).
	 *
	 * @var bool
	 */
	public bool $omit = false;

	/**
	 * Creates the result.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 */
	public function __construct( public array $attrs ) {}

	/**
	 * Sets a nested attribute value.
	 *
	 * @param array<int, string> $path  Keys.
	 * @param mixed              $value Value.
	 */
	public function set( array $path, mixed $value ): void {
		$target = &$this->attrs;
		foreach ( $path as $key ) {
			$is_container = isset( $target[ $key ] ) && is_array( $target[ $key ] );
			if ( ! $is_container ) {
				$target[ $key ] = array();
			}
			$target = &$target[ $key ];
		}
		$target = $value;
	}

	/**
	 * Records a dropped setting.
	 *
	 * @param string $label Label.
	 */
	public function drop( string $label ): void {
		$this->dropped[ $label ] = true;
	}

	/**
	 * Adds a note.
	 *
	 * @param string $note Note.
	 */
	public function note( string $note ): void {
		$this->notes[] = $note;
	}

	/**
	 * Dropped labels.
	 *
	 * @return array<int, string>
	 */
	public function dropped(): array {
		return array_keys( $this->dropped );
	}
}

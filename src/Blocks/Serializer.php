<?php
/**
 * Serializes blocks and validates the result with a parse_blocks() round trip.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * PHP serializer (D6). Pipeline step 5 (serialize) and 6 (validate).
 */
final class Serializer {

	/**
	 * Serializes top-level blocks the way the editor does (blank line between blocks).
	 *
	 * @param array<int, Block> $blocks Blocks.
	 */
	public static function serialize( array $blocks ): string {
		$parts = array_map( static fn( Block $block ): string => serialize_block( $block->to_parsed() ), $blocks );
		return implode( "\n\n", $parts );
	}

	/**
	 * Round-trip check: parsing the markup must give back the same tree.
	 *
	 * @param string            $markup Serialized markup.
	 * @param array<int, Block> $blocks Blocks it was built from.
	 * @return array<int, string> Mismatch messages; empty when valid.
	 */
	public static function round_trip_errors( string $markup, array $blocks ): array {
		$parsed   = self::without_whitespace( parse_blocks( $markup ) );
		$expected = array_map( static fn( Block $block ): array => $block->to_parsed(), $blocks );
		$errors   = array();
		self::compare( $expected, $parsed, '', $errors );
		return $errors;
	}

	/**
	 * Compares block lists recursively.
	 *
	 * @param array<int, array<string, mixed>> $expected Expected blocks.
	 * @param array<int, array<string, mixed>> $actual   Parsed blocks.
	 * @param string                           $path     Path for messages.
	 * @param array<int, string>               $errors   Collected messages.
	 */
	private static function compare( array $expected, array $actual, string $path, array &$errors ): void {
		if ( count( $expected ) !== count( $actual ) ) {
			$errors[] = sprintf( '%s: expected %d blocks, parsed %d', '' === $path ? 'root' : $path, count( $expected ), count( $actual ) );
			return;
		}
		foreach ( $expected as $index => $block ) {
			$here       = $path . '/' . $index . ':' . $block['blockName'];
			$other      = $actual[ $index ];
			$same_name  = $block['blockName'] === $other['blockName'];
			$same_attrs = self::normalize( $block['attrs'] ) === self::normalize( (array) $other['attrs'] );
			$same_html  = $block['innerHTML'] === $other['innerHTML'];
			if ( ! $same_name ) {
				$errors[] = "{$here}: parsed as {$other['blockName']}";
				continue;
			}
			if ( ! $same_attrs ) {
				$errors[] = "{$here}: attributes changed";
			}
			if ( ! $same_html ) {
				$errors[] = "{$here}: inner HTML changed";
			}
			self::compare( $block['innerBlocks'], self::without_whitespace( $other['innerBlocks'] ), $here, $errors );
		}
	}

	/**
	 * Sorts keys recursively so attribute order does not matter.
	 *
	 * @param array<mixed> $value Value.
	 * @return array<mixed>
	 */
	private static function normalize( array $value ): array {
		ksort( $value );
		foreach ( $value as $key => $item ) {
			if ( is_array( $item ) ) {
				$value[ $key ] = self::normalize( $item );
			}
		}
		return $value;
	}

	/**
	 * Drops the whitespace-only "blocks" parse_blocks() returns between blocks.
	 *
	 * @param array<int, array<string, mixed>> $blocks Parsed blocks.
	 * @return array<int, array<string, mixed>>
	 */
	private static function without_whitespace( array $blocks ): array {
		$kept = array_filter(
			$blocks,
			static function ( array $block ): bool {
				$is_freeform = null === $block['blockName'];
				return ! ( $is_freeform && '' === trim( (string) $block['innerHTML'] ) );
			}
		);
		return array_values( $kept );
	}
}

<?php
/**
 * JSON helpers for table columns.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Encodes and decodes JSON columns consistently.
 */
final class Json {

	/**
	 * Encodes a value for storage.
	 *
	 * @param mixed $value Value.
	 */
	public static function encode( mixed $value ): string {
		$json = wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR );
		return false === $json ? 'null' : $json;
	}

	/**
	 * Decodes a stored column into an array.
	 *
	 * @param string|null $json Stored JSON.
	 * @return array<mixed>
	 */
	public static function decode( ?string $json ): array {
		if ( null === $json || '' === $json ) {
			return array();
		}
		$value = json_decode( $json, true );
		return is_array( $value ) ? $value : array();
	}
}

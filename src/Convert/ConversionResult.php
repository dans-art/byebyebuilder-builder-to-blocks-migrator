<?php
/**
 * Outcome of converting one document.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Blocks\Block;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks, markup, round-trip errors and the per-node report.
 */
final class ConversionResult {

	/**
	 * Top-level blocks.
	 *
	 * @var array<int, Block>
	 */
	public array $blocks = array();

	/**
	 * Serialized block markup.
	 *
	 * @var string
	 */
	public string $markup = '';

	/**
	 * Round-trip mismatches; any entry aborts the post (§3 step 6).
	 *
	 * @var array<int, string>
	 */
	public array $errors = array();

	/**
	 * Parser warnings of the document.
	 *
	 * @var array<int, string>
	 */
	public array $warnings = array();

	/**
	 * One row per IR node (same keys as scan rows).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $rows = array();

	/**
	 * Page custom CSS that was not migrated (D48), '' if none.
	 *
	 * @var string
	 */
	public string $page_css_reported = '';

	/**
	 * Whether the markup can be written.
	 */
	public function is_valid(): bool {
		return array() === $this->errors;
	}

	/**
	 * Counts per result (mapped, degraded, html, placeholder, omitted).
	 *
	 * @return array<string, int>
	 */
	public function counts(): array {
		$counts = array();
		foreach ( $this->rows as $row ) {
			$result            = (string) $row['result'];
			$counts[ $result ] = ( $counts[ $result ] ?? 0 ) + 1;
		}
		return $counts;
	}

	/**
	 * Report summary for the items table (no content, D57).
	 *
	 * @return array<string, mixed>
	 */
	public function report(): array {
		$dropped = array();
		$notes   = array();
		$css     = array();
		$forms   = array();
		foreach ( $this->rows as $row ) {
			foreach ( (array) $row['dropped'] as $item ) {
				$label             = (string) $item['label'];
				$dropped[ $label ] = ( $dropped[ $label ] ?? 0 ) + 1;
			}
			foreach ( (array) $row['notes'] as $note ) {
				$notes[ (string) $note ] = true;
			}
			$css = array_merge( $css, (array) ( $row['css_reported'] ?? array() ) );
			if ( 'form' === $row['type'] ) {
				$forms[] = (string) $row['form'];
			}
		}
		return array(
			'counts'            => $this->counts(),
			'dropped'           => $dropped,
			'notes'             => array_keys( $notes ),
			'css_reported'      => $css,
			'page_css_reported' => $this->page_css_reported,
			'forms'             => $forms,
			'warnings'          => $this->warnings,
			'elements'          => $this->rows,
		);
	}
}

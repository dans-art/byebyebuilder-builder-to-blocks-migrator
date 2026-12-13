<?php
/**
 * Scan report export: CSV and JSON (D12), generated on demand.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Scan;

use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;

defined( 'ABSPATH' ) || exit;

/**
 * Reads a stored scan and turns it into rows or documents.
 */
final class ReportExporter {

	/**
	 * Loads a scan run (latest when $run_id is null).
	 *
	 * @param int|null $run_id Run ID.
	 * @return array<string, mixed>|null
	 */
	public static function load( ?int $run_id = null ): ?array {
		$run     = null !== $run_id ? Runs::get( $run_id ) : Runs::latest( 'scan' );
		$is_scan = null !== $run && 'scan' === $run['type'];
		return $is_scan ? $run : null;
	}

	/**
	 * One row per scanned post, with the stale check applied.
	 *
	 * @param int $run_id Run ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function post_rows( int $run_id ): array {
		$rows = array();
		foreach ( Items::for_run( $run_id, 'post' ) as $item ) {
			$report  = $item['report'];
			$post    = get_post( $item['object_id'] );
			$status  = (string) ( $report['status'] ?? '' );
			$changed = $post instanceof \WP_Post && $post->post_modified_gmt !== $item['snapshot_modified_gmt'];
			if ( $changed ) {
				$status = PostReport::STALE;
			}
			$counts = (array) ( $report['counts'] ?? array() );
			$rows[] = array(
				'row_type'    => 'post',
				'id'          => $item['object_id'],
				'title'       => (string) ( $report['title'] ?? '' ),
				'post_type'   => (string) ( $report['post_type'] ?? '' ),
				'post_status' => (string) ( $report['post_status'] ?? '' ),
				'builder'     => (string) ( $report['builder'] ?? '' ),
				'version'     => (string) ( $report['version'] ?? '' ),
				'status'      => $status,
				'mapped'      => (int) ( $counts['mapped'] ?? 0 ),
				'degraded'    => (int) ( $counts['degraded'] ?? 0 ),
				'html'        => (int) ( $counts['html'] ?? 0 ),
				'placeholder' => (int) ( $counts['placeholder'] ?? 0 ),
				'dropped'     => (int) ( $counts['dropped'] ?? 0 ),
				'needs_js'    => (int) ( $counts['needs_js'] ?? 0 ),
				'error'       => (string) ( $report['error'] ?? '' ),
			);
		}
		return $rows;
	}

	/**
	 * One row per element type (site-wide summary).
	 *
	 * @param array<string, mixed> $run Run.
	 * @return array<int, array<string, mixed>>
	 */
	public static function element_rows( array $run ): array {
		$rows = array();
		foreach ( (array) ( $run['report']['elements'] ?? array() ) as $element ) {
			$rows[] = array(
				'row_type' => 'element',
				'builder'  => $element['builder'],
				'element'  => $element['element'],
				'uses'     => $element['uses'],
				'posts'    => $element['posts'],
				'result'   => $element['result'],
				'blocks'   => implode( ' ', $element['blocks'] ),
				'needs_js' => $element['needs_js'] ? 'yes' : '',
				'degraded' => self::degraded_text( (array) ( $element['degraded'] ?? array() ) ),
			);
		}
		return $rows;
	}

	/**
	 * Element usage per post, for the summary of the selected posts (D82):
	 * post ID => list of { builder, element, uses, results, blocks, needs_js, degraded }.
	 *
	 * @param int $run_id Scan run ID.
	 * @return array<int, array<int, array<string, mixed>>>
	 */
	public static function post_elements( int $run_id ): array {
		$elements = array();
		foreach ( Items::for_run( $run_id, 'post' ) as $item ) {
			$usage = (array) ( $item['report']['elements'] ?? array() );
			if ( array() !== $usage ) {
				$elements[ (int) $item['object_id'] ] = array_values( $usage );
			}
		}
		return $elements;
	}

	/**
	 * Degraded reasons as one line, most frequent first: "tabs shown as accordion (3); lost: tablet padding (12)".
	 *
	 * @param array<string, int> $reasons Reason => uses.
	 */
	private static function degraded_text( array $reasons ): string {
		arsort( $reasons );
		$parts = array();
		foreach ( $reasons as $reason => $count ) {
			$parts[] = sprintf( '%s (%d)', $reason, $count );
		}
		return implode( '; ', $parts );
	}

	/**
	 * Full report as one array (JSON export).
	 *
	 * @param array<string, mixed> $run Run.
	 * @return array<string, mixed>
	 */
	public static function document( array $run ): array {
		$posts = array();
		foreach ( Items::for_run( (int) $run['id'], 'post' ) as $item ) {
			$posts[] = array( 'id' => $item['object_id'] ) + $item['report'];
		}
		return array(
			'run'         => array_intersect_key( $run, array_flip( array( 'id', 'created_at', 'finished_at', 'options', 'counts' ) ) ),
			'environment' => $run['environment'],
			'summary'     => $run['report'],
			'posts'       => $posts,
		);
	}

	/**
	 * Writes the CSV export (post rows, then element rows) to a stream.
	 *
	 * @param array<string, mixed> $run    Run.
	 * @param resource             $stream Output stream.
	 */
	public static function write_csv( array $run, $stream ): void {
		$posts    = self::post_rows( (int) $run['id'] );
		$elements = self::element_rows( $run );
		$columns  = array_values( array_unique( array_merge( array_keys( $posts[0] ?? array() ), array_keys( $elements[0] ?? array() ) ) ) );
		fputcsv( $stream, $columns, ',', '"', '' );
		foreach ( array_merge( $posts, $elements ) as $row ) {
			$line = array();
			foreach ( $columns as $column ) {
				$line[] = self::csv_cell( (string) ( $row[ $column ] ?? '' ) );
			}
			fputcsv( $stream, $line, ',', '"', '' );
		}
	}

	/**
	 * A cell a spreadsheet does not run as a formula: post titles come from
	 * authors, and a leading =, +, -, @, tab or CR starts a formula in Excel
	 * and LibreOffice.
	 *
	 * @param string $value Cell value.
	 */
	private static function csv_cell( string $value ): string {
		$is_number  = is_numeric( $value );
		$is_formula = '' !== $value && str_contains( "=+-@\t\r", $value[0] );
		return $is_formula && ! $is_number ? "'" . $value : $value;
	}
}

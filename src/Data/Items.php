<?php
/**
 * Repository for the byebyebuilder_items table.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Data;

use ByeByeBuilder\Log\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Per-object rows of a run.
 */
final class Items {

	/**
	 * Inserts an item row.
	 *
	 * @param int                  $run_id      Run ID.
	 * @param string               $object_type Object type (post, source_template, …).
	 * @param int                  $object_id   Object ID.
	 * @param string               $status      Status (scanned, converted, failed, …).
	 * @param array<string, mixed> $report      Per-item report.
	 * @param array<string, mixed> $extra       Other columns (error, snapshot_modified_gmt, …).
	 * @return int Item ID.
	 * @throws \RuntimeException When the insert fails.
	 */
	public static function add( int $run_id, string $object_type, int $object_id, string $status, array $report, array $extra = array() ): int {
		global $wpdb;
		$row = array_merge(
			array(
				'run_id'      => $run_id,
				'object_type' => $object_type,
				'object_id'   => $object_id,
				'status'      => $status,
				'report'      => Json::encode( $report ),
			),
			$extra
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $wpdb->insert( Schema::table( 'items' ), $row );
		if ( false === $inserted ) {
			$error = new \RuntimeException( 'Could not store item: ' . $wpdb->last_error );
			Logger::error(
				'item.insert',
				$error,
				array(
					'run_id'      => $run_id,
					'object_type' => $object_type,
					'object_id'   => $object_id,
				)
			);
			throw $error;
		}
		return (int) $wpdb->insert_id;
	}

	/**
	 * All items of a run, JSON decoded.
	 *
	 * @param int         $run_id      Run ID.
	 * @param string|null $object_type Optional filter.
	 * @return array<int, array<string, mixed>>
	 */
	public static function for_run( int $run_id, ?string $object_type = null ): array {
		global $wpdb;
		$table = Schema::table( 'items' );
		$sql   = $wpdb->prepare( "SELECT * FROM {$table} WHERE run_id = %d", $run_id ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( null !== $object_type ) {
			$sql .= $wpdb->prepare( ' AND object_type = %s', $object_type );
		}
		$sql .= ' ORDER BY id ASC';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
		$rows = (array) $wpdb->get_results( $sql, ARRAY_A );
		foreach ( $rows as &$row ) {
			$row['report']    = Json::decode( $row['report'] ?? null );
			$row['object_id'] = (int) $row['object_id'];
		}
		return $rows;
	}
}

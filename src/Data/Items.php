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
		$table   = Schema::table( 'items' );
		$by_type = null !== $object_type;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Custom table.
		$rows = $by_type
			? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %d AND object_type = %s ORDER BY id ASC', $table, $run_id, $object_type ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE run_id = %d ORDER BY id ASC', $table, $run_id ), ARRAY_A );
		// phpcs:enable
		$rows = (array) $rows;
		return array_map( array( self::class, 'hydrate' ), $rows );
	}

	/**
	 * Statuses of a post that is converted (or has a reviewed copy) and not restored.
	 */
	public const ACTIVE = array( 'converted', 'copied', 'applied' );

	/**
	 * Statuses of a write that was cut off (fatal error, timeout) before it
	 * finished; the item may hold the only snapshot of the original.
	 */
	public const INTERRUPTED = array( 'converting', 'freezing' );

	/**
	 * Statuses restore can undo: active items, frozen posts (§10 Phase A)
	 * and interrupted writes.
	 */
	public const RESTORABLE = array( 'converted', 'copied', 'applied', 'frozen', 'converting', 'freezing' );

	/**
	 * One item, JSON decoded.
	 *
	 * @param int $item_id Item ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $item_id ): ?array {
		global $wpdb;
		$table = Schema::table( 'items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $item_id ), ARRAY_A );
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Updates columns of an item.
	 *
	 * @param int                  $item_id Item ID.
	 * @param array<string, mixed> $columns Columns (report is JSON encoded).
	 * @throws \RuntimeException When the update fails.
	 */
	public static function update( int $item_id, array $columns ): void {
		global $wpdb;
		if ( isset( $columns['report'] ) && is_array( $columns['report'] ) ) {
			$columns['report'] = Json::encode( $columns['report'] );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$updated = $wpdb->update( Schema::table( 'items' ), $columns, array( 'id' => $item_id ) );
		if ( false === $updated ) {
			throw new \RuntimeException( 'Could not update item: ' . esc_html( $wpdb->last_error ) );
		}
	}

	/**
	 * Latest item of an object with one of the statuses.
	 *
	 * @param string             $object_type Object type.
	 * @param int                $object_id   Object ID.
	 * @param array<int, string> $statuses    Statuses (empty: any).
	 * @return array<string, mixed>|null
	 */
	public static function latest( string $object_type, int $object_id, array $statuses = array() ): ?array {
		global $wpdb;
		$table = Schema::table( 'items' );
		$args  = array( $table, $object_type, $object_id );
		// Any status: a condition that is always true keeps one query shape.
		$status_sql = '1=1';
		if ( array() !== $statuses ) {
			$status_sql = 'status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$args       = array_merge( $args, $statuses );
		}
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table, generated placeholders.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM %i WHERE object_type = %s AND object_id = %d AND {$status_sql} ORDER BY id DESC LIMIT 1", $args ), ARRAY_A );
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Items matching filters, newest first.
	 *
	 * @param array<string, mixed> $filters run_id, object_type, object_ids (int[]), target_id, statuses (string[]), limit.
	 * @return array<int, array<string, mixed>>
	 */
	public static function query( array $filters ): array {
		global $wpdb;
		$where = array( '1=1' );
		$args  = array( Schema::table( 'items' ) );
		if ( ! empty( $filters['run_id'] ) ) {
			$where[] = 'run_id = %d';
			$args[]  = (int) $filters['run_id'];
		}
		if ( ! empty( $filters['object_type'] ) ) {
			$where[] = 'object_type = %s';
			$args[]  = (string) $filters['object_type'];
		}
		$ids = array_map( 'intval', (array) ( $filters['object_ids'] ?? array() ) );
		if ( array() !== $ids ) {
			$where[] = 'object_id IN (' . implode( ', ', array_fill( 0, count( $ids ), '%d' ) ) . ')';
			$args    = array_merge( $args, $ids );
		}
		if ( ! empty( $filters['target_id'] ) ) {
			$where[] = 'target_id = %d';
			$args[]  = (int) $filters['target_id'];
		}
		$statuses = array_map( 'strval', (array) ( $filters['statuses'] ?? array() ) );
		if ( array() !== $statuses ) {
			$where[] = 'status IN (' . implode( ', ', array_fill( 0, count( $statuses ), '%s' ) ) . ')';
			$args    = array_merge( $args, $statuses );
		}
		$args[]    = max( 1, (int) ( $filters['limit'] ?? 1000 ) );
		$where_sql = implode( ' AND ', $where );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table, generated placeholders.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY id DESC LIMIT %d", $args ), ARRAY_A );
		return array_map( array( self::class, 'hydrate' ), $rows );
	}

	/**
	 * Clears the snapshot columns of items (purge).
	 *
	 * @param array<int, int> $item_ids Item IDs.
	 * @return int Rows changed.
	 */
	public static function purge_snapshots( array $item_ids ): int {
		global $wpdb;
		$item_ids = array_values( array_filter( array_map( 'intval', $item_ids ) ) );
		if ( array() === $item_ids ) {
			return 0;
		}
		$placeholders = implode( ', ', array_fill( 0, count( $item_ids ), '%d' ) );
		$args         = array_merge( array( Schema::table( 'items' ) ), $item_ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table, generated placeholders.
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET snapshot_content = NULL, snapshot_meta = NULL WHERE id IN ({$placeholders})", $args ) );
	}

	/**
	 * Decodes JSON columns and casts IDs.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		$row['id']        = (int) $row['id'];
		$row['run_id']    = (int) $row['run_id'];
		$row['object_id'] = (int) $row['object_id'];
		$row['target_id'] = isset( $row['target_id'] ) ? (int) $row['target_id'] : 0;
		$row['report']    = Json::decode( $row['report'] ?? null );
		return $row;
	}
}

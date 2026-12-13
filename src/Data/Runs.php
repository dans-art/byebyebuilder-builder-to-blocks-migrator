<?php
/**
 * Repository for the byebyebuilder_runs table.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Data;

use ByeByeBuilder\Log\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and updates runs. Every state change is logged (D57).
 */
final class Runs {

	/**
	 * Creates a run and logs run.start.
	 *
	 * @param string               $type        Run type (scan, convert, …).
	 * @param array<string, mixed> $options     Every choice made for this run.
	 * @param array<string, mixed> $environment WP version, capabilities, builder versions.
	 * @return int Run ID.
	 * @throws \RuntimeException When the insert fails.
	 */
	public static function start( string $type, array $options, array $environment ): int {
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$inserted = $wpdb->insert(
			Schema::table( 'runs' ),
			array(
				'type'         => $type,
				'status'       => 'running',
				'user_id'      => get_current_user_id(),
				'options'      => Json::encode( $options ),
				'environment'  => Json::encode( $environment ),
				'created_at'   => $now,
				'started_at'   => $now,
				'heartbeat_at' => $now,
			)
		);
		if ( false === $inserted ) {
			throw new \RuntimeException( 'Could not create run: ' . esc_html( $wpdb->last_error ) );
		}
		$run_id = (int) $wpdb->insert_id;
		Logger::change(
			'run.start',
			array(
				'run_id'      => $run_id,
				'object_type' => 'run',
				'object_id'   => $run_id,
				'details'     => array( 'type' => $type ),
			)
		);
		return $run_id;
	}

	/**
	 * Updates the heartbeat so the run counts as alive.
	 *
	 * @param int $run_id Run ID.
	 */
	public static function heartbeat( int $run_id ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$wpdb->update( Schema::table( 'runs' ), array( 'heartbeat_at' => current_time( 'mysql', true ) ), array( 'id' => $run_id ) );
	}

	/**
	 * Finishes a run and logs run.finish.
	 *
	 * @param int                  $run_id Run ID.
	 * @param string               $status done, failed, cancelled.
	 * @param array<string, mixed> $counts Counts for the summary.
	 * @param array<string, mixed> $report Run-level report (scan summary), optional.
	 */
	public static function finish( int $run_id, string $status, array $counts, array $report = array() ): void {
		global $wpdb;
		$run  = self::get( $run_id );
		$data = array(
			'status'      => $status,
			'counts'      => Json::encode( $counts ),
			'finished_at' => current_time( 'mysql', true ),
		);
		if ( array() !== $report ) {
			$data['report'] = Json::encode( $report );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$updated = $wpdb->update( Schema::table( 'runs' ), $data, array( 'id' => $run_id ) );
		if ( false === $updated ) {
			Logger::error( 'run.finish', new \RuntimeException( (string) $wpdb->last_error ), array( 'run_id' => $run_id ) );
			return;
		}
		$started = isset( $run['started_at'] ) ? strtotime( $run['started_at'] . ' UTC' ) : time();
		$action  = 'cancelled' === $status ? 'run.cancel' : 'run.finish';
		/**
		 * Fires when a run ends (done, failed or cancelled).
		 *
		 * @param int    $run_id Run ID.
		 * @param string $type   Run type.
		 * @param string $status Final status.
		 */
		do_action( 'byebyebuilder_run_finished', $run_id, (string) ( $run['type'] ?? '' ), $status );
		Logger::change(
			$action,
			array(
				'run_id'      => $run_id,
				'object_type' => 'run',
				'object_id'   => $run_id,
				'details'     => array(
					'type'     => $run['type'] ?? '',
					'status'   => $status,
					'counts'   => $counts,
					'duration' => time() - (int) $started,
				),
			)
		);
	}

	/**
	 * Loads one run with decoded JSON columns.
	 *
	 * @param int $run_id Run ID.
	 * @return array<string, mixed>|null
	 */
	public static function get( int $run_id ): ?array {
		global $wpdb;
		$table = Schema::table( 'runs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $run_id ), ARRAY_A );
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Latest finished run of a type.
	 *
	 * @param string $type Run type.
	 * @return array<string, mixed>|null
	 */
	public static function latest( string $type ): ?array {
		global $wpdb;
		$table = Schema::table( 'runs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE type = %s AND status = 'done' ORDER BY id DESC LIMIT 1", $type ), ARRAY_A );
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Most recent runs of a type, newest first (any status).
	 *
	 * @param string $type  Run type.
	 * @param int    $limit Most rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent( string $type, int $limit = 20 ): array {
		global $wpdb;
		$table = Schema::table( 'runs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE type = %s ORDER BY id DESC LIMIT %d", $type, max( 1, $limit ) ), ARRAY_A );
		return array_map( array( self::class, 'hydrate' ), is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Decodes the JSON columns of a row.
	 *
	 * @param array<string, mixed> $row Raw row.
	 * @return array<string, mixed>
	 */
	private static function hydrate( array $row ): array {
		foreach ( array( 'options', 'environment', 'counts', 'report' ) as $column ) {
			$row[ $column ] = Json::decode( $row[ $column ] ?? null );
		}
		$row['id'] = (int) $row['id'];
		return $row;
	}

	/**
	 * A running run of one of the types whose heartbeat is recent (the run lock, §13).
	 *
	 * @param array<int, string> $types   Run types.
	 * @param int                $minutes Heartbeat age that still counts as alive.
	 * @return array<string, mixed>|null
	 */
	public static function active( array $types, int $minutes = 10 ): ?array {
		global $wpdb;
		$table        = Schema::table( 'runs' );
		$placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
		$since        = gmdate( 'Y-m-d H:i:s', time() - $minutes * MINUTE_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Custom table, generated placeholders.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'running' AND heartbeat_at >= %s AND type IN ({$placeholders}) ORDER BY id DESC LIMIT 1", array_merge( array( $since ), $types ) ), ARRAY_A );
		return is_array( $row ) ? self::hydrate( $row ) : null;
	}

	/**
	 * Merges values into the counts of a running run (progress for the wizard).
	 *
	 * @param int                  $run_id Run ID.
	 * @param array<string, mixed> $counts Counts.
	 */
	public static function progress( int $run_id, array $counts ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$wpdb->update(
			Schema::table( 'runs' ),
			array(
				'counts'       => Json::encode( $counts ),
				'heartbeat_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $run_id )
		);
	}
}

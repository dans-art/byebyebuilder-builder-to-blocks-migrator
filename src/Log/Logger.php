<?php
/**
 * Change log (D57): IDs, keys, hashes and counts only, never content.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Log;

use ByeByeBuilder\Data\Json;
use ByeByeBuilder\Data\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Writes entries to byebyebuilder_log.
 */
final class Logger {

	private const MAX_DETAILS_BYTES = 2048;

	/**
	 * Logs a successful change.
	 *
	 * @param string               $action  e.g. post.update, run.start.
	 * @param array<string, mixed> $context run_id, item_id, object_type, object_id, before_hash, after_hash, details.
	 */
	public static function change( string $action, array $context = array() ): void {
		self::write( 'info', $action, $context );
	}

	/**
	 * Logs a warning.
	 *
	 * @param string               $action  Action.
	 * @param array<string, mixed> $context Context.
	 */
	public static function warning( string $action, array $context = array() ): void {
		self::write( 'warning', $action, $context );
	}

	/**
	 * Logs a failure.
	 *
	 * @param string               $action    Action that failed.
	 * @param \Throwable           $error     The error.
	 * @param array<string, mixed> $context   Context; `node_path` is added to the details.
	 */
	public static function error( string $action, \Throwable $error, array $context = array() ): void {
		$details            = (array) ( $context['details'] ?? array() );
		$details['class']   = get_class( $error );
		$details['message'] = $error->getMessage();
		$context['details'] = $details;
		self::write( 'error', $action, $context );
	}

	/**
	 * Logs a debug entry; only when WP_DEBUG is on (no setting, D57).
	 *
	 * @param string               $action  Action.
	 * @param array<string, mixed> $context Context.
	 */
	public static function debug( string $action, array $context = array() ): void {
		$is_debug = defined( 'WP_DEBUG' ) && WP_DEBUG;
		if ( $is_debug ) {
			self::write( 'debug', $action, $context );
		}
	}

	/**
	 * Inserts one row. Logging must never break the operation it logs.
	 *
	 * @param string               $level   Level.
	 * @param string               $action  Action.
	 * @param array<string, mixed> $context Context.
	 */
	private static function write( string $level, string $action, array $context ): void {
		global $wpdb;
		$details = isset( $context['details'] ) ? Json::encode( $context['details'] ) : null;
		$too_big = null !== $details && strlen( $details ) > self::MAX_DETAILS_BYTES;
		if ( $too_big ) {
			$details = Json::encode( array( 'truncated' => substr( $details, 0, self::MAX_DETAILS_BYTES - 32 ) ) );
		}
		$created  = \DateTimeImmutable::createFromFormat( 'U.u', sprintf( '%.6F', microtime( true ) ) );
		$row      = array(
			'created_at'  => $created ? $created->format( 'Y-m-d H:i:s.u' ) : gmdate( 'Y-m-d H:i:s' ),
			'run_id'      => $context['run_id'] ?? null,
			'item_id'     => $context['item_id'] ?? null,
			'user_id'     => get_current_user_id(),
			'level'       => $level,
			'action'      => $action,
			'object_type' => $context['object_type'] ?? null,
			'object_id'   => $context['object_id'] ?? null,
			'before_hash' => $context['before_hash'] ?? null,
			'after_hash'  => $context['after_hash'] ?? null,
			'details'     => $details,
		);
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table.
		$wpdb->insert( Schema::table( 'log' ), $row );
		$wpdb->suppress_errors( $suppress );
	}

	/**
	 * Reads entries for the CLI and (later) the Log view.
	 *
	 * @param array<string, mixed> $filters run_id, level, action, object_type, object_id, limit, newest (newest first).
	 * @return array<int, array<string, mixed>>
	 */
	public static function query( array $filters = array() ): array {
		global $wpdb;
		$where  = array( '1=1' );
		$values = array( Schema::table( 'log' ) );
		$map    = array(
			'run_id'      => '%d',
			'level'       => '%s',
			'action'      => '%s',
			'object_type' => '%s',
			'object_id'   => '%d',
		);
		foreach ( $map as $column => $placeholder ) {
			$has_filter = isset( $filters[ $column ] ) && '' !== $filters[ $column ];
			if ( $has_filter ) {
				$where[]  = '%i = ' . $placeholder;
				$values[] = $column;
				$values[] = $filters[ $column ];
			}
		}
		$limit     = max( 1, (int) ( $filters['limit'] ?? 1000 ) );
		$values[]  = $limit;
		$where_sql = implode( ' AND ', $where );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table, generated placeholders.
		$rows = empty( $filters['newest'] )
			? $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY id ASC LIMIT %d", $values ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE {$where_sql} ORDER BY id DESC LIMIT %d", $values ), ARRAY_A );
		// phpcs:enable
		return (array) $rows;
	}

	/**
	 * Deletes all log entries (wp byebyebuilder log clear).
	 */
	public static function clear(): int {
		global $wpdb;
		$table = Schema::table( 'log' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Custom table.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Custom table.
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
		return $count;
	}
}

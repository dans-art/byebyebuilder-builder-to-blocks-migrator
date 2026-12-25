<?php
/**
 * Removes what the bundled Action Scheduler stored for ByeByeBuilder (D71).
 *
 * Runs on uninstall, when ByeByeBuilder and its copy of the library are no
 * longer loaded, so it works on the tables directly. Always deletes the
 * plugin's own actions. Drops the library's tables and options only when no
 * other plugin needs them: the library is not loaded by another active plugin,
 * and no actions remain besides the library's own housekeeping.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Data;

use ByeByeBuilder\Jobs\JobRunner;

defined( 'ABSPATH' ) || exit;

/**
 * Action Scheduler leftovers of ByeByeBuilder.
 */
final class ActionSchedulerData {

	/**
	 * Tables of the library, without the site prefix.
	 */
	private const TABLES = array(
		'actionscheduler_logs',
		'actionscheduler_claims',
		'actionscheduler_actions',
		'actionscheduler_groups',
	);

	/**
	 * Groups the library uses for its own housekeeping.
	 */
	private const OWN_GROUPS = array( 'ActionScheduler', 'action-scheduler-migration' );

	/**
	 * Options the library writes. Without the schema options it creates the
	 * tables again when another plugin loads it later.
	 */
	private const OPTIONS = array(
		'schema-ActionScheduler_StoreSchema',
		'schema-ActionScheduler_LoggerSchema',
		'action_scheduler_hybrid_store_demarkation',
		'action_scheduler_lock_async-request-runner',
		'action_scheduler_migration_status',
		'as_has_wp_comment_logs',
	);

	/**
	 * Transients the library writes.
	 */
	private const TRANSIENTS = array(
		'action_scheduler_last_pastdue_actions_check',
		'action_scheduler_admin_notice',
		'as_comment_count',
	);

	/**
	 * WP-Cron hook the library schedules to run its queue.
	 */
	private const CRON_HOOK = 'action_scheduler_run_queue';

	/**
	 * Cleans up the current site.
	 */
	public static function uninstall(): void {
		$has_tables = self::table_exists( 'actionscheduler_actions' );
		if ( ! $has_tables ) {
			return;
		}
		self::delete_own_actions();

		$library_in_use  = self::loaded_by_other_plugin();
		$has_other_queue = self::other_actions() > 0;
		if ( $library_in_use || $has_other_queue ) {
			return;
		}
		self::drop_library();
	}

	/**
	 * Deletes ByeByeBuilder's actions, their logs and its group.
	 */
	private static function delete_own_actions(): void {
		global $wpdb;
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		$groups  = $wpdb->prefix . 'actionscheduler_groups';
		$logs    = $wpdb->prefix . 'actionscheduler_logs';

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The library's fixed table names, generated placeholders; the plugin is uninstalling.
		$group_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT group_id FROM %i WHERE slug = %s', $groups, JobRunner::GROUP ) );
		$ids      = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT action_id FROM %i WHERE hook = %s OR ( group_id > 0 AND group_id = %d )',
				$actions,
				JobRunner::HOOK,
				$group_id
			)
		);
		$has_logs = self::table_exists( 'actionscheduler_logs' );
		foreach ( array_chunk( array_map( 'intval', $ids ), 500 ) as $chunk ) {
			$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			if ( $has_logs ) {
				$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$placeholders})", array_merge( array( $logs ), $chunk ) ) );
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE action_id IN ({$placeholders})", array_merge( array( $actions ), $chunk ) ) );
		}
		if ( $group_id > 0 ) {
			$wpdb->delete( $groups, array( 'group_id' => $group_id ), array( '%d' ) );
		}
		// phpcs:enable
	}

	/**
	 * Number of actions that belong to other plugins.
	 */
	private static function other_actions(): int {
		global $wpdb;
		$actions      = $wpdb->prefix . 'actionscheduler_actions';
		$groups       = $wpdb->prefix . 'actionscheduler_groups';
		$placeholders = implode( ',', array_fill( 0, count( self::OWN_GROUPS ), '%s' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The library's fixed table names; generated placeholders.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i a LEFT JOIN %i g ON g.group_id = a.group_id
				WHERE a.hook NOT LIKE %s AND ( g.slug IS NULL OR g.slug NOT IN ({$placeholders}) )",
				array_merge( array( $actions, $groups, $wpdb->esc_like( 'action_scheduler' ) . '%' ), self::OWN_GROUPS )
			)
		);
		// phpcs:enable
		return (int) $count;
	}

	/**
	 * Drops the library's tables and deletes its options, transients and cron event.
	 */
	private static function drop_library(): void {
		global $wpdb;
		foreach ( self::TABLES as $short_name ) {
			$table = $wpdb->prefix . $short_name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table names.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
		foreach ( self::OPTIONS as $option ) {
			delete_option( $option );
		}
		foreach ( self::TRANSIENTS as $transient ) {
			delete_transient( $transient );
		}
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Whether another active plugin has loaded the library. ByeByeBuilder's own
	 * copy can be loaded too, e.g. when WP-CLI deactivates and uninstalls in
	 * one request; that one does not count.
	 */
	private static function loaded_by_other_plugin(): bool {
		// The library's API functions are loaded from the same copy as its classes.
		$has_class     = class_exists( 'ActionScheduler', false );
		$has_functions = function_exists( 'as_schedule_single_action' );
		if ( ! $has_class || ! $has_functions ) {
			return false;
		}
		$library_file = (string) ( new \ReflectionFunction( 'as_schedule_single_action' ) )->getFileName();
		$own_copy     = wp_normalize_path( dirname( __DIR__, 2 ) . '/vendor/woocommerce/action-scheduler/' );
		$is_own_copy  = str_starts_with( wp_normalize_path( $library_file ), $own_copy );
		return ! $is_own_copy;
	}

	/**
	 * Whether a library table exists on the current site.
	 *
	 * @param string $short_name Table name without the prefix.
	 */
	private static function table_exists( string $short_name ): bool {
		global $wpdb;
		$table = $wpdb->prefix . $short_name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
		return $found === $table;
	}
}

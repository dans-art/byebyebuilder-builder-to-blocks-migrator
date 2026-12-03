<?php
/**
 * Custom tables and the schema version option (§13).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Creates, upgrades and drops the plugin's three tables.
 */
final class Schema {

	public const DB_VERSION = '1';
	public const OPTION     = 'byebyebuilder_db_version';

	/**
	 * Table names without the site prefix.
	 */
	public const TABLES = array( 'byebyebuilder_runs', 'byebyebuilder_items', 'byebyebuilder_log' );

	/**
	 * Full table name for the current site.
	 *
	 * @param string $short 'runs', 'items' or 'log'.
	 */
	public static function table( string $short ): string {
		global $wpdb;
		return $wpdb->prefix . 'byebyebuilder_' . $short;
	}

	/**
	 * Creates or updates the tables for the current site.
	 */
	public static function install(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$runs    = self::table( 'runs' );
		$items   = self::table( 'items' );
		$log     = self::table( 'log' );

		dbDelta(
			"CREATE TABLE {$runs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				type varchar(32) NOT NULL,
				status varchar(20) NOT NULL DEFAULT 'queued',
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				options longtext NULL,
				environment longtext NULL,
				counts longtext NULL,
				report longtext NULL,
				created_at datetime NOT NULL,
				started_at datetime NULL,
				finished_at datetime NULL,
				heartbeat_at datetime NULL,
				PRIMARY KEY  (id),
				KEY type (type),
				KEY status (status)
			) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$items} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				run_id bigint(20) unsigned NOT NULL,
				object_type varchar(32) NOT NULL,
				object_id bigint(20) unsigned NOT NULL DEFAULT 0,
				target_id bigint(20) unsigned NULL,
				status varchar(20) NOT NULL,
				report longtext NULL,
				warnings longtext NULL,
				error text NULL,
				written_hash char(64) NULL,
				snapshot_content longtext NULL,
				snapshot_meta longtext NULL,
				snapshot_modified_gmt datetime NULL,
				PRIMARY KEY  (id),
				KEY run_id (run_id),
				KEY object (object_type,object_id),
				KEY target_id (target_id)
			) {$collate};"
		);

		dbDelta(
			"CREATE TABLE {$log} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				created_at datetime(6) NOT NULL,
				run_id bigint(20) unsigned NULL,
				item_id bigint(20) unsigned NULL,
				user_id bigint(20) unsigned NOT NULL DEFAULT 0,
				level varchar(10) NOT NULL,
				action varchar(64) NOT NULL,
				object_type varchar(32) NULL,
				object_id bigint(20) unsigned NULL,
				before_hash char(64) NULL,
				after_hash char(64) NULL,
				details text NULL,
				PRIMARY KEY  (id),
				KEY run_id (run_id),
				KEY object (object_type,object_id),
				KEY created_at (created_at)
			) {$collate};"
		);

		update_option( self::OPTION, self::DB_VERSION, false );
	}

	/**
	 * Runs install() when the stored schema version is outdated.
	 */
	public static function maybe_upgrade(): void {
		$installed  = (string) get_option( self::OPTION, '' );
		$is_current = self::DB_VERSION === $installed;
		if ( ! $is_current ) {
			self::install();
		}
	}

	/**
	 * Drops the tables and the option of the current site.
	 */
	public static function uninstall(): void {
		global $wpdb;
		foreach ( self::TABLES as $short_name ) {
			$table = $wpdb->prefix . $short_name;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed table names.
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
		delete_option( self::OPTION );
		delete_option( 'byebyebuilder_step_lock' );
		delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'byebyebuilder_seen_run', '', true );
	}
}

<?php
/**
 * Uninstall cleanup of the bundled Action Scheduler (D71). Works on copies of
 * the library's tables under a test prefix; the site's own tables and the
 * library's options are restored afterwards.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Data\ActionSchedulerData;
use PHPUnit\Framework\TestCase;

final class ActionSchedulerDataTest extends TestCase {

	private const PREFIX = 'bbbtest_';

	private const OPTIONS = array(
		'schema-ActionScheduler_StoreSchema',
		'schema-ActionScheduler_LoggerSchema',
		'action_scheduler_hybrid_store_demarkation',
		'action_scheduler_lock_async-request-runner',
		'action_scheduler_migration_status',
		'as_has_wp_comment_logs',
	);

	private string $site_prefix = '';

	/**
	 * Option values of the real site, put back after each test.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved_options = array();

	protected function setUp(): void {
		global $wpdb;
		$library_file = class_exists( 'ActionScheduler', false )
			? wp_normalize_path( (string) ( new \ReflectionClass( 'ActionScheduler' ) )->getFileName() )
			: '';
		$other_copy   = '' !== $library_file && ! str_contains( $library_file, '/byebyebuilder/vendor/' );
		if ( $other_copy ) {
			$this->markTestSkipped( 'Another plugin loads Action Scheduler on this site.' );
		}
		foreach ( self::OPTIONS as $option ) {
			$this->saved_options[ $option ] = get_option( $option, null );
		}
		$this->site_prefix = $wpdb->prefix;
		$wpdb->prefix      = self::PREFIX;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( 'CREATE TABLE bbbtest_actionscheduler_actions ( action_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, hook VARCHAR(191) NOT NULL, group_id BIGINT UNSIGNED NOT NULL DEFAULT 0 )' );
		$wpdb->query( 'CREATE TABLE bbbtest_actionscheduler_groups ( group_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(255) NOT NULL )' );
		$wpdb->query( 'CREATE TABLE bbbtest_actionscheduler_logs ( log_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, action_id BIGINT UNSIGNED NOT NULL )' );
		$wpdb->query( 'CREATE TABLE bbbtest_actionscheduler_claims ( claim_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY )' );
		$wpdb->query( "INSERT INTO bbbtest_actionscheduler_groups (group_id, slug) VALUES (1, 'action-scheduler-migration'), (2, 'byebyebuilder'), (3, 'ActionScheduler')" );
		$wpdb->query( "INSERT INTO bbbtest_actionscheduler_actions (action_id, hook, group_id) VALUES (1, 'action_scheduler/migration_hook', 1), (2, 'byebyebuilder_run_step', 2), (3, 'byebyebuilder_run_step', 2), (4, 'action_scheduler_run_recurring_actions_schedule_hook', 3)" );
		$wpdb->query( 'INSERT INTO bbbtest_actionscheduler_logs (action_id) VALUES (1), (2), (3), (4)' );
		// phpcs:enable
	}

	protected function tearDown(): void {
		global $wpdb;
		if ( '' === $this->site_prefix ) {
			return;
		}
		foreach ( array( 'logs', 'claims', 'actions', 'groups' ) as $name ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange
			$wpdb->query( "DROP TABLE IF EXISTS bbbtest_actionscheduler_{$name}" );
		}
		$wpdb->prefix = $this->site_prefix;
		foreach ( $this->saved_options as $option => $value ) {
			if ( null !== $value ) {
				update_option( $option, $value );
			}
		}
	}

	private static function table_exists( string $name ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $name === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) );
	}

	public function test_drops_the_library_when_only_its_own_housekeeping_is_left(): void {
		ActionSchedulerData::uninstall();

		$this->assertFalse( self::table_exists( 'bbbtest_actionscheduler_actions' ) );
		$this->assertFalse( self::table_exists( 'bbbtest_actionscheduler_groups' ) );
		$this->assertFalse( self::table_exists( 'bbbtest_actionscheduler_logs' ) );
		$this->assertFalse( self::table_exists( 'bbbtest_actionscheduler_claims' ) );
		$this->assertFalse( get_option( 'schema-ActionScheduler_StoreSchema' ) );
	}

	public function test_keeps_the_library_when_another_plugin_queued_actions(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "INSERT INTO bbbtest_actionscheduler_groups (group_id, slug) VALUES (4, 'woocommerce-db-updates')" );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( "INSERT INTO bbbtest_actionscheduler_actions (action_id, hook, group_id) VALUES (5, 'woocommerce_run_update_callback', 4), (6, 'other_plugin_hook', 0)" );

		ActionSchedulerData::uninstall();

		$this->assertTrue( self::table_exists( 'bbbtest_actionscheduler_actions' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$hooks  = $wpdb->get_col( 'SELECT hook FROM bbbtest_actionscheduler_actions ORDER BY action_id' );
		$groups = $wpdb->get_col( 'SELECT slug FROM bbbtest_actionscheduler_groups ORDER BY group_id' );
		$logs   = $wpdb->get_col( 'SELECT action_id FROM bbbtest_actionscheduler_logs ORDER BY action_id' );
		// phpcs:enable
		$this->assertNotContains( 'byebyebuilder_run_step', $hooks );
		$this->assertContains( 'woocommerce_run_update_callback', $hooks );
		$this->assertContains( 'other_plugin_hook', $hooks );
		$this->assertNotContains( 'byebyebuilder', $groups );
		$this->assertSame( array( '1', '4' ), $logs );
	}
}

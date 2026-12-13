<?php
/**
 * Phase C of Remove Dependency: deletes the dry-run rows (§10, D15).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cleanup;

use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Data\Schema;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Jobs\SteppedRun;
use ByeByeBuilder\Log\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Irreversible. The run stores the dry-run rows when it starts and deletes
 * exactly those, in batches, one row after the other. Before each delete the
 * builder's inventory must still own the name. A failing row is logged and
 * skipped; the summary lists it.
 */
final class CleanupRun implements SteppedRun {

	/**
	 * Run type.
	 */
	public const TYPE = 'cleanup';

	/**
	 * Rows per DELETE … LIMIT batch (§10).
	 */
	private const SQL_BATCH = 1000;

	/**
	 * Posts per wp_delete_post() batch.
	 */
	private const POST_BATCH = 50;

	/**
	 * Order in which the categories run: posts first (wp_delete_post() takes
	 * their meta and terms along), the shared data last.
	 */
	private const ORDER = array( 'posttypes', 'content', 'revisions', 'taxonomies', 'meta', 'usermeta', 'options', 'cron', 'tables', 'files', 'snapshots' );

	/**
	 * Creates a run handler.
	 *
	 * @param int                  $run_id  Run ID.
	 * @param array<string, mixed> $options Run options (categories, rows).
	 */
	public function __construct(
		public readonly int $run_id,
		private readonly array $options,
	) {}

	/**
	 * Host the user must type to confirm (D15).
	 */
	public static function confirm_host(): string {
		return (string) wp_parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * Validates the request, freezes the dry-run rows into a new run and returns its ID.
	 *
	 * @param array<int, string> $categories        Selected categories.
	 * @param bool               $custom_code_moved Custom code confirmed moved (D41).
	 * @param string             $confirm           Typed host name.
	 * @param bool               $backup            "I have a current backup" ticked again.
	 * @return int|\WP_Error Run ID.
	 */
	public static function start( array $categories, bool $custom_code_moved, string $confirm, bool $backup ) {
		$host          = self::confirm_host();
		$is_confirmed  = '' !== $host && strtolower( trim( $confirm ) ) === strtolower( $host );
		$plan          = ( new CleanupPlan() )->build( $categories, $custom_code_moved );
		$failed_checks = array_filter( $plan['checks'], static fn( array $check ): bool => ! $check['ok'] );
		$has_rows      = array() !== $plan['rows'];
		$checks_passed = array() === $failed_checks;

		if ( ! $backup ) {
			return new \WP_Error( 'byebyebuilder_backup', __( 'Confirm that you have a current backup.', 'byebyebuilder' ), array( 'status' => 400 ) );
		}
		if ( ! $is_confirmed ) {
			/* translators: %s: site host name. */
			return new \WP_Error( 'byebyebuilder_confirm', sprintf( __( 'Type %s to confirm.', 'byebyebuilder' ), $host ), array( 'status' => 400 ) );
		}
		if ( ! $checks_passed ) {
			$messages = implode( ' ', array_column( $failed_checks, 'message' ) );
			return new \WP_Error( 'byebyebuilder_preflight', $messages, array( 'status' => 409 ) );
		}
		if ( ! $has_rows ) {
			return new \WP_Error( 'byebyebuilder_nothing', __( 'There is nothing to delete.', 'byebyebuilder' ), array( 'status' => 400 ) );
		}

		$rows = self::ordered( $plan['rows'] );
		return Runs::start(
			self::TYPE,
			array(
				'categories'        => $plan['categories'],
				'custom_code_moved' => $custom_code_moved,
				'rows'              => $rows,
			),
			array(
				'wp_version' => (string) get_bloginfo( 'version' ),
				'builders'   => ( new Detector() )->builders(),
			)
		);
	}

	/**
	 * Works through rows until the time budget is used.
	 *
	 * @param array<string, mixed> $counts Progress: offset (row), batches of the current row, per-category totals, failures.
	 * @param float                $budget Seconds.
	 * @return array{counts: array<string, mixed>, finished: bool}
	 */
	public function step( array $counts, float $budget ): array {
		$rows    = array_values( (array) ( $this->options['rows'] ?? array() ) );
		$total   = count( $rows );
		$started = microtime( true );
		$counts += array(
			'offset'  => 0,
			'deleted' => array(),
			'failed'  => array(),
		);

		while ( (int) $counts['offset'] < $total ) {
			$has_time = microtime( true ) - $started < $budget;
			if ( ! $has_time ) {
				break;
			}
			$row = (array) $rows[ (int) $counts['offset'] ];
			try {
				$result = $this->delete( $row );
			} catch ( \Throwable $error ) {
				Logger::error(
					'cleanup.' . (string) $row['category'],
					$error,
					array(
						'run_id'  => $this->run_id,
						'details' => array( 'name' => $row['name'] ),
					)
				);
				$counts['failed'][] = $row['category'] . ': ' . $row['name'] . ' (' . $error->getMessage() . ')';
				$result             = array(
					'deleted' => 0,
					'more'    => false,
				);
			}

			$category                       = (string) $row['category'];
			$counts['deleted'][ $category ] = (int) ( $counts['deleted'][ $category ] ?? 0 ) + $result['deleted'];
			if ( ! $result['more'] ) {
				/**
				 * Fires after a cleanup row is done.
				 *
				 * @param array<string, mixed> $row    Dry-run row.
				 * @param array<string, mixed> $counts Progress counts.
				 * @param int                  $run_id Run ID.
				 */
				do_action( 'byebyebuilder_cleanup_step_done', $row, $counts, $this->run_id );
				++$counts['offset'];
			}
			Runs::progress( $this->run_id, $counts );
		}

		return array(
			'counts'   => $counts,
			'finished' => (int) $counts['offset'] >= $total,
		);
	}

	/**
	 * Closes the run: caches and rewrite rules, then the summary (§10 step 4).
	 *
	 * @param array<string, mixed> $counts Counts.
	 */
	public function finish( array $counts ): void {
		wp_cache_flush();
		flush_rewrite_rules();
		unset( $counts['offset'] );
		Runs::finish( $this->run_id, 'done', $counts );
	}

	/**
	 * Deletes (a batch of) one row.
	 *
	 * @param array<string, mixed> $row Dry-run row.
	 * @return array{deleted: int, more: bool}
	 * @throws \RuntimeException When the inventory no longer owns the name.
	 */
	private function delete( array $row ): array {
		$category = (string) $row['category'];
		$name     = (string) $row['name'];
		$this->assert_owned( $row );

		return match ( $category ) {
			'meta'                 => $this->delete_meta( 'post', $name ),
			'usermeta'             => $this->delete_meta( 'user', $name ),
			'options'              => $this->delete_option( $name ),
			'cron'                 => $this->delete_cron( $name ),
			'posttypes', 'content' => 'taxonomies' === $row['type'] ? $this->delete_taxonomy( $name ) : $this->delete_posts( $name ),
			'taxonomies'           => $this->delete_taxonomy( $name ),
			'tables'               => $this->drop_table( $name ),
			'files'                => $this->delete_folder( $name ),
			'revisions'            => $this->delete_revisions( (int) ( $row['post_id'] ?? 0 ), (int) ( $row['before'] ?? 0 ) ),
			'snapshots'            => $this->purge_snapshots(),
			default                => throw new \RuntimeException( 'Unknown category.' ),
		};
	}

	/**
	 * Defence in depth: the builder's inventory must still own an inventory row.
	 *
	 * @param array<string, mixed> $row Row.
	 * @throws \RuntimeException When it does not.
	 */
	private function assert_owned( array $row ): void {
		$builder = (string) ( $row['builder'] ?? '' );
		if ( '' === $builder ) {
			return; // Revisions and snapshots are not inventory items.
		}
		$adapter = ( new Detector() )->adapter( $builder );
		$owned   = null !== $adapter && InventoryScanner::inventory( $adapter )->owns( (string) $row['type'], (string) $row['name'] );
		if ( ! $owned ) {
			throw new \RuntimeException( 'Not in the builder inventory.' );
		}
	}

	/**
	 * Deletes one batch of a post meta or user meta key.
	 *
	 * @param string $kind post or user.
	 * @param string $key  Meta key.
	 * @return array{deleted: int, more: bool}
	 * @throws \RuntimeException For user meta on multisite.
	 */
	private function delete_meta( string $kind, string $key ): array {
		global $wpdb;
		$is_user_meta   = 'user' === $kind;
		$is_network_row = $is_user_meta && is_multisite();
		if ( $is_network_row ) {
			throw new \RuntimeException( 'User meta is shared by every site of the network.' );
		}
		$table = $is_user_meta ? $wpdb->usermeta : $wpdb->postmeta;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.SlowDBQuery.slow_query_meta_key -- Batched cleanup delete (§10); $table is a core table.
		$deleted = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE meta_key = %s LIMIT %d", $key, self::SQL_BATCH ) );
		$more    = self::SQL_BATCH === $deleted;
		if ( $deleted > 0 ) {
			$this->log( 'user' === $kind ? 'cleanup.usermeta' : 'cleanup.meta', $key, $deleted );
		}
		return array(
			'deleted' => $deleted,
			'more'    => $more,
		);
	}

	/**
	 * Deletes an option or transient by its full option name.
	 *
	 * @param string $name Option name.
	 * @return array{deleted: int, more: bool}
	 */
	private function delete_option( string $name ): array {
		$deleted = delete_option( $name ) ? 1 : 0;
		$this->log( 'cleanup.option', $name, $deleted );
		return array(
			'deleted' => $deleted,
			'more'    => false,
		);
	}

	/**
	 * Clears every event of a cron hook.
	 *
	 * @param string $hook Hook.
	 * @return array{deleted: int, more: bool}
	 */
	private function delete_cron( string $hook ): array {
		$cleared = wp_clear_scheduled_hook( $hook );
		$deleted = is_int( $cleared ) ? $cleared : 0;
		$this->log( 'cleanup.cron', $hook, $deleted );
		return array(
			'deleted' => $deleted,
			'more'    => false,
		);
	}

	/**
	 * Deletes one batch of posts of a builder post type (with their meta, terms and revisions).
	 *
	 * @param string $post_type Post type.
	 * @return array{deleted: int, more: bool}
	 */
	private function delete_posts( string $post_type ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The type may no longer be registered, so WP_Query would not find it.
		$ids     = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT %d", $post_type, self::POST_BATCH ) ) );
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post( $id, true ) ) {
				++$deleted;
			}
		}
		if ( $deleted > 0 ) {
			$this->log( 'cleanup.post', $post_type, $deleted );
		}
		// A post that cannot be deleted must not loop forever.
		$more = self::POST_BATCH === count( $ids ) && $deleted > 0;
		return array(
			'deleted' => $deleted,
			'more'    => $more,
		);
	}

	/**
	 * Deletes a taxonomy's terms straight from the term tables (it may no longer be registered).
	 *
	 * @param string $taxonomy Taxonomy.
	 * @return array{deleted: int, more: bool}
	 */
	private function delete_taxonomy( string $taxonomy ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Unregistered taxonomy, see §10.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT term_taxonomy_id, term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s LIMIT %d", $taxonomy, self::SQL_BATCH ), ARRAY_A );
		if ( array() === $rows ) {
			return array(
				'deleted' => 0,
				'more'    => false,
			);
		}
		$tt_ids    = array_map( 'intval', array_column( $rows, 'term_taxonomy_id' ) );
		$term_ids  = array_map( 'intval', array_column( $rows, 'term_id' ) );
		$tt_list   = implode( ',', $tt_ids );
		$term_list = implode( ',', $term_ids );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Integer lists built above.
		$wpdb->query( "DELETE FROM {$wpdb->term_relationships} WHERE term_taxonomy_id IN ({$tt_list})" );
		$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE term_taxonomy_id IN ({$tt_list})" );
		// Terms shared with another taxonomy stay (split terms in old sites).
		$orphans = array_map( 'intval', (array) $wpdb->get_col( "SELECT t.term_id FROM {$wpdb->terms} t LEFT JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id WHERE t.term_id IN ({$term_list}) AND tt.term_id IS NULL" ) );
		if ( array() !== $orphans ) {
			$orphan_list = implode( ',', $orphans );
			$wpdb->query( "DELETE FROM {$wpdb->termmeta} WHERE term_id IN ({$orphan_list})" );
			$wpdb->query( "DELETE FROM {$wpdb->terms} WHERE term_id IN ({$orphan_list})" );
		}
		// phpcs:enable
		clean_term_cache( $term_ids, $taxonomy );
		$this->log( 'cleanup.term', $taxonomy, count( $tt_ids ) );
		return array(
			'deleted' => count( $tt_ids ),
			'more'    => self::SQL_BATCH === count( $rows ),
		);
	}

	/**
	 * Drops a builder table: exact allowlisted name, site prefix, present in SHOW TABLES.
	 *
	 * @param string $name Table name without prefix.
	 * @return array{deleted: int, more: bool}
	 * @throws \RuntimeException When the table is not one of this site's tables.
	 */
	private function drop_table( string $name ): array {
		global $wpdb;
		if ( ! in_array( $name, InventoryScanner::site_tables(), true ) ) {
			return array(
				'deleted' => 0,
				'more'    => false,
			);
		}
		$table = $wpdb->prefix . $name;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Allowlisted name checked against SHOW TABLES.
		$dropped = false !== $wpdb->query( 'DROP TABLE `' . esc_sql( $table ) . '`' );
		if ( ! $dropped ) {
			throw new \RuntimeException( esc_html( (string) $wpdb->last_error ) );
		}
		$this->log( 'cleanup.table', $name, 1 );
		return array(
			'deleted' => 1,
			'more'    => false,
		);
	}

	/**
	 * Deletes a builder folder in uploads after realpath() confirms it is inside uploads.
	 *
	 * @param string $name Folder name directly inside uploads.
	 * @return array{deleted: int, more: bool}
	 * @throws \RuntimeException When the path is outside uploads or cannot be deleted.
	 */
	private function delete_folder( string $name ): array {
		$base   = realpath( InventoryScanner::upload_base() );
		$folder = realpath( InventoryScanner::upload_path( $name ) );
		if ( false === $folder ) {
			return array(
				'deleted' => 0,
				'more'    => false,
			);
		}
		$has_base  = false !== $base;
		$is_inside = $has_base && str_starts_with( $folder, trailingslashit( $base ) ) && is_dir( $folder );
		if ( ! $is_inside ) {
			throw new \RuntimeException( 'Folder is not inside uploads.' );
		}
		$count = InventoryScanner::folder_size( $folder )['count'];
		if ( ! self::uploads_filesystem()->rmdir( $folder, true ) ) {
			throw new \RuntimeException( 'Could not delete the folder. Check that the web server may write to it.' );
		}
		$this->log( 'cleanup.file', $name, $count );
		return array(
			'deleted' => $count,
			'more'    => false,
		);
	}

	/**
	 * Direct file access for the uploads folder.
	 *
	 * WP_Filesystem() asks for FTP credentials when the PHP user does not own
	 * the plugin files, a common setup. Uploads are written directly by the web
	 * server anyway (core media, and the builders that created these folders),
	 * so deleting inside uploads uses the direct method, like core does for
	 * attachments.
	 *
	 * @return \WP_Filesystem_Direct
	 */
	private static function uploads_filesystem(): \WP_Filesystem_Direct {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new \WP_Filesystem_Direct( null );
	}

	/**
	 * Deletes one batch of revisions created before the post was converted (D40).
	 *
	 * @param int $post_id Converted post.
	 * @param int $run_id  Convert run that wrote it.
	 * @return array{deleted: int, more: bool}
	 */
	private function delete_revisions( int $post_id, int $run_id ): array {
		global $wpdb;
		$runs = Schema::table( 'runs' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $runs is the plugin's own table.
		$ids     = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$runs} r ON r.id = %d WHERE p.post_type = 'revision' AND p.post_parent = %d AND p.post_date_gmt < r.created_at LIMIT %d", $run_id, $post_id, self::POST_BATCH ) ) );
		$deleted = 0;
		foreach ( $ids as $id ) {
			if ( wp_delete_post_revision( $id ) ) {
				++$deleted;
			}
		}
		if ( $deleted > 0 ) {
			$this->log( 'cleanup.revision', (string) $post_id, $deleted );
		}
		return array(
			'deleted' => $deleted,
			'more'    => self::POST_BATCH === count( $ids ) && $deleted > 0,
		);
	}

	/**
	 * Clears every ByeByeBuilder snapshot (they hold builder data). Restore is no longer possible afterwards.
	 *
	 * @return array{deleted: int, more: bool}
	 */
	private function purge_snapshots(): array {
		global $wpdb;
		$items = Schema::table( 'items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin table, no input.
		$deleted = (int) $wpdb->query( "UPDATE {$items} SET snapshot_content = NULL, snapshot_meta = NULL WHERE snapshot_content IS NOT NULL OR snapshot_meta IS NOT NULL" );
		$this->log( 'cleanup.snapshot', 'snapshots', $deleted );
		return array(
			'deleted' => $deleted,
			'more'    => false,
		);
	}

	/**
	 * One change-log entry per key or batch (§13).
	 *
	 * @param string $action Action.
	 * @param string $name   Key, name, hook, table or folder.
	 * @param int    $count  Rows or files affected.
	 */
	private function log( string $action, string $name, int $count ): void {
		Logger::change(
			$action,
			array(
				'run_id'  => $this->run_id,
				'details' => array(
					'name'  => $name,
					'count' => $count,
				),
			)
		);
	}

	/**
	 * Rows in run order; only the fields the run needs.
	 *
	 * @param array<int, array<string, mixed>> $rows Dry-run rows.
	 * @return array<int, array<string, mixed>>
	 */
	private static function ordered( array $rows ): array {
		$rank = array_flip( self::ORDER );
		usort( $rows, static fn( array $a, array $b ): int => ( $rank[ $a['category'] ] ?? 99 ) <=> ( $rank[ $b['category'] ] ?? 99 ) );
		return array_map(
			static fn( array $row ): array => array_intersect_key( $row, array_flip( array( 'category', 'builder', 'type', 'name', 'post_id', 'before' ) ) ),
			$rows
		);
	}
}

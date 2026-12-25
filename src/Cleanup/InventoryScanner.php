<?php
/**
 * Finds a builder's inventory items on this site (read-only, §10).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cleanup;

use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * One row per item found: category, name, count (rows, posts, terms, events)
 * and size in bytes where it matters (options, files). Nothing is written.
 */
final class InventoryScanner {

	/**
	 * The adapter's inventory, after the `byebyebuilder_cleanup_inventory` filter (§13).
	 *
	 * @param SourceAdapter $adapter Adapter.
	 */
	public static function inventory( SourceAdapter $adapter ): Inventory {
		/**
		 * Filters a builder's cleanup inventory: add or remove items.
		 *
		 * @param Inventory $inventory Inventory.
		 * @param string    $builder   Builder ID.
		 */
		$inventory = apply_filters( 'byebyebuilder_cleanup_inventory', $adapter->inventory(), $adapter->id() );
		return $inventory instanceof Inventory ? $inventory : $adapter->inventory();
	}

	/**
	 * Items found on this site.
	 *
	 * With $discover, also rows that only match the broad discovery prefixes;
	 * those have 'known' => false and are never deleted.
	 *
	 * @param Inventory $inventory Inventory.
	 * @param bool      $discover  Include unknown prefix matches.
	 * @return array<int, array{category: string, name: string, count: int, size: int, known: bool, optional: bool, form: bool}>
	 */
	public function rows( Inventory $inventory, bool $discover = false ): array {
		$found = array(
			Inventory::POST_META  => $this->meta( $inventory, Inventory::POST_META ),
			Inventory::OPTIONS    => $this->options( $inventory ),
			Inventory::CRON       => $this->cron( $inventory ),
			Inventory::POST_TYPES => $this->post_types(),
			Inventory::TAXONOMIES => $this->taxonomies(),
			Inventory::TABLES     => $this->tables(),
			Inventory::FILES      => $this->folders(),
			Inventory::USER_META  => $this->meta( $inventory, Inventory::USER_META ),
		);

		$rows = array();
		foreach ( $found as $category => $items ) {
			foreach ( $items as $name => $numbers ) {
				$name         = (string) $name;
				$is_known     = $inventory->owns( $category, $name );
				$is_candidate = $inventory->is_candidate( $category, $name );
				$is_listed    = $is_known || ( $discover && $is_candidate );
				if ( ! $is_listed ) {
					continue;
				}
				// Table rows and folder sizes are only measured for listed items.
				if ( Inventory::TABLES === $category ) {
					$numbers = self::table_rows( $name );
				}
				if ( Inventory::FILES === $category ) {
					$numbers = self::folder_size( self::upload_path( $name ) );
				}
				$rows[] = array(
					'category' => $category,
					'name'     => $name,
					'count'    => $numbers['count'],
					'size'     => $numbers['size'],
					'known'    => $is_known,
					'optional' => $inventory->is_optional( $category, $name ),
					'form'     => Inventory::TABLES === $category && in_array( $name, $inventory->forms, true ),
				);
			}
		}
		return $rows;
	}

	/**
	 * Post meta or user meta keys with their row counts.
	 *
	 * @param Inventory $inventory Inventory.
	 * @param string    $category  POST_META or USER_META.
	 * @return array<string, array{count: int, size: int}>
	 */
	private function meta( Inventory $inventory, string $category ): array {
		global $wpdb;
		$table = Inventory::USER_META === $category ? $wpdb->usermeta : $wpdb->postmeta;
		$where = $this->where( 'meta_key', $inventory->search_terms( $category ), false );
		if ( array() === $where['args'] ) {
			return array();
		}
		$where_sql = $where['sql'];
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Core table; generated placeholders.
		$results = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key AS name, COUNT(*) AS n FROM %i WHERE {$where_sql} GROUP BY meta_key", array_merge( array( $table ), $where['args'] ) ), ARRAY_A );
		$out     = array();
		foreach ( (array) $results as $row ) {
			$out[ (string) $row['name'] ] = array(
				'count' => (int) $row['n'],
				'size'  => 0,
			);
		}
		return $out;
	}

	/**
	 * Options and transients with their value size.
	 *
	 * @param Inventory $inventory Inventory.
	 * @return array<string, array{count: int, size: int}>
	 */
	private function options( Inventory $inventory ): array {
		global $wpdb;
		$where = $this->where( 'option_name', $inventory->search_terms( Inventory::OPTIONS ), true );
		if ( array() === $where['args'] ) {
			return array();
		}
		$where_sql = $where['sql'];
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Generated placeholders.
		$results = $wpdb->get_results( $wpdb->prepare( "SELECT option_name AS name, LENGTH(option_value) AS size FROM %i WHERE {$where_sql}", array_merge( array( $wpdb->options ), $where['args'] ) ), ARRAY_A );
		$out     = array();
		foreach ( (array) $results as $row ) {
			$out[ (string) $row['name'] ] = array(
				'count' => 1,
				'size'  => (int) $row['size'],
			);
		}
		return $out;
	}

	/**
	 * Scheduled hooks that match the inventory, with their event counts.
	 *
	 * @param Inventory $inventory Inventory.
	 * @return array<string, array{count: int, size: int}>
	 */
	private function cron( Inventory $inventory ): array {
		$out = array();
		foreach ( (array) _get_cron_array() as $hooks ) {
			foreach ( (array) $hooks as $hook => $events ) {
				$hook = (string) $hook;
				if ( ! $inventory->is_candidate( Inventory::CRON, $hook ) ) {
					continue;
				}
				$out[ $hook ] = array(
					'count' => ( $out[ $hook ]['count'] ?? 0 ) + count( (array) $events ),
					'size'  => 0,
				);
			}
		}
		return $out;
	}

	/**
	 * Every post type with its post count (filtered by the caller).
	 *
	 * @return array<string, array{count: int, size: int}>
	 */
	private function post_types(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only count across all post types, registered or not.
		$results = $wpdb->get_results( "SELECT post_type AS name, COUNT(*) AS n FROM {$wpdb->posts} GROUP BY post_type", ARRAY_A );
		return $this->counted( (array) $results );
	}

	/**
	 * Every taxonomy with its term count (the taxonomy may no longer be registered).
	 *
	 * @return array<string, array{count: int, size: int}>
	 */
	private function taxonomies(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only count; unregistered taxonomies count too.
		$results = $wpdb->get_results( "SELECT taxonomy AS name, COUNT(*) AS n FROM {$wpdb->term_taxonomy} GROUP BY taxonomy", ARRAY_A );
		return $this->counted( (array) $results );
	}

	/**
	 * Tables with this site's prefix, by name without the prefix (rows counted later).
	 *
	 * @return array<string, array{count: int, size: int}>
	 */
	private function tables(): array {
		$out = array();
		foreach ( self::site_tables() as $name ) {
			$out[ $name ] = array(
				'count' => 0,
				'size'  => 0,
			);
		}
		return $out;
	}

	/**
	 * Names of this site's tables without the prefix, as SHOW TABLES returns them.
	 *
	 * @return array<int, string>
	 */
	public static function site_tables(): array {
		global $wpdb;
		$prefix = $wpdb->prefix;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Lists this site's tables.
		$tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix ) . '%' ) );
		$names  = array();
		foreach ( $tables as $table ) {
			$names[] = substr( (string) $table, strlen( $prefix ) );
		}
		return $names;
	}

	/**
	 * Row count of one of this site's tables (name without prefix, from SHOW TABLES).
	 *
	 * @param string $name Table name without prefix.
	 * @return array{count: int, size: int}
	 */
	private static function table_rows( string $name ): array {
		global $wpdb;
		$exists = in_array( $name, self::site_tables(), true );
		$count  = 0;
		if ( $exists ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery -- Name checked against SHOW TABLES.
			$count = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM `' . esc_sql( $wpdb->prefix . $name ) . '`' );
		}
		return array(
			'count' => $count,
			'size'  => 0,
		);
	}

	/**
	 * Folders directly inside uploads (measured later).
	 *
	 * @return array<string, array{count: int, size: int}>
	 */
	private function folders(): array {
		$out = array();
		foreach ( (array) glob( trailingslashit( self::upload_base() ) . '*', GLOB_ONLYDIR ) as $dir ) {
			$out[ basename( (string) $dir ) ] = array(
				'count' => 0,
				'size'  => 0,
			);
		}
		return $out;
	}

	/**
	 * Uploads base folder.
	 */
	public static function upload_base(): string {
		return (string) wp_upload_dir( null, false )['basedir'];
	}

	/**
	 * Path of a folder directly inside uploads.
	 *
	 * @param string $name Folder name.
	 */
	public static function upload_path( string $name ): string {
		return trailingslashit( self::upload_base() ) . basename( $name );
	}

	/**
	 * Files and bytes below a folder.
	 *
	 * @param string $dir Folder.
	 * @return array{count: int, size: int}
	 */
	public static function folder_size( string $dir ): array {
		$count = 0;
		$size  = 0;
		try {
			$files = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ) );
			foreach ( $files as $file ) {
				if ( $file instanceof \SplFileInfo && $file->isFile() ) {
					++$count;
					$size += (int) $file->getSize();
				}
			}
		} catch ( \UnexpectedValueException $error ) {
			unset( $error ); // Unreadable folder: reported with what was counted.
		}
		return array(
			'count' => $count,
			'size'  => $size,
		);
	}

	/**
	 * Name → count from GROUP BY rows.
	 *
	 * @param array<int, mixed> $results Rows with name and n.
	 * @return array<string, array{count: int, size: int}>
	 */
	private function counted( array $results ): array {
		$out = array();
		foreach ( $results as $row ) {
			$row                          = (array) $row;
			$out[ (string) $row['name'] ] = array(
				'count' => (int) $row['n'],
				'size'  => 0,
			);
		}
		return $out;
	}

	/**
	 * SQL condition for exact names and prefixes, with placeholders, and the
	 * values for them (none when there is nothing to look for).
	 *
	 * @param string                                                         $column     Column.
	 * @param array{exact: array<int, string>, prefixes: array<int, string>} $terms      Search terms.
	 * @param bool                                                           $transients Also match the transient variants (options).
	 * @return array{sql: string, args: array<int, string>}
	 */
	private function where( string $column, array $terms, bool $transients ): array {
		global $wpdb;
		$parts = array();
		$args  = array();
		foreach ( $terms['exact'] as $name ) {
			$names = $transients ? Inventory::option_variants( $name ) : array( $name );
			foreach ( $names as $variant ) {
				$parts[] = '%i = %s';
				$args[]  = $column;
				$args[]  = $variant;
			}
		}
		foreach ( $terms['prefixes'] as $prefix ) {
			$variants = $transients ? Inventory::option_variants( $prefix ) : array( $prefix );
			foreach ( $variants as $variant ) {
				$parts[] = '%i LIKE %s';
				$args[]  = $column;
				$args[]  = $wpdb->esc_like( $variant ) . '%';
			}
		}
		return array(
			'sql'  => '(' . implode( ' OR ', $parts ) . ')',
			'args' => $args,
		);
	}
}

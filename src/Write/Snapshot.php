<?php
/**
 * Snapshot of a post before it is overwritten (D11).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Write;

use ByeByeBuilder\Data\Json;
use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Original post_content plus every builder meta row, kept as raw database
 * strings so restore writes back exactly the bytes that were there.
 */
final class Snapshot {

	/**
	 * Meta keys snapshotted for every builder: the page template (may be
	 * builder-specific) and core caches/flags that saving block content creates
	 * (oEmbed cache, enclosure and ping flags), so restore removes them again.
	 */
	private const ALWAYS = array( '_wp_page_template', '_encloseme', '_pingme' );

	/**
	 * Key prefixes snapshotted for every builder.
	 */
	private const ALWAYS_PREFIXES = array( '_oembed_' );

	/**
	 * Creates the snapshot.
	 *
	 * @param string                                             $content      Original post_content.
	 * @param array<int, array{key: string, value: string|null}> $meta         Raw meta rows in meta_id order.
	 * @param string                                             $modified_gmt Original post_modified_gmt.
	 */
	public function __construct(
		public readonly string $content,
		public readonly array $meta,
		public readonly string $modified_gmt,
	) {}

	/**
	 * Takes a snapshot of a post.
	 *
	 * @param \WP_Post      $post    Post.
	 * @param SourceAdapter $adapter Builder adapter (decides which meta is builder meta).
	 */
	public static function take( \WP_Post $post, SourceAdapter $adapter ): self {
		$meta = array();
		foreach ( self::meta_rows( $post->ID ) as $row ) {
			if ( self::is_snapshotted( $row['key'], $adapter ) ) {
				$meta[] = $row;
			}
		}
		return new self( self::raw_content( $post->ID ), $meta, (string) $post->post_modified_gmt );
	}

	/**
	 * Rebuilds a snapshot from an items row.
	 *
	 * @param array<string, mixed> $item Items row.
	 */
	public static function from_item( array $item ): ?self {
		$content = $item['snapshot_content'] ?? null;
		if ( null === $content ) {
			return null;
		}
		$meta = array();
		foreach ( Json::decode( (string) ( $item['snapshot_meta'] ?? '' ) ) as $row ) {
			$value  = isset( $row['value'] ) ? (string) $row['value'] : null;
			$is_b64 = isset( $row['b64'] );
			if ( $is_b64 ) {
				$value = (string) base64_decode( (string) $row['b64'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Binary-safe storage of non-UTF-8 meta.
			}
			$meta[] = array(
				'key'   => (string) ( $row['key'] ?? '' ),
				'value' => $value,
			);
		}
		return new self( (string) $content, $meta, (string) ( $item['snapshot_modified_gmt'] ?? '' ) );
	}

	/**
	 * Items columns.
	 *
	 * @return array<string, string>
	 */
	public function columns(): array {
		$meta = array();
		foreach ( $this->meta as $row ) {
			$is_text = null === $row['value'] || mb_check_encoding( $row['value'], 'UTF-8' );
			$meta[]  = $is_text ? $row : array(
				'key' => $row['key'],
				'b64' => base64_encode( (string) $row['value'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary-safe storage of non-UTF-8 meta.
			);
		}
		return array(
			'snapshot_content'      => $this->content,
			'snapshot_meta'         => Json::encode( $meta ),
			'snapshot_modified_gmt' => $this->modified_gmt,
		);
	}

	/**
	 * Keys in the snapshot.
	 *
	 * @return array<int, string>
	 */
	public function keys(): array {
		return array_values( array_unique( array_column( $this->meta, 'key' ) ) );
	}

	/**
	 * Writes the meta back: removes builder meta added since, then inserts the
	 * snapshot rows as stored (raw values, no re-serialisation).
	 *
	 * @param int           $post_id Post ID.
	 * @param SourceAdapter $adapter Adapter.
	 */
	public function restore_meta( int $post_id, SourceAdapter $adapter ): void {
		global $wpdb;
		$keys = $this->keys();
		foreach ( self::meta_rows( $post_id ) as $row ) {
			$is_ours = in_array( $row['key'], $keys, true ) || self::is_snapshotted( $row['key'], $adapter );
			if ( $is_ours ) {
				$keys[] = $row['key'];
			}
		}
		$keys = array_values( array_unique( $keys ) );
		if ( array() !== $keys ) {
			$placeholders = implode( ', ', array_fill( 0, count( $keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Exact restore of meta rows.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key IN ({$placeholders})", array_merge( array( $post_id ), $keys ) ) );
		}
		foreach ( $this->meta as $row ) {
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.SlowDBQuery.slow_db_query_meta_key,WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Raw value, written back byte for byte.
			$wpdb->insert(
				$wpdb->postmeta,
				array(
					'post_id'    => $post_id,
					'meta_key'   => $row['key'],
					'meta_value' => $row['value'],
				)
			);
			// phpcs:enable
		}
		wp_cache_delete( $post_id, 'post_meta' );
	}

	/**
	 * Whether the post currently matches this snapshot byte for byte.
	 *
	 * @param int           $post_id Post ID.
	 * @param SourceAdapter $adapter Adapter.
	 * @return array<int, string> Differences (empty: identical).
	 */
	public function differences( int $post_id, SourceAdapter $adapter ): array {
		$differences = array();
		if ( self::raw_content( $post_id ) !== $this->content ) {
			$differences[] = 'post_content';
		}
		$current = array();
		foreach ( self::meta_rows( $post_id ) as $row ) {
			if ( self::is_snapshotted( $row['key'], $adapter ) ) {
				$current[] = $row;
			}
		}
		$sort    = static function ( array $rows ): array {
			$keys = array_map( static fn( array $row ): string => $row['key'] . "\0" . $row['value'], $rows );
			sort( $keys );
			return $keys;
		};
		$extra   = array_diff( $sort( $current ), $sort( $this->meta ) );
		$missing = array_diff( $sort( $this->meta ), $sort( $current ) );
		foreach ( array_merge( $extra, $missing ) as $entry ) {
			$differences[] = 'meta ' . strstr( $entry, "\0", true );
		}
		return array_values( array_unique( $differences ) );
	}

	/**
	 * The post_content as stored in the database.
	 *
	 * @param int $post_id Post ID.
	 */
	public static function raw_content( int $post_id ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Exact stored bytes, uncached on purpose.
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $post_id ) );
	}

	/**
	 * Raw meta rows of a post in meta_id order.
	 *
	 * @param int $post_id Post ID.
	 * @return array<int, array{key: string, value: string|null}>
	 */
	public static function meta_rows( int $post_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Exact stored bytes.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id ASC", $post_id ), ARRAY_A );
		return array_map(
			static fn( array $row ): array => array(
				'key'   => (string) $row['meta_key'],
				'value' => isset( $row['meta_value'] ) ? (string) $row['meta_value'] : null,
			),
			$rows
		);
	}

	/**
	 * Whether a key is part of snapshots.
	 *
	 * @param string        $key     Meta key.
	 * @param SourceAdapter $adapter Adapter.
	 */
	private static function is_snapshotted( string $key, SourceAdapter $adapter ): bool {
		$is_always   = in_array( $key, self::ALWAYS, true );
		$is_builders = $adapter->owns_meta( $key );
		if ( $is_always || $is_builders ) {
			return true;
		}
		foreach ( self::ALWAYS_PREFIXES as $prefix ) {
			if ( str_starts_with( $key, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}

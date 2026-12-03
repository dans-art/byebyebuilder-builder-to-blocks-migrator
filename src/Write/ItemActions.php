<?php
/**
 * Apply and restore batches, shared by the CLI and the REST API (§9, §12).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Write;

use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Patterns\PatternCleanup;
use ByeByeBuilder\Source\SourceAdapter;

defined( 'ABSPATH' ) || exit;

/**
 * Each batch is its own locking run, checks `edit_post` per item (§14) and
 * returns one row per post.
 */
final class ItemActions {

	/**
	 * Latest active item per post, from post IDs, a run or everything.
	 *
	 * @param array<int, int>    $post_ids Post IDs.
	 * @param int                $run_id   Convert run ID (0 = any).
	 * @param array<int, string> $statuses Statuses the newest item must have.
	 * @return array<int, array<string, mixed>>
	 */
	public static function select( array $post_ids, int $run_id, array $statuses ): array {
		$items  = Items::query(
			array(
				'run_id'      => $run_id,
				'object_type' => 'post',
				'object_ids'  => array_map( 'intval', $post_ids ),
				'limit'       => 100000,
			)
		);
		$posts  = array_unique( array_map( static fn( array $item ): int => (int) $item['object_id'], $items ) );
		$result = array();
		foreach ( $posts as $post_id ) {
			$newest = Items::latest( 'post', $post_id, Items::ACTIVE );
			$is_ok  = null !== $newest && in_array( $newest['status'], $statuses, true );
			if ( $is_ok ) {
				$result[] = $newest;
			}
		}
		return $result;
	}

	/**
	 * Patterns a convert run created that are still in place.
	 *
	 * @param int $run_id Convert run ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function run_patterns( int $run_id ): array {
		if ( $run_id <= 0 ) {
			return array();
		}
		return Items::query(
			array(
				'run_id'      => $run_id,
				'object_type' => 'source_template',
				'statuses'    => array( 'converted' ),
			)
		);
	}

	/**
	 * Applies block copies to their originals.
	 *
	 * @param array<int, array<string, mixed>> $items Items with status copied.
	 * @return array{run_id: int, counts: array<string, int>, rows: array<int, array<string, mixed>>}
	 * @throws \RuntimeException When another run holds the lock.
	 */
	public static function apply( array $items ): array {
		$run_id = self::start_run( 'apply', array( 'items' => array_column( $items, 'id' ) ) );
		$counts = array();
		$rows   = array();
		foreach ( $items as $item ) {
			$row               = self::apply_one( $item, $run_id );
			$status            = $row['status'];
			$counts[ $status ] = ( $counts[ $status ] ?? 0 ) + 1;
			$rows[]            = $row;
		}
		Runs::finish( $run_id, 'done', $counts );
		return array(
			'run_id' => $run_id,
			'counts' => $counts,
			'rows'   => $rows,
		);
	}

	/**
	 * Restores posts and, for a whole run, removes the patterns it created.
	 *
	 * @param array<int, array<string, mixed>> $items    Active items.
	 * @param array<int, array<string, mixed>> $patterns Pattern items (run restore).
	 * @param int                              $from_run Convert run being restored (0 = single posts).
	 * @param bool                             $force    Also restore posts edited after conversion.
	 * @return array{run_id: int, counts: array<string, int>, rows: array<int, array<string, mixed>>, kept: array<int, string>}
	 * @throws \RuntimeException When another run holds the lock.
	 */
	public static function restore( array $items, array $patterns, int $from_run, bool $force ): array {
		$run_id = self::start_run(
			'restore',
			array(
				'items' => array_column( $items, 'id' ),
				'run'   => $from_run,
				'force' => $force,
			)
		);
		$counts = array();
		$rows   = array();
		foreach ( $items as $item ) {
			$row               = self::restore_one( $item, $run_id, $force );
			$status            = $row['status'];
			$counts[ $status ] = ( $counts[ $status ] ?? 0 ) + 1;
			$rows[]            = $row;
		}
		$kept = array();
		if ( array() !== $patterns ) {
			$removed                    = PatternCleanup::remove( $patterns, $run_id );
			$kept                       = $removed['kept'];
			$counts['patterns_removed'] = $removed['removed'];
			$counts['patterns_kept']    = count( $kept );
		}
		Runs::finish( $run_id, 'done', $counts );
		return array(
			'run_id' => $run_id,
			'counts' => $counts,
			'rows'   => $rows,
			'kept'   => $kept,
		);
	}

	/**
	 * Applies one copy.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param int                  $run_id Run ID.
	 * @return array{post_id: int, status: string, message: string}
	 */
	private static function apply_one( array $item, int $run_id ): array {
		$post_id = (int) $item['object_id'];
		try {
			self::require_edit( $post_id );
			( new Writer( self::adapter_for( $post_id ), $run_id ) )->apply( $item );
		} catch ( \Throwable $error ) {
			Logger::error(
				'post.apply',
				$error,
				array(
					'run_id'      => $run_id,
					'object_type' => 'post',
					'object_id'   => $post_id,
				)
			);
			return self::row( $post_id, 'failed', $error->getMessage() );
		}
		return self::row( $post_id, 'applied' );
	}

	/**
	 * Restores one post. A post edited after conversion comes back as
	 * `conflict` unless forced.
	 *
	 * @param array<string, mixed> $item   Item.
	 * @param int                  $run_id Run ID.
	 * @param bool                 $force  Force.
	 * @return array{post_id: int, status: string, message: string}
	 */
	private static function restore_one( array $item, int $run_id, bool $force ): array {
		$post_id = (int) $item['object_id'];
		try {
			self::require_edit( $post_id );
			( new Writer( self::adapter_for( $post_id ), $run_id ) )->restore( $item, $force );
		} catch ( RestoreConflict $conflict ) {
			return self::row( $post_id, 'conflict', $conflict->getMessage() );
		} catch ( \Throwable $error ) {
			Logger::error(
				'post.restore',
				$error,
				array(
					'run_id'      => $run_id,
					'object_type' => 'post',
					'object_id'   => $post_id,
				)
			);
			return self::row( $post_id, 'failed', $error->getMessage() );
		}
		return self::row( $post_id, 'restored' );
	}

	/**
	 * Adapter for a post's builder (detected on the post, else from its scan).
	 *
	 * @param int $post_id Post ID.
	 * @throws \RuntimeException When no adapter exists.
	 */
	public static function adapter_for( int $post_id ): SourceAdapter {
		$detector = new Detector();
		$post     = get_post( $post_id );
		$detected = $post instanceof \WP_Post ? $detector->detect( $post ) : null;
		if ( null !== $detected ) {
			return $detected[0];
		}
		$item    = Items::latest( 'post', $post_id, array( 'scanned' ) );
		$builder = (string) ( $item['report']['builder'] ?? '' );
		$adapter = $detector->adapter( $builder );
		if ( null === $adapter ) {
			throw new \RuntimeException( sprintf( 'Builder of post %d is unknown.', $post_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Integer.
		}
		return $adapter;
	}

	/**
	 * Starts a locking run.
	 *
	 * @param string               $type    Run type.
	 * @param array<string, mixed> $options Options.
	 * @throws \RuntimeException When another run holds the lock.
	 */
	private static function start_run( string $type, array $options ): int {
		$active = Runs::active( ConvertRun::LOCKING_TYPES );
		if ( null !== $active ) {
			throw new \RuntimeException( sprintf( 'Run %d (%s) is still running.', (int) $active['id'], esc_html( (string) $active['type'] ) ) );
		}
		return Runs::start( $type, $options, array() );
	}

	/**
	 * Per-item capability check (§14).
	 *
	 * @param int $post_id Post ID.
	 * @throws \RuntimeException Without permission.
	 */
	private static function require_edit( int $post_id ): void {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			throw new \RuntimeException( 'No permission to edit this post.' );
		}
	}

	/**
	 * Result row.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $status  Status.
	 * @param string $message Message.
	 * @return array{post_id: int, status: string, message: string}
	 */
	private static function row( int $post_id, string $status, string $message = '' ): array {
		return array(
			'post_id' => $post_id,
			'status'  => $status,
			'message' => $message,
		);
	}
}

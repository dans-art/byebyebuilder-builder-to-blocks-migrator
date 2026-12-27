<?php
/**
 * Apply and restore batches, shared by the CLI and the REST API.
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
use ByeByeBuilder\Theme\GlobalStyles;
use ByeByeBuilder\Theme\TemplateCleanup;
use ByeByeBuilder\Types\BuilderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Each batch is its own locking run, checks `edit_post` per item and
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
		$items    = Items::query(
			array(
				'run_id'      => $run_id,
				'object_type' => 'post',
				'object_ids'  => array_map( 'intval', $post_ids ),
				'limit'       => 100000,
			)
		);
		$posts    = array_unique( array_map( static fn( array $item ): int => (int) $item['object_id'], $items ) );
		$searched = array_values( array_unique( array_merge( Items::ACTIVE, $statuses ) ) );
		$result   = array();
		foreach ( $posts as $post_id ) {
			$newest = Items::latest( 'post', $post_id, $searched );
			$is_ok  = null !== $newest && in_array( $newest['status'], $statuses, true );
			if ( $is_ok ) {
				$result[] = $newest;
			}
		}
		return $result;
	}

	/**
	 * Object types a run creates (patterns, template parts, templates, navigation menus).
	 */
	public const CREATED_TYPES = array( 'source_template', 'template_part', 'template', 'navigation', GlobalStyles::OBJECT_TYPE, BuilderTypes::OBJECT_TYPE );

	/**
	 * Objects a convert or theme run created that are still in place.
	 *
	 * @param int $run_id Run ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function run_created( int $run_id ): array {
		if ( $run_id <= 0 ) {
			return array();
		}
		$items = array();
		foreach ( self::CREATED_TYPES as $object_type ) {
			$found = Items::query(
				array(
					'run_id'      => $run_id,
					'object_type' => $object_type,
					'statuses'    => array( 'converted' ),
				)
			);
			$items = array_merge( $items, $found );
		}
		return $items;
	}

	/**
	 * Number of created objects per kind: patterns, and templates (template parts and navigation menus included;
	 * settings and terms are not counted).
	 *
	 * @param array<int, array<string, mixed>> $created Items from run_created().
	 * @return array{patterns: int, templates: int}
	 */
	public static function created_counts( array $created ): array {
		$patterns = count( array_filter( $created, static fn( array $item ): bool => 'source_template' === $item['object_type'] ) );
		$others   = array( GlobalStyles::OBJECT_TYPE, BuilderTypes::OBJECT_TYPE );
		$settings = count( array_filter( $created, static fn( array $item ): bool => in_array( $item['object_type'], $others, true ) ) );
		return array(
			'patterns'  => $patterns,
			'templates' => count( $created ) - $patterns - $settings,
		);
	}

	/**
	 * Created objects with their kind and title, for the review summary.
	 *
	 * @param array<int, array<string, mixed>> $created Items from run_created().
	 * @return array<int, array{type: string, title: string}>
	 */
	public static function created_summary( array $created ): array {
		$rows = array();
		foreach ( $created as $item ) {
			$post_id     = (int) ( $item['target_id'] ?? 0 );
			$title       = $post_id > 0 ? html_entity_decode( (string) get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
			$is_settings = GlobalStyles::OBJECT_TYPE === $item['object_type'];
			if ( $is_settings ) {
				$rows = array_merge( $rows, self::global_styles_summary( (array) ( $item['report'] ?? array() ) ) );
				continue;
			}
			if ( BuilderTypes::OBJECT_TYPE === $item['object_type'] ) {
				$is_parent = str_starts_with( (string) ( $item['report']['key'] ?? '' ), 'parent:' );
				$term      = get_term( $post_id );
				if ( $is_parent && $term instanceof \WP_Term ) {
					$rows[] = array(
						'type'  => 'builder_type',
						'title' => $term->name,
					);
				}
				continue;
			}
			$rows[] = array(
				'type'  => (string) $item['object_type'],
				'title' => html_entity_decode( $title, ENT_QUOTES ),
			);
		}
		return $rows;
	}

	/**
	 * Summary rows of a global styles item: breakpoints (global_styles) and
	 * site styles (site_styles, title = the parts carried over).
	 *
	 * @param array<string, mixed> $report Item report.
	 * @return array<int, array{type: string, title: string}>
	 */
	private static function global_styles_summary( array $report ): array {
		$rows     = array();
		$viewport = (array) ( $report['viewport'] ?? array() );
		$styles   = (array) ( $report['styles'] ?? array() );
		if ( array() !== $viewport ) {
			$rows[] = array(
				'type'  => GlobalStyles::OBJECT_TYPE,
				'title' => implode( ' / ', array_map( 'strval', $viewport ) ),
			);
		}
		if ( array() !== $styles ) {
			$rows[] = array(
				'type'  => 'site_styles',
				'title' => implode( ', ', GlobalStyles::labels( array_map( 'strval', $styles ) ) ),
			);
		}
		if ( isset( $report['font'] ) ) {
			$rows[] = array(
				'type'  => 'font',
				'title' => (string) ( $report['font']['name'] ?? '' ),
			);
		}
		if ( '' !== (string) ( $report['css'] ?? '' ) ) {
			$rows[] = array(
				'type'  => 'theme_css',
				'title' => (string) ( $report['source'] ?? '' ),
			);
		}
		return $rows;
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
	 * Restores posts and, for a whole run, removes the templates, template
	 * parts and patterns it created (templates first: they may reference
	 * patterns, which are only removed when nothing references them).
	 *
	 * @param array<int, array<string, mixed>> $items    Active items.
	 * @param array<int, array<string, mixed>> $created  Created objects (run restore, see run_created()).
	 * @param int                              $from_run Run being restored (0 = single posts).
	 * @param bool                             $force    Also restore posts edited after conversion.
	 * @return array{run_id: int, counts: array<string, int>, rows: array<int, array<string, mixed>>, kept: array<int, string>}
	 * @throws \RuntimeException When another run holds the lock.
	 */
	public static function restore( array $items, array $created, int $from_run, bool $force ): array {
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
		$kept      = array();
		$patterns  = array_filter( $created, static fn( array $item ): bool => 'source_template' === $item['object_type'] );
		$settings  = array_filter( $created, static fn( array $item ): bool => GlobalStyles::OBJECT_TYPE === $item['object_type'] );
		$terms     = array_filter( $created, static fn( array $item ): bool => BuilderTypes::OBJECT_TYPE === $item['object_type'] );
		$templates = array_diff_key( $created, $patterns, $settings, $terms );
		if ( array() !== $templates ) {
			$removed                     = TemplateCleanup::remove( array_values( $templates ), $run_id );
			$kept                       += $removed['kept'];
			$counts['templates_removed'] = $removed['removed'];
			$counts['templates_kept']    = count( $removed['kept'] );
		}
		if ( array() !== $patterns ) {
			$removed                    = PatternCleanup::remove( array_values( $patterns ), $run_id );
			$kept                      += $removed['kept'];
			$counts['patterns_removed'] = $removed['removed'];
			$counts['patterns_kept']    = count( $removed['kept'] );
		}
		if ( array() !== $terms ) {
			$removed                 = BuilderTypes::restore( array_values( $terms ) );
			$kept                   += $removed['kept'];
			$counts['terms_removed'] = $removed['removed'];
		}
		// After everything that may still use the run's fonts.
		if ( array() !== $settings ) {
			$reverted                      = GlobalStyles::restore( array_values( $settings ), $run_id );
			$kept                         += $reverted['kept'];
			$counts['global_styles_reset'] = $reverted['removed'];
		}
		if ( $from_run > 0 ) {
			TemplateCleanup::remove_empty_terms();
			/**
			 * A whole convert run was restored. Extensions remove what they
			 * created for it (e.g. Pro's Contact Form 7 forms).
			 *
			 * @param int $from_run Restored convert run.
			 * @param int $run_id   The restore run.
			 */
			do_action( 'byebyebuilder_run_restored', $from_run, $run_id );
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
	 * Per-item capability check.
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

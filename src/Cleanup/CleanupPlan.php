<?php
/**
 * Cleanup dry run: what Phase C would delete, and whether it may run.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Cleanup;

use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Data\Schema;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Finalise\Deactivation;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the dry-run list (read-only). The cleanup run later deletes exactly
 * these rows and nothing else ("never deleted: anything not shown in the dry run").
 */
final class CleanupPlan {

	/**
	 * Category keys (as in `--categories=`) → inventory category; null for the extra rows.
	 */
	public const CATEGORIES = array(
		'meta'       => Inventory::POST_META,
		'options'    => Inventory::OPTIONS,
		'cron'       => Inventory::CRON,
		'posttypes'  => Inventory::POST_TYPES,
		'taxonomies' => Inventory::TAXONOMIES,
		'tables'     => Inventory::TABLES,
		'files'      => Inventory::FILES,
		'usermeta'   => Inventory::USER_META,
		'content'    => null,
		'revisions'  => null,
		'snapshots'  => null,
	);

	/**
	 * Off by default.
	 */
	public const OPT_IN = array( 'content', 'revisions' );

	/**
	 * Item statuses of posts whose content was replaced (overwrite or apply).
	 */
	private const WRITTEN = array( 'converted', 'applied' );

	/**
	 * Default selection: everything except the opt-in rows.
	 *
	 * @return array<int, string>
	 */
	public static function default_categories(): array {
		return array_values( array_diff( array_keys( self::CATEGORIES ), self::OPT_IN ) );
	}

	/**
	 * Keeps known category keys only; empty input means the default selection.
	 *
	 * @param array<int, string> $categories Requested keys.
	 * @return array<int, string>
	 */
	public static function sanitize_categories( array $categories ): array {
		$categories = array_values( array_intersect( array_map( 'strval', $categories ), array_keys( self::CATEGORIES ) ) );
		return array() === $categories ? self::default_categories() : $categories;
	}

	/**
	 * The dry run.
	 *
	 * @param array<int, string> $categories        Selected category keys.
	 * @param bool               $custom_code_moved "I have moved my custom code".
	 * @return array{categories: array<int, string>, rows: array<int, array<string, mixed>>, summary: array<int, array<string, mixed>>, checks: array<int, array<string, mixed>>}
	 */
	public function build( array $categories, bool $custom_code_moved = false ): array {
		$categories = self::sanitize_categories( $categories );
		$all        = $this->all_rows();
		$rows       = array_values( array_filter( $all, static fn( array $row ): bool => in_array( $row['category'], $categories, true ) ) );
		return array(
			'categories' => $categories,
			'rows'       => $rows,
			'summary'    => $this->summary( $all, $categories ),
			'checks'     => $this->checks( $all, $categories, $custom_code_moved ),
		);
	}

	/**
	 * Every row of every category, selected or not (for the category counts).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function all_rows(): array {
		$keys    = array_flip( array_filter( self::CATEGORIES ) );
		$scanner = new InventoryScanner();
		$rows    = array();
		foreach ( ( new Detector() )->adapters() as $builder => $adapter ) {
			foreach ( $scanner->rows( InventoryScanner::inventory( $adapter ) ) as $item ) {
				// User meta is shared by every site of a network; the cleanup works per site.
				$is_user_meta   = Inventory::USER_META === $item['category'];
				$is_network_row = $is_user_meta && is_multisite();
				if ( $is_network_row ) {
					continue;
				}
				$category = $item['optional'] ? 'content' : $keys[ $item['category'] ];
				$rows[]   = array(
					'category' => $category,
					'builder'  => (string) $builder,
					'type'     => $item['category'],
					'name'     => $item['name'],
					'count'    => $item['count'],
					'size'     => $item['size'],
					'form'     => $item['form'],
				);
			}
		}
		return array_merge( $rows, $this->revision_rows(), $this->snapshot_rows() );
	}

	/**
	 * Old revisions of converted posts: created before the post was converted.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function revision_rows(): array {
		global $wpdb;
		$runs = Schema::table( 'runs' );
		$rows = array();
		foreach ( Items::query(
			array(
				'object_type' => 'post',
				'statuses'    => self::WRITTEN,
				'limit'       => 100000,
			)
		) as $item ) {
			$post_id = (int) $item['object_id'];
			if ( isset( $rows[ $post_id ] ) ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only count; $runs is the plugin's own table.
			$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i p JOIN %i r ON r.id = %d WHERE p.post_type = 'revision' AND p.post_parent = %d AND p.post_date_gmt < r.created_at", $wpdb->posts, $runs, (int) $item['run_id'], $post_id ) );
			if ( $count > 0 ) {
				$rows[ $post_id ] = array(
					'category' => 'revisions',
					'builder'  => '',
					'type'     => 'revision',
					'name'     => sprintf( '%s (#%d)', html_entity_decode( (string) get_the_title( $post_id ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $post_id ),
					'count'    => $count,
					'size'     => 0,
					'form'     => false,
					'post_id'  => $post_id,
					'before'   => (int) $item['run_id'],
				);
			}
		}
		return array_values( $rows );
	}

	/**
	 * ByeByeBuilder's own snapshots: they hold builder data.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function snapshot_rows(): array {
		global $wpdb;
		$items = Schema::table( 'items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Plugin table, no input.
		$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE snapshot_content IS NOT NULL OR snapshot_meta IS NOT NULL', $items ) );
		if ( 0 === $count ) {
			return array();
		}
		return array(
			array(
				'category' => 'snapshots',
				'builder'  => '',
				'type'     => 'snapshot',
				'name'     => 'ByeByeBuilder snapshots',
				'count'    => $count,
				'size'     => 0,
				'form'     => false,
			),
		);
	}

	/**
	 * One line per category: items, total count, size, selected, opt-in.
	 *
	 * @param array<int, array<string, mixed>> $rows       All rows.
	 * @param array<int, string>               $categories Selected keys.
	 * @return array<int, array<string, mixed>>
	 */
	private function summary( array $rows, array $categories ): array {
		$summary = array();
		foreach ( array_keys( self::CATEGORIES ) as $key ) {
			$in_category = array_filter( $rows, static fn( array $row ): bool => $key === $row['category'] );
			$forms       = array_filter( $in_category, static fn( array $row ): bool => (bool) $row['form'] && $row['count'] > 0 );
			$summary[]   = array(
				'category' => $key,
				'items'    => count( $in_category ),
				'count'    => array_sum( array_column( $in_category, 'count' ) ),
				'size'     => array_sum( array_column( $in_category, 'size' ) ),
				'selected' => in_array( $key, $categories, true ),
				'opt_in'   => in_array( $key, self::OPT_IN, true ),
				'forms'    => array_values( array_column( $forms, 'name' ) ),
			);
		}
		return $summary;
	}

	/**
	 * Pre-flight checks. A failed check blocks the cleanup run, not the dry run.
	 *
	 * @param array<int, array<string, mixed>> $rows              All rows.
	 * @param array<int, string>               $categories        Selected keys.
	 * @param bool                             $custom_code_moved Custom code confirmed moved.
	 * @return array<int, array{id: string, ok: bool, message: string}>
	 */
	private function checks( array $rows, array $categories, bool $custom_code_moved ): array {
		$checks = array();

		// Activation state, not "code loaded": an activated builder recreates
		// its data on the next page load even if this request skipped it.
		$active = array();
		foreach ( Deactivation::items() as $item ) {
			$is_builder_or_theme = in_array( $item['reason'], array( 'builder', 'theme' ), true );
			if ( $is_builder_or_theme ) {
				$active[] = (string) $item['label'];
			}
		}
		$checks[] = array(
			'id'      => 'builder_inactive',
			'ok'      => array() === $active,
			/* translators: %s: plugin and theme names. */
			'message' => array() === $active ? __( 'The builder and its theme are inactive.', 'byebyebuilder-builder-to-blocks-migrator' ) : sprintf( __( 'Deactivate %s first. An active builder recreates some of its data on the next page load.', 'byebyebuilder-builder-to-blocks-migrator' ), implode( ', ', $active ) ),
		);

		$running  = Runs::active( ConvertRun::LOCKING_TYPES );
		$checks[] = array(
			'id'      => 'no_running_job',
			'ok'      => null === $running,
			/* translators: %d: run ID. */
			'message' => null === $running ? __( 'No other run is in progress.', 'byebyebuilder-builder-to-blocks-migrator' ) : sprintf( __( 'Run %d is still in progress. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), (int) $running['id'] ),
		);

		$landing  = $this->count_posts( 'e-landing-page' );
		$checks[] = array(
			'id'      => 'landing_pages',
			'ok'      => 0 === $landing,
			/* translators: %d: number of landing pages. */
			'message' => 0 === $landing ? __( 'No unconverted Elementor landing pages.', 'byebyebuilder-builder-to-blocks-migrator' ) : sprintf( __( '%d Elementor landing pages are not converted yet. Convert or freeze them first; they are never deleted.', 'byebyebuilder-builder-to-blocks-migrator' ), $landing ),
		);

		$missing  = $this->missing_patterns();
		$checks[] = array(
			'id'      => 'patterns',
			'ok'      => 0 === $missing,
			/* translators: %d: number of patterns. */
			'message' => 0 === $missing ? __( 'Every pattern made from a builder template exists.', 'byebyebuilder-builder-to-blocks-migrator' ) : sprintf( __( '%d patterns made from builder templates are missing. Restore or rebuild them first.', 'byebyebuilder-builder-to-blocks-migrator' ), $missing ),
		);

		$snippets       = $this->count_posts( 'elementor_snippet' );
		$deletes_types  = in_array( 'posttypes', $categories, true );
		$needs_confirm  = $snippets > 0 && $deletes_types;
		$custom_code_ok = ! $needs_confirm || $custom_code_moved;
		$checks[]       = array(
			'id'      => 'custom_code',
			'ok'      => $custom_code_ok,
			/* translators: %d: number of snippets. */
			'message' => $custom_code_ok ? __( 'No Elementor Custom Code to move, or it was moved.', 'byebyebuilder-builder-to-blocks-migrator' ) : sprintf( __( '%d Elementor Custom Code snippets will be deleted. Copy them from the scan export, then confirm that you moved your custom code.', 'byebyebuilder-builder-to-blocks-migrator' ), $snippets ),
		);

		return $checks;
	}

	/**
	 * Posts of a type, any status.
	 *
	 * @param string $post_type Post type.
	 */
	private function count_posts( string $post_type ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Read-only count; the type may no longer be registered.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", $post_type ) );
	}

	/**
	 * Patterns made from builder templates whose wp_block post is gone.
	 */
	private function missing_patterns(): int {
		$missing = 0;
		foreach ( Items::query(
			array(
				'object_type' => 'source_template',
				'statuses'    => array( 'converted' ),
				'limit'       => 100000,
			)
		) as $item ) {
			$target  = (int) $item['target_id'];
			$is_gone = $target > 0 && null === get_post( $target );
			if ( $is_gone ) {
				++$missing;
			}
		}
		return $missing;
	}
}

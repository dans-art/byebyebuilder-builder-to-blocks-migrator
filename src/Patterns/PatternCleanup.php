<?php
/**
 * Removes patterns a restored run created (D11 created objects).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Patterns;

use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Write\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * A pattern is deleted only if it was not edited after creation and no
 * remaining post references it; everything else is kept and listed.
 */
final class PatternCleanup {

	/**
	 * Removes the patterns of source_template items.
	 *
	 * @param array<int, array<string, mixed>> $items  Items (object_type source_template, status converted).
	 * @param int                              $run_id Restore run.
	 * @return array{removed: int, kept: array<int, string>}
	 */
	public static function remove( array $items, int $run_id ): array {
		$removed = 0;
		$kept    = array();
		foreach ( $items as $item ) {
			$pattern_id = (int) $item['target_id'];
			$pattern    = get_post( $pattern_id );
			if ( ! $pattern instanceof \WP_Post ) {
				Items::update( (int) $item['id'], array( 'status' => 'restored' ) );
				continue;
			}
			$edited = Writer::hash( (string) $pattern->post_content ) !== (string) $item['written_hash'];
			if ( $edited ) {
				$kept[ $pattern_id ] = 'edited after conversion';
				continue;
			}
			$references = self::references( $pattern_id );
			if ( $references > 0 ) {
				$kept[ $pattern_id ] = sprintf( 'used by %d posts', $references );
				continue;
			}
			wp_delete_post( $pattern_id, true );
			Items::update( (int) $item['id'], array( 'status' => 'restored' ) );
			Logger::change(
				'pattern.delete',
				array(
					'run_id'      => $run_id,
					'item_id'     => (int) $item['id'],
					'object_type' => 'pattern',
					'object_id'   => $pattern_id,
					'details'     => array( 'source' => (int) $item['object_id'] ),
				)
			);
			++$removed;
		}
		return array(
			'removed' => $removed,
			'kept'    => $kept,
		);
	}

	/**
	 * Posts (not trashed, not revisions) whose content references the pattern.
	 *
	 * @param int $pattern_id wp_block ID.
	 */
	public static function references( int $pattern_id ): int {
		global $wpdb;
		$like = '%' . $wpdb->esc_like( '"ref":' . $pattern_id ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- One-off reference count.
		$ids   = (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_content LIKE %s AND post_status NOT IN ('trash', 'auto-draft', 'inherit') AND post_type <> 'revision'", $like ) );
		$count = 0;
		foreach ( $ids as $id ) {
			$is_exact = (bool) preg_match( '/"ref":' . $pattern_id . '\b/', (string) get_post_field( 'post_content', (int) $id, 'raw' ) );
			if ( $is_exact ) {
				++$count;
			}
		}
		return $count;
	}
}

<?php
/**
 * Removes templates, template parts and navigation menus created by a run (§9 Snapshots and rollback).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Patterns\PatternCleanup;
use ByeByeBuilder\Write\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * Deletes a created template, part or navigation post unless it was edited
 * after conversion; navigation posts also stay while a post still uses them.
 * Run after the posts were restored and before patterns are removed.
 */
final class TemplateCleanup {

	/**
	 * Removes the posts of template / template_part items.
	 *
	 * @param array<int, array<string, mixed>> $items  Items with status converted.
	 * @param int                              $run_id Restore run.
	 * @return array{removed: int, kept: array<int, string>}
	 */
	public static function remove( array $items, int $run_id ): array {
		$removed = 0;
		$kept    = array();
		foreach ( $items as $item ) {
			$post_id = (int) $item['target_id'];
			$post    = get_post( $post_id );
			if ( ! $post instanceof \WP_Post ) {
				Items::update( (int) $item['id'], array( 'status' => 'restored' ) );
				continue;
			}
			$edited = Writer::hash( (string) $post->post_content ) !== (string) $item['written_hash'];
			if ( $edited ) {
				$kept[ $post_id ] = sprintf( '%s "%s" edited after conversion', $item['object_type'], $post->post_name );
				continue;
			}
			$is_navigation = Menus::OBJECT_TYPE === $item['object_type'];
			$in_use        = $is_navigation && PatternCleanup::references( $post_id ) > 0;
			if ( $in_use ) {
				$kept[ $post_id ] = sprintf( 'navigation "%s" still used', $post->post_title );
				continue;
			}
			wp_delete_post( $post_id, true );
			Items::update( (int) $item['id'], array( 'status' => 'restored' ) );
			Logger::change(
				'template.delete',
				array(
					'run_id'      => $run_id,
					'item_id'     => (int) $item['id'],
					'object_type' => (string) $item['object_type'],
					'object_id'   => $post_id,
					'details'     => array( 'slug' => $post->post_name ),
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
	 * WordPress files templates under terms for their theme and area. It adds
	 * them when needed, so the ones without any template can go.
	 */
	public static function remove_empty_terms(): void {
		foreach ( array( 'wp_theme', 'wp_template_part_area' ) as $taxonomy ) {
			$term_ids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'ids',
				)
			);
			foreach ( is_array( $term_ids ) ? $term_ids : array() as $term_id ) {
				$is_empty = array() === (array) get_objects_in_term( (int) $term_id, $taxonomy );
				if ( $is_empty ) {
					wp_delete_term( (int) $term_id, $taxonomy );
				}
			}
		}
	}
}

<?php
/**
 * Posts whose fonts count for a run (D42).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Fonts;

defined( 'ABSPATH' ) || exit;

/**
 * The selected posts plus the builder's saved templates: headers, footers and
 * global elements appear on every page.
 */
final class TemplatePosts {

	/**
	 * Post IDs to read.
	 *
	 * @param array<int, string> $types    Template post types of the builder.
	 * @param array<int, int>    $post_ids Selected posts.
	 * @return array<int, int>
	 */
	public static function with( array $types, array $post_ids ): array {
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// Read directly: the builder's post types are not registered when it is inactive.
		$templates = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time read per run.
			$wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($placeholders)", $types ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders only.
		);
		return array_values( array_unique( array_merge( array_map( 'intval', $post_ids ), array_map( 'intval', $templates ) ) ) );
	}
}

<?php
/**
 * Builder post-grid query → core/query `query` attribute.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

defined( 'ABSPATH' ) || exit;

/**
 * Reads Avada (`number_posts`, `cat_slug`, …) and Elementor (`posts_*`) query
 * props. Only arguments CoreMappers::post_grid() accepts reach this point.
 */
final class QueryArgs {

	/**
	 * Builder orderby → core/query orderBy. Core passes orderBy on to WP_Query
	 * unchanged, so WP_Query's keys beyond the editor's date/title work as well.
	 */
	private const ORDER_BY = array(
		'date'          => 'date',
		'post_date'     => 'date',
		'title'         => 'title',
		'name'          => 'title',
		'modified'      => 'modified',
		'post_modified' => 'modified',
		'menu_order'    => 'menu_order',
		'rand'          => 'rand',
		'random'        => 'rand',
		'comment_count' => 'comment_count',
		'id'            => 'ID',
	);

	/**
	 * Query attribute.
	 *
	 * @param array<string, mixed> $props Query props: post_type, number_posts, offset, order, orderby,
	 *                                    cat_slug / tag_slug (slugs), term_ids (taxonomy → term IDs).
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	public static function from_props( array $props, MapContext $ctx ): array {
		$per_page      = (int) ( $props['number_posts'] ?? $props['posts_posts_per_page'] ?? 0 );
		$offset        = (int) ( $props['offset'] ?? $props['posts_offset'] ?? 0 );
		$post_type     = (string) ( $props['post_type'] ?? $props['posts_post_type'] ?? 'post' );
		$order         = strtolower( (string) ( $props['order'] ?? $props['posts_order'] ?? 'desc' ) );
		$order_by      = strtolower( (string) ( $props['orderby'] ?? $props['posts_orderby'] ?? 'date' ) );
		$query         = array(
			'perPage'  => $per_page > 0 ? $per_page : (int) get_option( 'posts_per_page', 10 ),
			'pages'    => 0,
			'offset'   => max( 0, $offset ),
			'postType' => post_type_exists( $post_type ) ? $post_type : 'post',
			'order'    => 'asc' === $order ? 'asc' : 'desc',
			'orderBy'  => self::ORDER_BY[ $order_by ] ?? 'date',
			'author'   => '',
			'search'   => '',
			'exclude'  => array(),
			'sticky'   => '',
			'inherit'  => false,
		);
		$unknown_order = ! isset( self::ORDER_BY[ $order_by ] );
		if ( $unknown_order ) {
			$ctx->drop( 'order by ' . $order_by );
		}
		$terms = array_filter(
			array(
				'category' => self::term_ids( (string) ( $props['cat_slug'] ?? '' ), 'category', $ctx ),
				'post_tag' => self::term_ids( (string) ( $props['tag_slug'] ?? '' ), 'post_tag', $ctx ),
			)
		);
		foreach ( (array) ( $props['term_ids'] ?? array() ) as $taxonomy => $ids ) {
			$ids                         = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
			$terms[ (string) $taxonomy ] = array_values( array_unique( array_merge( $terms[ (string) $taxonomy ] ?? array(), $ids ) ) );
		}
		$terms = array_filter( $terms );
		if ( array() !== $terms ) {
			$uses_include      = $ctx->caps->has_feature( 'query_tax_include' );
			$query['taxQuery'] = $uses_include ? array( 'include' => $terms ) : $terms;
		}
		return $query;
	}

	/**
	 * Term IDs for comma-separated slugs (Avada stores slugs).
	 *
	 * @param string     $slugs    Slugs.
	 * @param string     $taxonomy Taxonomy.
	 * @param MapContext $ctx      Context.
	 * @return array<int, int>
	 */
	private static function term_ids( string $slugs, string $taxonomy, MapContext $ctx ): array {
		$ids = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $slugs ) ) ) as $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term instanceof \WP_Term ) {
				$ids[] = (int) $term->term_id;
			} else {
				$ctx->note( 'unknown ' . $taxonomy . ' "' . $slug . '"' );
			}
		}
		return $ids;
	}
}

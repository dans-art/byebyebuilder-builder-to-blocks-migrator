<?php
/**
 * Builder post-grid query → core/query `query` attribute.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Types\BuilderTypes;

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
			'postType' => self::post_type( $post_type ),
			'order'    => 'asc' === $order ? 'asc' : 'desc',
			'orderBy'  => self::ORDER_BY[ $order_by ] ?? 'date',
			'author'   => '',
			'search'   => '',
			'exclude'  => array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Query block attribute, not a query.
			'sticky'   => '',
			'inherit'  => false,
		);
		$unknown_order = ! isset( self::ORDER_BY[ $order_by ] );
		if ( $unknown_order ) {
			$ctx->drop( 'order by ' . $order_by );
		}
		// Avada names categories by slug; a portfolio uses its own taxonomies.
		$cat_taxonomy = (string) ( $props['cat_taxonomy'] ?? 'category' );
		$tag_taxonomy = (string) ( $props['tag_taxonomy'] ?? 'post_tag' );
		$terms        = array_filter(
			array(
				$cat_taxonomy => self::term_ids( (string) ( $props['cat_slug'] ?? '' ), $cat_taxonomy, $ctx ),
				$tag_taxonomy => self::term_ids( (string) ( $props['tag_slug'] ?? '' ), $tag_taxonomy, $ctx ),
			)
		);
		$left_out     = array_filter(
			array(
				$cat_taxonomy => self::term_ids( (string) ( $props['exclude_cats'] ?? '' ), $cat_taxonomy, $ctx ),
				$tag_taxonomy => self::term_ids( (string) ( $props['exclude_tags'] ?? '' ), $tag_taxonomy, $ctx ),
			)
		);
		foreach ( (array) ( $props['term_ids'] ?? array() ) as $taxonomy => $ids ) {
			$ids                         = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
			$terms[ (string) $taxonomy ] = array_values( array_unique( array_merge( $terms[ (string) $taxonomy ] ?? array(), $ids ) ) );
		}
		$terms        = self::moved_terms( $post_type, array_filter( $terms ) );
		$uses_include = $ctx->caps->has_feature( 'query_tax_include' );
		if ( array() !== $terms ) {
			$query['taxQuery'] = $uses_include ? array( 'include' => $terms ) : $terms;
		}
		$skips_current = ! empty( $props['exclude_current'] );
		if ( $skips_current && $ctx->caps->wp_at_least( '7.1' ) ) {
			$query['excludeCurrent'] = true;
		} elseif ( $skips_current ) {
			$ctx->drop( 'query exclude current post' );
		}
		$others_terms = array_filter( (array) ( $props['not_term_ids'] ?? array() ) );
		foreach ( self::moved_terms( $post_type, $left_out, false ) as $taxonomy => $ids ) {
			$others_terms[ $taxonomy ] = array_values( array_unique( array_merge( (array) ( $others_terms[ $taxonomy ] ?? array() ), $ids ) ) );
		}
		if ( array() !== $others_terms && $uses_include ) {
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Query block attribute, not a query.
			$query['taxQuery']['exclude'] = array_map( static fn( mixed $ids ): array => array_values( array_map( 'intval', (array) $ids ) ), $others_terms );
		} elseif ( array() !== $others_terms ) {
			$ctx->drop( 'query without terms' );
		}
		// Builder items that became posts stay out of the blog.
		$others     = BuilderTypes::parent_terms();
		$is_blog    = 'post' === $post_type && array() !== $others;
		$can_filter = $uses_include && ! isset( $terms['category'] );
		if ( $is_blog && $can_filter ) {
			$excluded                                 = (array) ( $query['taxQuery']['exclude']['category'] ?? array() );
			$query['taxQuery']['exclude']['category'] = array_values( array_unique( array_merge( array_map( 'intval', $excluded ), $others ) ) );
		}
		return $query;
	}

	/**
	 * Post type of the query: builder types that become posts are queried as posts.
	 *
	 * @param string $post_type Post type in the builder.
	 */
	private static function post_type( string $post_type ): string {
		$is_moved = BuilderTypes::parent_term( $post_type ) > 0;
		if ( $is_moved ) {
			return BuilderTypes::target( $post_type );
		}
		return post_type_exists( $post_type ) ? $post_type : 'post';
	}

	/**
	 * Terms of the query after builder types became posts: their terms'
	 * new categories and tags, or else the category all items of the type share.
	 *
	 * @param string                         $post_type  Post type in the builder.
	 * @param array<string, array<int, int>> $terms      Taxonomy → term IDs.
	 * @param bool                           $with_parent Fall back to the category all items share.
	 * @return array<string, array<int, int>>
	 */
	private static function moved_terms( string $post_type, array $terms, bool $with_parent = true ): array {
		$parent = BuilderTypes::parent_term( $post_type );
		if ( 0 === $parent ) {
			return $terms;
		}
		$moved = array();
		foreach ( $terms as $taxonomy => $ids ) {
			$target = BuilderTypes::taxonomy( $taxonomy );
			foreach ( $ids as $id ) {
				$new = BuilderTypes::term( $taxonomy, $id );
				if ( $new > 0 ) {
					$moved[ $target ][] = $new;
				}
			}
		}
		$needs_parent = $with_parent && ! isset( $moved['category'] );
		return $needs_parent ? $moved + array( 'category' => array( $parent ) ) : $moved;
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

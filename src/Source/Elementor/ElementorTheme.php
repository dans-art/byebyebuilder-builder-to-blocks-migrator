<?php
/**
 * Normalized props of Elementor theme widgets (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Turns theme widget settings into the `kind`-based props the theme builders
 * read (see ByeByeBuilder\Map\ThemeBuilders). Defaults follow Elementor Pro's
 * control defaults, because unchanged settings are not saved.
 */
final class ElementorTheme {

	/**
	 * Props for a theme widget.
	 *
	 * @param string               $widget   Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	public static function props( string $widget, array $settings ): array {
		$props = match ( $widget ) {
			'nav-menu'                                                => self::menu( $settings ),
			'loop-grid'                                               => self::loop_grid( $settings ),
			'archive-posts'                                           => self::archive_posts( $settings ),
			'post-info'                                               => self::post_info( $settings ),
			'author-box'                                              => self::author_box( $settings ),
			'post-navigation'                                         => self::post_navigation( $settings ),
			'post-comments'                                           => array( 'kind' => 'comments' ),
			'search-form'                                             => self::search( $settings ),
			'theme-post-title', 'theme-page-title', 'theme-archive-title' => self::title( $settings ),
			default                                                   => array( 'kind' => 'simple' ),
		};
		return $props + array( 'widget' => $widget );
	}

	/**
	 * Nav menu.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function menu( array $settings ): array {
		$layout = (string) ( $settings['layout'] ?? 'horizontal' );
		return array(
			'kind'        => 'menu',
			'menu'        => (string) ( $settings['menu'] ?? '' ),
			'orientation' => 'vertical' === $layout ? 'vertical' : 'horizontal',
			'overlay'     => 'dropdown' === $layout ? 'always' : 'mobile',
		);
	}

	/**
	 * Loop grid: query + loop item template.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function loop_grid( array $settings ): array {
		$post_type   = (string) ( $settings['post_query_post_type'] ?? 'post' );
		$include     = (array) ( $settings['post_query_include'] ?? array() );
		$term_ids    = in_array( 'terms', $include, true ) ? array_map( 'intval', (array) ( $settings['post_query_include_term_ids'] ?? array() ) ) : array();
		$query       = array(
			'post_type'    => $post_type,
			'number_posts' => (int) ( $settings['posts_per_page'] ?? 6 ),
			'orderby'      => self::order_by( (string) ( $settings['post_query_orderby'] ?? 'post_date' ) ),
			'order'        => (string) ( $settings['post_query_order'] ?? 'desc' ),
			'offset'       => (int) ( $settings['post_query_offset'] ?? 0 ),
			'term_ids'     => self::terms_by_taxonomy( $term_ids ),
		);
		$unsupported = array_values( array_diff( $include, array( 'terms' ) ) );
		if ( ! empty( $settings['post_query_exclude'] ) ) {
			$unsupported[] = 'exclude';
		}
		return array(
			'kind'        => 'posts',
			'template'    => (int) ( $settings['template_id'] ?? 0 ),
			'inherit'     => 'current_query' === $post_type,
			'query'       => $query,
			'columns'     => (int) ( $settings['columns'] ?? 3 ),
			'unsupported' => $unsupported,
		) + self::pagination( $settings );
	}

	/**
	 * Archive posts: inherited query, classic skin.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function archive_posts( array $settings ): array {
		$skin = (string) ( $settings['_skin'] ?? 'archive_classic' );
		$skin = '' !== $skin ? $skin : 'archive_classic';
		return array(
			'kind'    => 'posts',
			'inherit' => true,
			'query'   => array(),
			'columns' => (int) ( $settings[ $skin . '_columns' ] ?? 3 ),
			'image'   => 'none' !== ( $settings[ $skin . '_thumbnail' ] ?? 'top' ),
			'title'   => 'yes' === ( $settings[ $skin . '_show_title' ] ?? 'yes' ),
			'excerpt' => 'yes' === ( $settings[ $skin . '_show_excerpt' ] ?? 'yes' ),
			'empty'   => (string) ( $settings['nothing_found_message'] ?? '' ),
		) + self::pagination( $settings );
	}

	/**
	 * Pagination settings shared by loop grid and archive posts.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function pagination( array $settings ): array {
		$type = (string) ( $settings['pagination_type'] ?? '' );
		$kind = match ( $type ) {
			'numbers'                                           => 'numbers',
			'prev_next'                                         => 'prev_next',
			'numbers_and_prev_next'                             => 'both',
			'load_more_on_click', 'load_more_infinite_scroll'   => 'load_more',
			default                                             => 'none',
		};
		return array(
			'pagination' => $kind,
			'prev_label' => wp_strip_all_tags( (string) ( $settings['pagination_prev_label'] ?? '' ) ),
			'next_label' => wp_strip_all_tags( (string) ( $settings['pagination_next_label'] ?? '' ) ),
		);
	}

	/**
	 * Post info list.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function post_info( array $settings ): array {
		$items = array();
		$list  = (array) ( $settings['icon_list'] ?? array( array( 'type' => 'author' ), array( 'type' => 'date' ), array( 'type' => 'time' ), array( 'type' => 'comments' ) ) );
		foreach ( $list as $item ) {
			$type    = (string) ( $item['type'] ?? 'date' );
			$items[] = 'terms' === $type ? 'terms:' . (string) ( $item['taxonomy'] ?? 'category' ) : $type;
		}
		return array(
			'kind'  => 'meta',
			'items' => $items,
		);
	}

	/**
	 * Author box.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function author_box( array $settings ): array {
		return array(
			'kind'   => 'author',
			'custom' => 'custom' === ( $settings['source'] ?? 'current' ),
			'avatar' => 'yes' === ( $settings['show_avatar'] ?? 'yes' ),
			'name'   => 'yes' === ( $settings['show_name'] ?? 'yes' ),
			'bio'    => 'yes' === ( $settings['show_biography'] ?? 'yes' ),
		);
	}

	/**
	 * Previous / next post links.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function post_navigation( array $settings ): array {
		$show_label = 'yes' === ( $settings['show_label'] ?? 'yes' );
		return array(
			'kind'       => 'post_nav',
			'prev_label' => $show_label ? wp_strip_all_tags( (string) ( $settings['prev_label'] ?? __( 'Previous', 'byebyebuilder' ) ) ) : '',
			'next_label' => $show_label ? wp_strip_all_tags( (string) ( $settings['next_label'] ?? __( 'Next', 'byebyebuilder' ) ) ) : '',
			'title'      => 'yes' === ( $settings['show_title'] ?? 'yes' ),
		);
	}

	/**
	 * Search form.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function search( array $settings ): array {
		return array(
			'kind'        => 'search',
			'placeholder' => (string) ( $settings['placeholder'] ?? '' ),
			'button_text' => (string) ( $settings['button_text'] ?? '' ),
		);
	}

	/**
	 * Post / page / archive title.
	 *
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function title( array $settings ): array {
		$level = (int) ltrim( (string) ( $settings['header_size'] ?? 'h1' ), 'h' );
		return array(
			'kind'  => 'title',
			'level' => $level >= 1 && $level <= 6 ? $level : 1,
			'link'  => '' !== (string) ( $settings['link']['url'] ?? '' ),
		);
	}

	/**
	 * Elementor orderby → QueryArgs orderby.
	 *
	 * @param string $order_by Elementor value.
	 */
	private static function order_by( string $order_by ): string {
		return match ( $order_by ) {
			'post_date'     => 'date',
			'post_title'    => 'title',
			'post_modified' => 'modified',
			default         => $order_by,
		};
	}

	/**
	 * Term taxonomy IDs (Elementor's query control) → term IDs per taxonomy.
	 *
	 * @param array<int, int> $term_taxonomy_ids IDs.
	 * @return array<string, array<int, int>>
	 */
	private static function terms_by_taxonomy( array $term_taxonomy_ids ): array {
		$out = array();
		foreach ( $term_taxonomy_ids as $id ) {
			$term = get_term_by( 'term_taxonomy_id', $id );
			if ( $term instanceof \WP_Term ) {
				$out[ $term->taxonomy ][] = (int) $term->term_id;
			}
		}
		return $out;
	}
}

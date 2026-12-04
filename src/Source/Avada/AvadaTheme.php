<?php
/**
 * Normalized props of Avada Layout and theme elements (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Turns element attributes into the `kind`-based props the theme builders
 * read (see ByeByeBuilder\Map\ThemeBuilders). Defaults follow Avada's
 * element defaults.
 */
final class AvadaTheme {

	/**
	 * Default meta list of the Meta element.
	 */
	private const META_DEFAULT = 'author,published_date,categories,comments,tags';

	/**
	 * Props for an element.
	 *
	 * @param string                $tag  Shortcode tag.
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	public static function props( string $tag, array $atts ): array {
		$props = match ( $tag ) {
			'fusion_menu'                                       => self::menu( $atts ),
			'fusion_post_cards'                                 => self::post_cards( $atts, false ),
			'fusion_tb_post_card_archives'                      => self::post_cards( $atts, true ),
			'fusion_tb_archives'                                => self::archives( $atts ),
			'fusion_tb_meta'                                    => self::meta( $atts ),
			'fusion_tb_author'                                  => self::author( $atts ),
			'fusion_tb_pagination'                              => array(
				'kind'       => 'post_nav',
				'prev_label' => __( 'Previous', 'byebyebuilder' ),
				'next_label' => __( 'Next', 'byebyebuilder' ),
				'title'      => true,
			),
			'fusion_tb_comments'                                => array( 'kind' => 'comments' ),
			'fusion_search'                                     => array(
				'kind'        => 'search',
				'placeholder' => (string) ( $atts['placeholder'] ?? '' ),
				'button_text' => '',
			),
			default                                             => array( 'kind' => 'simple' ),
		};
		return $props + array( 'widget' => $tag );
	}

	/**
	 * Menu element.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function menu( array $atts ): array {
		return array(
			'kind'        => 'menu',
			'menu'        => (string) ( $atts['menu'] ?? '' ),
			'orientation' => 'column' === ( $atts['direction'] ?? 'row' ) ? 'vertical' : 'horizontal',
			'overlay'     => 'mobile',
		);
	}

	/**
	 * Post Cards (own query) and Post Card Archives (inherited query).
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param bool                  $inherit Archive element.
	 * @return array<string, mixed>
	 */
	private static function post_cards( array $atts, bool $inherit ): array {
		$source      = (string) ( $atts['source'] ?? 'posts' );
		$layout      = (string) ( $atts['layout'] ?? 'grid' );
		$unsupported = array();
		if ( ! $inherit && 'posts' !== $source ) {
			$unsupported[] = 'source ' . $source;
		}
		if ( 'grid' !== $layout && 'masonry' !== $layout ) {
			$unsupported[] = 'layout ' . $layout;
		}
		$number = (int) ( $atts['number_posts'] ?? 0 );
		return array(
			'kind'        => 'posts',
			'template'    => (int) ( $atts['post_card'] ?? 0 ),
			'inherit'     => $inherit,
			'query'       => $inherit ? array() : array(
				'post_type'    => (string) ( $atts['post_type'] ?? 'post' ),
				'number_posts' => $number,
				'orderby'      => (string) ( $atts['orderby'] ?? 'date' ),
				'order'        => (string) ( $atts['order'] ?? 'DESC' ),
				'offset'       => (int) ( $atts['offset'] ?? 0 ),
				'cat_slug'     => (string) ( $atts['cat_slug'] ?? '' ),
				'tag_slug'     => (string) ( $atts['tag_slug'] ?? '' ),
			),
			'columns'     => (int) ( $atts['columns'] ?? 4 ),
			'pagination'  => self::scrolling( (string) ( $atts['scrolling'] ?? 'pagination' ) ),
			'unsupported' => $unsupported,
		);
	}

	/**
	 * Archives element (blog-style list of the current query).
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function archives( array $atts ): array {
		return array(
			'kind'       => 'posts',
			'inherit'    => true,
			'query'      => array(),
			'columns'    => 1,
			'image'      => 'no' !== ( $atts['thumbnail'] ?? 'yes' ),
			'title'      => 'no' !== ( $atts['title'] ?? 'yes' ),
			'excerpt'    => 'no' !== ( $atts['excerpt'] ?? 'yes' ),
			'pagination' => self::scrolling( (string) ( $atts['scrolling'] ?? 'pagination' ) ),
		);
	}

	/**
	 * Avada scrolling → pagination kind.
	 *
	 * @param string $scrolling pagination, infinite, load_more_button or no.
	 */
	private static function scrolling( string $scrolling ): string {
		return match ( $scrolling ) {
			'pagination'                    => 'both',
			'infinite', 'load_more_button'  => 'load_more',
			default                         => 'none',
		};
	}

	/**
	 * Meta element.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function meta( array $atts ): array {
		$map   = array(
			'author'         => 'author',
			'published_date' => 'date',
			'modified_date'  => 'modified',
			'categories'     => 'terms:category',
			'tags'           => 'terms:post_tag',
			'comments'       => 'comments',
		);
		$items = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) ( $atts['meta'] ?? self::META_DEFAULT ) ) ) ) as $item ) {
			$items[] = $map[ $item ] ?? $item;
		}
		return array(
			'kind'  => 'meta',
			'items' => $items,
		);
	}

	/**
	 * Author element.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function author( array $atts ): array {
		return array(
			'kind'   => 'author',
			'custom' => false,
			'avatar' => 'hide' !== ( $atts['avatar'] ?? 'square' ),
			'name'   => 'hide' !== ( $atts['headings'] ?? 'show' ),
			'bio'    => 'hide' !== ( $atts['biography'] ?? 'show' ),
		);
	}
}

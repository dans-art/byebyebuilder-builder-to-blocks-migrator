<?php
/**
 * Normalized props of Avada Layout and theme elements.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Theme\Menus;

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
	private const JUSTIFY = array(
		'center'        => 'center',
		'flex-end'      => 'right',
		'space-between' => 'space-between',
	);

	private const META_DEFAULT = 'author,published_date,categories,comments,tags';

	/**
	 * Props for one theme element.
	 *
	 * @param string                $tag     Shortcode tag.
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions|null     $options Global Options (null = element settings only).
	 * @param string                $subject Post type the layout section is for ('' = any).
	 * @return array<string, mixed>
	 */
	public static function props( string $tag, array $atts, ?AvadaOptions $options = null, string $subject = '' ): array {
		$options = $options ?? new AvadaOptions( array(), new AvadaGlobals( array() ) );
		$props   = match ( $tag ) {
			'fusion_menu'                                       => self::menu( $atts, $options ),
			'fusion_post_cards'                                 => self::post_cards( $atts, false, $subject ),
			'fusion_tb_post_card_archives'                      => self::post_cards( $atts, true, $subject ),
			'fusion_tb_archives'                                => self::archives( $atts ),
			'fusion_tb_content'                                 => self::content( $atts ),
			'fusion_post_card_image'                            => self::card_image( $atts ),
			'fusion_tb_woo_price'                               => self::shop( 'woocommerce/product-price', $atts ),
			'fusion_tb_woo_rating'                              => self::shop( 'woocommerce/product-rating', $atts ),
			'fusion_tb_meta'                                    => self::meta( $atts, $options ),
			'fusion_tb_author'                                  => self::author( $atts ),
			'fusion_tb_pagination'                              => self::pagination( $atts ),
			'fusion_tb_comments'                                => array(
				'kind'  => 'comments',
				'level' => max( 1, min( 6, (int) ( $atts['heading_size'] ?? 3 ) ) ),
				'size'  => $options->resolve( (string) ( $atts['title_size'] ?? $options->value( 'h' . max( 1, min( 6, (int) ( $atts['heading_size'] ?? 3 ) ) ) . '_typography', 'font-size' ) ) ),
			),
			'fusion_tb_related'                                 => self::related( $atts, $options, $subject ),
			'fusion_tb_project_details'                         => array(
				'kind'       => 'meta',
				'items'      => array_merge( array( 'terms:post_tag', 'terms:category' ), 'no' !== ( $atts['author'] ?? 'yes' ) ? array( 'author' ) : array() ),
				'prefixes'   => array( __( 'Skills Needed:', 'byebyebuilder-builder-to-blocks-migrator' ) . ' ', __( 'Categories:', 'byebyebuilder-builder-to-blocks-migrator' ) . ' ', __( 'By:', 'byebyebuilder-builder-to-blocks-migrator' ) ),
				'stacked'    => true,
				'term_lines' => true,
			),
			'fusion_search'                                     => array(
				'kind'        => 'search',
				'placeholder' => (string) ( $atts['placeholder'] ?? __( 'Search...', 'byebyebuilder-builder-to-blocks-migrator' ) ),
				'button_text' => '',
				'icon_button' => true,
			),
			'fusion_tagcloud'                                   => self::tag_cloud( $atts ),
			'fusion_widget'                                     => AvadaWidgets::props( $atts ),
			'fusion_sharing'                                    => array(
				'kind' => 'omit',
				'note' => 'sharing buttons left out, WordPress has no block for them',
			),
			'fusion_scroll_progress'                            => array(
				'kind' => 'omit',
				'note' => 'reading progress bar left out, it needs the theme\'s script',
			),
			default                                             => array( 'kind' => 'simple' ),
		};
		return $props + array( 'widget' => $tag );
	}

	/**
	 * Content element: the whole content, or only the excerpt.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function content( array $atts ): array {
		$is_excerpt = 'yes' === ( $atts['excerpt'] ?? 'no' );
		$length     = (int) ( $atts['excerpt_length'] ?? 0 );
		return $is_excerpt ? array(
			'kind'  => 'simple',
			'block' => 'core/post-excerpt',
			'attrs' => $length > 0 ? array( 'excerptLength' => min( 100, $length ) ) : array(),
		) : array( 'kind' => 'simple' );
	}

	/**
	 * Menu element.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @return array<string, mixed>
	 */
	private static function menu( array $atts, AvadaOptions $options ): array {
		$menu    = (string) ( $atts['menu'] ?? '' );
		$is_open = 'always-expanded' === ( $atts['mobile_nav_mode'] ?? '' ) || 'never' === ( $atts['breakpoint'] ?? '' );
		// The menu that is shown: an unknown one falls back to the first menu, as in ThemeBuilders::menu_ref().
		$shown           = Menus::find( $menu ) ?? Menus::first();
		$shown_menu      = null !== $shown ? (string) $shown->term_id : '';
		$has_menu_button = AvadaMenuItems::has_menu_button( $shown_menu );
		$overlay         = $is_open ? 'never' : 'mobile';
		return array(
			'kind'         => 'menu',
			'menu'         => $menu,
			'orientation'  => 'column' === ( $atts['direction'] ?? 'row' ) ? 'vertical' : 'horizontal',
			'overlay'      => $has_menu_button ? 'always' : $overlay,
			'button_place' => self::JUSTIFY[ (string) ( $atts['mobile_nav_button_align_hor'] ?? 'flex-start' ) ] ?? '',
			'justify'      => self::JUSTIFY[ (string) ( $atts['justify_content'] ?? '' ) ] ?? '',
			'gap'          => self::menu_gap( $atts ),
			'min_height'   => (string) ( $atts['min_height'] ?? '' ),
			'spread'       => 'space-evenly' === ( $atts['justify_content'] ?? '' ) || 'space-around' === ( $atts['justify_content'] ?? '' ),
			'beside'       => AvadaMenuItems::beside_button( $shown_menu ),
			'icon_color'   => $has_menu_button ? $options->resolve( (string) ( $atts['icons_color'] ?? '' ) ) : '',
			'icon_size'    => $has_menu_button ? self::icon_size( (string) ( $atts['icons_size'] ?? '' ) ) : '',
			// A flyout menu covers the screen in its submenu colors, like core's overlay.
			'overlay_bg'   => $has_menu_button ? $options->resolve( (string) ( $atts['submenu_bg'] ?? '' ) ) : '',
			'overlay_text' => $has_menu_button ? $options->resolve( (string) ( $atts['submenu_color'] ?? '' ) ) : '',
		);
	}

	/**
	 * Size of the menu's icons in pixels ('' when not a plain number).
	 *
	 * @param string $size Avada `icons_size`.
	 */
	private static function icon_size( string $size ): string {
		$is_number = 1 === preg_match( '/^\d+(\.\d+)?(px)?$/', trim( $size ) );
		return $is_number ? (float) $size . 'px' : '';
	}

	/**
	 * Space between two menu links: the gap plus the side padding of the links.
	 *
	 * @param array<string, string> $atts Attributes.
	 */
	private static function menu_gap( array $atts ): string {
		$total = 0.0;
		foreach ( array( 'gap', 'items_padding_left', 'items_padding_right' ) as $key ) {
			$value     = trim( (string) ( $atts[ $key ] ?? '' ) );
			$is_pixels = (bool) preg_match( '/^\d*\.?\d+(px)?$/', $value );
			if ( '' !== $value && ! $is_pixels ) {
				return (string) ( $atts['gap'] ?? '' );
			}
			$total += (float) $value;
		}
		return $total > 0 ? $total . 'px' : '';
	}

	/**
	 * Previous / next post links.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function pagination( array $atts ): array {
		$is_text = 'text' === ( $atts['layout'] ?? 'text' );
		return array(
			'kind'       => 'post_nav',
			'prev_label' => __( 'Previous', 'byebyebuilder-builder-to-blocks-migrator' ),
			'next_label' => __( 'Next', 'byebyebuilder-builder-to-blocks-migrator' ),
			'title'      => ! $is_text,
			'arrow'      => $is_text ? 'chevron' : '',
		);
	}

	/**
	 * Related posts: core has no such query, so the latest other posts are shown.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @param string                $subject Post type the section is for.
	 * @return array<string, mixed>
	 */
	private static function related( array $atts, AvadaOptions $options, string $subject ): array {
		$setting = static fn( string $key ): string => '' !== (string) ( $atts[ $key ] ?? '' ) ? (string) $atts[ $key ] : $options->value( $key );
		$columns = max( 1, (int) $setting( 'related_posts_columns' ) );
		$is_work = 'avada_portfolio' === $subject;
		$title   = $is_work ? __( 'Related Projects', 'byebyebuilder-builder-to-blocks-migrator' ) : __( 'Related Posts', 'byebyebuilder-builder-to-blocks-migrator' );
		return array(
			'kind'        => 'related',
			'title'       => 'no' !== ( $atts['heading_enable'] ?? 'yes' ) ? $title : '',
			'level'       => max( 1, min( 6, (int) ( $atts['heading_size'] ?? 3 ) ) ),
			'columns'     => $columns,
			'gap'         => (int) $setting( 'related_posts_column_spacing' ) . 'px',
			'type'        => '' !== $subject ? $subject : 'post',
			'date_format' => $options->value( 'date_format' ),
			'below'       => 'title_below_image' === $setting( 'related_posts_layout' ),
			'crop'        => 'cropped' === $setting( 'related_posts_image_size' ),
		);
	}

	/**
	 * Tag cloud.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function tag_cloud( array $atts ): array {
		$unit     = (string) ( $atts['font_size_unit'] ?? 'pt' );
		$size     = trim( (string) ( $atts['font_size'] ?? '' ) );
		$smallest = '' !== $size ? $size : (float) ( $atts['min_font_size'] ?? 8 ) . $unit;
		$largest  = '' !== $size ? $size : (float) ( $atts['max_font_size'] ?? 22 ) . $unit;
		$is_boxed = 'arrows' !== ( $atts['style'] ?? '' );
		return array(
			'kind'  => 'simple',
			'block' => 'core/tag-cloud',
			'attrs' => array_filter(
				array(
					'numberOfTags'     => max( 1, (int) ( $atts['number'] ?? 45 ) ),
					'taxonomy'         => (string) ( $atts['taxonomy'] ?? 'post_tag' ),
					'showTagCounts'    => 'on' === ( $atts['show_count'] ?? 'off' ),
					'smallestFontSize' => $smallest,
					'largestFontSize'  => $largest,
					'className'        => $is_boxed ? 'is-style-outline' : '',
				)
			),
		);
	}

	/**
	 * Image of a post card.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function card_image( array $atts ): array {
		$ratio = AvadaAdapter::aspect_ratio( (string) ( $atts['aspect_ratio'] ?? '' ), (string) ( $atts['custom_aspect_ratio'] ?? '' ) );
		return array(
			'kind'  => 'simple',
			'block' => 'core/post-featured-image',
			'attrs' => array_filter(
				array(
					'isLink'      => 'no' !== ( $atts['image_link'] ?? 'yes' ),
					'aspectRatio' => $ratio,
				)
			),
		);
	}

	/**
	 * Product details, shown by WooCommerce's own blocks.
	 *
	 * @param string                $block WooCommerce block.
	 * @param array<string, string> $atts  Attributes.
	 * @return array<string, mixed>
	 */
	private static function shop( string $block, array $atts ): array {
		$align = (string) ( $atts['alignment'] ?? '' );
		return array(
			'kind'  => 'simple',
			'block' => $block,
			'attrs' => in_array( $align, array( 'left', 'center', 'right' ), true ) ? array( 'textAlign' => $align ) : array(),
		);
	}

	/**
	 * Columns of post cards on tablets: without an own number two, or three of six.
	 *
	 * @param int $columns Columns on the desktop.
	 * @param int $own     Number for tablets (0 = not set, -1 = like the desktop).
	 */
	private static function tablet_columns( int $columns, int $own ): int {
		if ( $own > 0 ) {
			return $own;
		}
		$is_same = -1 === $own || 1 === $columns;
		return $is_same ? $columns : ( 6 === $columns ? 3 : 2 );
	}

	/**
	 * Post Cards (own query) and Post Card Archives (inherited query).
	 *
	 * Related items, up-sells and cross-sells are of the shown post's type,
	 * as in Avada: the type the layout section is for, when it is for one.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param bool                  $inherit Archive element.
	 * @param string                $subject Post type the layout section is for ('' = any).
	 * @return array<string, mixed>
	 */
	private static function post_cards( array $atts, bool $inherit, string $subject = '' ): array {
		$source      = (string) ( $atts['source'] ?? 'posts' );
		$layout      = (string) ( $atts['layout'] ?? 'grid' );
		$unsupported = array();
		if ( ! $inherit && 'posts' !== $source ) {
			$unsupported[] = 'source ' . $source;
		}
		if ( 'grid' !== $layout && 'masonry' !== $layout ) {
			$unsupported[] = 'layout ' . $layout;
		}
		$number      = (int) ( $atts['number_posts'] ?? 0 );
		$has_pages   = in_array( $layout, array( 'grid', 'masonry', 'stacking' ), true );
		$is_related  = ! $inherit && in_array( $source, array( 'related', 'up_sells', 'cross_sells' ), true );
		$shows_terms = ! $inherit && 'terms' === $source;
		$own_type    = (string) ( $atts['post_type'] ?? 'post' );
		$is_shown    = $is_related && '' !== $subject;
		$post_type   = $is_shown ? $subject : $own_type;
		if ( $shows_terms ) {
			$unsupported = array_diff( $unsupported, array( 'source terms' ) );
		}
		return array(
			'kind'        => $shows_terms ? 'terms' : 'posts',
			'terms'       => $shows_terms ? AvadaTerms::chosen( $atts ) : array(),
			'template'    => (int) ( $atts['post_card'] ?? 0 ),
			'inherit'     => $inherit,
			'query'       => $inherit ? array() : array(
				'post_type'       => $post_type,
				'number_posts'    => $number,
				'orderby'         => (string) ( $atts['orderby'] ?? 'date' ),
				'order'           => (string) ( $atts['order'] ?? 'DESC' ),
				'offset'          => (int) ( $atts['offset'] ?? 0 ),
				'cat_slug'        => (string) ( $atts['cat_slug'] ?? '' ),
				'tag_slug'        => (string) ( $atts['tag_slug'] ?? '' ),
				'exclude_current' => $is_related,
			) + self::chosen_terms( $atts ),
			'columns'     => (int) ( $atts['columns'] ?? 4 ),
			'tablet'      => self::tablet_columns( (int) ( $atts['columns'] ?? 4 ), (int) ( $atts['columns_medium'] ?? 0 ) ),
			'phone'       => max( 1, (int) ( $atts['columns_small'] ?? 0 ) ),
			'column_gap'  => (string) ( $atts['column_spacing'] ?? '40' ),
			'row_gap'     => (string) ( $atts['row_spacing'] ?? '40' ),
			'pagination'  => $has_pages ? self::scrolling( (string) ( $atts['scrolling'] ?? 'pagination' ) ) : self::scrolling( 'no' ),
			'unsupported' => $unsupported,
		);
	}

	/**
	 * Terms the posts of a list have, or do not have ("posts by" a taxonomy).
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed>
	 */
	private static function chosen_terms( array $atts ): array {
		$taxonomy = (string) ( $atts['posts_by'] ?? 'all' );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$ids = static fn( string $key ): array => array_filter( array_map( 'intval', explode( ',', (string) ( $atts[ $key ] ?? '' ) ) ) );
		return array_filter(
			array(
				'term_ids'     => array_filter( array( $taxonomy => $ids( 'include_' . $taxonomy ) ) ),
				'not_term_ids' => array_filter( array( $taxonomy => $ids( 'exclude_' . $taxonomy ) ) ),
			)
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
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @return array<string, mixed>
	 */
	private static function meta( array $atts, AvadaOptions $options ): array {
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
		// A sign between the details becomes a thin line.
		$has_line = '' !== trim( wp_strip_all_tags( (string) ( $atts['separator'] ?? '' ) ) );
		$line     = $has_line ? $options->resolve( (string) ( $atts['text_color'] ?? '' ) ) : '';
		$justify  = array(
			'flex-start'    => 'left',
			'left'          => 'left',
			'center'        => 'center',
			'flex-end'      => 'right',
			'right'         => 'right',
			'space-between' => 'space-between',
		);
		return array(
			'kind'        => 'meta',
			'link_color'  => $options->resolve( (string) ( $atts['link_color'] ?? '' ) ),
			'justify'     => $justify[ (string) ( $atts['alignment'] ?? '' ) ] ?? '',
			'divider'     => $line,
			'item_gap'    => '' !== $line ? '10px' : '',
			'prefixes'    => array_map( static fn( string $item ): string => 'author' === $item && isset( $atts['author_label'] ) ? (string) $atts['author_label'] : '', $items ),
			'items'       => $items,
			'labels'      => 'no' !== ( $atts['display_element_labels'] ?? 'yes' ),
			'date_format' => $options->value( 'date_format' ),
			'item_style'  => self::meta_item_style( $atts, $options ),
			'separator'   => trim( wp_strip_all_tags( (string) ( $atts['separator'] ?? '' ) ) ),
		);
	}

	/**
	 * Box around every post detail.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param AvadaOptions          $options Global Options.
	 * @return array<string, string> Style properties.
	 */
	private static function meta_item_style( array $atts, AvadaOptions $options ): array {
		$style = array( 'color.background' => $options->resolve( (string) ( $atts['item_background_color'] ?? '' ) ) );
		$color = $options->resolve( (string) ( $atts['item_border_color'] ?? '' ) );
		foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
			$width = (string) ( $atts[ 'item_border_' . $side ] ?? '' );

			$style[ 'spacing.padding.' . $side ] = (string) ( $atts[ 'item_padding_' . $side ] ?? '' );
			if ( (float) $width > 0 ) {
				$style[ 'border.' . $side . '.width' ] = $width;
				$style[ 'border.' . $side . '.style' ] = 'solid';
				$style[ 'border.' . $side . '.color' ] = '' !== $color ? $color : $options->color( 'sep_color' );
			}
		}
		return array_filter( $style );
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

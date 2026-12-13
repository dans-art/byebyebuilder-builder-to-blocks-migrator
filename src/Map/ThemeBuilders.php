<?php
/**
 * Theme elements → core theme block structures (§9 Theme templates, D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Theme\Menus;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the `kind`-based props both adapters produce for theme elements
 * (ElementorTheme, AvadaTheme) and builds the core structure: navigation,
 * query loops, post meta, author box, previous/next links and comments.
 */
final class ThemeBuilders {

	/**
	 * Builds a theme element.
	 *
	 * @param Node       $node  Node.
	 * @param MapContext $ctx   Context.
	 * @param string     $block Core block the element maps to.
	 * @return array<int, Block>
	 */
	public static function build( Node $node, MapContext $ctx, string $block ): array {
		$kind = (string) ( $node->props['kind'] ?? 'simple' );
		return match ( $kind ) {
			'menu'     => self::menu( $node, $ctx ),
			'posts'    => self::posts( $node, $ctx ),
			'meta'     => self::meta( $node, $ctx ),
			'author'   => self::author( $node, $ctx ),
			'post_nav' => self::post_navigation( $node, $ctx ),
			'comments' => self::comments( $node, $ctx ),
			'search'   => self::search( $node, $ctx ),
			'title'    => self::title( $node, $ctx, $block ),
			default    => self::simple( $node, $ctx, $block ),
		};
	}

	/**
	 * Navigation from a classic menu. The wp_navigation post is created while
	 * writing; in dry runs the block has no menu yet and says so.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function menu( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		$attrs = array();
		$items = (array) ( $props['items'] ?? array() );
		$inner = array();
		$note  = (string) ( $props['note'] ?? '' );
		if ( '' !== $note ) {
			$ctx->note( $note );
		}
		if ( array() !== $items ) {
			$inner = self::menu_links( $items, $ctx, true );
		} else {
			self::menu_ref( $props, $ctx, $attrs );
		}
		$is_always = 'always' === ( $props['overlay'] ?? 'mobile' );
		if ( $is_always ) {
			$attrs['overlayMenu'] = 'always';
		}
		$is_vertical = 'vertical' === ( $props['orientation'] ?? 'horizontal' );
		if ( $is_vertical ) {
			$attrs['layout'] = array(
				'type'        => 'flex',
				'orientation' => 'vertical',
			);
		}
		$justify = (string) ( $props['justify'] ?? '' );
		if ( '' !== $justify ) {
			$attrs['layout'] = array_merge(
				(array) ( $attrs['layout'] ?? array() ),
				array(
					'type'           => 'flex',
					'justifyContent' => $justify,
				)
			);
		}
		$attrs = $ctx->styled( $node, 'core/navigation', $attrs );
		return array( $ctx->make( 'core/navigation', $attrs, $inner ) );
	}

	/**
	 * Links of a menu the builder keeps in the element itself (e.g. a mega
	 * menu): navigation links, and submenus for items with children.
	 *
	 * @param array<int, mixed> $items     Items: label, url, children.
	 * @param MapContext        $ctx       Context.
	 * @param bool              $top_level Items of the menu bar.
	 * @return array<int, Block>
	 */
	private static function menu_links( array $items, MapContext $ctx, bool $top_level ): array {
		$blocks = array();
		foreach ( $items as $item ) {
			$item     = (array) $item;
			$attrs    = array(
				'label' => self::menu_label( (string) ( $item['label'] ?? '' ) ),
				'kind'  => 'custom',
			);
			$url      = (string) ( $item['url'] ?? '' );
			$anchor   = (string) ( $item['anchor'] ?? '' );
			$children = (array) ( $item['children'] ?? array() );
			if ( '' !== $url ) {
				$attrs['url'] = $url;
			}
			if ( '' !== $anchor ) {
				$attrs['anchor'] = $anchor;
			}
			if ( array() !== $children ) {
				$blocks[] = $ctx->make( 'core/navigation-submenu', $attrs, self::menu_links( $children, $ctx, false ) );
				continue;
			}
			if ( $top_level ) {
				$attrs['isTopLevelLink'] = true;
			}
			$blocks[] = $ctx->make( 'core/navigation-link', $attrs );
		}
		return $blocks;
	}

	/**
	 * Menu label. An image without its own size (a logo between the links)
	 * would shrink to nothing in the flex row, so it gets a height of two lines.
	 *
	 * @param string $label Label HTML.
	 */
	private static function menu_label( string $label ): string {
		return (string) preg_replace_callback(
			'/<img\b(?![^>]*\b(?:width|height|style)=)/i',
			static fn(): string => '<img style="height:2em;width:auto;max-width:none;vertical-align:middle"',
			$label
		);
	}

	/**
	 * Reference to the navigation post made from a classic menu.
	 *
	 * @param array<string, mixed> $props Props.
	 * @param MapContext           $ctx   Context.
	 * @param array<string, mixed> $attrs Attributes, gets `ref`.
	 */
	private static function menu_ref( array $props, MapContext $ctx, array &$attrs ): void {
		$menu = Menus::find( (string) ( $props['menu'] ?? '' ) );
		if ( null === $menu ) {
			$ctx->note( 'menu not found; the block shows the site’s first navigation menu' );
		} else {
			$ref = $ctx->menus()->navigation( $menu );
			if ( $ref > 0 ) {
				$attrs['ref'] = $ref;
			} else {
				$ctx->note( sprintf( 'menu “%s” becomes a navigation menu when written', $menu->name ) );
			}
		}
	}

	/**
	 * Query loop: own or inherited query, loop item / post card as the post
	 * template, pagination and the no-results message.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function posts( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		foreach ( (array) ( $props['unsupported'] ?? array() ) as $label ) {
			$ctx->drop( 'query ' . (string) $label );
		}
		$inherit = ! empty( $props['inherit'] );
		$query   = $inherit ? self::inherited_query() : QueryArgs::from_props( (array) ( $props['query'] ?? array() ), $ctx );
		$inner   = array( self::post_template( $node, $ctx ) );
		$paging  = self::pagination( $props, $ctx );
		if ( null !== $paging ) {
			$inner[] = $paging;
		}
		$empty = trim( (string) ( $props['empty'] ?? '' ) );
		if ( '' !== $empty ) {
			$inner[] = $ctx->make( 'core/query-no-results', array(), array( $ctx->make( 'core/paragraph', array( 'content' => esc_html( $empty ) ) ) ) );
		}
		$attrs = array(
			'queryId' => $ctx->next_query_id(),
			'query'   => $query,
		);
		$attrs = $ctx->styled( $node, 'core/query', $attrs );
		return array( $ctx->make( 'core/query', $attrs, $inner ) );
	}

	/**
	 * Query attribute that follows the page's main query (archives, search).
	 *
	 * @return array<string, mixed>
	 */
	private static function inherited_query(): array {
		return array(
			'perPage'  => (int) get_option( 'posts_per_page', 10 ),
			'pages'    => 0,
			'offset'   => 0,
			'postType' => 'post',
			'order'    => 'desc',
			'orderBy'  => 'date',
			'author'   => '',
			'search'   => '',
			'exclude'  => array(),
			'sticky'   => '',
			'inherit'  => true,
		);
	}

	/**
	 * Post template: the converted loop item / post card, else image, title, excerpt.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 */
	private static function post_template( Node $node, MapContext $ctx ): Block {
		$props    = $node->props;
		$template = (int) ( $props['template'] ?? 0 );
		$blocks   = $template > 0 ? $ctx->document( $template ) : null;
		if ( $template > 0 && null === $blocks ) {
			$ctx->note( sprintf( 'loop item %d could not be read; a default post layout is used', $template ) );
		}
		if ( null === $blocks || array() === $blocks ) {
			$blocks = self::default_item( $props, $ctx );
		}
		$columns = (int) ( $props['columns'] ?? 1 );
		$attrs   = $columns > 1 ? array(
			'layout' => array(
				'type'        => 'grid',
				'columnCount' => min( 6, $columns ),
			),
		) : array();
		return $ctx->make( 'core/post-template', $attrs, $blocks );
	}

	/**
	 * Default post layout.
	 *
	 * @param array<string, mixed> $props Props.
	 * @param MapContext           $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function default_item( array $props, MapContext $ctx ): array {
		$blocks = array();
		if ( (bool) ( $props['image'] ?? true ) ) {
			$blocks[] = $ctx->make( 'core/post-featured-image', array( 'isLink' => true ) );
		}
		if ( (bool) ( $props['title'] ?? true ) ) {
			$blocks[] = $ctx->make( 'core/post-title', array( 'isLink' => true ) );
		}
		if ( (bool) ( $props['excerpt'] ?? true ) ) {
			$blocks[] = $ctx->make( 'core/post-excerpt' );
		}
		return $blocks;
	}

	/**
	 * Query pagination, or null.
	 *
	 * @param array<string, mixed> $props Props.
	 * @param MapContext           $ctx   Context.
	 */
	private static function pagination( array $props, MapContext $ctx ): ?Block {
		$kind = (string) ( $props['pagination'] ?? 'none' );
		if ( 'none' === $kind ) {
			return null;
		}
		if ( 'load_more' === $kind ) {
			$ctx->note( 'load more / infinite scroll became page links' );
		}
		$previous = self::labelled( 'core/query-pagination-previous', (string) ( $props['prev_label'] ?? '' ), $ctx );
		$numbers  = $ctx->make( 'core/query-pagination-numbers' );
		$next     = self::labelled( 'core/query-pagination-next', (string) ( $props['next_label'] ?? '' ), $ctx );
		$children = match ( $kind ) {
			'numbers'   => array( $numbers ),
			'prev_next' => array( $previous, $next ),
			default     => array( $previous, $numbers, $next ),
		};
		$attrs = array(
			'layout' => array(
				'type'           => 'flex',
				'justifyContent' => 'space-between',
			),
		);
		return $ctx->make( 'core/query-pagination', $attrs, $children );
	}

	/**
	 * Pagination link with an optional label.
	 *
	 * @param string     $name  Block name.
	 * @param string     $label Label ('' = core default).
	 * @param MapContext $ctx   Context.
	 */
	private static function labelled( string $name, string $label, MapContext $ctx ): Block {
		$label = trim( $label );
		return $ctx->make( $name, '' !== $label ? array( 'label' => $label ) : array() );
	}

	/**
	 * Post meta row (date, author, terms).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function meta( Node $node, MapContext $ctx ): array {
		$blocks = array();
		foreach ( (array) ( $node->props['items'] ?? array() ) as $item ) {
			$block = self::meta_item( (string) $item, $ctx );
			if ( null !== $block ) {
				$blocks[] = $block;
			}
		}
		if ( array() === $blocks ) {
			return $ctx->fallback( $node, 'no meta item with a core block' );
		}
		$attrs = array(
			'layout' => array(
				'type'     => 'flex',
				'flexWrap' => 'wrap',
			),
		);
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $blocks ) );
	}

	/**
	 * One meta item, or null (dropped and reported).
	 *
	 * @param string     $item Item: author, date, modified, time or terms:{taxonomy}.
	 * @param MapContext $ctx  Context.
	 */
	private static function meta_item( string $item, MapContext $ctx ): ?Block {
		$taxonomy = str_starts_with( $item, 'terms:' ) ? substr( $item, strlen( 'terms:' ) ) : '';
		if ( '' !== $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				$ctx->drop( 'meta ' . $item );
				return null;
			}
			return $ctx->make( 'core/post-terms', array( 'term' => $taxonomy ) );
		}
		switch ( $item ) {
			case 'author':
				return $ctx->make( 'core/post-author-name' );
			case 'date':
				return $ctx->make( 'core/post-date' );
			case 'time':
				return $ctx->make( 'core/post-date', array( 'format' => (string) get_option( 'time_format', 'H:i' ) ) );
			case 'modified':
				return $ctx->make( 'core/post-date', self::modified_attrs( $ctx ) );
			default:
				$ctx->drop( 'meta ' . $item );
				return null;
		}
	}

	/**
	 * Attributes for the last-modified date: a binding where supported, else displayType.
	 *
	 * @param MapContext $ctx Context.
	 * @return array<string, mixed>
	 */
	private static function modified_attrs( MapContext $ctx ): array {
		$can_bind = $ctx->caps->has_feature( 'post_date_binding' );
		if ( ! $can_bind ) {
			return array( 'displayType' => 'modified' );
		}
		return array(
			'metadata' => array(
				'bindings' => array(
					'datetime' => array(
						'source' => 'core/post-data',
						'args'   => array( 'field' => 'modified' ),
					),
				),
			),
		);
	}

	/**
	 * Author box: avatar next to name and biography.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function author( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		if ( ! empty( $props['custom'] ) ) {
			return $ctx->fallback( $node, 'custom author box (not the post author)' );
		}
		$text = array();
		if ( (bool) ( $props['name'] ?? true ) ) {
			$text[] = $ctx->make( 'core/post-author-name' );
		}
		if ( (bool) ( $props['bio'] ?? true ) ) {
			$text[] = $ctx->make( 'core/post-author-biography' );
		}
		$inner = array();
		if ( (bool) ( $props['avatar'] ?? true ) ) {
			$inner[] = $ctx->make( 'core/avatar', array( 'size' => 64 ) );
		}
		if ( array() !== $text ) {
			$inner[] = $ctx->make( 'core/group', array( 'layout' => array( 'type' => 'default' ) ), $text );
		}
		if ( array() === $inner ) {
			return array();
		}
		$attrs = array(
			'layout' => array(
				'type'     => 'flex',
				'flexWrap' => 'nowrap',
			),
		);
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $inner ) );
	}

	/**
	 * Previous / next post links in a row.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function post_navigation( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		$links = array();
		foreach ( array(
			'previous' => 'prev_label',
			'next'     => 'next_label',
		) as $type => $key ) {
			$label = trim( (string) ( $props[ $key ] ?? '' ) );
			$attrs = 'previous' === $type ? array( 'type' => 'previous' ) : array();
			if ( '' !== $label ) {
				$attrs['label'] = $label;
			}
			$show_title = (bool) ( $props['title'] ?? true );
			if ( $show_title ) {
				$attrs['showTitle'] = true;
				$attrs['linkLabel'] = '' !== $label;
			}
			$links[] = $ctx->make( 'core/post-navigation-link', $attrs );
		}
		$attrs = array(
			'layout' => array(
				'type'           => 'flex',
				'justifyContent' => 'space-between',
			),
		);
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $links ) );
	}

	/**
	 * Comments: title, list, pagination, form.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function comments( Node $node, MapContext $ctx ): array {
		$comment    = array(
			$ctx->make( 'core/comment-author-name' ),
			$ctx->make( 'core/comment-date' ),
			$ctx->make( 'core/comment-content' ),
			$ctx->make( 'core/comment-reply-link' ),
			$ctx->make( 'core/comment-edit-link' ),
		);
		$pagination = array(
			$ctx->make( 'core/comments-pagination-previous' ),
			$ctx->make( 'core/comments-pagination-numbers' ),
			$ctx->make( 'core/comments-pagination-next' ),
		);
		$inner      = array(
			$ctx->make( 'core/comments-title' ),
			$ctx->make( 'core/comment-template', array(), $comment ),
			$ctx->make( 'core/comments-pagination', array(), $pagination ),
			$ctx->make( 'core/post-comments-form' ),
		);
		$attrs      = $ctx->styled( $node, 'core/comments', array() );
		return array( $ctx->make( 'core/comments', $attrs, $inner ) );
	}

	/**
	 * Search form.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function search( Node $node, MapContext $ctx ): array {
		$button      = trim( (string) ( $node->props['button_text'] ?? '' ) );
		$attrs       = array(
			'label'      => __( 'Search', 'byebyebuilder' ),
			'buttonText' => '' !== $button ? $button : __( 'Search', 'byebyebuilder' ),
		);
		$placeholder = trim( (string) ( $node->props['placeholder'] ?? '' ) );
		if ( '' !== $placeholder ) {
			$attrs['placeholder'] = $placeholder;
		}
		$attrs = $ctx->styled( $node, 'core/search', $attrs );
		return array( $ctx->make( 'core/search', $attrs ) );
	}

	/**
	 * Post, page or archive title.
	 *
	 * @param Node       $node  Node.
	 * @param MapContext $ctx   Context.
	 * @param string     $block core/post-title or core/query-title.
	 * @return array<int, Block>
	 */
	private static function title( Node $node, MapContext $ctx, string $block ): array {
		$level = (int) ( $node->props['level'] ?? 1 );
		$attrs = array( 'level' => $level );
		if ( 'core/query-title' === $block ) {
			$attrs['type'] = 'archive';
		} elseif ( ! empty( $node->props['link'] ) ) {
			$attrs['isLink'] = true;
		}
		$attrs = $ctx->styled( $node, $block, $attrs );
		return array( $ctx->make( $block, $attrs ) );
	}

	/**
	 * Single block without settings (logo, site title, content, excerpt, …).
	 *
	 * @param Node       $node  Node.
	 * @param MapContext $ctx   Context.
	 * @param string     $block Block.
	 * @return array<int, Block>
	 */
	private static function simple( Node $node, MapContext $ctx, string $block ): array {
		$attrs = match ( $block ) {
			'core/post-title'  => array( 'level' => 1 ),
			'core/query-title' => array( 'type' => 'archive' ),
			'core/search'      => array(
				'label'      => __( 'Search', 'byebyebuilder' ),
				'buttonText' => __( 'Search', 'byebyebuilder' ),
			),
			default            => array(),
		};
		$logo_width   = (int) ( $node->props['logo_width'] ?? 0 );
		$sizes_a_logo = 'core/site-logo' === $block && $logo_width > 0;
		if ( $sizes_a_logo ) {
			$attrs['width'] = $logo_width;
		}
		$attrs = $ctx->styled( $node, $block, $attrs );
		return array( $ctx->make( $block, $attrs ) );
	}
}

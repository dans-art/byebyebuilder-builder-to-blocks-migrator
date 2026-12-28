<?php
/**
 * Theme elements → core theme block structures.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Convert\BlockCss;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Theme\Menus;
use ByeByeBuilder\Types\BuilderTypes;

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
			'terms'    => self::terms( $node, $ctx ),
			'meta' => self::meta( $node, $ctx ),
			'author'   => self::author( $node, $ctx ),
			'post_nav' => self::post_navigation( $node, $ctx ),
			'comments' => self::comments( $node, $ctx ),
			'search'   => self::search( $node, $ctx ),
			'title'    => self::title( $node, $ctx, $block ),
			'related'  => self::related( $node, $ctx ),
			'widget'   => self::widget( $node, $ctx, $block ),
			'image_title' => self::image_title( $node, $ctx ),
			'omit'     => array(),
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
		$overlay = (string) ( $props['overlay'] ?? 'mobile' );
		if ( in_array( $overlay, array( 'always', 'never' ), true ) ) {
			$attrs['overlayMenu'] = $overlay;
		}
		$gap = (string) ( $props['gap'] ?? '' );
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = $gap;
		}
		$is_vertical = 'vertical' === ( $props['orientation'] ?? 'horizontal' );
		if ( $is_vertical ) {
			$attrs['layout'] = array(
				'type'        => 'flex',
				'orientation' => 'vertical',
			);
		}
		$is_spread = ! empty( $props['spread'] ) && ! $is_vertical;
		if ( $is_spread && '' === $gap ) {
			// Where the links fill the row on smaller screens they keep some space.
			$attrs['style']['spacing']['blockGap'] = '20px';
		}
		$justify = $is_spread ? 'space-between' : (string) ( $props['justify'] ?? '' );
		if ( '' !== $justify ) {
			$attrs['layout'] = array_merge(
				(array) ( $attrs['layout'] ?? array() ),
				array(
					'type'           => 'flex',
					'justifyContent' => $justify,
				)
			);
		}
		$button      = (string) ( $props['button_place'] ?? '' );
		$collapses   = 'mobile' === $overlay && ! $is_vertical;
		$is_replaced = '' !== $button && $button !== $justify && $collapses;
		if ( $is_replaced && $ctx->caps->has_feature( 'responsive_styles' ) ) {
			// Where the button that opens the menu stands on phones.
			$attrs['style']['@mobile']['layout']['justifyContent'] = $button;
		}
		$icon_color = (string) ( $props['icon_color'] ?? '' );
		if ( '' !== $icon_color ) {
			// Only the button that opens the menu shows: it has the color of the builder's icons.
			$attrs['customTextColor'] = $icon_color;
		}
		$overlay_colors = array(
			'customOverlayBackgroundColor' => (string) ( $props['overlay_bg'] ?? '' ),
			'customOverlayTextColor'       => (string) ( $props['overlay_text'] ?? '' ),
		);
		$attrs          = array_merge( $attrs, array_filter( $overlay_colors ) );
		$attrs          = $ctx->styled( $node, 'core/navigation', $attrs );
		$fills_row      = ! empty( $props['fill'] ) && ! isset( $attrs['style']['layout']['selfStretch'] );
		if ( $fills_row ) {
			$attrs['style']['layout']['selfStretch'] = 'fill';
		}
		$icon_size   = $ctx->caps->has_feature( 'block_custom_css' ) ? (string) ( $props['icon_size'] ?? '' ) : '';
		$attrs       = self::with_icon_size( $attrs, '.wp-block-navigation__responsive-container-open svg,& .wp-block-navigation__responsive-container-close svg', $icon_size );
		$has_divider = is_array( $props['divider'] ?? null ) && $ctx->caps->has_feature( 'block_custom_css' );
		if ( $has_divider ) {
			$attrs = self::with_divider( $attrs, (array) $props['divider'], $gap );
		}
		$menu   = $ctx->make( 'core/navigation', $attrs, $inner );
		$beside = self::beside_menu( (array) ( $props['beside'] ?? array() ), $icon_color, $ctx, $icon_size );
		if ( array() !== $beside ) {
			$row        = array(
				'style'  => array( 'spacing' => array( 'blockGap' => '10px' ) ),
				'layout' => array(
					'type'              => 'flex',
					'flexWrap'          => 'nowrap',
					'justifyContent'    => '' !== $justify ? $justify : 'right',
					'verticalAlignment' => 'center',
				),
			);
			$visibility = $attrs['metadata']['blockVisibility'] ?? null;
			if ( null !== $visibility ) {
				// The icons beside the menu are hidden with it.
				$row['metadata']['blockVisibility'] = $visibility;
				unset( $attrs['metadata']['blockVisibility'] );
				if ( array() === $attrs['metadata'] ) {
					unset( $attrs['metadata'] );
				}
				$menu = $ctx->make( 'core/navigation', $attrs, $inner );
			}
			$menu = $ctx->make( 'core/group', $row, array_merge( $beside, array( $menu ) ) );
		}
		$height = self::pixels( (string) ( $props['min_height'] ?? '' ) );
		if ( '' === $height || 0.0 === (float) $height ) {
			return array( $menu );
		}
		// The height of the menu bar, with the links in the middle.
		$bar = array(
			'style'  => array( 'dimensions' => array( 'minHeight' => $height ) ),
			'layout' => array(
				'type'              => 'flex',
				'orientation'       => 'vertical',
				'justifyContent'    => 'stretch',
				'verticalAlignment' => 'center',
			),
		);
		return array( $ctx->make( 'core/group', $bar, array( $menu ) ) );
	}

	/**
	 * The builder's icon size for icons a core block draws at its own fixed
	 * size (block custom CSS, decided 2026-12-27).
	 *
	 * @param array<string, mixed> $attrs    Block attributes.
	 * @param string               $selector Icon inside the block (after `& `).
	 * @param string               $size     Size ('' = unchanged).
	 * @return array<string, mixed>
	 */
	private static function with_icon_size( array $attrs, string $selector, string $size ): array {
		if ( '' === $size ) {
			return $attrs;
		}
		$rule = '& ' . $selector . '{width:' . $size . ';height:' . $size . '}';

		$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $rule );
		return $attrs;
	}

	/**
	 * A line between the links of the menu bar, in the middle of the space
	 * between them (block custom CSS; core navigation has no divider). The
	 * open mobile menu stacks its links and shows no lines.
	 *
	 * @param array<string, mixed> $attrs   Block attributes.
	 * @param array<string, mixed> $divider color, width, height, style.
	 * @param string               $gap     Space between the links ('' = the block's own).
	 * @return array<string, mixed>
	 */
	private static function with_divider( array $attrs, array $divider, string $gap ): array {
		$color  = (string) ( $divider['color'] ?? '' );
		$width  = (string) ( $divider['width'] ?? '' );
		$height = (string) ( $divider['height'] ?? '' );
		$style  = (string) ( $divider['style'] ?? '' );
		$space  = '' !== $gap ? $gap : 'var(--wp--style--block-gap,2em)';
		$width  = '' !== $width ? $width : '2px';
		$item   = '& .wp-block-navigation__container>.wp-block-navigation-item';
		$rules  = $item . '{position:relative}'
			. $item . ':not(:last-child)::after{content:"";position:absolute;top:50%;'
			. 'right:calc((' . $space . ' + ' . $width . ') / -2);'
			. 'height:' . ( '' !== $height ? $height : '35%' ) . ';transform:translateY(-50%);'
			. 'border-inline-start:' . $width . ' ' . ( '' !== $style ? $style : 'solid' ) . ' ' . ( '' !== $color ? $color : 'currentColor' ) . '}'
			. '& .is-menu-open .wp-block-navigation__container>.wp-block-navigation-item::after{content:none}';

		$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $rules );
		return $attrs;
	}

	/**
	 * Icon items that stand beside a menu button (search, cart, account), in
	 * the color of the builder's icons. Items without a block on the site are
	 * left out.
	 *
	 * @param array<int, mixed> $roles Roles in menu order.
	 * @param string            $color Icon color.
	 * @param MapContext        $ctx   Context.
	 * @param string            $size  Icon size ('' = the block's own).
	 * @return array<int, Block>
	 */
	private static function beside_menu( array $roles, string $color, MapContext $ctx, string $size = '' ): array {
		$icons    = array(
			'core/search'           => '.wp-block-search__button svg',
			'woocommerce/mini-cart' => '.wc-block-mini-cart__icon',
		);
		$registry = \WP_Block_Type_Registry::get_instance();
		$blocks   = array();
		foreach ( $roles as $role ) {
			$block = match ( (string) $role ) {
				'search'  => array(
					'core/search',
					array(
						'label'          => __( 'Search', 'byebyebuilder-builder-to-blocks-migrator' ),
						'showLabel'      => false,
						'buttonPosition' => 'button-only',
						'buttonUseIcon'  => true,
					),
				),
				'cart'    => array( 'woocommerce/mini-cart', array() ),
				'account' => array( 'woocommerce/customer-account', array( 'displayStyle' => 'icon_only' ) ),
				default   => null,
			};
			if ( null === $block || ! $registry->is_registered( $block[0] ) ) {
				continue;
			}
			$attrs = $block[1];
			if ( '' !== $color && 'core/search' === $block[0] ) {
				$attrs['style']['color'] = array(
					'text'       => $color,
					'background' => 'transparent',
				);
			}
			if ( '' !== $color && 'core/search' !== $block[0] ) {
				$attrs['style']['color']['text'] = $color;
			}
			$attrs    = isset( $icons[ $block[0] ] ) ? self::with_icon_size( $attrs, $icons[ $block[0] ], $size ) : $attrs;
			$blocks[] = $ctx->make( $block[0], $attrs );
		}
		return $blocks;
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
		$menu = Menus::find( (string) ( $props['menu'] ?? '' ) ) ?? Menus::first();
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
		$inherit  = ! empty( $props['inherit'] );
		$query    = $inherit ? self::inherited_query() : QueryArgs::from_props( (array) ( $props['query'] ?? array() ), $ctx );
		$has_card = ! empty( $props['card'] );
		$inner    = array( $has_card ? PostCards::template( $node, $ctx ) : self::post_template( $node, $ctx ) );
		$paging   = self::pagination( $props, $ctx );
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
		// The query block has no styles of its own.
		return CoreBuilders::wrapped( $node, $ctx->make( 'core/query', $attrs, $inner ), $ctx );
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
			'exclude'  => array(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Query block attribute, not a query.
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
		$gaps    = array_filter( array_map( array( self::class, 'pixels' ), array( (string) ( $props['row_gap'] ?? '' ), (string) ( $props['column_gap'] ?? '' ) ) ) );
		if ( 2 === count( $gaps ) ) {
			$attrs['style']['spacing']['blockGap'] = $gaps[0] === $gaps[1] ? $gaps[0] : array(
				'top'  => $gaps[0],
				'left' => $gaps[1],
			);
		}
		$tablet  = (int) ( $props['tablet'] ?? 0 );
		$changes = $tablet > 0 && $tablet < $columns && $ctx->caps->has_feature( 'responsive_css' );
		if ( $changes ) {
			$attrs['style']['@tablet']['css'] = sprintf( '&.wp-block-post-template { grid-template-columns: repeat(%d, minmax(0, 1fr)) !important; }', $tablet );
		}
		$phone     = (int) ( $props['phone'] ?? 1 );
		$has_lines = $phone > 1 && $columns > 1 && $ctx->caps->has_feature( 'responsive_css' );
		if ( $has_lines ) {
			$attrs['style']['@mobile']['css'] = sprintf( '&.wp-block-post-template { grid-template-columns: repeat(%d, minmax(0, 1fr)) !important; }', $phone );
		}
		return $ctx->make( 'core/post-template', $attrs, $blocks );
	}

	/**
	 * A list of terms as cards. Core's term list cannot show pictures, so each
	 * term chosen in the builder gets a card of its own.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function terms( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		$cards = array();
		foreach ( (array) ( $props['terms'] ?? array() ) as $term_id ) {
			$term   = get_term( (int) $term_id );
			$blocks = $term instanceof \WP_Term ? $ctx->document( (int) ( $props['template'] ?? 0 ), $term ) : null;
			if ( null === $blocks || array() === $blocks ) {
				continue;
			}
			$cards[] = 1 === count( $blocks ) ? $blocks[0] : $ctx->make( 'core/group', array( 'layout' => array( 'type' => 'default' ) ), $blocks );
		}
		if ( array() === $cards ) {
			$ctx->note( 'no terms to show' );
			return array();
		}
		$ctx->note( 'the terms are listed as they are now; new ones have to be added by hand' );
		$columns = max( 1, (int) ( $props['columns'] ?? 1 ) );
		$top     = self::pixels( (string) ( $props['row_gap'] ?? '' ) );
		$left    = self::pixels( (string) ( $props['column_gap'] ?? '' ) );
		$attrs   = array(
			'layout' => array(
				'type'        => 'grid',
				'columnCount' => $columns,
			),
			'style'  => array(
				'spacing' => array(
					'blockGap' => array(
						'top'  => '' !== $top ? $top : '0px',
						'left' => '' !== $left ? $left : '0px',
					),
				),
			),
		);
		$can_do  = $ctx->caps->has_feature( 'responsive_styles' );
		foreach ( $can_do ? array(
			'tablet' => (int) ( $props['tablet'] ?? $columns ),
			'mobile' => (int) ( $props['phone'] ?? 1 ),
		) : array() as $screen => $count ) {
			$attrs['style'][ '@' . $screen ]['layout']['columnCount'] = max( 1, $count );
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $cards ) );
	}

	/**
	 * A length in px ('' when it is not one).
	 *
	 * @param string $value Value.
	 */
	private static function pixels( string $value ): string {
		return 1 === preg_match( '/^\d+(\.\d+)?(px)?$/', $value ) ? (float) $value . 'px' : '';
	}

	/**
	 * A post's image with its title on top: a cover with the featured image.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function image_title( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		$title = array(
			'level' => (int) ( $props['level'] ?? 2 ),
			'style' => array( 'color' => array( 'text' => (string) ( $props['color'] ?? '' ) ) ),
		);
		if ( ! empty( $props['link'] ) ) {
			$title['isLink']                                     = true;
			$title['style']['elements']['link']['color']['text'] = $title['style']['color']['text'];
		}
		$title   = CoreBuilders::part_styles( $node, 'core/post-title', (array) ( $props['style'] ?? array() ), $title, $ctx );
		$overlay = (string) ( $props['overlay'] ?? '' );
		$attrs   = array(
			'useFeaturedImage' => true,
			// Avada shows these pictures at 80% on the overlay color.
			'dimRatio'         => '' !== $overlay ? 20 : 0,
			'isDark'           => false,
			'contentPosition'  => (string) ( $props['position'] ?? 'top left' ),
			'layout'           => array( 'type' => 'default' ),
			'style'            => array(
				'dimensions' => array( 'aspectRatio' => (string) ( $props['ratio'] ?? '4/3' ) ),
				'spacing'    => array(
					'padding' => array(
						'top'    => '2em',
						'right'  => '2em',
						'bottom' => '2em',
						'left'   => '2em',
					),
				),
			),
		);
		if ( '' !== $overlay ) {
			$attrs['customOverlayColor'] = $overlay;
		}
		return array( $ctx->make( 'core/cover', $attrs, array( $ctx->make( 'core/post-title', $title ) ) ) );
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
		$blocks     = array();
		$has_labels = ! empty( $node->props['labels'] );
		$gap        = (string) ( $node->props['item_gap'] ?? '' );
		$divider    = (string) ( $node->props['divider'] ?? '' );
		$style      = (array) ( $node->props['item_style'] ?? array() );
		foreach ( array_values( (array) ( $node->props['items'] ?? array() ) ) as $index => $item ) {
			$label    = $has_labels ? self::meta_label( (string) $item ) : (string) ( $node->props['prefixes'][ $index ] ?? '' );
			$block    = self::meta_item( (string) $item, $ctx, $label, (string) ( $node->props['date_format'] ?? '' ) );
			$has_line = '' !== $divider && array() !== $blocks;
			$own      = $has_line ? $style + array(
				'border.left.width'    => '1px',
				'border.left.style'    => 'solid',
				'border.left.color'    => $divider,
				'spacing.padding.left' => 'calc(' . $gap . ' / 2)',
			) : $style;
			if ( null !== $block && array() !== $own ) {
				$block = $ctx->make( $block->name, CoreBuilders::part_styles( $node, $block->name, $own, $block->input, $ctx ), $block->inner_blocks );
			}
			$is_terms = null !== $block && 'core/post-terms' === $block->name;
			if ( $is_terms && ! empty( $node->props['term_lines'] ) ) {
				$block = self::term_lines( $block, $ctx );
			}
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
		if ( ! empty( $node->props['stacked'] ) ) {
			$attrs['layout'] = array(
				'type'        => 'flex',
				'orientation' => 'vertical',
			);
		}
		if ( $has_labels || ! empty( $node->props['item_style'] ) ) {
			$attrs['style']['spacing']['blockGap'] = '10px';
		}
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = '' !== $divider ? 'calc(' . $gap . ' / 2)' : $gap;
		}
		$justify = (string) ( $node->props['justify'] ?? '' );
		if ( '' !== $justify ) {
			$attrs['layout']['justifyContent'] = $justify;
		}
		$attrs = CoreBuilders::with_link_color( $node, $ctx->styled( $node, 'core/group', $attrs ) );
		return array( $ctx->make( 'core/group', $attrs, $blocks ) );
	}

	/**
	 * Terms one per line below their label, not in a row with commas. Needs
	 * block custom CSS; older sites keep the row.
	 *
	 * @param Block      $block core/post-terms.
	 * @param MapContext $ctx   Context.
	 */
	private static function term_lines( Block $block, MapContext $ctx ): Block {
		if ( ! $ctx->caps->has_feature( 'block_custom_css' ) ) {
			return $block;
		}
		$attrs = $block->input;
		$lines = '& a{display:block}& .wp-block-post-terms__prefix{display:block}& .wp-block-post-terms__separator{display:none}';

		$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $lines );
		return $ctx->make( $block->name, $attrs, $block->inner_blocks );
	}

	/**
	 * Words in front of a post detail.
	 *
	 * @param string $item Item key.
	 */
	private static function meta_label( string $item ): string {
		$taxonomy = str_starts_with( $item, 'terms:' ) ? get_taxonomy( substr( $item, strlen( 'terms:' ) ) ) : false;
		if ( false !== $taxonomy ) {
			return $taxonomy->label . ': ';
		}
		return match ( $item ) {
			'author'   => __( 'By', 'byebyebuilder-builder-to-blocks-migrator' ),
			'date'     => __( 'Published On:', 'byebyebuilder-builder-to-blocks-migrator' ),
			'modified' => __( 'Last Updated:', 'byebyebuilder-builder-to-blocks-migrator' ),
			default    => '',
		};
	}

	/**
	 * A post detail with words in front, for blocks without a prefix setting.
	 *
	 * @param Block      $block Post detail.
	 * @param string     $label Words in front ('' = none).
	 * @param MapContext $ctx   Context.
	 */
	private static function labelled_item( Block $block, string $label, MapContext $ctx ): Block {
		if ( '' === $label ) {
			return $block;
		}
		$attrs = array(
			'style'  => array( 'spacing' => array( 'blockGap' => '0.3em' ) ),
			'layout' => array(
				'type'     => 'flex',
				'flexWrap' => 'nowrap',
			),
		);
		return $ctx->make( 'core/group', $attrs, array( $ctx->make( 'core/paragraph', array( 'content' => esc_html( $label ) ) ), $block ) );
	}

	/**
	 * One meta item, or null (dropped and reported).
	 *
	 * @param string     $item Item: author, date, modified, time, read_time or terms:{taxonomy}.
	 * @param MapContext $ctx  Context.
	 * @param string     $label Words in front ('' = none).
	 * @param string     $format Date format ('' = the site's).
	 */
	public static function meta_item( string $item, MapContext $ctx, string $label = '', string $format = '' ): ?Block {
		$date     = '' !== $format ? array( 'format' => $format ) : array();
		$taxonomy = str_starts_with( $item, 'terms:' ) ? substr( $item, strlen( 'terms:' ) ) : '';
		if ( '' !== $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				$ctx->drop( 'meta ' . $item );
				return null;
			}
			$attrs = array( 'term' => $taxonomy );
			return $ctx->make( 'core/post-terms', '' !== $label ? $attrs + array( 'prefix' => $label ) : $attrs );
		}
		switch ( $item ) {
			case 'author':
				return self::labelled_item( $ctx->make( 'core/post-author-name' ), $label, $ctx );
			case 'date':
				return self::labelled_item( $ctx->make( 'core/post-date', $date ), $label, $ctx );
			case 'comments':
				return $ctx->can_make( 'core/post-comments-link' ) ? $ctx->make( 'core/post-comments-link' ) : null;
			case 'time':
				return $ctx->make( 'core/post-date', array( 'format' => (string) get_option( 'time_format', 'H:i' ) ) );
			case 'read_time':
				return self::reading_time( $ctx );
			case 'modified':
				return self::labelled_item( $ctx->make( 'core/post-date', self::modified_attrs( $ctx ) + $date ), $label, $ctx );
			default:
				$ctx->drop( 'meta ' . $item );
				return null;
		}
	}

	/**
	 * Reading time (core/post-time-to-read, WordPress 6.5+), or null (dropped).
	 *
	 * @param MapContext $ctx Context.
	 */
	private static function reading_time( MapContext $ctx ): ?Block {
		if ( ! $ctx->can_make( 'core/post-time-to-read' ) ) {
			$ctx->drop( 'meta read_time' );
			return null;
		}
		return $ctx->make( 'core/post-time-to-read' );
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
			$arrow = (string) ( $props['arrow'] ?? '' );
			if ( '' !== $arrow ) {
				$attrs['arrow'] = $arrow;
			}
			$attrs   = CoreBuilders::part_styles( $node, 'core/post-navigation-link', (array) ( $props['item_style'] ?? array() ), $attrs, $ctx );
			$links[] = $ctx->make( 'core/post-navigation-link', PostCards::with_link_color( $attrs ) );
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
		$row     = static fn( string $gap, string $wrap ): array => array(
			'style'  => array( 'spacing' => array( 'blockGap' => $gap ) ),
			'layout' => array(
				'type'              => 'flex',
				'flexWrap'          => $wrap,
				'verticalAlignment' => 'nowrap' === $wrap ? 'top' : 'center',
			),
		);
		$flow    = array(
			'style'  => array(
				'layout'  => array(
					'selfStretch' => 'fill',
					'flexSize'    => null,
				),
				'spacing' => array( 'blockGap' => '5px' ),
			),
			'layout' => array( 'type' => 'default' ),
		);
		$small   = array( 'style' => array( 'typography' => array( 'fontSize' => '12px' ) ) );
		$details = array(
			$ctx->make( 'core/comment-author-name', $small ),
			$ctx->make( 'core/comment-date', $small ),
			$ctx->make( 'core/comment-edit-link', $small ),
			$ctx->make( 'core/comment-reply-link', $small ),
		);
		$text    = $ctx->make( 'core/group', $flow, array( $ctx->make( 'core/group', $row( '10px', 'wrap' ), $details ), $ctx->make( 'core/comment-content' ) ) );
		$avatar  = $ctx->make( 'core/avatar', array( 'size' => 54 ) );
		$comment = array( $ctx->make( 'core/group', $row( '20px', 'nowrap' ), array( $avatar, $text ) ) );
		$level   = (int) ( $node->props['level'] ?? 0 );
		$heading = $level > 0 ? array(
			'level'         => $level,
			'showPostTitle' => false,
		) : array();
		$size    = (string) ( $node->props['size'] ?? '' );
		if ( '' !== $size ) {
			$heading = CoreBuilders::part_styles( $node, 'core/comments-title', array( 'typography.fontSize' => $size ), $heading, $ctx );
		}
		$pagination = array(
			$ctx->make( 'core/comments-pagination-previous' ),
			$ctx->make( 'core/comments-pagination-numbers' ),
			$ctx->make( 'core/comments-pagination-next' ),
		);
		$inner      = array(
			$ctx->make( 'core/comments-title', $heading ),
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
			'label'      => __( 'Search', 'byebyebuilder-builder-to-blocks-migrator' ),
			'buttonText' => '' !== $button ? $button : __( 'Search', 'byebyebuilder-builder-to-blocks-migrator' ),
		);
		$placeholder = trim( (string) ( $node->props['placeholder'] ?? '' ) );
		if ( '' !== $placeholder ) {
			$attrs['placeholder'] = $placeholder;
		}
		if ( ! empty( $node->props['icon_button'] ) ) {
			$attrs['showLabel']      = false;
			$attrs['buttonPosition'] = 'button-inside';
			$attrs['buttonUseIcon']  = true;
			$attrs['style']          = array( 'border' => array( 'radius' => '0px' ) );
		}
		if ( ! empty( $node->props['no_label'] ) ) {
			$attrs['showLabel'] = false;
		}
		if ( ! empty( $node->props['icon_only'] ) ) {
			// A click on the icon opens the field.
			$attrs['buttonPosition'] = 'button-only';
			$attrs['buttonUseIcon']  = true;
			$attrs['style']          = array( 'border' => array( 'width' => '0px' ) );
		}
		$attrs = CoreBuilders::part_styles( $node, 'core/search', (array) ( $node->props['icon_style'] ?? array() ), $attrs, $ctx );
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
		$attrs = CoreBuilders::with_link_color( $node, $ctx->styled( $node, $block, $attrs ) );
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
		$lacks_logo = 'core/site-logo' === $block && ! has_custom_logo();
		if ( $lacks_logo ) {
			$ctx->note( 'the site has no logo yet: its title is shown' );
			$title = array(
				'level' => 0,
				// The color of the texts around it, not the theme's color for links.
				'style' => array( 'elements' => array( 'link' => array( 'color' => array( 'text' => 'inherit' ) ) ) ),
			);
			$title = $ctx->styled( $node, 'core/site-title', $title );
			return array( $ctx->make( 'core/site-title', $title ) );
		}
		$attrs = match ( $block ) {
			'core/post-title'  => array( 'level' => 1 ),
			'core/query-title' => array( 'type' => 'archive' ),
			'core/search'      => array(
				'label'      => __( 'Search', 'byebyebuilder-builder-to-blocks-migrator' ),
				'buttonText' => __( 'Search', 'byebyebuilder-builder-to-blocks-migrator' ),
			),
			default            => array(),
		};
		$attrs = array_merge( $attrs, (array) ( $node->props['attrs'] ?? array() ) );
		$attrs = ! empty( $attrs['modified'] ) ? self::modified_attrs( $ctx ) + $attrs : $attrs;
		unset( $attrs['modified'] );
		$is_natural = ! empty( $attrs['natural'] ) && $ctx->caps->has_feature( 'block_custom_css' );
		unset( $attrs['natural'] );
		if ( $is_natural ) {
			// Core stretches featured images to the full width.
			$attrs['style']['css'] = '& { text-align: center; } & img { width: auto; }';
		}
		$logo_width   = (int) ( $node->props['logo_width'] ?? 0 );
		$sizes_a_logo = 'core/site-logo' === $block && $logo_width > 0;
		if ( $sizes_a_logo ) {
			$attrs['width'] = $logo_width;
		}
		$attrs = $ctx->styled( $node, $block, $attrs );
		return array( $ctx->make( $block, $attrs ) );
	}

	/**
	 * Related posts: core cannot look for related posts, so the list shows
	 * the latest other posts (or portfolio items).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function related( Node $node, MapContext $ctx ): array {
		$props   = $node->props;
		$columns = max( 1, min( 6, (int) ( $props['columns'] ?? 3 ) ) );
		$query   = QueryArgs::from_props(
			array(
				'post_type'    => (string) ( $props['type'] ?? 'post' ),
				'number_posts' => $columns,
			),
			$ctx
		);
		if ( $ctx->caps->wp_at_least( '7.1' ) ) {
			$query['excludeCurrent'] = true;
		}
		$ctx->note( 'related posts show the latest other posts' );
		$image = array( 'isLink' => true );
		if ( ! empty( $props['crop'] ) ) {
			$image['aspectRatio'] = '4/3';
		}
		$two_up = $columns > 1 && $ctx->caps->has_feature( 'responsive_styles' );
		$phone  = $two_up ? array( '@mobile' => array( 'css' => '&.wp-block-post-template { grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }' ) ) : array();
		$item   = array( $ctx->make( 'core/post-featured-image', $image ) );
		if ( ! empty( $props['below'] ) ) {
			$item[] = $ctx->make(
				'core/post-title',
				array(
					'isLink' => true,
					'level'  => 4,
					'style'  => array( 'spacing' => array( 'margin' => array( 'top' => '12px' ) ) ),
				)
			);
			$format = (string) ( $props['date_format'] ?? '' );
			$item[] = $ctx->make( 'core/post-date', ( '' !== $format ? array( 'format' => $format ) : array() ) + array( 'style' => array( 'typography' => array( 'fontSize' => '12px' ) ) ) );
		}
		$template = $ctx->make(
			'core/post-template',
			array(
				'style'  => array( 'spacing' => array( 'blockGap' => (string) ( $props['gap'] ?? '' ) ) ) + $phone,
				'layout' => array(
					'type'        => 'grid',
					'columnCount' => $columns,
				),
			),
			$item
		);
		$blocks   = array();
		$title    = (string) ( $props['title'] ?? '' );
		if ( '' !== $title ) {
			$blocks[] = $ctx->make(
				'core/heading',
				array(
					'content' => esc_html( $title ),
					'level'   => (int) ( $props['level'] ?? 3 ),
					'style'   => array( 'spacing' => array( 'margin' => array( 'bottom' => '10px' ) ) ),
				)
			);
		}
		$blocks[] = $ctx->make(
			'core/query',
			array(
				'queryId' => $ctx->next_query_id(),
				'query'   => $query,
			),
			array( $template )
		);
		$attrs    = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) );
		return array( $ctx->make( 'core/group', $attrs, $blocks ) );
	}

	/**
	 * A widget: its title and the core block that shows the same list.
	 *
	 * @param Node       $node  Node.
	 * @param MapContext $ctx   Context.
	 * @param string     $block Core block.
	 * @return array<int, Block>
	 */
	private static function widget( Node $node, MapContext $ctx, string $block ): array {
		$props = $node->props;
		$note  = (string) ( $props['note'] ?? '' );
		if ( '' !== $note ) {
			$ctx->note( $note );
		}
		// The latest posts block cannot leave out the portfolio items that are posts now.
		$is_titles = 'core/latest-posts' === $block && array() !== BuilderTypes::parent_terms() && empty( $props['attrs']['displayFeaturedImage'] );
		$list      = match ( true ) {
			$is_titles              => self::titles( (array) ( $props['attrs'] ?? array() ), $ctx ),
			'core/query' === $block => self::thumbnails( (string) ( $props['type'] ?? 'post' ), (int) ( $props['number'] ?? 6 ), $ctx ),
			default                 => $ctx->make( $block, (array) ( $props['attrs'] ?? array() ) ),
		};
		$inner = array( $list );
		$title = (string) ( $props['title'] ?? '' );
		if ( '' !== $title ) {
			$heading = $ctx->make(
				'core/heading',
				array(
					'content' => esc_html( $title ),
					'level'   => 4,
					'style'   => array( 'spacing' => array( 'margin' => array( 'bottom' => '20px' ) ) ),
				)
			);
			$inner   = array( $heading, $list );
		}
		$attrs = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) );
		return array( $ctx->make( 'core/group', $attrs, $inner ) );
	}

	/**
	 * The titles of the latest posts.
	 *
	 * @param array<string, mixed> $settings Settings of the latest posts block.
	 * @param MapContext           $ctx      Context.
	 */
	private static function titles( array $settings, MapContext $ctx ): Block {
		$query = QueryArgs::from_props(
			array(
				'post_type'    => 'post',
				'number_posts' => (int) ( $settings['postsToShow'] ?? 5 ),
			),
			$ctx
		);
		$item  = array(
			$ctx->make(
				'core/post-title',
				array(
					'level'  => 0,
					'isLink' => true,
				)
			),
		);
		if ( ! empty( $settings['displayPostDate'] ) ) {
			$item[] = $ctx->make( 'core/post-date' );
		}
		$list = array(
			'style'  => array( 'spacing' => array( 'blockGap' => '10px' ) ),
			'layout' => array( 'type' => 'default' ),
		);
		return $ctx->make(
			'core/query',
			array(
				'queryId' => $ctx->next_query_id(),
				'query'   => $query,
			),
			array( $ctx->make( 'core/post-template', $list, $item ) )
		);
	}

	/**
	 * A grid of small linked featured images.
	 *
	 * @param string     $type   Post type.
	 * @param int        $number Number of posts.
	 * @param MapContext $ctx    Context.
	 */
	private static function thumbnails( string $type, int $number, MapContext $ctx ): Block {
		$query    = QueryArgs::from_props(
			array(
				'post_type'    => $type,
				'number_posts' => $number,
			),
			$ctx
		);
		$image    = $ctx->make(
			'core/post-featured-image',
			array(
				'isLink'      => true,
				'aspectRatio' => '4/3',
				'sizeSlug'    => 'thumbnail',
			)
		);
		$template = $ctx->make(
			'core/post-template',
			array(
				'style'  => array( 'spacing' => array( 'blockGap' => '6px' ) ),
				// Small pictures on every screen: as many in a row as fit.
				'layout' => array(
					'type'               => 'grid',
					'minimumColumnWidth' => '60px',
				),
			),
			array( $image )
		);
		return $ctx->make(
			'core/query',
			array(
				'queryId' => $ctx->next_query_id(),
				'query'   => $query,
			),
			array( $template )
		);
	}
}

<?php
/**
 * Block builders for every IR type (§6 element mapping table).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Convert\Media;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;

defined( 'ABSPATH' ) || exit;

/**
 * The map() side of the core mappers. Each builder reads the node's props (the
 * adapter contract) and returns blocks; CoreMappers holds the matching plan().
 */
final class CoreBuilders {

	/**
	 * Style properties that render on text (moved onto the text blocks themselves).
	 */
	private const TEXT_STYLES = array( 'color.text', 'typography' );

	/**
	 * Tag names core/group accepts.
	 */
	private const GROUP_TAGS = array( 'div', 'header', 'main', 'section', 'article', 'aside', 'footer' );

	/**
	 * Flex justify (CSS) → core layout justifyContent.
	 */
	private const JUSTIFY = array(
		'flex-start'    => 'left',
		'start'         => 'left',
		'left'          => 'left',
		'center'        => 'center',
		'flex-end'      => 'right',
		'end'           => 'right',
		'right'         => 'right',
		'space-between' => 'space-between',
	);

	/**
	 * Flex align-items (CSS) → core layout verticalAlignment.
	 */
	private const ALIGN_ITEMS = array(
		'flex-start' => 'top',
		'start'      => 'top',
		'top'        => 'top',
		'center'     => 'center',
		'flex-end'   => 'bottom',
		'end'        => 'bottom',
		'bottom'     => 'bottom',
		'stretch'    => 'stretch',
	);

	/**
	 * Alert background per kind, used when the element sets no background itself.
	 */
	private const ALERT_COLORS = array(
		'error'   => '#fdecea',
		'danger'  => '#fdecea',
		'success' => '#e8f5e9',
		'warning' => '#fff8e1',
		'notice'  => '#fff8e1',
		'info'    => '#e8f4fd',
		'general' => '#f5f5f5',
	);

	/**
	 * Container → core/group (constrained, flex, grid) or core/columns for a row of containers.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function container( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		if ( self::is_container_row( $node ) ) {
			return self::container_row( $node, $ctx );
		}
		$is_top_level = ! str_contains( $node->path, '/' );
		$is_plain     = self::is_plain( $node );
		$is_flow      = 'legacy' === ( $props['layout'] ?? 'legacy' );
		$has_label    = '' !== (string) ( $props['label'] ?? '' );
		$can_unwrap   = ! $is_top_level && $is_plain && $is_flow && ! $has_label;
		if ( $can_unwrap ) {
			$ctx->note( 'unstyled wrapper removed' );
			return $ctx->children( $node );
		}
		$attrs = array( 'layout' => self::container_layout( $node, $is_top_level ) );
		if ( $is_top_level ) {
			$attrs['align'] = 'full';
		}
		$tag = strtolower( (string) ( $props['tag'] ?? 'div' ) );
		if ( 'div' !== $tag && in_array( $tag, self::GROUP_TAGS, true ) ) {
			$attrs['tagName'] = $tag;
		}
		if ( $has_label ) {
			$attrs['metadata'] = array( 'name' => (string) $props['label'] );
		}
		$gap = (string) ( $props['gap'] ?? '' );
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = $gap;
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $ctx->children( $node ) ) );
	}

	/**
	 * Layout of a container group. Top-level boxed containers keep a full-width
	 * background with content at the theme's wide size, like builder sections.
	 *
	 * @param Node $node         Node.
	 * @param bool $is_top_level Top-level container.
	 * @return array<string, mixed>
	 */
	private static function container_layout( Node $node, bool $is_top_level ): array {
		$props  = $node->props;
		$layout = (string) ( $props['layout'] ?? 'legacy' );
		if ( 'grid' === $layout ) {
			$columns = (int) ( $props['columns'] ?? 0 );
			return array_filter(
				array(
					'type'        => 'grid',
					'columnCount' => $columns > 0 ? $columns : null,
				)
			);
		}
		if ( 'flex' === $layout ) {
			return self::flex_layout( $props );
		}
		if ( ! $is_top_level ) {
			return array( 'type' => 'default' );
		}
		$is_full = ! empty( $props['full_width'] );
		if ( $is_full ) {
			return array( 'type' => 'default' );
		}
		return array(
			'type'        => 'constrained',
			'contentSize' => 'var(--wp--style--global--wide-size)',
		);
	}

	/**
	 * Flex layout from direction, justify, align and wrap.
	 *
	 * @param array<string, mixed> $props Container props.
	 * @return array<string, mixed>
	 */
	private static function flex_layout( array $props ): array {
		$direction   = (string) ( $props['direction'] ?? '' );
		$is_vertical = in_array( $direction, array( 'column', 'column-reverse' ), true );
		$justify     = self::JUSTIFY[ (string) ( $props['justify'] ?? '' ) ] ?? null;
		$align       = self::ALIGN_ITEMS[ (string) ( $props['align'] ?? '' ) ] ?? null;
		$layout      = array( 'type' => 'flex' );
		if ( $is_vertical ) {
			$layout['orientation']       = 'vertical';
			$layout['justifyContent']    = self::JUSTIFY[ (string) ( $props['align'] ?? '' ) ] ?? null;
			$layout['verticalAlignment'] = self::ALIGN_ITEMS[ (string) ( $props['justify'] ?? '' ) ] ?? null;
			return array_filter( $layout );
		}
		$wraps                       = 'wrap' === ( $props['wrap'] ?? '' );
		$layout['flexWrap']          = $wraps ? 'wrap' : 'nowrap';
		$layout['justifyContent']    = $justify;
		$layout['verticalAlignment'] = $align;
		return array_filter( $layout );
	}

	/**
	 * A flex row whose children are all containers: shown as columns.
	 *
	 * @param Node $node Node.
	 */
	private static function is_container_row( Node $node ): bool {
		$is_flex     = 'flex' === ( $node->props['layout'] ?? '' );
		$is_row      = in_array( (string) ( $node->props['direction'] ?? '' ), array( 'row', 'row-reverse' ), true );
		$has_several = count( $node->children ) >= 2;
		$all_boxes   = array() === array_filter( $node->children, static fn( Node $child ): bool => 'container' !== $child->type );
		return $is_flex && $is_row && $has_several && $all_boxes;
	}

	/**
	 * Row of containers → group (styles) > columns > column per child container.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function container_row( Node $node, MapContext $ctx ): array {
		$columns = array();
		foreach ( $node->children as $child ) {
			$columns[] = new Node(
				'column',
				$child->source,
				array(
					'width'  => (string) ( $child->props['width'] ?? '' ),
					'valign' => self::ALIGN_ITEMS[ (string) ( $node->props['align'] ?? '' ) ] ?? '',
				) + array_intersect_key( $child->props, array_flip( array( 'className', 'anchor' ) ) ),
				$child->styles,
				$child->visibility,
				$child->children,
				$child->raw,
				$child->path
			);
		}
		$row = new Node( 'columns', new SourceInfo( $node->source->builder, $node->source->element, $node->source->id . '-row', $node->source->version ), array(), children: $columns, path: $node->path . '/row' );
		$ctx->note( 'row of containers shown as columns' );
		$is_top_level = ! str_contains( $node->path, '/' );
		$attrs        = array( 'layout' => array( 'type' => $is_top_level ? 'constrained' : 'default' ) );
		if ( $is_top_level ) {
			$attrs['align']                 = 'full';
			$attrs['layout']['contentSize'] = 'var(--wp--style--global--wide-size)';
		}
		if ( self::is_plain( $node ) && ! $is_top_level ) {
			return $ctx->convert( $row );
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $ctx->convert( $row ) ) );
	}

	/**
	 * Columns → core/columns; rows wider than 100% are split, a lone full-width column is unwrapped.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function columns( Node $node, MapContext $ctx ): array {
		$rows   = self::column_rows( $node->children );
		$blocks = array();
		foreach ( $rows as $row ) {
			$blocks = array_merge( $blocks, self::column_row( $row, $ctx ) );
		}
		if ( count( $rows ) > 1 ) {
			$ctx->note( 'columns wider than 100% split into rows' );
		}
		$has_styles = ! self::is_plain( $node );
		if ( ! $has_styles ) {
			return $blocks;
		}
		$attrs = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) );
		return array( $ctx->make( 'core/group', $attrs, $blocks ) );
	}

	/**
	 * Splits columns into rows of at most 100% width (greedy).
	 *
	 * @param array<int, Node> $children Column nodes.
	 * @return array<int, array<int, Node>>
	 */
	private static function column_rows( array $children ): array {
		$rows  = array();
		$row   = array();
		$total = 0.0;
		foreach ( $children as $child ) {
			$width      = self::percent( (string) ( $child->props['width'] ?? '' ) );
			$overflows  = $width > 0 && $total + $width > 100.5;
			$has_column = array() !== $row;
			if ( $overflows && $has_column ) {
				$rows[] = $row;
				$row    = array();
				$total  = 0.0;
			}
			$row[]  = $child;
			$total += $width;
		}
		if ( array() !== $row ) {
			$rows[] = $row;
		}
		return $rows;
	}

	/**
	 * One row of columns.
	 *
	 * @param array<int, Node> $row Column nodes.
	 * @param MapContext       $ctx Context.
	 * @return array<int, Block>
	 */
	private static function column_row( array $row, MapContext $ctx ): array {
		$first         = $row[0];
		$is_single     = 1 === count( $row );
		$width         = self::percent( (string) ( $first->props['width'] ?? '' ) );
		$is_full_width = 0.0 === $width || $width >= 99.5;
		$is_column     = 'column' === $first->type;
		if ( $is_single && $is_full_width && $is_column ) {
			return $ctx->convert( self::column_as_container( $first ) );
		}
		$columns = array();
		foreach ( $row as $child ) {
			$columns = array_merge( $columns, self::as_column( $child, $ctx ) );
		}
		if ( array() === $columns ) {
			return array();
		}
		return array( $ctx->make( 'core/columns', array(), $columns ) );
	}

	/**
	 * Converts a row member; anything that is not a column is wrapped in one.
	 *
	 * @param Node       $child Child node.
	 * @param MapContext $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function as_column( Node $child, MapContext $ctx ): array {
		if ( 'column' === $child->type ) {
			return $ctx->convert( $child );
		}
		$inner = $ctx->convert( $child );
		if ( array() === $inner ) {
			return array();
		}
		return array( $ctx->make( 'core/column', array(), $inner ) );
	}

	/**
	 * A lone full-width column, converted as a plain container.
	 *
	 * @param Node $column Column node.
	 */
	private static function column_as_container( Node $column ): Node {
		return new Node(
			'container',
			$column->source,
			array( 'layout' => 'legacy' ) + array_intersect_key( $column->props, array_flip( array( 'className', 'anchor' ) ) ),
			$column->styles,
			$column->visibility,
			$column->children,
			$column->raw,
			$column->path
		);
	}

	/**
	 * Column → core/column (width, vertical alignment).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function column( Node $node, MapContext $ctx ): array {
		$attrs  = array();
		$width  = self::percent( (string) ( $node->props['width'] ?? '' ) );
		$valign = (string) ( $node->props['valign'] ?? '' );
		if ( $width > 0 && $width < 99.5 ) {
			$attrs['width'] = round( $width, 2 ) . '%';
		}
		if ( in_array( $valign, array( 'top', 'center', 'bottom', 'stretch' ), true ) ) {
			$attrs['verticalAlignment'] = $valign;
		}
		$attrs = $ctx->styled( $node, 'core/column', $attrs );
		return array( $ctx->make( 'core/column', $attrs, $ctx->children( $node ) ) );
	}

	/**
	 * Heading → core/heading (level, link).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function heading( Node $node, MapContext $ctx ): array {
		$content = $ctx->rich( (string) ( $node->props['text'] ?? '' ) );
		if ( '' === $content ) {
			$ctx->note( 'empty heading left out' );
			return array();
		}
		$content = self::linked( $content, (string) ( $node->props['link'] ?? '' ), (string) ( $node->props['target'] ?? '' ) );
		$attrs   = array(
			'content' => $content,
			'level'   => max( 1, min( 6, (int) ( $node->props['level'] ?? 2 ) ) ),
		);
		$attrs   = $ctx->styled( $node, 'core/heading', $attrs );
		return array( $ctx->make( 'core/heading', $attrs ) );
	}

	/**
	 * Text → HtmlToBlocks output. Text styles go onto a lone text block; anything
	 * more (boxes, backgrounds, several blocks) goes onto a wrapper group.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function text( Node $node, MapContext $ctx ): array {
		$blocks = $ctx->html( (string) ( $node->props['html'] ?? '' ) );
		if ( array() === $blocks ) {
			return array();
		}
		if ( self::is_plain( $node ) ) {
			return $blocks;
		}
		$is_single      = 1 === count( $blocks );
		$has_box_styles = self::has_box_styles( $node );
		$restyles       = in_array( $blocks[0]->name, array( 'core/paragraph', 'core/heading', 'core/list', 'core/quote', 'core/table' ), true );
		if ( $is_single && $restyles && ! $has_box_styles ) {
			return array( self::restyle( $blocks[0], $node, $ctx ) );
		}
		$attrs = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) );
		return array( $ctx->make( 'core/group', $attrs, $blocks ) );
	}

	/**
	 * Image → core/image.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function image( Node $node, MapContext $ctx ): array {
		$attrs = Media::image_attrs( $node->props );
		if ( '' === (string) ( $attrs['url'] ?? '' ) ) {
			return $ctx->fallback( $node, 'image has no URL' );
		}
		if ( empty( $attrs['id'] ) ) {
			$ctx->note( 'image is not in the media library' );
		}
		$attrs = $ctx->styled( $node, 'core/image', $attrs );
		return array( $ctx->make( 'core/image', $attrs ) );
	}

	/**
	 * Button → core/buttons + core/button.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function button( Node $node, MapContext $ctx ): array {
		$text = $ctx->rich( (string) ( $node->props['text'] ?? '' ) );
		if ( '' === $text ) {
			$ctx->note( 'button without text left out' );
			return array();
		}
		$attrs = array( 'text' => $text );
		$url   = trim( (string) ( $node->props['url'] ?? '' ) );
		if ( '' !== $url ) {
			$attrs['url'] = $url;
		}
		$new_tab = '_blank' === ( $node->props['target'] ?? '' );
		if ( $new_tab ) {
			$attrs['linkTarget'] = '_blank';
			$attrs['rel']        = 'noreferrer noopener';
		}
		$attrs   = $ctx->styled( $node, 'core/button', $attrs, array( 'skip' => array( 'typography.textAlign', 'spacing.margin' ) ) );
		$wrapper = array();
		$justify = self::JUSTIFY[ (string) ( $node->props['align'] ?? '' ) ] ?? null;
		if ( null !== $justify ) {
			$wrapper['layout'] = array(
				'type'           => 'flex',
				'justifyContent' => $justify,
			);
		}
		$wrapper = $ctx->styled(
			$node,
			'core/buttons',
			$wrapper,
			array(
				'only'       => array( 'spacing.margin' ),
				'user'       => false,
				'visibility' => false,
				'css'        => false,
				'effects'    => false,
			)
		);
		return array( $ctx->make( 'core/buttons', $wrapper, array( $ctx->make( 'core/button', $attrs ) ) ) );
	}

	/**
	 * List → core/list (icons dropped).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function list( Node $node, MapContext $ctx ): array {
		$items = array();
		foreach ( (array) ( $node->props['items'] ?? array() ) as $html ) {
			$content = $ctx->rich( (string) $html );
			if ( '' !== $content ) {
				$items[] = $ctx->make( 'core/list-item', array( 'content' => $content ) );
			}
		}
		if ( array() === $items ) {
			return array();
		}
		$attrs = $ctx->styled( $node, 'core/list', array() );
		return array( $ctx->make( 'core/list', $attrs, $items ) );
	}

	/**
	 * Divider → core/separator (wide style; line color kept).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function divider( Node $node, MapContext $ctx ): array {
		$attrs = array_merge( array( 'className' => 'is-style-wide' ), $ctx->color_attrs( (string) ( $node->props['color'] ?? '' ), 'background' ) );
		$attrs = $ctx->styled( $node, 'core/separator', $attrs );
		return array( $ctx->make( 'core/separator', $attrs ) );
	}

	/**
	 * Spacer → core/spacer.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function spacer( Node $node, MapContext $ctx ): array {
		$height = trim( (string) ( $node->props['height'] ?? '' ) );
		$height = is_numeric( $height ) ? $height . 'px' : $height;
		$attrs  = $ctx->styled( $node, 'core/spacer', array( 'height' => '' !== $height ? $height : '50px' ) );
		return array( $ctx->make( 'core/spacer', $attrs ) );
	}

	/**
	 * Video → core/embed (YouTube, Vimeo) or core/video (self-hosted).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function video( Node $node, MapContext $ctx ): array {
		$host = (string) ( $node->props['host'] ?? '' );
		$url  = trim( (string) ( $node->props['url'] ?? '' ) );
		if ( '' === $url ) {
			return $ctx->fallback( $node, 'video has no URL' );
		}
		if ( 'self' === $host ) {
			$id    = attachment_url_to_postid( $url );
			$attrs = array_filter(
				array(
					'id'  => $id > 0 ? $id : null,
					'src' => $url,
				)
			);
			$attrs = $ctx->styled( $node, 'core/video', $attrs );
			return array( $ctx->make( 'core/video', $attrs ) );
		}
		$attrs = array(
			'url'              => $url,
			'type'             => 'video',
			'providerNameSlug' => $host,
			'responsive'       => true,
			'className'        => 'wp-embed-aspect-16-9 wp-has-aspect-ratio',
		);
		$attrs = $ctx->styled( $node, 'core/embed', $attrs );
		return array( $ctx->make( 'core/embed', $attrs ) );
	}

	/**
	 * Gallery → core/gallery + core/image.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function gallery( Node $node, MapContext $ctx ): array {
		$link_to = 'media' === ( $node->props['link'] ?? '' ) ? 'media' : 'none';
		$images  = array();
		foreach ( (array) ( $node->props['images'] ?? array() ) as $image ) {
			$image['link'] = (string) ( $image['link'] ?? ( 'media' === $link_to ? 'media' : '' ) );
			$attrs         = Media::image_attrs( (array) $image );
			if ( '' !== (string) ( $attrs['url'] ?? '' ) ) {
				$images[] = $ctx->make( 'core/image', $attrs );
			}
		}
		if ( array() === $images ) {
			return $ctx->fallback( $node, 'gallery has no images' );
		}
		$attrs   = array( 'linkTo' => $link_to );
		$columns = (int) ( $node->props['columns'] ?? 0 );
		if ( $columns > 0 ) {
			$attrs['columns'] = min( 8, $columns );
		}
		$attrs = $ctx->styled( $node, 'core/gallery', $attrs );
		return array( $ctx->make( 'core/gallery', $attrs, $images ) );
	}

	/**
	 * Tabs → core/tabs (7.1), core/accordion (6.9), else core/details.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function tabs( Node $node, MapContext $ctx ): array {
		$items = self::panel_items( $node, $ctx );
		if ( array() === $items ) {
			return array();
		}
		if ( ! $ctx->can_make( 'core/tabs' ) ) {
			return self::accordion_blocks( $node, $items, $ctx );
		}
		$tabs   = array();
		$panels = array();
		foreach ( $items as $item ) {
			$tabs[]   = array( 'label' => $item['title'] );
			$panels[] = $ctx->make( 'core/tab-panel', array( 'label' => $item['title'] ), $item['blocks'] );
		}
		$attrs = $ctx->styled( $node, 'core/tabs', array() );
		$inner = array(
			$ctx->make( 'core/tab-list', array( 'tabs' => $tabs ) ),
			$ctx->make( 'core/tab-panels', array(), $panels ),
		);
		return array( $ctx->make( 'core/tabs', $attrs, $inner ) );
	}

	/**
	 * Accordion → core/accordion (6.9), else core/details.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function accordion( Node $node, MapContext $ctx ): array {
		$items = self::panel_items( $node, $ctx );
		if ( array() === $items ) {
			return array();
		}
		return self::accordion_blocks( $node, $items, $ctx );
	}

	/**
	 * Titles and content blocks of tab / accordion items. Nested (Elementor)
	 * items take their content from the child nodes, others from item HTML.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, array{title: string, open: bool, blocks: array<int, Block>}>
	 */
	private static function panel_items( Node $node, MapContext $ctx ): array {
		$items     = array();
		$is_nested = ! empty( $node->props['nested'] );
		foreach ( array_values( (array) ( $node->props['items'] ?? array() ) ) as $index => $item ) {
			$child   = $node->children[ $index ] ?? null;
			$blocks  = $is_nested && null !== $child ? $ctx->convert( $child ) : $ctx->html( (string) ( $item['html'] ?? '' ) );
			$title   = trim( wp_strip_all_tags( $ctx->rich( (string) ( $item['title'] ?? '' ) ) ) );
			$items[] = array(
				'title'  => '' !== $title ? $title : (string) ( $index + 1 ),
				'open'   => ! empty( $item['open'] ),
				'blocks' => $blocks,
			);
		}
		return $items;
	}

	/**
	 * Accordion blocks for items (core/accordion or one core/details per item).
	 *
	 * @param Node                                                                    $node  Node.
	 * @param array<int, array{title: string, open: bool, blocks: array<int, Block>}> $items Items.
	 * @param MapContext                                                              $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function accordion_blocks( Node $node, array $items, MapContext $ctx ): array {
		if ( $ctx->can_make( 'core/accordion' ) ) {
			$accordion_items = array();
			foreach ( $items as $item ) {
				$open              = $item['open'] ? array( 'openByDefault' => true ) : array();
				$heading           = $ctx->make( 'core/accordion-heading', array( 'title' => esc_html( $item['title'] ) ) + $open );
				$panel             = $ctx->make( 'core/accordion-panel', array(), $item['blocks'] );
				$accordion_items[] = $ctx->make( 'core/accordion-item', $open, array( $heading, $panel ) );
			}
			$attrs = $ctx->styled( $node, 'core/accordion', array() );
			return array( $ctx->make( 'core/accordion', $attrs, $accordion_items ) );
		}
		$details = array();
		foreach ( $items as $item ) {
			$attrs     = array( 'summary' => esc_html( $item['title'] ) );
			$attrs     = $item['open'] ? $attrs + array( 'showContent' => true ) : $attrs;
			$details[] = $ctx->make( 'core/details', $attrs, $item['blocks'] );
		}
		if ( self::is_plain( $node ) ) {
			return $details;
		}
		$attrs = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) );
		return array( $ctx->make( 'core/group', $attrs, $details ) );
	}

	/**
	 * Quote / testimonials → one core/quote per item.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function quote( Node $node, MapContext $ctx ): array {
		$quotes = array();
		foreach ( (array) ( $node->props['items'] ?? array() ) as $item ) {
			$inner = $ctx->html( (string) ( $item['html'] ?? '' ) );
			$cite  = $ctx->rich( (string) ( $item['cite'] ?? '' ) );
			if ( array() === $inner && '' === $cite ) {
				continue;
			}
			$attrs    = '' !== $cite ? array( 'citation' => $cite ) : array();
			$attrs    = $ctx->styled( $node, 'core/quote', $attrs );
			$quotes[] = $ctx->make( 'core/quote', $attrs, $inner );
		}
		return $quotes;
	}

	/**
	 * Table → core/table (via the HTML splitter).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function table( Node $node, MapContext $ctx ): array {
		$blocks = $ctx->html( (string) ( $node->props['html'] ?? '' ), false );
		$tables = array_values( array_filter( $blocks, static fn( Block $block ): bool => 'core/table' === $block->name ) );
		if ( array() === $tables ) {
			return $ctx->fallback( $node, 'malformed table HTML' );
		}
		$styled = array();
		foreach ( $blocks as $block ) {
			$styled[] = 'core/table' === $block->name ? self::restyle( $block, $node, $ctx ) : $block;
		}
		return $styled;
	}

	/**
	 * Alert → core/group with a background and the message.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function alert( Node $node, MapContext $ctx ): array {
		$inner = $ctx->html( (string) ( $node->props['html'] ?? '' ) );
		if ( array() === $inner ) {
			return array();
		}
		$attrs          = array( 'layout' => array( 'type' => 'default' ) );
		$has_background = isset( $node->styles->get( 'base' )['color.background'] );
		$kind           = (string) ( $node->props['kind'] ?? 'general' );
		if ( ! $has_background ) {
			$attrs                                = array_merge( $attrs, $ctx->color_attrs( self::ALERT_COLORS[ $kind ] ?? self::ALERT_COLORS['general'], 'background' ) );
			$attrs['style']['spacing']['padding'] = array(
				'top'    => '1em',
				'right'  => '1.25em',
				'bottom' => '1em',
				'left'   => '1.25em',
			);
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $inner ) );
	}

	/**
	 * Feature boxes → one group per box (image, heading, text, button); a grid for several columns.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function feature_box( Node $node, MapContext $ctx ): array {
		$level = max( 1, min( 6, (int) ( $node->props['level'] ?? 3 ) ) );
		$boxes = array();
		foreach ( (array) ( $node->props['items'] ?? array() ) as $item ) {
			$inner = self::feature_inner( (array) $item, $level, $ctx );
			if ( array() !== $inner ) {
				$boxes[] = $inner;
			}
		}
		if ( array() === $boxes ) {
			return array();
		}
		if ( 1 === count( $boxes ) ) {
			$attrs = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) );
			return array( $ctx->make( 'core/group', $attrs, $boxes[0] ) );
		}
		$groups = array_map( static fn( array $inner ): Block => $ctx->make( 'core/group', array( 'layout' => array( 'type' => 'default' ) ), $inner ), $boxes );
		$attrs  = array(
			'layout' => array(
				'type'        => 'grid',
				'columnCount' => max( 1, min( count( $groups ), (int) ( $node->props['columns'] ?? 1 ) ) ),
			),
		);
		$attrs  = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $groups ) );
	}

	/**
	 * Inner blocks of one feature box.
	 *
	 * @param array<string, mixed> $item  Box data.
	 * @param int                  $level Heading level.
	 * @param MapContext           $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function feature_inner( array $item, int $level, MapContext $ctx ): array {
		$inner = array();
		$image = Media::image_attrs(
			array(
				'id'  => (int) ( $item['image_id'] ?? 0 ),
				'url' => (string) ( $item['image_url'] ?? '' ),
			)
		);
		if ( '' !== (string) ( $image['url'] ?? '' ) ) {
			$inner[] = $ctx->make( 'core/image', $image );
		}
		if ( '' !== (string) ( $item['icon'] ?? '' ) ) {
			$ctx->drop( 'feature box icon' );
		}
		$link   = (string) ( $item['link'] ?? '' );
		$target = (string) ( $item['target'] ?? '' );
		$title  = $ctx->rich( (string) ( $item['title'] ?? '' ) );
		if ( '' !== $title ) {
			$has_button = '' !== (string) ( $item['link_text'] ?? '' );
			$content    = $has_button ? $title : self::linked( $title, $link, $target );
			$inner[]    = $ctx->make(
				'core/heading',
				array(
					'content' => $content,
					'level'   => $level,
				)
			);
		}
		$inner     = array_merge( $inner, $ctx->html( (string) ( $item['html'] ?? '' ) ) );
		$link_text = $ctx->rich( (string) ( $item['link_text'] ?? '' ) );
		$has_link  = '' !== $link_text && '' !== $link;
		if ( $has_link ) {
			$button  = array(
				'text' => $link_text,
				'url'  => $link,
			);
			$button  = '_blank' === $target ? $button + array(
				'linkTarget' => '_blank',
				'rel'        => 'noreferrer noopener',
			) : $button;
			$inner[] = $ctx->make( 'core/buttons', array(), array( $ctx->make( 'core/button', $button ) ) );
		}
		return $inner;
	}

	/**
	 * Social links → core/social-links (known networks only).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function social_links( Node $node, MapContext $ctx ): array {
		$links = array();
		foreach ( (array) ( $node->props['links'] ?? array() ) as $link ) {
			$url = trim( (string) ( $link['url'] ?? '' ) );
			if ( '' === $url ) {
				continue;
			}
			$links[] = $ctx->make(
				'core/social-link',
				array(
					'url'     => $url,
					'service' => (string) $link['service'],
				)
			);
		}
		if ( array() === $links ) {
			$ctx->note( 'no social links with a URL' );
			return array();
		}
		$attrs = $ctx->styled( $node, 'core/social-links', array() );
		return array( $ctx->make( 'core/social-links', $attrs, $links ) );
	}

	/**
	 * Breadcrumbs → core/breadcrumbs.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function breadcrumbs( Node $node, MapContext $ctx ): array {
		$attrs = $ctx->styled( $node, 'core/breadcrumbs', array() );
		return array( $ctx->make( 'core/breadcrumbs', $attrs ) );
	}

	/**
	 * Post grid → core/query + core/post-template (image, title, excerpt).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function post_grid( Node $node, MapContext $ctx ): array {
		$props    = $node->props;
		$template = array();
		if ( ! empty( $props['image'] ) ) {
			$template[] = $ctx->make( 'core/post-featured-image', array( 'isLink' => true ) );
		}
		if ( ! empty( $props['title'] ) ) {
			$template[] = $ctx->make(
				'core/post-title',
				array(
					'isLink' => true,
					'level'  => 3,
				)
			);
		}
		if ( ! empty( $props['excerpt'] ) ) {
			$template[] = $ctx->make( 'core/post-excerpt' );
		}
		$columns        = (int) ( $props['columns'] ?? 1 );
		$template_attrs = $columns > 1 ? array(
			'layout' => array(
				'type'        => 'grid',
				'columnCount' => min( 6, $columns ),
			),
		) : array();
		$query          = QueryArgs::from_props( (array) ( $props['query'] ?? array() ), $ctx );
		$attrs          = array(
			'queryId' => $ctx->next_query_id(),
			'query'   => $query,
		);
		$attrs          = $ctx->styled( $node, 'core/query', $attrs );
		$post_template  = $ctx->make( 'core/post-template', $template_attrs, $template );
		return array( $ctx->make( 'core/query', $attrs, array( $post_template ) ) );
	}

	/**
	 * Raw HTML → core/html (source kept, not rendered).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function raw_html( Node $node, MapContext $ctx ): array {
		$html = trim( (string) ( $node->props['html'] ?? '' ) );
		if ( '' === $html ) {
			return array();
		}
		$can_unfiltered = current_user_can( 'unfiltered_html' );
		if ( ! $can_unfiltered ) {
			$clean = wp_kses_post( $html );
			if ( $clean !== $html ) {
				$ctx->note( 'HTML filtered (no unfiltered_html)' );
			}
			$html = $clean;
		}
		return self::wrapped( $node, $ctx->make( 'core/html', array( 'content' => $html ) ), $ctx );
	}

	/**
	 * Shortcode → core/shortcode, kept as written (D38).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function shortcode( Node $node, MapContext $ctx ): array {
		$text = trim( (string) ( $node->props['text'] ?? '' ) );
		if ( '' === $text ) {
			return array();
		}
		return self::wrapped( $node, $ctx->make( 'core/shortcode', array( 'text' => $text ) ), $ctx );
	}

	/**
	 * Global element → core/block reference to its synced pattern.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function global_ref( Node $node, MapContext $ctx ): array {
		$pattern = $ctx->pattern( (int) ( $node->props['ref'] ?? 0 ) );
		if ( $pattern <= 0 ) {
			return $ctx->fallback( $node, 'pattern not converted' );
		}
		return array( $ctx->make( 'core/block', array( 'ref' => $pattern ) ) );
	}

	/**
	 * Theme element → simple core theme block (D50).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function theme_element( Node $node, MapContext $ctx ): array {
		$block = CoreMappers::theme_block( $node->source->element );
		if ( null === $block || ! $ctx->can_make( $block ) ) {
			return $ctx->fallback( $node, 'no core equivalent' );
		}
		$attrs = match ( $block ) {
			'core/post-title' => array( 'level' => 1 ),
			'core/search'     => array(
				'label'      => __( 'Search', 'byebyebuilder' ),
				'buttonText' => __( 'Search', 'byebyebuilder' ),
			),
			default           => array(),
		};
		$attrs = $ctx->styled( $node, $block, $attrs );
		return array( $ctx->make( $block, $attrs ) );
	}

	/**
	 * Form → visible-to-editors placeholder (D23).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function form( Node $node, MapContext $ctx ): array {
		$label   = (string) ( $node->props['label'] ?? '' );
		$builder = 'avada' === $node->source->builder ? 'Avada' : 'Elementor';
		$message = sprintf(
			/* translators: 1: form name, 2: builder name. */
			__( 'Form ‘%1$s’ (%2$s) was removed during migration. Replace this block with your form plugin.', 'byebyebuilder' ),
			'' !== $label ? $label : __( 'untitled', 'byebyebuilder' ),
			$builder
		);
		$attrs = array(
			'metadata' => array( 'name' => 'Form placeholder' ),
			'layout'   => array( 'type' => 'constrained' ),
		);
		if ( $ctx->caps->has_feature( 'block_hidden' ) ) {
			$attrs['metadata']['blockVisibility'] = false;
		}
		$paragraph = $ctx->make( 'core/paragraph', array( 'content' => esc_html( $message ) ) );
		return array( $ctx->make( 'core/group', $attrs, array( $paragraph ) ) );
	}

	/**
	 * Whether the node has nothing that needs a wrapper: no styles, no custom CSS,
	 * default visibility, no user class or anchor.
	 *
	 * @param Node $node Node.
	 */
	public static function is_plain( Node $node ): bool {
		$has_styles     = ! $node->styles->is_empty();
		$has_visibility = ! $node->visibility->is_default();
		$has_class      = '' !== trim( (string) ( $node->props['className'] ?? '' ) );
		$has_anchor     = '' !== trim( (string) ( $node->props['anchor'] ?? '' ) );
		return ! $has_styles && ! $has_visibility && ! $has_class && ! $has_anchor;
	}

	/**
	 * Whether the node has styles beyond text color and typography.
	 *
	 * @param Node $node Node.
	 */
	private static function has_box_styles( Node $node ): bool {
		foreach ( array( 'base', 'tablet', 'mobile' ) as $state ) {
			foreach ( array_keys( $node->styles->get( $state ) ) as $property ) {
				$is_text = false;
				foreach ( self::TEXT_STYLES as $prefix ) {
					$is_text = $is_text || $property === $prefix || str_starts_with( $property, $prefix . '.' );
				}
				if ( ! $is_text ) {
					return true;
				}
			}
		}
		return '' !== $node->styles->custom_css();
	}

	/**
	 * Rebuilds a block with the node's styles added.
	 *
	 * @param Block      $block Block.
	 * @param Node       $node  Node.
	 * @param MapContext $ctx   Context.
	 */
	private static function restyle( Block $block, Node $node, MapContext $ctx ): Block {
		$attrs = $ctx->styled( $node, $block->name, $block->input );
		return $ctx->make( $block->name, $attrs, $block->inner_blocks );
	}

	/**
	 * Wraps a block in a group when the node has styles, visibility or custom CSS.
	 *
	 * @param Node       $node  Node.
	 * @param Block      $block Block.
	 * @param MapContext $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function wrapped( Node $node, Block $block, MapContext $ctx ): array {
		if ( self::is_plain( $node ) ) {
			return array( $block );
		}
		$attrs = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) );
		return array( $ctx->make( 'core/group', $attrs, array( $block ) ) );
	}

	/**
	 * Wraps rich text in a link.
	 *
	 * @param string $content Rich text.
	 * @param string $url     URL ('' for none).
	 * @param string $target  Link target.
	 */
	private static function linked( string $content, string $url, string $target ): string {
		$url = trim( $url );
		if ( '' === $url ) {
			return $content;
		}
		$content = (string) preg_replace( '#</?a\b[^>]*>#i', '', $content );
		$new_tab = '_blank' === $target ? ' target="_blank" rel="noreferrer noopener"' : '';
		return '<a href="' . esc_url( $url ) . '"' . $new_tab . '>' . $content . '</a>';
	}

	/**
	 * Width in percent from "33.33%" / "33.33", 0 if unknown.
	 *
	 * @param string $width Width.
	 */
	private static function percent( string $width ): float {
		$width     = trim( $width );
		$is_number = is_numeric( rtrim( $width, '%' ) );
		return $is_number ? (float) rtrim( $width, '%' ) : 0.0;
	}
}

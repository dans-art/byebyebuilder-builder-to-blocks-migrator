<?php
/**
 * One post of a post list, built from core's post blocks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * The adapter describes the card in its "card" prop; each part that is missing
 * is left out:
 *
 * - image: ratio (CSS aspect-ratio), ratio_tablet, ratio_mobile, size, space, place (top, left, right), radius
 * - badge: taxonomy, side, margin, style – shown on top of the image
 * - title: level, style
 * - meta: items, separator, format, place (end = below the text), style
 * - excerpt: words, style
 * - more: label, style
 * - box: style of the card; text: style of the box around the text
 * - columns, tablet, mobile, row_gap, column_gap (and *_tablet, *_mobile)
 *
 * Styles are StyleSet properties, with '@tablet' and '@mobile' for small screens.
 */
final class PostCards {

	/**
	 * The post template of a list: grid and card.
	 *
	 * @param Node       $node Node with a "card" prop.
	 * @param MapContext $ctx  Context.
	 */
	public static function template( Node $node, MapContext $ctx ): Block {
		$card  = (array) $node->props['card'];
		$attrs = self::grid( $card, $ctx );
		return $ctx->make( 'core/post-template', $attrs, self::blocks( $node, $card, $ctx ) );
	}

	/**
	 * Columns and gaps of the list per screen size.
	 *
	 * @param array<string, mixed> $card Card.
	 * @param MapContext           $ctx  Context.
	 * @return array<string, mixed>
	 */
	private static function grid( array $card, MapContext $ctx ): array {
		$columns = max( 1, min( 12, (int) ( $card['columns'] ?? 1 ) ) );
		$can_do  = $ctx->caps->has_feature( 'responsive_styles' );
		$attrs   = array( 'layout' => array( 'type' => 'default' ) );
		if ( $columns > 1 ) {
			$attrs['layout'] = array(
				'type'        => 'grid',
				'columnCount' => $columns,
			);
		}
		$gap = self::gap( $card, '' );
		if ( array() !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = $columns > 1 ? $gap : $gap['top'];
		}
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$count      = (int) ( $card[ $state ] ?? 0 );
			$is_changed = $columns > 1 && $count > 0 && $count !== $columns;
			if ( $is_changed && $can_do ) {
				$attrs['style'][ '@' . $state ]['layout']['columnCount'] = $count;
			}
			$own = self::gap( $card, '_' . $state );
			if ( array() !== $own && $can_do ) {
				$attrs['style'][ '@' . $state ]['spacing']['blockGap'] = $columns > 1 ? $own : $own['top'];
			}
		}
		return $attrs;
	}

	/**
	 * Row and column gap of one screen size, empty when not set there.
	 *
	 * @param array<string, mixed> $card   Card.
	 * @param string               $suffix '', _tablet or _mobile.
	 * @return array<string, string>
	 */
	private static function gap( array $card, string $suffix ): array {
		$row    = (string) ( $card[ 'row_gap' . $suffix ] ?? '' );
		$column = (string) ( $card[ 'column_gap' . $suffix ] ?? '' );
		if ( '' === $row && '' === $column ) {
			return array();
		}
		return array(
			'top'  => '' !== $row ? $row : (string) ( $card['row_gap'] ?? '0px' ),
			'left' => '' !== $column ? $column : (string) ( $card['column_gap'] ?? '0px' ),
		);
	}

	/**
	 * Blocks of one card.
	 *
	 * @param Node                 $node Node.
	 * @param array<string, mixed> $card Card.
	 * @param MapContext           $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function blocks( Node $node, array $card, MapContext $ctx ): array {
		$meta     = isset( $card['meta'] ) ? self::meta( $node, (array) $card['meta'], $ctx ) : null;
		$is_below = 'end' === ( $card['meta']['place'] ?? '' );
		$text     = array_filter(
			array(
				isset( $card['title'] ) ? self::title( $node, (array) $card['title'], $ctx ) : null,
				$is_below ? null : $meta,
				isset( $card['excerpt'] ) ? self::excerpt( $node, (array) $card['excerpt'], $ctx ) : null,
				isset( $card['more'] ) ? self::more( $node, (array) $card['more'], $ctx ) : null,
			)
		);
		$content  = array();
		if ( array() !== $text ) {
			$content[] = self::group( $node, (array) ( $card['text'] ?? array() ), array_values( $text ), $ctx );
		}
		$image    = isset( $card['image'] ) ? self::image( $node, $card, $ctx ) : null;
		$place    = (string) ( $card['image']['place'] ?? 'top' );
		$is_aside = null !== $image && in_array( $place, array( 'left', 'right' ), true );
		if ( $is_aside ) {
			$content = array( self::beside( $image, $content, (array) $card['image'], $ctx ) );
		} elseif ( null !== $image ) {
			array_unshift( $content, $image );
		}
		$box = (array) ( $card['box'] ?? array() );
		if ( null === $meta || ! $is_below ) {
			return array( self::group( $node, $box, $content, $ctx ) );
		}
		// Cards in a row are equally high, with the details at the bottom.
		$top   = self::group( $node, array(), $content, $ctx );
		$attrs = array(
			'style'  => array(
				'spacing'    => array( 'blockGap' => '0px' ),
				'dimensions' => array( 'minHeight' => '100%' ),
			),
			'layout' => array(
				'type'              => 'flex',
				'orientation'       => 'vertical',
				'justifyContent'    => 'stretch',
				'verticalAlignment' => 'space-between',
			),
		);
		return array( $ctx->make( 'core/group', CoreBuilders::part_styles( $node, 'core/group', $box, $attrs, $ctx ), array( $top, $meta ) ) );
	}

	/**
	 * Blocks below each other without a gap of their own.
	 *
	 * @param Node                 $node   Node.
	 * @param array<string, mixed> $style  Style of the box.
	 * @param array<int, Block>    $blocks Blocks.
	 * @param MapContext           $ctx    Context.
	 */
	private static function group( Node $node, array $style, array $blocks, MapContext $ctx ): Block {
		$attrs = array(
			'style'  => array( 'spacing' => array( 'blockGap' => '0px' ) ),
			'layout' => array( 'type' => 'default' ),
		);
		return $ctx->make( 'core/group', CoreBuilders::part_styles( $node, 'core/group', $style, $attrs, $ctx ), $blocks );
	}

	/**
	 * Featured image; with a badge on it a cover that shows the image.
	 *
	 * @param Node                 $node Node.
	 * @param array<string, mixed> $card Card.
	 * @param MapContext           $ctx  Context.
	 */
	private static function image( Node $node, array $card, MapContext $ctx ): Block {
		$image    = (array) $card['image'];
		$badge    = (array) ( $card['badge'] ?? array() );
		$ratio    = (string) ( $image['ratio'] ?? '' );
		$space    = (string) ( $image['space'] ?? '' );
		$taxonomy = (string) ( $badge['taxonomy'] ?? '' );
		$is_aside = in_array( $image['place'] ?? 'top', array( 'left', 'right' ), true );
		$style    = array();
		if ( '' !== $space && ! $is_aside ) {
			$style['spacing']['margin']['bottom'] = $space;
		}
		if ( '' !== (string) ( $image['radius'] ?? '' ) ) {
			$style['border']['radius'] = (string) $image['radius'];
		}
		$has_badge = '' !== $taxonomy && taxonomy_exists( $taxonomy );
		if ( ! $has_badge ) {
			$attrs = array(
				'isLink'      => true,
				'aspectRatio' => $ratio,
				'scale'       => '' !== $ratio ? 'cover' : '',
				'sizeSlug'    => (string) ( $image['size'] ?? '' ),
				'style'       => $style,
			);
			return $ctx->make( 'core/post-featured-image', array_filter( $attrs ) );
		}
		$ctx->note( 'post image with a badge: the image itself is no link any more, the title is' );
		$style['dimensions']['aspectRatio'] = '' !== $ratio ? $ratio : '3/2';
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$own = (string) ( $image[ 'ratio_' . $state ] ?? '' );
			if ( '' !== $own && $ctx->caps->has_feature( 'responsive_styles' ) ) {
				$style[ '@' . $state ]['dimensions']['aspectRatio'] = $own;
			}
		}
		$style['spacing']['padding'] = array_fill_keys( array( 'top', 'right', 'bottom', 'left' ), (string) ( $badge['margin'] ?? '0px' ) );
		$is_left                     = 'left' === ( $badge['side'] ?? 'right' );
		$attrs                       = array(
			'useFeaturedImage' => true,
			'dimRatio'         => 0,
			'isDark'           => false,
			'contentPosition'  => $is_left ? 'top left' : 'top right',
			'style'            => $style,
			'layout'           => array( 'type' => 'default' ),
		);
		$size                        = (string) ( $image['size'] ?? '' );
		if ( '' !== $size ) {
			$attrs['sizeSlug'] = $size;
		}
		$terms = CoreBuilders::part_styles( $node, 'core/post-terms', (array) ( $badge['style'] ?? array() ), array( 'term' => $taxonomy ), $ctx );
		$terms = self::with_link_color( $terms );
		return $ctx->make( 'core/cover', $attrs, array( $ctx->make( 'core/post-terms', $terms ) ) );
	}

	/**
	 * Image next to the text.
	 *
	 * @param Block                $image Image block.
	 * @param array<int, Block>    $text  Text blocks.
	 * @param array<string, mixed> $look  Image: place, width, space.
	 * @param MapContext           $ctx   Context.
	 */
	private static function beside( Block $image, array $text, array $look, MapContext $ctx ): Block {
		$width  = (string) ( $look['width'] ?? '' );
		$column = $ctx->make( 'core/column', array( 'width' => '' !== $width ? $width : '25%' ), array( $image ) );
		$other  = $ctx->make( 'core/column', array(), $text );
		$attrs  = array(
			'isStackedOnMobile' => false,
			'style'             => array( 'spacing' => array( 'blockGap' => array( 'left' => (string) ( $look['space'] ?? '20px' ) ) ) ),
		);
		return $ctx->make( 'core/columns', $attrs, 'left' === $look['place'] ? array( $column, $other ) : array( $other, $column ) );
	}

	/**
	 * Linked post title.
	 *
	 * @param Node                 $node  Node.
	 * @param array<string, mixed> $title Title: level, style.
	 * @param MapContext           $ctx   Context.
	 */
	private static function title( Node $node, array $title, MapContext $ctx ): Block {
		$attrs = array(
			'isLink' => true,
			'level'  => (int) ( $title['level'] ?? 3 ),
		);
		$attrs = CoreBuilders::part_styles( $node, 'core/post-title', (array) ( $title['style'] ?? array() ), $attrs, $ctx );
		return $ctx->make( 'core/post-title', self::with_link_color( $attrs ) );
	}

	/**
	 * Excerpt.
	 *
	 * @param Node                 $node    Node.
	 * @param array<string, mixed> $excerpt Excerpt: words, style.
	 * @param MapContext           $ctx     Context.
	 */
	private static function excerpt( Node $node, array $excerpt, MapContext $ctx ): Block {
		$words = (int) ( $excerpt['words'] ?? 0 );
		$attrs = $words > 0 ? array( 'excerptLength' => min( 100, $words ) ) : array();
		return $ctx->make( 'core/post-excerpt', CoreBuilders::part_styles( $node, 'core/post-excerpt', (array) ( $excerpt['style'] ?? array() ), $attrs, $ctx ) );
	}

	/**
	 * Read more link.
	 *
	 * @param Node                 $node Node.
	 * @param array<string, mixed> $more Link: label, style.
	 * @param MapContext           $ctx  Context.
	 */
	private static function more( Node $node, array $more, MapContext $ctx ): Block {
		$attrs = array( 'content' => (string) ( $more['label'] ?? __( 'Read more', 'byebyebuilder-builder-to-blocks-migrator' ) ) );
		return $ctx->make( 'core/read-more', CoreBuilders::part_styles( $node, 'core/read-more', (array) ( $more['style'] ?? array() ), $attrs, $ctx ) );
	}

	/**
	 * Details of the post (date, author, …) in one line, or null.
	 *
	 * @param Node                 $node Node.
	 * @param array<string, mixed> $meta Details: items, separator, style.
	 * @param MapContext           $ctx  Context.
	 */
	private static function meta( Node $node, array $meta, MapContext $ctx ): ?Block {
		$separator = trim( (string) ( $meta['separator'] ?? '' ) );
		$blocks    = array();
		foreach ( (array) ( $meta['items'] ?? array() ) as $item ) {
			$block = ThemeBuilders::meta_item( (string) $item, $ctx );
			if ( null === $block ) {
				continue;
			}
			if ( array() !== $blocks && '' !== $separator ) {
				$blocks[] = $ctx->make( 'core/paragraph', array( 'content' => esc_html( $separator ) ) );
			}
			$blocks[] = $block;
		}
		$style = (array) ( $meta['style'] ?? array() );
		if ( 1 === count( $blocks ) ) {
			return $ctx->make( $blocks[0]->name, CoreBuilders::part_styles( $node, $blocks[0]->name, $style, $blocks[0]->input, $ctx ), $blocks[0]->inner_blocks );
		}
		$attrs = array(
			'style'  => array( 'spacing' => array( 'blockGap' => '5px' ) ),
			'layout' => array(
				'type'     => 'flex',
				'flexWrap' => 'wrap',
			),
		);
		return array() === $blocks ? null : $ctx->make( 'core/group', CoreBuilders::part_styles( $node, 'core/group', $style, $attrs, $ctx ), $blocks );
	}

	/**
	 * Attributes whose text color also applies to the links inside.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	public static function with_link_color( array $attrs ): array {
		$preset = (string) ( $attrs['textColor'] ?? '' );
		$color  = '' !== $preset ? 'var:preset|color|' . $preset : (string) ( $attrs['style']['color']['text'] ?? '' );
		if ( '' !== $color ) {
			$attrs['style']['elements']['link']['color']['text'] = $color;
		}
		return $attrs;
	}
}

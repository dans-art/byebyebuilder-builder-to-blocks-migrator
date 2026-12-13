<?php
/**
 * Block builders for every IR type (§6 element mapping table).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Convert\BlockCss;
use ByeByeBuilder\Convert\Media;
use ByeByeBuilder\IR\Color;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\StyleSet;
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
	 * CSS mix-blend-mode keywords.
	 */
	private const BLEND_MODES = array( 'normal', 'multiply', 'screen', 'overlay', 'darken', 'lighten', 'color-dodge', 'color-burn', 'hard-light', 'soft-light', 'difference', 'exclusion', 'hue', 'saturation', 'color', 'luminosity', 'plus-darker', 'plus-lighter' );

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
		if ( self::is_cover( $node ) ) {
			return self::cover( $node, $ctx );
		}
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
			$attrs          = self::flush_top( $attrs );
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
		$content_size = (string) ( $props['content_size'] ?? '' );
		$is_flex      = 'flex' === ( $attrs['layout']['type'] ?? '' );
		$needs_box    = $is_flex && '' !== $content_size;
		$has_layers   = $ctx->caps->has_feature( 'background_gradient' );
		$needs_inner  = self::has_overlay( $node ) && ! $has_layers;
		if ( $needs_inner ) {
			return self::overlay_group( $node, $attrs, $ctx );
		}
		if ( $needs_box ) {
			return self::boxed_flex( $node, $attrs, $content_size, $ctx );
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, $ctx->children( $node ) ) );
	}

	/**
	 * Top-level sections sit flush in the builder: no block gap above them
	 * unless they set their own top margin (the node's margin overrides this).
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private static function flush_top( array $attrs ): array {
		$attrs['style']['spacing']['margin']['top'] = '0';
		return $attrs;
	}

	/**
	 * Background styles a cover takes over (D87).
	 */
	private const COVER_STYLES = array(
		'background.image',
		'background.position',
		'background.size',
		'background.repeat',
		'background.gradient',
		'background.attachment',
		'background.video',
		'color.background',
		'color.gradient',
		'dimensions.minHeight',
	);

	/**
	 * Background styles a cover takes over on the target: the blend mode of
	 * the overlay needs block custom CSS (WP 7.0+).
	 *
	 * @param Capabilities $caps Capabilities.
	 * @return array<int, string>
	 */
	public static function cover_styles( Capabilities $caps ): array {
		$styles = self::COVER_STYLES;
		if ( $caps->has_feature( 'block_custom_css' ) ) {
			$styles[] = 'background.blendMode';
		}
		return $styles;
	}

	/**
	 * Whether a container has an overlay layer over its background image.
	 *
	 * @param Node $node Node.
	 */
	public static function has_overlay( Node $node ): bool {
		$base        = $node->styles->get( 'base' );
		$has_image   = '' !== (string) ( $base['background.image'] ?? '' );
		$has_overlay = '' !== (string) ( $base['background.gradient'] ?? '' );
		return $has_image && $has_overlay;
	}

	/**
	 * Whether a container becomes a core/cover: a background image with an
	 * overlay or a fixed attachment, and a minimum height (D87). Without a
	 * height a cover would take its own default height.
	 *
	 * @param Node $node Node.
	 */
	public static function is_cover( Node $node ): bool {
		if ( 'container' !== $node->type ) {
			return false;
		}
		$base       = $node->styles->get( 'base' );
		$has_image  = '' !== (string) ( $base['background.image'] ?? '' );
		$has_video  = '' !== (string) ( $base['background.video'] ?? '' );
		$is_fixed   = 'fixed' === ( $base['background.attachment'] ?? '' );
		$has_height = null !== self::cover_height( (string) ( $base['dimensions.minHeight'] ?? '' ) );
		$has_effect = self::has_overlay( $node ) || $is_fixed;
		$is_image   = $has_image && $has_effect;
		return ( $has_video || $is_image ) && $has_height;
	}

	/**
	 * Container with a background image and overlay → core/cover: the image,
	 * the overlay as overlay color or gradient with its opacity, the minimum
	 * height, parallax for a fixed image (D87).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function cover( Node $node, MapContext $ctx ): array {
		$props             = $node->props;
		$base              = $node->styles->get( 'base' );
		$is_top_level      = ! str_contains( $node->path, '/' );
		$video             = (string) ( $base['background.video'] ?? '' );
		$image             = (string) ( $base['background.image'] ?? '' );
		$is_video          = '' !== $video;
		$url               = $is_video ? $video : $image;
		$id                = $is_video ? 0 : attachment_url_to_postid( $url );
		$overlay           = self::cover_overlay( (string) ( $base['background.gradient'] ?? '' ) );
		[ $height, $unit ] = self::cover_height( (string) $base['dimensions.minHeight'] ) ?? array( 0, 'px' );
		$attrs             = array_filter(
			array(
				'url'             => $url,
				'id'              => $id > 0 ? $id : null,
				'backgroundType'  => $is_video ? 'video' : null,
				'poster'          => $is_video && '' !== $image ? $image : null,
				'hasParallax'     => 'fixed' === ( $base['background.attachment'] ?? '' ) ? true : null,
				'dimRatio'        => 0,
				'focalPoint'      => self::focal_point( (string) ( $base['background.position'] ?? '' ) ),
				'minHeight'       => $height,
				'minHeightUnit'   => 'px' !== $unit ? $unit : null,
				'contentPosition' => self::cover_position( $props ),
				'isDark'          => false,
			),
			static fn( $value ): bool => null !== $value
		);
		$attrs             = array_merge( $attrs, $overlay );
		if ( $is_top_level ) {
			$attrs['align'] = 'full';
			$attrs          = self::flush_top( $attrs );
		}
		$tag = strtolower( (string) ( $props['tag'] ?? 'div' ) );
		if ( 'div' !== $tag && in_array( $tag, self::GROUP_TAGS, true ) ) {
			$attrs['tagName'] = $tag;
		}
		$label = (string) ( $props['label'] ?? '' );
		if ( '' !== $label ) {
			$attrs['metadata'] = array( 'name' => $label );
		}
		[ $layout, $inner, $is_flow ] = self::cover_inner( $node, $is_top_level, $ctx );
		$attrs['layout']              = $layout;
		$gap                          = (string) ( $props['gap'] ?? '' );
		$has_gap                      = '' !== $gap;
		if ( $is_flow && $has_gap ) {
			$attrs['style']['spacing']['blockGap'] = $gap;
		}
		$has_padding = array() !== array_filter(
			array_keys( $base ),
			static fn( string $property ): bool => str_starts_with( $property, 'spacing.padding' )
		);
		// Sides left to the site's class CSS (Elementor: class rules beat container spacing).
		$class_spacing = (array) ( $node->props['class_spacing'] ?? array() );
		$class_pads    = in_array( 'padding', $class_spacing, true );
		$open_sides    = array_filter(
			array( 'top', 'right', 'bottom', 'left' ),
			static fn( string $side ): bool => ! $class_pads && ! in_array( 'padding.' . $side, $class_spacing, true )
		);
		$zeroes_sides  = ! $has_padding && array() !== $open_sides;
		if ( $zeroes_sides ) {
			// The cover's own 1em padding is not the builder's.
			$attrs['style']['spacing']['padding'] = array_fill_keys( array_values( $open_sides ), '0' );
		}
		$attrs = $ctx->styled( $node, 'core/cover', $attrs, array( 'skip' => self::cover_styles( $ctx->caps ) ) );
		// Core makes cover text white (or black on a light overlay); a builder section keeps the page's text color.
		$has_text_color = isset( $attrs['textColor'] ) || isset( $attrs['style']['color']['text'] );
		if ( ! $has_text_color ) {
			$attrs['style']['color']['text'] = 'inherit';
		}
		$blend = strtolower( trim( (string) ( $base['background.blendMode'] ?? '' ) ) );
		$keeps = in_array( 'background.blendMode', self::cover_styles( $ctx->caps ), true );
		// A keyword only: the value goes into the block's CSS as is.
		$is_blend_mode = in_array( $blend, self::BLEND_MODES, true );
		if ( $is_blend_mode && $keeps ) {
			$attrs = self::with_css( $attrs, '& .wp-block-cover__background{mix-blend-mode:' . $blend . '}' );
		}
		$is_unknown_blend = '' !== $blend && ! $is_blend_mode;
		if ( $is_unknown_blend && $keeps ) {
			$ctx->drop( 'background blend mode' );
		}
		return array( $ctx->make( 'core/cover', $attrs, $inner ) );
	}

	/**
	 * Layout of a cover and its inner blocks: block flow goes on the cover
	 * itself; a flex or grid layout gets an inner group while the cover keeps
	 * the content width.
	 *
	 * @param Node       $node         Node.
	 * @param bool       $is_top_level Top-level container.
	 * @param MapContext $ctx          Context.
	 * @return array{0: array<string, mixed>, 1: array<int, Block>, 2: bool} Layout, inner blocks, block flow.
	 */
	private static function cover_inner( Node $node, bool $is_top_level, MapContext $ctx ): array {
		if ( self::is_container_row( $node ) ) {
			return array( self::row_layout( $is_top_level ), self::row_columns( $node, $ctx ), true );
		}
		$layout  = self::container_layout( $node, $is_top_level );
		$is_flow = in_array( (string) ( $layout['type'] ?? 'default' ), array( 'default', 'constrained' ), true );
		if ( $is_flow ) {
			return array( $layout, $ctx->children( $node ), true );
		}
		$content_size = (string) ( $node->props['content_size'] ?? '' );
		$outer        = '' !== $content_size
			? array(
				'type'        => 'constrained',
				'contentSize' => $content_size,
			)
			: array( 'type' => 'default' );
		$inner        = array( 'layout' => $layout );
		$gap          = (string) ( $node->props['gap'] ?? '' );
		if ( '' !== $gap ) {
			$inner['style']['spacing']['blockGap'] = $gap;
		}
		return array( $outer, array( $ctx->make( 'core/group', $inner, $ctx->children( $node ) ) ), false );
	}

	/**
	 * Cover overlay attributes from an overlay layer: one color → the color
	 * with its alpha as dim ratio (exact tens only, the cover rounds others),
	 * a gradient → custom gradient at full strength.
	 *
	 * @param string $layer CSS gradient (linear-gradient(c, c) for a color).
	 * @return array<string, mixed>
	 */
	private static function cover_overlay( string $layer ): array {
		if ( '' === $layer ) {
			return array();
		}
		$is_solid = (bool) preg_match( '/^linear-gradient\(\s*([^,()]+(?:\([^()]*\))?)\s*,\s*([^,()]+(?:\([^()]*\))?)\s*\)$/i', $layer, $found );
		$color    = $is_solid ? trim( $found[1] ) : '';
		$is_solid = $is_solid && trim( $found[2] ) === $color;
		if ( ! $is_solid ) {
			return array(
				'customGradient' => $layer,
				'dimRatio'       => 100,
				'isDark'         => self::overlay_is_dark( $layer ),
			);
		}
		$channels = Color::channels( $color );
		if ( null === $channels ) {
			return array(
				'customOverlayColor' => $color,
				'dimRatio'           => 100,
				'isDark'             => true,
			);
		}
		$percent    = $channels[3] * 100;
		$is_tens    = abs( $percent - 10 * round( $percent / 10 ) ) < 0.5;
		$is_visible = $percent >= 50;
		return array(
			'customOverlayColor' => $is_tens ? Color::hex( $channels ) : $color,
			'dimRatio'           => $is_tens ? (int) ( 10 * round( $percent / 10 ) ) : 100,
			'isDark'             => $is_visible ? Color::is_dark( $channels ) : true,
		);
	}

	/**
	 * Whether a gradient overlay is dark: its first color with any alpha.
	 *
	 * @param string $layer CSS gradient.
	 */
	private static function overlay_is_dark( string $layer ): bool {
		$has_color = (bool) preg_match( '/(#[0-9a-f]{3,8}\b|rgba?\([^)]*\))/i', $layer, $found );
		$channels  = $has_color ? Color::channels( $found[1] ) : null;
		return null === $channels || Color::is_dark( $channels );
	}

	/**
	 * Cover minimum height as [ number, unit ], or null when it is not a plain length.
	 *
	 * @param string $value CSS length.
	 * @return array{0: float|int, 1: string}|null
	 */
	private static function cover_height( string $value ): ?array {
		$is_length = (bool) preg_match( '/^(\d*\.?\d+)(px|vh|vw|em|rem|%|svh|dvh)?$/', trim( $value ), $found );
		if ( ! $is_length ) {
			return null;
		}
		$number = (float) $found[1];
		if ( $number <= 0 ) {
			return null;
		}
		$is_whole = floor( $number ) === $number;
		return array( $is_whole ? (int) $number : $number, $found[2] ?? 'px' );
	}

	/**
	 * Cover focal point from a background position (keywords or percentages).
	 *
	 * @param string $position CSS background position.
	 * @return array{x: float|int, y: float|int}|null
	 */
	private static function focal_point( string $position ): ?array {
		$words   = preg_split( '/\s+/', strtolower( trim( $position ) ) );
		$words   = false === $words ? array() : $words;
		$values  = array(
			'left'   => 0.0,
			'top'    => 0.0,
			'center' => 0.5,
			'right'  => 1.0,
			'bottom' => 1.0,
		);
		$is_pair = 2 === count( $words );
		if ( ! $is_pair ) {
			return null;
		}
		$is_vertical_first   = in_array( $words[0], array( 'top', 'bottom' ), true ) || in_array( $words[1], array( 'left', 'right' ), true );
		[ $x_word, $y_word ] = $is_vertical_first ? array( $words[1], $words[0] ) : $words;
		$x                   = $values[ $x_word ] ?? self::share( $x_word );
		$y                   = $values[ $y_word ] ?? self::share( $y_word );
		$is_center           = 0.5 === $x && 0.5 === $y;
		if ( null === $x || null === $y || $is_center ) {
			return null;
		}
		// Whole numbers as integers: block JSON writes 1.0 as 1, which parses back as an integer.
		return array(
			'x' => floor( $x ) === $x ? (int) $x : $x,
			'y' => floor( $y ) === $y ? (int) $y : $y,
		);
	}

	/**
	 * 0–1 share of a percentage ('25%'), or null.
	 *
	 * @param string $value Value.
	 */
	private static function share( string $value ): ?float {
		$is_percent = (bool) preg_match( '/^(\d*\.?\d+)%$/', $value, $found );
		return $is_percent ? (float) $found[1] / 100 : null;
	}

	/**
	 * Cover content position: the builder's vertical placement, centered
	 * horizontally (the inner container is full width).
	 *
	 * @param array<string, mixed> $props Container props.
	 */
	private static function cover_position( array $props ): string {
		$valign      = (string) ( $props['valign'] ?? '' );
		$direction   = (string) ( $props['direction'] ?? '' );
		$is_row      = in_array( $direction, array( 'row', 'row-reverse' ), true );
		$main_axis   = (string) ( $props[ $is_row ? 'align' : 'justify' ] ?? '' );
		$vertical    = '' !== $valign ? $valign : ( self::ALIGN_ITEMS[ $main_axis ] ?? 'top' );
		$is_centered = 'center' === $vertical;
		$is_bottom   = 'bottom' === $vertical;
		if ( $is_centered ) {
			return 'center center';
		}
		return $is_bottom ? 'bottom center' : 'top center';
	}

	/**
	 * A group with a background image and an overlay before WP 7.1 (no
	 * layered backgrounds): the image on the outer group, the overlay as the
	 * background of an inner group that holds the padding and content (D87).
	 *
	 * @param Node                 $node  Node.
	 * @param array<string, mixed> $attrs Group attributes so far.
	 * @param MapContext           $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function overlay_group( Node $node, array $attrs, MapContext $ctx ): array {
		$overlay = (string) $node->styles->get( 'base' )['background.gradient'];
		$inner   = array_diff_key( $attrs, array_flip( array( 'align', 'tagName', 'metadata' ) ) );
		$outer   = array_intersect_key( $attrs, array_flip( array( 'align', 'tagName', 'metadata' ) ) );
		$margin  = $attrs['style']['spacing']['margin'] ?? null;
		if ( null !== $margin ) {
			$outer['style']['spacing']['margin'] = $margin;
			unset( $inner['style']['spacing']['margin'] );
		}
		$inner['style']['color']['gradient'] = $overlay;
		$inner                               = $ctx->styled(
			$node,
			'core/group',
			$inner,
			array(
				'only'       => array( 'spacing.padding', 'border.radius' ),
				'user'       => false,
				'visibility' => false,
				'css'        => false,
				'effects'    => false,
			)
		);
		$outer                               = $ctx->styled( $node, 'core/group', $outer, array( 'skip' => array( 'background.gradient', 'spacing.padding' ) ) );
		return array( $ctx->make( 'core/group', $outer, array( $ctx->make( 'core/group', $inner, $ctx->children( $node ) ) ) ) );
	}

	/**
	 * A boxed flex container: an outer group (styles, content width) around an
	 * inner flex group, like the builder's inner box (D84).
	 *
	 * @param Node                 $node         Node.
	 * @param array<string, mixed> $attrs        Group attributes so far (flex layout).
	 * @param string               $content_size Content width.
	 * @param MapContext           $ctx          Context.
	 * @return array<int, Block>
	 */
	private static function boxed_flex( Node $node, array $attrs, string $content_size, MapContext $ctx ): array {
		$inner = array( 'layout' => $attrs['layout'] );
		$gap   = $attrs['style']['spacing']['blockGap'] ?? null;
		if ( null !== $gap ) {
			$inner['style']['spacing']['blockGap'] = $gap;
			unset( $attrs['style']['spacing']['blockGap'] );
		}
		$attrs['layout'] = array(
			'type'        => 'constrained',
			'contentSize' => $content_size,
		);
		$attrs           = $ctx->styled( $node, 'core/group', $attrs );
		$box             = $ctx->make( 'core/group', $inner, $ctx->children( $node ) );
		return array( $ctx->make( 'core/group', $attrs, array( $box ) ) );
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
		$content_size = (string) ( $props['content_size'] ?? '' );
		$flows        = 'flex' === $layout && self::flows_like_blocks( $props );
		if ( $flows ) {
			// A column whose items stretch is plain block flow (D84).
			if ( '' === $content_size ) {
				return array( 'type' => 'default' );
			}
			$justify = (string) ( $props['content_justify'] ?? '' );
			return array_filter(
				array(
					'type'           => 'constrained',
					'contentSize'    => $content_size,
					'justifyContent' => '' !== $justify ? $justify : null,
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
	 * Whether a flex container behaves like normal block flow: a column whose
	 * items stretch, with no main-axis distribution.
	 *
	 * @param array<string, mixed> $props Container props.
	 */
	private static function flows_like_blocks( array $props ): bool {
		$is_column  = in_array( (string) ( $props['direction'] ?? '' ), array( '', 'column' ), true );
		$stretches  = in_array( (string) ( $props['align'] ?? '' ), array( '', 'stretch' ), true );
		$no_justify = in_array( (string) ( $props['justify'] ?? '' ), array( '', 'flex-start', 'start' ), true );
		return $is_column && $stretches && $no_justify;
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
			$layout['justifyContent']    = self::JUSTIFY[ (string) ( $props['align'] ?? '' ) ] ?? 'stretch';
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
		$is_top_level = ! str_contains( $node->path, '/' );
		$attrs        = array( 'layout' => self::row_layout( $is_top_level ) );
		if ( $is_top_level ) {
			$attrs['align'] = 'full';
			$attrs          = self::flush_top( $attrs );
		}
		if ( self::is_plain( $node ) && ! $is_top_level ) {
			return self::row_columns( $node, $ctx );
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, self::row_columns( $node, $ctx ) ) );
	}

	/**
	 * Layout of the group around a row of containers.
	 *
	 * @param bool $is_top_level Top-level container.
	 * @return array<string, string>
	 */
	private static function row_layout( bool $is_top_level ): array {
		if ( ! $is_top_level ) {
			return array( 'type' => 'default' );
		}
		return array(
			'type'        => 'constrained',
			'contentSize' => 'var(--wp--style--global--wide-size)',
		);
	}

	/**
	 * The containers of a row as core/columns.
	 *
	 * @param Node       $node Row container.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function row_columns( Node $node, MapContext $ctx ): array {
		$columns = array();
		foreach ( $node->children as $child ) {
			// A side margin in percent (a box pushed right or left in the row) becomes an empty column as wide.
			$styles  = clone $child->styles;
			$margins = array();
			foreach ( array( 'left', 'right' ) as $side ) {
				$margin           = (string) ( $styles->get( 'base' )[ 'spacing.margin.' . $side ] ?? '' );
				$is_percent       = 1 === preg_match( '/^\d+(\.\d+)?%$/', $margin );
				$margins[ $side ] = $is_percent ? (float) $margin : 0.0;
				if ( $is_percent ) {
					$styles->remove( 'base', 'spacing.margin.' . $side );
				}
			}
			if ( $margins['left'] > 0 ) {
				$columns[] = self::spacer_column( $child, 'left', $margins['left'] );
			}
			$columns[] = new Node(
				'column',
				$child->source,
				array(
					'width'         => (string) ( $child->props['width'] ?? '' ),
					'valign'        => self::ALIGN_ITEMS[ (string) ( $node->props['align'] ?? '' ) ] ?? '',
					// A container pads itself: its percentages are of the row already.
					'outer_padding' => true,
				) + array_intersect_key( $child->props, array_flip( array( 'className', 'anchor' ) ) ),
				$styles,
				$child->visibility,
				$child->children,
				$child->raw,
				$child->path
			);
			if ( $margins['right'] > 0 ) {
				$columns[] = self::spacer_column( $child, 'right', $margins['right'] );
			}
		}
		$row = new Node( 'columns', new SourceInfo( $node->source->builder, $node->source->element, $node->source->id . '-row', $node->source->version ), array(), children: $columns, path: $node->path . '/row' );
		$ctx->note( 'row of containers shown as columns' );
		return $ctx->convert( $row );
	}

	/**
	 * Empty column standing in for a box's side margin.
	 *
	 * @param Node   $child   The box.
	 * @param string $side    left or right.
	 * @param float  $percent Margin in percent of the row.
	 */
	private static function spacer_column( Node $child, string $side, float $percent ): Node {
		$source = new SourceInfo( $child->source->builder, $child->source->element, $child->source->id . '-margin-' . $side, $child->source->version );
		$props  = array(
			'width'  => $percent . '%',
			'margin' => $side,
		);
		return new Node( 'column', $source, $props, visibility: $child->visibility, path: $child->path . '/margin-' . $side );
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
		$rows     = array();
		$row      = array();
		$total    = 0.0;
		$children = array_values( $children );
		foreach ( $children as $index => $child ) {
			$width = self::percent( (string) ( $child->props['width'] ?? '' ) );
			// Margin columns move to the next row together with their box.
			$is_attached = self::is_attached( $children, $index );
			$group_width = $width;
			$next        = $index + 1;
			while ( self::is_attached( $children, $next ) ) {
				$group_width += self::percent( (string) ( $children[ $next ]->props['width'] ?? '' ) );
				++$next;
			}
			$overflows  = ! $is_attached && $width > 0 && $total + $group_width > 100.5;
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
	 * Whether the column at $index belongs to the one before it: a right
	 * margin column, or the box after a left margin column.
	 *
	 * @param array<int, Node> $children Column nodes (list).
	 * @param int              $index    Index.
	 */
	private static function is_attached( array $children, int $index ): bool {
		$exists = isset( $children[ $index ] );
		if ( ! $exists ) {
			return false;
		}
		$is_right_margin = 'right' === ( $children[ $index ]->props['margin'] ?? '' );
		$follows_left    = $index > 0 && 'left' === ( $children[ $index - 1 ]->props['margin'] ?? '' );
		return $is_right_margin || $follows_left;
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
		return array( $ctx->make( 'core/columns', self::viewport_columns( $row, $ctx ), $columns ) );
	}

	/**
	 * Per-viewport custom CSS for a row whose source columns go full width on
	 * tablet or phone (D83): stacks the columns and hides empty spacer columns.
	 * Core already stacks below 782px; other width changes are reported.
	 *
	 * @param array<int, Node> $row Column nodes.
	 * @param MapContext       $ctx Context.
	 * @return array<string, mixed>
	 */
	private static function viewport_columns( array $row, MapContext $ctx ): array {
		$has_several = count( $row ) > 1;
		if ( ! $has_several ) {
			return array();
		}
		$has_empty = false;
		foreach ( $row as $child ) {
			$has_empty = $has_empty || array() === $child->children;
		}
		$style = array();
		foreach ( array( 'tablet', 'mobile' ) as $viewport ) {
			$change = self::viewport_change( $row, $viewport . '_width' );
			if ( 'none' === $change ) {
				continue;
			}
			if ( 'stacked' !== $change ) {
				$ctx->drop( $viewport . ' column widths' );
				continue;
			}
			$is_tablet  = 'tablet' === $viewport;
			$needs_rule = $is_tablet || $has_empty;
			if ( ! $needs_rule ) {
				continue;
			}
			$has_css = $ctx->caps->has_feature( 'responsive_css' );
			if ( ! $has_css ) {
				$ctx->drop( $viewport . ' column stacking', 'feature:responsive_css' );
				continue;
			}
			$style[ '@' . $viewport ] = array( 'css' => self::stacking_css( $is_tablet ) );
		}
		return array() === $style ? array() : array( 'style' => $style );
	}

	/**
	 * How the source changes a row's column widths on a viewport:
	 * none (same as desktop or unknown), stacked (all full width) or other.
	 *
	 * @param array<int, Node> $row  Column nodes.
	 * @param string           $prop tablet_width or mobile_width.
	 */
	private static function viewport_change( array $row, string $prop ): string {
		$all_full = true;
		$changed  = false;
		foreach ( $row as $child ) {
			$value = (string) ( $child->props[ $prop ] ?? '' );
			if ( '' === $value ) {
				return 'none';
			}
			$width    = self::percent( $value );
			$desktop  = self::percent( (string) ( $child->props['width'] ?? '' ) );
			$is_full  = $width >= 99.5;
			$all_full = $all_full && $is_full;
			$changed  = $changed || abs( $width - $desktop ) > 0.5;
		}
		if ( ! $changed ) {
			return 'none';
		}
		return $all_full ? 'stacked' : 'other';
	}

	/**
	 * Custom CSS that stacks a core/columns block and hides empty columns.
	 *
	 * @param bool $stack Whether to force stacking (core already stacks on phones).
	 */
	private static function stacking_css( bool $stack ): string {
		$rules = array();
		if ( $stack ) {
			$rules[] = '&.wp-block-columns { flex-wrap: wrap !important; }';
			$rules[] = '&.wp-block-columns > .wp-block-column { flex-basis: 100% !important; }';
		}
		$rules[] = '&.wp-block-columns > .wp-block-column:empty { display: none; }';
		return implode( ' ', $rules );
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
		$attrs        = $ctx->styled( $node, 'core/column', $attrs );
		$is_share     = $width > 0 && $width < 99.5;
		$pads_wrapper = empty( $node->props['outer_padding'] );
		if ( $is_share && $pads_wrapper ) {
			$attrs = self::column_padding( $attrs, $width / 100 );
		}
		return array( $ctx->make( 'core/column', $attrs, $ctx->children( $node ) ) );
	}

	/**
	 * Builders pad a column's inner wrapper, so percentages are of the
	 * column's width; on core/column they are of the row's. Percentages are
	 * scaled by the column's share of the row (desktop values only: stacked
	 * columns are as wide as the row).
	 *
	 * @param array<string, mixed> $attrs Column attributes.
	 * @param float                $share Column width / row width.
	 * @return array<string, mixed>
	 */
	private static function column_padding( array $attrs, float $share ): array {
		$padding = $attrs['style']['spacing']['padding'] ?? null;
		if ( ! is_array( $padding ) ) {
			return $attrs;
		}
		foreach ( $padding as $side => $value ) {
			$is_percent = is_string( $value ) && (bool) preg_match( '/^(-?\d*\.?\d+)%$/', $value, $found );
			if ( $is_percent ) {
				$attrs['style']['spacing']['padding'][ $side ] = round( (float) $found[1] * $share, 2 ) . '%';
			}
		}
		return $attrs;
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
		$blocks = self::trailing_margin( $blocks, (string) ( $node->props['trailing_margin'] ?? '' ), $ctx );
		if ( self::is_plain( $node ) ) {
			return $blocks;
		}
		$is_single      = 1 === count( $blocks );
		$has_box_styles = self::has_box_styles( $node );
		$restyles       = in_array( $blocks[0]->name, array( 'core/paragraph', 'core/heading', 'core/list', 'core/quote', 'core/table' ), true );
		if ( $is_single && $restyles && ! $has_box_styles ) {
			return array( self::restyle( $blocks[0], $node, $ctx ) );
		}
		$aligned = self::text_aligned( $blocks, $node, $ctx );
		$options = $aligned === $blocks ? array() : array( 'skip' => array( 'typography.textAlign' ) );
		$attrs   = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ), $options );
		return array( $ctx->make( 'core/group', $attrs, $aligned ) );
	}

	/**
	 * Text alignment of a text element made of several blocks. Groups have no
	 * text alignment, so it goes onto each paragraph and heading inside
	 * (per viewport, like the element's own setting).
	 *
	 * @param array<int, Block> $blocks Blocks of the text.
	 * @param Node              $node   Text node.
	 * @param MapContext        $ctx    Context.
	 * @return array<int, Block>
	 */
	private static function text_aligned( array $blocks, Node $node, MapContext $ctx ): array {
		$align = new StyleSet();
		foreach ( StyleSet::STATES as $state ) {
			$value = $node->styles->get( $state )['typography.textAlign'] ?? '';
			if ( '' !== $value ) {
				$align->set( $state, 'typography.textAlign', $value );
			}
		}
		if ( $align->is_empty() ) {
			return $blocks;
		}
		$align_node = new Node( $node->type, $node->source, styles: $align, path: $node->path );
		$aligned    = array();
		foreach ( $blocks as $block ) {
			$is_text     = in_array( $block->name, array( 'core/paragraph', 'core/heading' ), true );
			$has_own     = isset( $block->input['style']['typography']['textAlign'] );
			$takes_align = $is_text && ! $has_own;
			$aligned[]   = $takes_align ? self::restyle( $block, $align_node, $ctx ) : $block;
		}
		return $aligned;
	}

	/**
	 * Space the builder keeps after a text element's last paragraph (e.g. Avada's
	 * paragraph margin), as the bottom margin of that paragraph. It merges with
	 * the block gap and with a negative top margin of the next block, as in the builder.
	 *
	 * @param array<int, Block> $blocks Blocks of the text.
	 * @param string            $margin Margin ('' for none).
	 * @param MapContext        $ctx    Context.
	 * @return array<int, Block>
	 */
	private static function trailing_margin( array $blocks, string $margin, MapContext $ctx ): array {
		$last         = end( $blocks );
		$index        = array_key_last( $blocks );
		$is_paragraph = $last instanceof Block && 'core/paragraph' === $last->name;
		if ( '' === $margin || ! $is_paragraph ) {
			return $blocks;
		}
		$input   = $last->input;
		$has_own = isset( $input['style']['spacing']['margin']['bottom'] );
		if ( $has_own ) {
			return $blocks;
		}
		$input['style']['spacing']['margin']['bottom'] = $margin;
		$blocks[ $index ]                              = $ctx->make( $last->name, $input, $last->inner_blocks );
		return $blocks;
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
		$is_ordered = ! empty( $node->props['ordered'] );
		$attrs      = $ctx->styled( $node, 'core/list', $is_ordered ? array( 'ordered' => true ) : array() );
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
		$ratio   = (string) ( $node->props['aspect_ratio'] ?? '' );
		$crop    = '' !== $ratio ? array(
			'aspectRatio' => $ratio,
			'scale'       => 'cover',
		) : array();
		$images  = array();
		foreach ( (array) ( $node->props['images'] ?? array() ) as $image ) {
			$image['link'] = (string) ( $image['link'] ?? ( 'media' === $link_to ? 'media' : '' ) );
			$attrs         = Media::image_attrs( (array) $image ) + $crop;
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
		$attrs          = $ctx->styled( $node, 'core/gallery', $attrs );
		$per_row        = (int) ( $attrs['columns'] ?? 3 );
		$has_short_row  = 0 !== count( $images ) % max( 1, $per_row );
		$has_custom_css = $ctx->caps->has_feature( 'block_custom_css' );
		if ( $has_short_row && $has_custom_css ) {
			// Builder galleries keep their grid; core stretches a short last row.
			$attrs = self::with_css( $attrs, '& figure.wp-block-image{flex-grow:0 !important}' );
		}
		return array( $ctx->make( 'core/gallery', $attrs, $images ) );
	}

	/**
	 * Adds a rule to a block's custom CSS (style.css, WP 7.0+) after its own.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @param string               $css   Rule ('&' is the block).
	 * @return array<string, mixed>
	 */
	private static function with_css( array $attrs, string $css ): array {
		$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $css );
		return $attrs;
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
	 * Icon with inline SVG → core/html (size, color, alignment); others are rendered by the builder.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function icon( Node $node, MapContext $ctx ): array {
		$svg = (string) ( $node->props['svg'] ?? '' );
		if ( '' === $svg ) {
			return $ctx->fallback( $node );
		}
		$size  = (string) ( $node->props['size'] ?? '' );
		$color = (string) ( $node->props['color'] ?? '' );
		$align = (string) ( $node->props['align'] ?? '' );
		$box   = array( 'line-height:0' );
		if ( in_array( $align, array( 'left', 'center', 'right' ), true ) ) {
			$box[] = 'text-align:' . $align;
		}
		$is_color = (bool) preg_match( '/^(#[0-9a-f]{3,8}|(rgba?|hsla?)\([0-9.,%\s]+\)|[a-z]+)$/i', $color );
		if ( $is_color ) {
			$box[] = 'color:' . $color;
		}
		$is_size = (bool) preg_match( '/^\d+(\.\d+)?(px|em|rem)$/', $size );
		$attrs   = $is_size ? sprintf( ' width="%1$s" height="%1$s"', $size ) : ' width="1em" height="1em"';
		$svg     = (string) preg_replace( '/^<svg /', '<svg' . $attrs . ' fill="currentColor" ', $svg );
		$url     = (string) ( $node->props['url'] ?? '' );
		if ( '' !== $url ) {
			$svg = '<a href="' . esc_url( $url ) . '" style="color:inherit">' . $svg . '</a>';
		}
		$markup = '<div class="bbb-icon" style="' . esc_attr( implode( ';', $box ) ) . '">' . $svg . '</div>';
		return array( $ctx->make( 'core/html', array( 'content' => $markup ) ) );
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
		$source = (int) ( $node->props['ref'] ?? 0 );
		$part   = $ctx->part( $source );
		if ( null !== $part ) {
			$is_area = in_array( $part['area'], array( 'header', 'footer' ), true );
			$attrs   = array( 'slug' => $part['slug'] );
			if ( $is_area ) {
				$attrs['tagName'] = $part['area'];
			}
			return array( $ctx->make( 'core/template-part', $attrs ) );
		}
		$pattern = $ctx->pattern( $source );
		if ( $pattern <= 0 ) {
			return $ctx->fallback( $node, 'pattern not converted' );
		}
		return array( $ctx->make( 'core/block', array( 'ref' => $pattern ) ) );
	}

	/**
	 * Theme element → core theme block or structure (D50, see ThemeBuilders).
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
		return ThemeBuilders::build( $node, $ctx, $block );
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

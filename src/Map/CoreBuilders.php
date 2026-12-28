<?php
/**
 * Block builders for every IR type.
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
		return self::floating( $node, self::section( $node, $ctx ), $ctx );
	}

	/**
	 * A container's blocks.
	 *
	 * @param Node       $node Container.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function section( Node $node, MapContext $ctx ): array {
		$props = $node->props;
		if ( ! empty( $props['featured_background'] ) ) {
			return self::featured_cover( $node, $ctx );
		}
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
			$attrs          = self::sticky( $node->props, self::flush_top( $attrs ) );
		}
		$tag = strtolower( (string) ( $props['tag'] ?? 'div' ) );
		if ( 'div' !== $tag && in_array( $tag, self::GROUP_TAGS, true ) ) {
			$attrs['tagName'] = $tag;
		}
		if ( $has_label ) {
			$attrs['metadata'] = array( 'name' => (string) $props['label'] );
		}
		$gap      = (string) ( $props['gap'] ?? '' );
		$line_gap = (string) ( $props['line_gap'] ?? '' );
		$wraps    = 'wrap' === ( $attrs['layout']['flexWrap'] ?? '' ) && '' !== $line_gap && $line_gap !== $gap;
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = $wraps ? array(
				'top'  => $line_gap,
				'left' => $gap,
			) : $gap;
		}
		$attrs      = self::viewport_layout( $props, $attrs, $ctx );
		$link_color = (string) ( $props['link_color'] ?? '' );
		if ( '' !== $link_color ) {
			$attrs['style']['elements']['link']['color']['text'] = $link_color;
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
	 * Stacking level of a floating section the builder gives none.
	 */
	private const FLOAT_Z_INDEX = '10';

	/**
	 * A top-level section that lies over what follows it, like a header over
	 * the first section: it takes no room in the page, and stays where
	 * it would start. Screens it does not float on keep it in the page;
	 * WordPress before 7.2 has no CSS per screen, there it floats on all of
	 * them when it does on desktops.
	 *
	 * @param Node              $node   Container (props floats: screen → bool, z_index).
	 * @param array<int, Block> $blocks Its blocks.
	 * @param MapContext        $ctx    Context.
	 * @return array<int, Block>
	 */
	private static function floating( Node $node, array $blocks, MapContext $ctx ): array {
		$floats       = (array) ( $node->props['floats'] ?? array() );
		$is_top_level = ! str_contains( $node->path, '/' );
		$is_one_block = 1 === count( $blocks );
		$floats_here  = in_array( true, $floats, true );
		if ( ! $is_top_level || ! $is_one_block || ! $floats_here ) {
			return $blocks;
		}
		if ( ! $ctx->caps->has_feature( 'block_custom_css' ) ) {
			$ctx->drop( 'floating position', 'feature:block_custom_css' );
			return $blocks;
		}
		$z_index   = (string) ( $node->props['z_index'] ?? self::FLOAT_Z_INDEX );
		$on        = 'position:absolute;top:auto;width:100%;box-sizing:border-box;z-index:' . $z_index . ';';
		$off       = 'position:static;width:auto;';
		$on_base   = ! empty( $floats['base'] );
		$per_sizes = $ctx->caps->has_feature( 'responsive_css' );
		$block     = $blocks[0];
		$attrs     = $block->attrs;
		if ( $on_base ) {
			$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $on );
		}
		foreach ( array(
			'tablet' => '@tablet',
			'mobile' => '@mobile',
		) as $state => $key ) {
			$on_here   = ! empty( $floats[ $state ] );
			$changes   = $on_here !== $on_base;
			$can_write = $changes && $per_sizes;
			if ( $can_write ) {
				$css                           = '&{' . ( $on_here ? $on : $off ) . '}';
				$attrs['style'][ $key ]['css'] = BlockCss::merge( (string) ( $attrs['style'][ $key ]['css'] ?? '' ), $css );
			} elseif ( $changes ) {
				$ctx->drop( $state . ' floating position', 'feature:responsive_css' );
			}
		}
		$ctx->note( 'floats over the following content' );
		return array( $ctx->make( $block->name, $attrs, $block->inner_blocks ) );
	}

	/**
	 * A section with the featured image of the shown post as its background:
	 * a cover. The section's own image stays behind it, for posts without one.
	 *
	 * @param Node       $node Container.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	private static function featured_cover( Node $node, MapContext $ctx ): array {
		$is_top_level = ! str_contains( $node->path, '/' );
		$base         = $node->styles->get( 'base' );
		$has_fallback = isset( $base['background.image'] ) || isset( $base['color.background'] );
		$behind       = array( 'background.image', 'background.position', 'background.size', 'background.repeat', 'color.background' );
		$height       = self::cover_height( (string) ( $base['dimensions.minHeight'] ?? '' ) );
		$has_height   = null !== $height && '%' !== $height[1];
		$heights      = $node->styles;
		$on_screens   = isset( $heights->get( 'tablet' )['dimensions.minHeight'] ) || isset( $heights->get( 'mobile' )['dimensions.minHeight'] );
		$is_inside    = $on_screens && array() === $node->children;
		$inside       = array();
		if ( $is_inside ) {
			// A cover has one height for all screens: an empty box inside has the height of each.
			$has_height = false;
			$styles     = new StyleSet();
			foreach ( self::take_height( clone $node->styles ) as $state => $own ) {
				$styles->set( $state, 'dimensions.minHeight', $own );
			}
			$inside = $ctx->convert( new Node( 'container', $node->source, array( 'layout' => 'legacy' ), $styles, path: $node->path . '/height' ) );
		}
		$attrs = array(
			'useFeaturedImage' => true,
			'dimRatio'         => 0,
			'isDark'           => false,
			// Core's covers are 430px high unless set; the builder's are as high as their content.
			'minHeight'        => $has_height ? $height[0] : 50,
			'layout'           => self::container_layout( $node, $is_top_level ),
			'style'            => array( 'color' => array( 'text' => 'inherit' ) ),
		);
		if ( $has_height && 'px' !== $height[1] ) {
			$attrs['minHeightUnit'] = $height[1];
		}
		if ( $is_top_level ) {
			$attrs['align'] = 'full';
			$attrs          = self::sticky( $node->props, self::flush_top( $attrs ) );
		}
		$attrs = array_merge( $attrs, self::cover_overlay( (string) ( $base['background.gradient'] ?? '' ) ) );
		$skip  = array_merge( $behind, array( 'dimensions.minHeight', 'background.gradient', 'background.blendMode' ) );
		$attrs = $ctx->styled( $node, 'core/cover', $attrs, array( 'skip' => $skip ) );
		$attrs = $ctx->with_heading_colors( self::blended( $attrs, (string) ( $base['background.blendMode'] ?? '' ), $ctx ) );
		$cover = $ctx->make( 'core/cover', $attrs, $is_inside ? $inside : $ctx->children( $node ) );
		if ( ! $has_fallback ) {
			return array( $cover );
		}
		$group = array( 'layout' => array( 'type' => 'default' ) );
		if ( $is_top_level ) {
			$group['align'] = 'full';
			$group          = self::flush_top( $group );
		}
		$group = $ctx->styled(
			$node,
			'core/group',
			$group,
			array(
				'only'       => $behind,
				'user'       => false,
				'visibility' => false,
				'css'        => false,
				'effects'    => false,
			)
		);
		return array( $ctx->make( 'core/group', $group, array( $cover ) ) );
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
	 * A section that stays at the top while scrolling, and above the sections
	 * after it (block support "position").
	 *
	 * @param array<string, mixed> $props Container props: is_sticky.
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private static function sticky( array $props, array $attrs ): array {
		if ( ! empty( $props['is_sticky'] ) ) {
			$attrs['style']['position'] = array(
				'type' => 'sticky',
				'top'  => '0px',
			);
		}
		return $attrs;
	}

	/**
	 * Background styles a cover takes over.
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
	 * overlay or a fixed attachment, and a minimum height. Without a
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
		// A group can only center content that is as wide as itself; a cover keeps the content width.
		$is_placed = in_array( (string) ( $node->props['valign'] ?? '' ), array( 'center', 'bottom' ), true ) && 'legacy' === ( $node->props['layout'] ?? '' );
		$is_image  = $has_image && ( $has_effect || $is_placed );
		return ( $has_video || $is_image ) && $has_height;
	}

	/**
	 * Container with a background image and overlay → core/cover: the image,
	 * the overlay as overlay color or gradient with its opacity, the minimum
	 * height, parallax for a fixed image.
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
			$attrs          = self::sticky( $node->props, self::flush_top( $attrs ) );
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
		$attrs = $ctx->with_heading_colors( self::blended( $attrs, (string) ( $base['background.blendMode'] ?? '' ), $ctx ) );
		return array( $ctx->make( 'core/cover', $attrs, $inner ) );
	}

	/**
	 * Blend mode of a cover's overlay.
	 *
	 * @param array<string, mixed> $attrs Cover attributes.
	 * @param string               $mode  CSS blend mode.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function blended( array $attrs, string $mode, MapContext $ctx ): array {
		$blend = strtolower( trim( $mode ) );
		$keeps = in_array( 'background.blendMode', self::cover_styles( $ctx->caps ), true );
		// A keyword only: the value goes into the block's CSS as is.
		$is_blend_mode = in_array( $blend, self::BLEND_MODES, true );
		if ( $is_blend_mode && $keeps ) {
			return self::with_css( $attrs, '& .wp-block-cover__background{mix-blend-mode:' . $blend . '}' );
		}
		$is_unknown_blend = '' !== $blend && ! $is_blend_mode;
		if ( $is_unknown_blend && $keeps ) {
			$ctx->drop( 'background blend mode' );
		}
		return $attrs;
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
			return array( self::row_layout( $node, $is_top_level ), self::row_columns( $node, $ctx ), true );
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
	 * background of an inner group that holds the padding and content.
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
	 * inner flex group, like the builder's inner box.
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
		// The inner box places the content: changes per screen and the height belong to it.
		foreach ( array( '@tablet', '@mobile' ) as $screen ) {
			if ( isset( $attrs['style'][ $screen ] ) ) {
				$inner['style'][ $screen ] = $attrs['style'][ $screen ];
				unset( $attrs['style'][ $screen ] );
			}
		}
		$styles      = clone $node->styles;
		$is_vertical = 'vertical' === ( $attrs['layout']['orientation'] ?? '' );
		$is_placed   = $is_vertical ? isset( $attrs['layout']['verticalAlignment'] ) : 'top' !== ( $attrs['layout']['verticalAlignment'] ?? 'top' );
		if ( $is_placed ) {
			$inner = self::with_heights( self::take_height( $styles ), $inner, $ctx );
		}
		$attrs['layout'] = array(
			'type'        => 'constrained',
			'contentSize' => $content_size,
		);
		$node            = new Node( $node->type, $node->source, $node->props, $styles, $node->visibility, $node->children, $node->raw, $node->path );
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
			// A column whose items stretch is plain block flow.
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
	 * Gap, direction and wrapping of a container on tablets and phones, where
	 * they differ from the desktop (WordPress 7.1+).
	 *
	 * @param array<string, mixed> $props Container props: gap_*, direction_*, wrap_* per screen.
	 * @param array<string, mixed> $attrs Attributes so far, with the layout.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function viewport_layout( array $props, array $attrs, MapContext $ctx ): array {
		$layout    = (array) ( $attrs['layout'] ?? array() );
		$is_flex   = 'flex' === ( $layout['type'] ?? '' );
		$is_row    = $is_flex && 'vertical' !== ( $layout['orientation'] ?? 'horizontal' );
		$can_do    = $ctx->caps->has_feature( 'responsive_styles' );
		$gap       = '';
		$size      = '';
		$direction = '';
		$wrap      = '';
		$place     = '';
		$align     = (string) ( $props['align'] ?? '' );
		$justify   = (string) ( $props['justify'] ?? '' );
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$changes = array();
			// What phones do not set they take over from tablets.
			$gap       = self::own_or( $props, 'gap_' . $state, $gap );
			$size      = self::own_or( $props, 'content_size_' . $state, $size );
			$direction = self::own_or( $props, 'direction_' . $state, $direction );
			$wrap      = self::own_or( $props, 'wrap_' . $state, $wrap );
			if ( '' !== $gap ) {
				$changes['spacing']['blockGap'] = $gap;
			}
			$is_narrow = 'constrained' === ( $layout['type'] ?? '' );
			$has_size  = '' !== $size && $is_narrow;
			if ( $has_size ) {
				$changes['layout']['contentSize'] = $size;
			}
			$place    = self::own_or( $props, 'content_justify_' . $state, $place );
			$is_moved = $is_narrow && '' !== $place && ( $layout['justifyContent'] ?? '' ) !== $place;
			if ( $is_moved ) {
				$changes['layout']['justifyContent'] = $place;
			}
			$align       = self::own_or( $props, 'align_' . $state, $align );
			$justify     = self::own_or( $props, 'justify_' . $state, $justify );
			$is_vertical = '' === $direction ? ! $is_row : str_starts_with( $direction, 'column' );
			$turns       = $is_flex && $is_vertical === $is_row;
			$main        = self::JUSTIFY[ $is_row ? $justify : $align ] ?? '';
			$is_moved    = $is_flex && ! $turns && '' !== $main && ( $layout['justifyContent'] ?? '' ) !== $main;
			if ( $is_moved ) {
				$changes['layout']['justifyContent'] = $main;
			}
			if ( $turns ) {
				$changes['layout']['orientation']    = $is_vertical ? 'vertical' : 'horizontal';
				$changes['layout']['justifyContent'] = $is_vertical ? ( self::JUSTIFY[ $align ] ?? 'stretch' ) : ( self::JUSTIFY[ $justify ] ?? 'left' );
			}
			$knows_wrap = '' !== $direction;
			$wraps      = $knows_wrap && $is_row && ! $is_vertical && ( 'wrap' === $wrap || ( 'mobile' === $state && 'nowrap' !== $wrap ) );
			$wraps_now  = $wraps && 'nowrap' === ( $layout['flexWrap'] ?? '' );
			if ( $wraps_now && $ctx->caps->has_feature( 'responsive_css' ) ) {
				// Core can turn wrapping off for one screen size, not on.
				$changes['css'] = '&{flex-wrap:wrap !important}';
			}
			// The children were placed in the desktop order; this screen shows them the other way round.
			$is_flipped    = ! empty( $props[ 'flip_' . $state ] );
			$has_css       = $ctx->caps->has_feature( 'responsive_css' );
			$shows_flipped = $is_flipped && $is_flex && $has_css;
			if ( $shows_flipped ) {
				$reverse        = ( $is_vertical ? 'column' : 'row' ) . '-reverse';
				$changes['css'] = trim( ( $changes['css'] ?? '' ) . '&{flex-direction:' . $reverse . ' !important}' );
			} elseif ( $is_flipped ) {
				$ctx->drop( $state . ' order', $has_css ? '' : 'feature:responsive_css' );
			}
			if ( array() === $changes ) {
				continue;
			}
			if ( ! $can_do ) {
				$ctx->drop( $state . ' layout', 'feature:responsive_styles' );
				continue;
			}
			$attrs['style'][ '@' . $state ] = array_replace_recursive( (array) ( $attrs['style'][ '@' . $state ] ?? array() ), $changes );
		}
		return $attrs;
	}

	/**
	 * A prop's value, or another one where it is not set.
	 *
	 * @param array<string, mixed> $props    Props.
	 * @param string               $key      Key.
	 * @param string               $fallback Value where it is not set.
	 */
	private static function own_or( array $props, string $key, string $fallback ): string {
		$own = (string) ( $props[ $key ] ?? '' );
		return '' !== $own ? $own : $fallback;
	}

	/**
	 * The minimum height of a box for the block inside that places the content
	 * in it. Space around the content is part of the box's height.
	 *
	 * @param StyleSet $styles Styles of the box; the height is taken off.
	 * @return array<string, string> Height per state.
	 */
	private static function take_height( StyleSet $styles ): array {
		$heights = array();
		$around  = array();
		foreach ( array( 'base', 'tablet', 'mobile' ) as $state ) {
			$values = $styles->get( $state );
			$height = (string) ( $values['dimensions.minHeight'] ?? '' );
			foreach ( array( 'top', 'bottom' ) as $side ) {
				$padding         = (string) ( $values[ 'spacing.padding.' . $side ] ?? $around[ $side ] ?? '' );
				$around[ $side ] = $padding;
			}
			if ( '' === $height ) {
				continue;
			}
			// Percentages of a padding are of the width, those of a height are not.
			$paddings = array_filter( $around, static fn( string $padding ): bool => (float) $padding > 0 );
			$paddings = array_map( static fn( string $padding ): string => (string) preg_replace( '/%$/', 'vw', $padding ), $paddings );
			$styles->remove( $state, 'dimensions.minHeight' );
			$heights[ $state ] = array() === $paddings ? $height : 'calc(' . implode( ' - ', array( $height, ...array_values( $paddings ) ) ) . ')';
		}
		return $heights;
	}

	/**
	 * Attributes with minimum heights per screen size.
	 *
	 * @param array<string, string> $heights Height per state.
	 * @param array<string, mixed>  $attrs   Attributes so far.
	 * @param MapContext            $ctx     Context.
	 * @return array<string, mixed>
	 */
	private static function with_heights( array $heights, array $attrs, MapContext $ctx ): array {
		foreach ( $heights as $state => $height ) {
			if ( 'base' === $state ) {
				$attrs['style']['dimensions']['minHeight'] = $height;
			} elseif ( $ctx->caps->has_feature( 'responsive_styles' ) ) {
				$attrs['style'][ '@' . $state ]['dimensions']['minHeight'] = $height;
			}
		}
		$reaches_phones = isset( $heights['tablet'] ) && ! isset( $heights['mobile'] );
		return $reaches_phones ? self::with_heights( array( 'mobile' => $heights['tablet'] ), $attrs, $ctx ) : $attrs;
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
		$attrs        = array( 'layout' => self::row_layout( $node, $is_top_level ) );
		if ( $is_top_level ) {
			$attrs['align'] = 'full';
			$attrs          = self::sticky( $node->props, self::flush_top( $attrs ) );
		}
		if ( self::is_plain( $node ) && ! $is_top_level ) {
			return self::row_columns( $node, $ctx );
		}
		$styles  = clone $node->styles;
		$heights = isset( $node->props['direction_tablet'] ) ? self::take_height( $styles ) : array();
		$node    = new Node( $node->type, $node->source, $node->props, $styles, $node->visibility, $node->children, $node->raw, $node->path );
		$attrs   = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, self::row_columns( $node, $ctx, $heights ) ) );
	}

	/**
	 * Layout of the group around a row of containers: the container's own
	 * content width, the whole width, or the theme's wide size when unknown.
	 *
	 * @param Node $node         Row container.
	 * @param bool $is_top_level Top-level container.
	 * @return array<string, string>
	 */
	private static function row_layout( Node $node, bool $is_top_level ): array {
		$content_size = (string) ( $node->props['content_size'] ?? '' );
		$is_boxed     = '' !== $content_size;
		$is_full      = ! $is_boxed && ! empty( $node->props['full_width'] );
		if ( $is_full || ! ( $is_top_level || $is_boxed ) ) {
			return array( 'type' => 'default' );
		}
		return array(
			'type'        => 'constrained',
			'contentSize' => $is_boxed ? $content_size : 'var(--wp--style--global--wide-size)',
		);
	}

	/**
	 * The containers of a row as core/columns.
	 *
	 * @param Node                  $node    Row container.
	 * @param MapContext            $ctx     Context.
	 * @param array<string, string> $heights Minimum height of the row per state.
	 * @return array<int, Block>
	 */
	private static function row_columns( Node $node, MapContext $ctx, array $heights = array() ): array {
		$columns = array();
		$widths  = self::row_widths( $node );
		foreach ( $node->children as $index => $child ) {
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
			$own_align = (string) ( $child->props['self_align'] ?? '' );
			$row_align = self::ALIGN_ITEMS[ '' !== $own_align ? $own_align : (string) ( $node->props['align'] ?? '' ) ] ?? '';
			$width     = self::margins_inside( $child, $styles, $widths[ $index ] );
			$content   = self::column_content( $child, $styles, $widths[ $index ]['width'] );
			$gaps      = $content === $child->children ? array_intersect_key( $child->props, array_flip( array( 'gap', 'gap_tablet', 'gap_mobile' ) ) ) : array();
			$columns[] = new Node(
				'column',
				$child->source,
				array(
					'valign'        => self::column_place( $child, $row_align ),
					// A container pads itself: its percentages are of the row already.
					'outer_padding' => true,
					'row_px'        => str_ends_with( (string) ( $node->props['content_size'] ?? '' ), 'px' ) ? (float) $node->props['content_size'] : self::ROW,
				) + $width + $gaps + array_intersect_key( $child->props, array_flip( array( 'className', 'anchor', 'z_index' ) ) ),
				$styles,
				$child->visibility,
				$content,
				$child->raw,
				$child->path
			);
			if ( $margins['right'] > 0 ) {
				$columns[] = self::spacer_column( $child, 'right', $margins['right'] );
			}
		}
		$keeps_line = 'wrap' !== ( $node->props['wrap'] ?? '' );
		if ( $keeps_line ) {
			$columns = self::fitted( $columns );
		}
		$props = array_intersect_key( $node->props, array_flip( array( 'gap_tablet', 'gap_mobile', 'flip_tablet', 'flip_mobile' ) ) );
		$gap   = (string) ( $node->props['gap'] ?? '' );
		if ( '' !== $gap ) {
			$props['row_gap'] = $gap;
		}
		if ( array() !== $heights ) {
			$props['heights'] = $heights;
		}
		$justify   = self::JUSTIFY[ (string) ( $node->props['justify'] ?? '' ) ] ?? '';
		$is_placed = in_array( $justify, array( 'center', 'right', 'space-between' ), true );
		$total     = array_sum( array_map( static fn( array $width ): float => self::percent( $width['width'] ), $widths ) );
		$fills_row = $total > 99 || in_array( '', array_column( $widths, 'width' ), true );
		$wraps     = 'wrap' === ( $node->props['wrap'] ?? '' );
		if ( $wraps && $fills_row ) {
			// Each line of a wrapping row is placed by itself.
			$lines     = self::column_rows( $columns );
			$totals    = array_map( static fn( array $line ): float => array_sum( array_map( static fn( Node $column ): float => self::percent( (string) ( $column->props['width'] ?? '' ) ), $line ) ), $lines );
			$has_sizes = ! in_array( '', array_column( $widths, 'width' ), true );
			$fills_row = ! $has_sizes || max( $totals ) > 99;
		}
		$needs_placed = $is_placed && ! $fills_row;
		if ( $needs_placed ) {
			$props['justify'] = $justify;
		}
		$row = new Node( 'columns', new SourceInfo( $node->source->builder, $node->source->element, $node->source->id . '-row', $node->source->version ), $props, children: $columns, path: $node->path . '/row' );
		$ctx->note( 'row of containers shown as columns' );
		return $ctx->convert( $row );
	}

	/**
	 * Margins of a box as padding of its column, which has no margins. Only
	 * where no background or border shows the difference.
	 *
	 * @param Node                  $child  Box.
	 * @param StyleSet              $styles Styles of the column, changed in place.
	 * @param array<string, string> $width  Widths per screen size.
	 * @return array<string, string> Widths with side margins in px included.
	 */
	private static function margins_inside( Node $child, StyleSet $styles, array $width ): array {
		$knows_all = isset( $child->props['direction_tablet'] );
		$base      = $styles->get( 'base' );
		$is_shown  = array() !== array_filter( array_keys( $base ), static fn( string $property ): bool => (bool) preg_match( '/^(color\.(background|gradient)|background|border|shadow)/', $property ) );
		if ( ! $knows_all || $is_shown ) {
			return $width;
		}
		$screens = array(
			'base'   => 'width',
			'tablet' => 'tablet_width',
			'mobile' => 'mobile_width',
		);
		$margins = array();
		foreach ( $screens as $state => $key ) {
			$values     = $styles->get( $state );
			$side_space = 0.0;
			foreach ( array( 'top', 'right', 'bottom', 'left' ) as $side ) {
				$own              = (string) ( $values[ 'spacing.margin.' . $side ] ?? '' );
				$margins[ $side ] = '' !== $own ? $own : ( $margins[ $side ] ?? '' );
				$styles->remove( $state, 'spacing.margin.' . $side );
				$margin  = $margins[ $side ];
				$padding = (string) ( $values[ 'spacing.padding.' . $side ] ?? '' );
				$has_own = '' !== $own || '' !== $padding;
				if ( ! $has_own ) {
					continue;
				}
				$inner   = self::padding_at( $child->styles, $state, $side );
				$has_pad = (float) $inner > 0;
				if ( (float) $margin <= 0 ) {
					// A margin taken off on smaller screens leaves only the padding.
					$styles->set( $state, 'spacing.padding.' . $side, $has_pad ? $inner : '0px' );
					continue;
				}
				$styles->set( $state, 'spacing.padding.' . $side, $has_pad ? 'calc(' . $margin . ' + ' . $inner . ')' : $margin );
				$is_side     = in_array( $side, array( 'left', 'right' ), true ) && str_ends_with( $margin, 'px' );
				$side_space += $is_side ? (float) $margin : 0.0;
			}
			$has_pixels = str_ends_with( (string) ( $width[ $key ] ?? '' ), 'px' );
			if ( $has_pixels && $side_space > 0 ) {
				$width[ $key ] = ( (float) $width[ $key ] + $side_space ) . 'px';
			}
		}
		return $width;
	}

	/**
	 * Padding of a box on a screen size, taken over from larger screens.
	 *
	 * @param StyleSet $styles Styles.
	 * @param string   $state  base, tablet or mobile.
	 * @param string   $side   Side.
	 */
	private static function padding_at( StyleSet $styles, string $state, string $side ): string {
		$value = '';
		foreach ( array( 'base', 'tablet', 'mobile' ) as $screen ) {
			$value = (string) ( $styles->get( $screen )[ 'spacing.padding.' . $side ] ?? $value );
			if ( $screen === $state ) {
				break;
			}
		}
		return $value;
	}

	/**
	 * Widths of the boxes of a row on each screen size. A box without a width
	 * asks for the whole row; boxes that do not fit next to each other shrink
	 * in proportion, except the ones that keep their size.
	 *
	 * @param Node $node Row container.
	 * @return array<int, array<string, string>> Per box: width, and tablet_width and mobile_width where known.
	 */
	private static function row_widths( Node $node ): array {
		$boxes     = array_map( static fn( Node $child ): array => $child->props, $node->children );
		$knows_all = isset( $node->props['direction_tablet'] );
		$desktop   = array_map( static fn( array $props ): string => (string) ( $props['width'] ?? '' ), $boxes );
		if ( ! $knows_all ) {
			return array_map( static fn( string $width ): array => array( 'width' => $width ), $desktop );
		}
		$is_stuck = array_map( static fn( array $props ): bool => ! empty( $props['no_shrink'] ), $boxes );
		$wraps    = 'wrap' === ( $node->props['wrap'] ?? '' );
		$tablet   = array();
		$mobile   = array();
		foreach ( $boxes as $index => $props ) {
			$own      = (string) ( $props['tablet_width'] ?? '' );
			$tablet[] = '' !== $own ? $own : $desktop[ $index ];
			$phone    = (string) ( $props['mobile_width'] ?? '' );
			$mobile[] = '' !== $phone ? $phone : '100%';
		}
		$wraps_tablet = '' !== (string) $node->props['wrap_tablet'] ? 'wrap' === $node->props['wrap_tablet'] : $wraps;
		$keeps_lines  = 'nowrap' === $node->props['wrap_mobile'];
		$is_column    = static fn( string $state ): bool => str_starts_with( (string) $node->props[ 'direction_' . $state ], 'column' );
		$full         = array_fill( 0, count( $boxes ), '100%' );
		$desktop      = $wraps ? self::whole_row( $desktop ) : self::shrunk( $desktop, $is_stuck );
		$tablet       = $wraps_tablet ? self::whole_row( $tablet ) : self::shrunk( $tablet, $is_stuck );
		$tablet       = $is_column( 'tablet' ) ? $full : $tablet;
		$mobile       = $keeps_lines ? self::shrunk( $mobile, $is_stuck ) : $mobile;
		$mobile       = $is_column( 'mobile' ) ? $full : $mobile;
		$stacks       = ! $keeps_lines && self::needs_lines( $mobile, self::PHONE_ROW );
		$mobile       = $stacks ? $full : $mobile;
		$tablet       = $wraps_tablet && self::needs_lines( $tablet, self::TABLET_ROW ) ? $full : $tablet;
		$widths       = array();
		foreach ( array_keys( $boxes ) as $index ) {
			$widths[] = array(
				'width'        => $desktop[ $index ],
				'tablet_width' => $tablet[ $index ],
				'mobile_width' => $mobile[ $index ],
			);
		}
		return $widths;
	}

	/**
	 * Width of a row on small screens in px, to tell whether fixed widths fit next to each other.
	 */
	private const PHONE_ROW  = 340.0;
	private const TABLET_ROW = 740.0;

	/**
	 * Whether widths with units do not fit on one line.
	 *
	 * @param array<int, string> $widths Widths.
	 * @param float              $row    Width of the row in px.
	 */
	private static function needs_lines( array $widths, float $row ): bool {
		$shares    = array_map( static fn( string $width ): float => self::percent( $width ), $widths );
		$has_units = in_array( 0.0, $shares, true );
		$total     = array_sum( array_map( static fn( string $width ): float => self::pixels( $width, $row ), $widths ) );
		return $has_units && $total > $row + 1;
	}

	/**
	 * Roughly how many px a length takes: px, percent of the row, sums of them.
	 *
	 * @param string $length Length or calc() sum.
	 * @param float  $row    Width of the row in px.
	 */
	private static function pixels( string $length, float $row ): float {
		preg_match_all( '/(\d+(?:\.\d+)?)(px|%|vw|r?em)/', $length, $parts, PREG_SET_ORDER );
		$total = 0.0;
		foreach ( $parts as $part ) {
			$total += (float) $part[1] * match ( $part[2] ) {
				'px'    => 1,
				'%'     => $row / 100,
				'vw'    => 14.4,
				default => 16,
			};
		}
		return $total;
	}

	/**
	 * Widths where an unset one is the whole row.
	 *
	 * @param array<int, string> $widths Widths.
	 * @return array<int, string>
	 */
	private static function whole_row( array $widths ): array {
		return array_map( static fn( string $width ): string => '' !== $width ? $width : '100%', $widths );
	}

	/**
	 * Percentages that together are wider than the row, shrunk like flex items.
	 * Rows with other units keep theirs; a box without a width fills the rest.
	 *
	 * @param array<int, string> $widths   Widths ('' = whole row).
	 * @param array<int, bool>   $is_stuck Boxes that do not shrink.
	 * @return array<int, string>
	 */
	private static function shrunk( array $widths, array $is_stuck ): array {
		$shares    = array_map( static fn( string $width ): float => '' === $width ? 100.0 : self::percent( $width ), $widths );
		$has_units = in_array( 0.0, $shares, true );
		if ( $has_units ) {
			return $widths;
		}
		$over   = array_sum( $shares ) - 100;
		$flex   = 0.0;
		$result = array();
		foreach ( $shares as $index => $share ) {
			$flex += $is_stuck[ $index ] ? 0.0 : $share;
		}
		$shrinks = $over > 0.5 && $flex > $over;
		foreach ( $shares as $index => $share ) {
			$width    = $shrinks && ! $is_stuck[ $index ] ? $share * ( 1 - $over / $flex ) : $share;
			$result[] = round( $width, 2 ) . '%';
		}
		return $result;
	}

	/**
	 * Vertical place of a box in its row. A box as high as the row that puts
	 * its content in the middle or at the end is placed there itself, as long
	 * as no background shows how high it is.
	 *
	 * @param Node   $child     Box.
	 * @param string $row_align Alignment of the row.
	 */
	private static function column_place( Node $child, string $row_align ): string {
		$base           = $child->styles->get( 'base' );
		$has_background = isset( $base['color.background'] ) || isset( $base['background.image'] ) || isset( $base['color.gradient'] );
		$is_column      = in_array( (string) ( $child->props['direction'] ?? '' ), array( '', 'column' ), true );
		$own            = self::ALIGN_ITEMS[ (string) ( $child->props['justify'] ?? '' ) ] ?? '';
		$is_stretched   = in_array( $row_align, array( '', 'stretch' ), true );
		$is_moved       = in_array( $own, array( 'center', 'bottom' ), true );
		$places_itself  = $is_stretched && $is_column && $is_moved && ! $has_background;
		return $places_itself ? $own : $row_align;
	}

	/**
	 * Content of a box shown as a column. A column only stacks its content: a
	 * box with a layout or height of its own keeps them in a group inside.
	 *
	 * @param Node     $child  Box.
	 * @param StyleSet $styles Styles of the column; the height moves to the group.
	 * @param string   $width  Width of the column.
	 * @return array<int, Node>
	 */
	private static function column_content( Node $child, StyleSet $styles, string $width ): array {
		$props      = $child->props;
		$knows_all  = isset( $props['direction_tablet'] );
		$has_layout = in_array( $props['layout'] ?? '', array( 'flex', 'grid' ), true );
		$is_stacked = 'flex' === ( $props['layout'] ?? '' ) && self::flows_like_blocks( array( 'justify' => '' ) + $props );
		$inner      = new StyleSet();
		foreach ( self::take_height( clone $child->styles ) as $state => $height ) {
			$inner->set( $state, 'dimensions.minHeight', $height );
		}
		$is_centered = in_array( self::ALIGN_ITEMS[ (string) ( $props['justify'] ?? '' ) ] ?? '', array( 'center', 'bottom' ), true );
		$is_column   = in_array( (string) ( $props['direction'] ?? '' ), array( '', 'column' ), true );
		$fills       = $is_centered && $is_column && $has_layout && $inner->is_empty();
		if ( $fills ) {
			// The content is placed in the whole height of the column.
			$inner->set( 'base', 'dimensions.minHeight', '100%' );
		}
		$has_height = ! $inner->is_empty();
		$needs_box  = $knows_all && ( $has_height || ( $has_layout && ! $is_stacked ) );
		if ( ! $needs_box ) {
			return $child->children;
		}
		foreach ( array( 'base', 'tablet', 'mobile' ) as $state ) {
			$styles->remove( $state, 'dimensions.minHeight' );
		}
		unset( $props['className'], $props['anchor'], $props['tag'], $props['label'] );
		$size      = (string) ( $props['content_size'] ?? '' );
		$is_narrow = str_ends_with( $size, 'px' ) && (float) $size < self::pixels( '' !== $width ? $width : '100%', self::ROW );
		if ( ! $is_narrow ) {
			unset( $props['content_size'] );
		}
		$source = new SourceInfo( $child->source->builder, $child->source->element, $child->source->id . '-content', $child->source->version );
		return array( new Node( 'container', $source, $props, $inner, children: $child->children, path: $child->path . '/content' ) );
	}

	/**
	 * Columns of a row that does not wrap, narrowed to fit one line: the
	 * builder shrinks boxes whose widths and side margins add up to more
	 * than the row (only percent widths; others are left alone).
	 *
	 * @param array<int, Node> $columns Columns, margin columns included.
	 * @return array<int, Node>
	 */
	private static function fitted( array $columns ): array {
		$widths     = array_map( static fn( Node $column ): string => (string) ( $column->props['width'] ?? '' ), $columns );
		$all_shares = array() !== $widths && array() === array_filter( $widths, static fn( string $width ): bool => 1 !== preg_match( '/^\d+(\.\d+)?%$/', $width ) );
		$total      = array_sum( array_map( 'floatval', $widths ) );
		$is_over    = $total > 100.5;
		if ( ! $all_shares || ! $is_over ) {
			return $columns;
		}
		$fitted = array();
		foreach ( $columns as $column ) {
			$props          = $column->props;
			$props['width'] = round( (float) $props['width'] * 100 / $total, 2 ) . '%';
			$fitted[]       = new Node( $column->type, $column->source, $props, $column->styles, $column->visibility, $column->children, $column->raw, $column->path );
		}
		return $fitted;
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
			'width'        => $percent . '%',
			'tablet_width' => $percent . '%',
			'mobile_width' => '100%',
			'margin'       => $side,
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
			$blocks = array_merge( $blocks, self::column_row( $row, $ctx, $node->props ) );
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
			// Columns for phones or tablets take no space beside the others.
			$is_elsewhere = ! $child->visibility->desktop && $width < 99.5 && $total < 99.5;
			if ( $is_elsewhere ) {
				$row[] = $child;
				continue;
			}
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
	 * @param array<int, Node>     $row Column nodes.
	 * @param MapContext           $ctx Context.
	 * @param array<string, mixed> $props Props of the row: gap, content_px.
	 * @return array<int, Block>
	 */
	private static function column_row( array $row, MapContext $ctx, array $props = array() ): array {
		$first         = $row[0];
		$is_single     = 1 === count( $row );
		$width         = self::percent( (string) ( $first->props['width'] ?? '' ) );
		$is_sized      = (bool) preg_match( '/^\d+(\.\d+)?(px|r?em|vw)$/', (string) ( $first->props['width'] ?? '' ) );
		$is_full_width = $width >= 99.5 || ( 0.0 === $width && ! $is_sized );
		$is_column     = 'column' === $first->type;
		if ( $is_single && $is_full_width && $is_column ) {
			return $ctx->convert( self::column_as_container( $first ) );
		}
		$gap     = (string) ( $props['gap'] ?? '' );
		$attrs   = self::viewport_columns( $row, $ctx, $props );
		$has_gap = '' !== $gap;
		if ( $has_gap ) {
			[ $row, $margin, $top ]                = self::row_margin( self::inside_gap( $row, $gap, (float) ( $props['content_px'] ?? 0 ) ) );
			$attrs['style']['spacing']['blockGap'] = array(
				'top'  => '' !== $margin ? $margin : '0px',
				'left' => $gap,
			);
			if ( '' !== $margin ) {
				$attrs['style']['spacing']['margin']['bottom'] = $margin;
			}
			if ( '' !== $top ) {
				$attrs['style']['spacing']['margin']['top'] = $top;
			}
		}
		$total     = array_sum( array_map( static fn( Node $child ): float => self::percent( (string) ( $child->props['width'] ?? '' ) ), $row ) );
		$has_space = $total <= 99;
		$attrs     = self::row_placement( $attrs, $has_space ? $props : array_diff_key( $props, array( 'justify' => '' ) ), $ctx );
		$columns   = array();
		foreach ( $row as $child ) {
			$columns = array_merge( $columns, self::as_column( $child, $ctx ) );
		}
		if ( array() === $columns ) {
			return array();
		}
		return array( $ctx->make( 'core/columns', $attrs, $columns ) );
	}

	/**
	 * Gap of a row per screen size, and where columns narrower than the row stand.
	 *
	 * @param array<string, mixed> $attrs Attributes so far.
	 * @param array<string, mixed> $props Props of the row: row_gap, gap_tablet, gap_mobile, justify.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function row_placement( array $attrs, array $props, MapContext $ctx ): array {
		$gap = (string) ( $props['row_gap'] ?? '' );
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = array(
				'top'  => $gap,
				'left' => $gap,
			);
		}
		$can_do = $ctx->caps->has_feature( 'responsive_styles' );
		$own    = '';
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$own = self::own_or( $props, 'gap_' . $state, $own );
			if ( '' !== $own && $can_do ) {
				$attrs['style'][ '@' . $state ]['spacing']['blockGap'] = array(
					'top'  => $own,
					'left' => $own,
				);
			}
		}
		$attrs   = self::with_heights( (array) ( $props['heights'] ?? array() ), $attrs, $ctx );
		$justify = (string) ( $props['justify'] ?? '' );
		if ( '' !== $justify ) {
			$attrs['layout'] = array(
				'type'           => 'flex',
				'flexWrap'       => 'nowrap',
				'justifyContent' => $justify,
			);
		}
		return $attrs;
	}

	/**
	 * Column widths when a builder counts the gap into them: its columns share
	 * the row plus one gap, core's share the row minus the gaps. Equal columns
	 * come out right by themselves and keep their plain width.
	 *
	 * @param array<int, Node> $row        Columns.
	 * @param string           $gap        Gap (% or px).
	 * @param float            $content_px Width of the content in px, for a px gap.
	 * @return array<int, Node>
	 */
	private static function inside_gap( array $row, string $gap, float $content_px ): array {
		$is_percent = str_ends_with( $gap, '%' );
		$is_pixels  = str_ends_with( $gap, 'px' ) && $content_px > 0;
		$share      = $is_percent ? (float) $gap : 0.0;
		$share      = $is_pixels ? (float) $gap / $content_px * 100 : $share;
		$widths     = array_map( static fn( Node $child ): float => self::percent( (string) ( $child->props['width'] ?? '' ) ), $row );
		$is_full    = abs( array_sum( $widths ) - 100 ) < 0.6;
		$is_equal   = max( $widths ) - min( $widths ) < 0.1;
		if ( $share <= 0 || ! $is_full || $is_equal ) {
			return $row;
		}
		$sized = array();
		foreach ( $row as $index => $child ) {
			$width   = $widths[ $index ] * ( 1 + $share / 100 ) - $share;
			$sized[] = self::with_column( $child, array( 'width' => round( $width, 2 ) . '%' ) + $child->props, $child->styles );
		}
		return $sized;
	}

	/**
	 * Takes the margins off the columns: core/column has none. The row (and
	 * the gap of stacked columns) gets the largest bottom margin, and the
	 * smallest top margin above it; a column with more space on top gets the
	 * rest as padding, unless a background would show it.
	 *
	 * @param array<int, Node> $row Columns.
	 * @return array{0: array<int, Node>, 1: string, 2: string} Columns, bottom margin and top margin.
	 */
	private static function row_margin( array $row ): array {
		$largest = '';
		$columns = array();
		$shown   = array_filter( $row, static fn( Node $child ): bool => $child->visibility->desktop );
		$counted = array() !== $shown ? $shown : $row;
		$tops    = array();
		foreach ( $counted as $child ) {
			$top    = (string) ( $child->styles->get( 'base' )['spacing.margin.top'] ?? '' );
			$tops[] = str_ends_with( $top, 'px' ) ? (float) $top : 0.0;
		}
		$smallest = array() !== $tops ? min( $tops ) : 0.0;
		foreach ( $row as $child ) {
			$margin  = (string) ( $child->styles->get( 'base' )['spacing.margin.bottom'] ?? '' );
			$is_more = in_array( $child, $counted, true ) && (float) $margin > (float) $largest;
			$largest = $is_more ? $margin : $largest;
			$styles  = clone $child->styles;
			$top     = (string) ( $styles->get( 'base' )['spacing.margin.top'] ?? '' );
			$extra   = str_ends_with( $top, 'px' ) ? (float) $top - $smallest : 0.0;
			foreach ( StyleSet::STATES as $state ) {
				$styles->remove( $state, 'spacing.margin.top' );
				$styles->remove( $state, 'spacing.margin.bottom' );
			}
			$base     = $styles->get( 'base' );
			$is_shown = array() !== array_filter( array_keys( $base ), static fn( string $property ): bool => (bool) preg_match( '/^(color\.(background|gradient)|background|border|shadow)/', $property ) );
			if ( $extra > 0 && ! $is_shown ) {
				$padding = (string) ( $base['spacing.padding.top'] ?? '' );
				$styles->set( 'base', 'spacing.padding.top', '' !== $padding && 0.0 !== (float) $padding ? 'calc(' . $padding . ' + ' . $extra . 'px)' : $extra . 'px' );
			}
			$columns[] = self::with_column( $child, $child->props, $styles );
		}
		return array( $columns, $largest, $smallest > 0 ? $smallest . 'px' : '' );
	}

	/**
	 * A copy of a column with other props and styles.
	 *
	 * @param Node                 $column Column.
	 * @param array<string, mixed> $props  Props.
	 * @param StyleSet             $styles Styles.
	 */
	private static function with_column( Node $column, array $props, StyleSet $styles ): Node {
		return new Node( $column->type, $column->source, $props, $styles, $column->visibility, $column->children, $column->raw, $column->path );
	}

	/**
	 * Per-viewport custom CSS for a row whose source columns go full width on
	 * tablet or phone: stacks the columns and hides empty spacer columns.
	 * Core already stacks below 782px; other width changes are reported.
	 *
	 * @param array<int, Node>     $row   Column nodes.
	 * @param MapContext           $ctx   Context.
	 * @param array<string, mixed> $props Props of the row: flip_tablet, flip_mobile (reversed order there).
	 * @return array<string, mixed>
	 */
	private static function viewport_columns( array $row, MapContext $ctx, array $props = array() ): array {
		$has_several = count( $row ) > 1;
		if ( ! $has_several ) {
			return array();
		}
		$empty     = array_filter( $row, static fn( Node $child ): bool => array() === $child->children );
		$pictures  = array_filter( $empty, array( self::class, 'has_background' ) );
		$has_empty = count( $empty ) > count( $pictures );
		$hides     = array() === $pictures ? ':empty' : ':empty:not(.has-background)';
		$has_css   = $ctx->caps->has_feature( 'responsive_css' );
		$on_tablet = self::viewport_change( self::shown_on( $row, 'tablet' ), 'tablet_width' );
		$on_mobile = self::viewport_change( self::shown_on( $row, 'mobile' ), 'mobile_width' );
		$style     = array();
		foreach ( array(
			'tablet' => $on_tablet,
			'mobile' => $on_mobile,
		) as $viewport => $change ) {
			if ( in_array( $change, array( 'none', 'same' ), true ) ) {
				continue;
			}
			$is_stacked = 'stacked' === $change;
			$is_core    = $is_stacked && 'mobile' === $viewport && ! $has_empty;
			$css        = $is_stacked ? self::stacking_css( $has_empty ? $hides : '' ) : self::widths_css( self::shown_on( $row, $viewport ), $viewport . '_width' );
			$is_flipped = ! empty( $props[ 'flip_' . $viewport ] );
			if ( $is_flipped && '' !== $css ) {
				$css    .= self::flipped_css( count( $row ) );
				$is_core = false;
			}
			if ( $has_css && '' !== $css ) {
				$style[ '@' . $viewport ] = array( 'css' => $css );
			} elseif ( ! $is_core ) {
				$label = $is_stacked ? $viewport . ' column stacking' : $viewport . ' column widths';
				$ctx->drop( $label, $has_css ? '' : 'feature:responsive_css' );
			}
		}
		// Core stacks columns below 782px. Rows that stay side by side on tablets
		// turn that off, and stack on phones with their own rule.
		$sticks_out = array_filter( $row, static fn( Node $child ): bool => in_array( $child->props['valign'] ?? '', array( 'top', 'center', 'bottom' ), true ) && self::pads_sides( $child ) );
		foreach ( array() !== $sticks_out ? array_keys( $style ) : array() as $viewport ) {
			// Core makes aligned columns 100% wide without their padding.
			$style[ $viewport ]['css'] .= ' &.wp-block-columns > .wp-block-column { width: auto !important; }';
		}
		$keeps_tablet = 'same' === $on_tablet;
		$knows_mobile = 'same' === $on_mobile || isset( $style['@mobile'] );
		$turns_off    = $keeps_tablet && $knows_mobile;
		$is_by_core   = ! $turns_off && 'stacked' === $on_mobile && ! $has_empty && empty( $props['flip_mobile'] );
		if ( $is_by_core ) {
			unset( $style['@mobile'] );
		}
		$attrs = array() === $style ? array() : array( 'style' => $style );
		if ( $turns_off ) {
			$attrs['isStackedOnMobile'] = false;
		}
		return $attrs;
	}

	/**
	 * The columns of a row that can be seen on a screen size, with their places in the row.
	 *
	 * @param array<int, Node> $row    Column nodes.
	 * @param string           $screen tablet or mobile.
	 * @return array<int, Node>
	 */
	private static function shown_on( array $row, string $screen ): array {
		$row   = array_values( $row );
		$shown = array_filter( $row, static fn( Node $child ): bool => 'tablet' === $screen ? $child->visibility->tablet : $child->visibility->mobile );
		return array() !== $shown ? $shown : $row;
	}

	/**
	 * Whether a box has space inside at its left or right side on any screen.
	 *
	 * @param Node $node Box.
	 */
	private static function pads_sides( Node $node ): bool {
		foreach ( StyleSet::STATES as $state ) {
			foreach ( array( 'left', 'right' ) as $side ) {
				if ( (float) ( $node->styles->get( $state )[ 'spacing.padding.' . $side ] ?? 0 ) > 0 ) {
					return true;
				}
			}
		}
		return false;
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
			if ( '' === $value && ! isset( $child->props[ $prop ] ) ) {
				return 'none';
			}
			$desktop_width = (string) ( $child->props['width'] ?? '' );
			$has_size      = $desktop_width !== $value && 0.0 === self::percent( $value );
			$changed       = $changed || $has_size;
			$width         = self::percent( $value );
			$desktop       = self::percent( (string) ( $child->props['width'] ?? '' ) );
			$is_full       = $width >= 99.5;
			$all_full      = $all_full && $is_full;
			$changed       = $changed || abs( $width - $desktop ) > 0.5;
		}
		if ( ! $changed ) {
			return 'same';
		}
		return $all_full ? 'stacked' : 'other';
	}

	/**
	 * CSS for other column widths on one screen size: a grid with as many equal
	 * tracks as the widths need (halves = 2, thirds = 3, …). '' when they fit no grid.
	 *
	 * @param array<int, Node> $row  Columns.
	 * @param string           $prop Prop with the width on that screen.
	 */
	private static function widths_css( array $row, string $prop ): string {
		$widths  = array_map( static fn( Node $child ): string => (string) ( $child->props[ $prop ] ?? '' ), $row );
		$total   = array_sum( array_map( static fn( string $width ): float => self::percent( $width ), $widths ) );
		$is_size = array_filter( $widths, static fn( string $width ): bool => (bool) preg_match( '/^\d+(\.\d+)?(px|r?em|vw)$/', $width ) );
		$is_line = $total <= 100.5;
		if ( $is_line ) {
			$tracks   = array();
			$is_free  = array_filter( $widths, static fn( string $width ): bool => 0.0 === self::percent( $width ) );
			$has_rest = array() === $is_size && array() !== $is_free && $total > 0 && $total < 99.5;
			$rest     = $has_rest ? round( ( 100 - $total ) / count( $is_free ), 2 ) : 100;
			foreach ( $widths as $index => $width ) {
				$share    = self::percent( $width );
				$flexible = 'minmax(0, ' . ( $share > 0 ? $share : $rest ) . 'fr)';
				$tracks[] = isset( $is_size[ $index ] ) ? $width : $flexible;
			}
			$placed = array() !== $is_size && count( $is_size ) === count( $widths ) ? ' justify-content: space-between;' : '';
			return sprintf( '&.wp-block-columns { display: grid !important; grid-template-columns: %s;%s }', implode( ' ', $tracks ), $placed );
		}
		$shares = array_map( static fn( Node $child ): float => self::percent( (string) ( $child->props[ $prop ] ?? '' ) ) / 100, $row );
		foreach ( range( 1, 12 ) as $tracks ) {
			$spans = array_map( static fn( float $share ): int => (int) round( $share * $tracks ), $shares );
			$fits  = min( $spans ) > 0;
			foreach ( $shares as $index => $share ) {
				$fits = $fits && abs( $share - $spans[ $index ] / $tracks ) < 0.006;
			}
			if ( ! $fits ) {
				continue;
			}
			$rules = array( self::grid_css( $tracks ) );
			foreach ( $spans as $index => $span ) {
				if ( $span > 1 ) {
					$rules[] = sprintf( '&.wp-block-columns > .wp-block-column:nth-child(%d) { grid-column: span %d; }', $index + 1, $span );
				}
			}
			return implode( ' ', $rules );
		}
		$all_shares = ! in_array( 0.0, $shares, true );
		if ( ! $all_shares ) {
			return '';
		}
		// Widths that fit no grid (e.g. two of 45% per line) wrap as they do in the builder.
		$rules = array( '&.wp-block-columns { display: flex !important; flex-wrap: wrap !important; justify-content: space-between; }' );
		foreach ( $shares as $index => $share ) {
			$rules[] = sprintf( '&.wp-block-columns > .wp-block-column:nth-child(%d) { box-sizing: border-box; flex: 0 0 %s%% !important; }', $index + 1, round( $share * 100, 2 ) );
		}
		return implode( ' ', $rules );
	}

	/**
	 * Custom CSS that stacks a core/columns block and hides empty columns.
	 *
	 * @param string $hidden Selector of the empty columns to hide ('' = none).
	 */
	private static function stacking_css( string $hidden ): string {
		return self::grid_css( 1 ) . ( '' !== $hidden ? ' &.wp-block-columns > .wp-block-column' . $hidden . ' { display: none; }' : '' );
	}

	/**
	 * A column with nothing but a background picture keeps the proportions of
	 * the picture where it stands alone in its line.
	 *
	 * @param Node                 $node  Column.
	 * @param array<string, mixed> $attrs Attributes so far.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function picture_height( Node $node, array $attrs, MapContext $ctx ): array {
		$ratio  = (string) ( $node->props['picture_ratio'] ?? '' );
		$can_do = $ctx->caps->has_feature( 'responsive_css' );
		foreach ( '' !== $ratio && $can_do ? array( 'tablet', 'mobile' ) : array() as $state ) {
			$is_alone = self::percent( (string) ( $node->props[ $state . '_width' ] ?? '' ) ) >= 99.5;
			if ( $is_alone ) {
				$css                                   = (string) ( $attrs['style'][ '@' . $state ]['css'] ?? '' );
				$attrs['style'][ '@' . $state ]['css'] = trim( $css . ' & { aspect-ratio: ' . $ratio . '; }' );
			}
		}
		return $attrs;
	}

	/**
	 * Whether a box shows a color or picture of its own.
	 *
	 * @param Node $node Node.
	 */
	private static function has_background( Node $node ): bool {
		return array() !== array_intersect_key( $node->styles->get( 'base' ), array_flip( array( 'color.background', 'color.gradient', 'background.image' ) ) );
	}

	/**
	 * CSS that shows the columns of a row in reverse order.
	 *
	 * @param int $count Number of columns.
	 */
	private static function flipped_css( int $count ): string {
		$css = '';
		foreach ( range( 1, $count ) as $index ) {
			$css .= sprintf( ' &.wp-block-columns > .wp-block-column:nth-child(%d) { order: %d; }', $index, $count - $index );
		}
		return $css;
	}

	/**
	 * CSS that lays columns out in a grid of equal tracks.
	 *
	 * @param int $tracks Number of tracks.
	 */
	private static function grid_css( int $tracks ): string {
		return sprintf( '&.wp-block-columns { display: grid !important; grid-template-columns: repeat(%d, minmax(0, 1fr)); }', $tracks );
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
	 * The featured image behind a column's content: a cover as high as the
	 * column, with the column's rounded corners and its overlay. The column
	 * keeps its padding; the cover adds none of its own.
	 *
	 * @param Node                 $node  Column.
	 * @param array<string, mixed> $attrs The column's attributes.
	 * @param MapContext           $ctx   Context.
	 * @param string               $place Where the content stands: top, center, bottom ('' = the cover's middle).
	 */
	private static function column_cover( Node $node, array $attrs, MapContext $ctx, string $place = '' ): Block {
		$base     = $node->styles->get( 'base' );
		$cover    = array(
			'useFeaturedImage' => true,
			'dimRatio'         => 0,
			'isDark'           => false,
			'minHeight'        => 100,
			'minHeightUnit'    => '%',
			'layout'           => array( 'type' => 'default' ),
			'style'            => array(
				'color'   => array( 'text' => 'inherit' ),
				'spacing' => array( 'padding' => array_fill_keys( array( 'top', 'right', 'bottom', 'left' ), '0px' ) ),
			),
		);
		$position = match ( $place ) {
			'top'    => 'top center',
			'bottom' => 'bottom center',
			default  => '',
		};
		if ( '' !== $position ) {
			$cover['contentPosition'] = $position;
		}
		$cover  = array_merge( $cover, self::cover_overlay( (string) ( $base['background.gradient'] ?? '' ) ) );
		$radius = $attrs['style']['border']['radius'] ?? null;
		if ( null !== $radius ) {
			$cover['style']['border']['radius'] = $radius;
		}
		return $ctx->make( 'core/cover', $cover, $ctx->children( $node ) );
	}

	/**
	 * A lone full-width column, converted as a plain container.
	 *
	 * @param Node $column Column node.
	 */
	public static function column_as_container( Node $column ): Node {
		return new Node(
			'container',
			$column->source,
			array( 'layout' => 'legacy' ) + array_intersect_key( $column->props, array_flip( array( 'className', 'anchor', 'featured_background', 'picture_ratio' ) ) ),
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
		$size    = (string) ( $node->props['width'] ?? '' );
		$is_size = (bool) preg_match( '/^\d+(\.\d+)?(px|r?em|vw)$/', $size );
		if ( $is_size ) {
			$attrs['width'] = $size;
		}
		if ( in_array( $valign, array( 'top', 'center', 'bottom', 'stretch' ), true ) ) {
			$attrs['verticalAlignment'] = $valign;
		}
		$gap = (string) ( $node->props['gap'] ?? '' );
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = $gap;
		}
		$attrs        = self::viewport_layout( $node->props, $attrs, $ctx );
		$attrs        = $ctx->styled( $node, 'core/column', $attrs );
		$is_share     = $width > 0 && $width < 99.5;
		$pads_wrapper = empty( $node->props['outer_padding'] );
		if ( $is_share && $pads_wrapper ) {
			$attrs = self::column_padding( $attrs, $width / 100 );
		}
		if ( isset( $attrs['width'] ) ) {
			$attrs['width'] = self::width_inside( (string) $attrs['width'], $node, $pads_wrapper ? $width / 100 : 1.0 );
		}
		$attrs   = self::picture_height( $node, $attrs, $ctx );
		$z_index = (string) ( $node->props['z_index'] ?? '' );
		$stacks  = '' !== $z_index && $ctx->caps->has_feature( 'block_custom_css' );
		if ( $stacks ) {
			// Above the next column where it reaches into it.
			$attrs['style']['css'] = trim( (string) ( $attrs['style']['css'] ?? '' ) . ' & { z-index: ' . $z_index . '; }' );
		}
		$has_featured = ! empty( $node->props['featured_background'] );
		if ( $has_featured ) {
			// The content keeps its place in the column; the image fills the whole column, which stretches to its row.
			$own_place                  = (string) ( $node->props['inner_valign'] ?? '' );
			$content_place              = '' !== $own_place ? $own_place : (string) ( $attrs['verticalAlignment'] ?? '' );
			$attrs['verticalAlignment'] = 'stretch';
			return array( $ctx->make( 'core/column', $attrs, array( self::column_cover( $node, $attrs, $ctx, $content_place ) ) ) );
		}
		$inner = $ctx->children( $node );
		$place = (string) ( $node->props['inner_valign'] ?? '' );
		if ( '' !== $place && array() !== $inner ) {
			// The box is as high as its row, its content stands in the middle or at the bottom.
			$inner = array(
				$ctx->make(
					'core/group',
					array(
						'style'  => array(
							'spacing'    => array( 'blockGap' => '0px' ),
							'dimensions' => array( 'minHeight' => '100%' ),
						),
						'layout' => array(
							'type'              => 'flex',
							'orientation'       => 'vertical',
							'justifyContent'    => 'stretch',
							'verticalAlignment' => $place,
						),
					),
					$inner
				),
			);
		}
		return array( $ctx->make( 'core/column', $attrs, $inner ) );
	}

	/**
	 * Width of a column without its padding: builders count the padding into
	 * the width, a core column adds it.
	 *
	 * @param string $width Width in % or a unit.
	 * @param Node   $node  Column.
	 * @param float  $share Part of the row that percentages of the padding are of.
	 */
	private static function width_inside( string $width, Node $node, float $share ): string {
		$base    = $node->styles->get( 'base' );
		$row     = (float) ( $node->props['row_px'] ?? self::ROW );
		$padding = 0.0;
		foreach ( array( 'left', 'right' ) as $side ) {
			$value    = (string) ( $base[ 'spacing.padding.' . $side ] ?? '' );
			$padding += self::pixels( $value, $row * $share );
		}
		$is_percent = str_ends_with( $width, '%' );
		$is_pixels  = str_ends_with( $width, 'px' );
		$inside     = $is_percent ? (float) $width - $padding / $row * 100 : (float) $width - $padding;
		$is_usable  = $padding > 0 && $inside > 0 && ( $is_percent || $is_pixels );
		return $is_usable ? round( $inside, 2 ) . ( $is_percent ? '%' : 'px' ) : $width;
	}

	/**
	 * Width of a row in px where it is not known.
	 */
	private const ROW = 1200.0;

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
		$level   = (int) ( $node->props['level'] ?? 2 );
		$is_text = 0 === $level;
		$block   = $is_text ? 'core/paragraph' : 'core/heading';
		$attrs   = $is_text ? array( 'content' => $content ) : array(
			'content' => $content,
			'level'   => max( 1, min( 6, $level ) ),
		);
		$attrs   = self::with_link_color( $node, $ctx->styled( $node, $block, $attrs ) );
		$line    = (array) ( $node->props['title_line'] ?? array() );
		if ( array() !== $line ) {
			return self::lined_title( $block, $attrs, $line, $ctx );
		}
		return array( $ctx->make( $block, $attrs ) );
	}

	/**
	 * A title with a line: under it (a bottom border), or beside it (a row
	 * of the title and boxes with a border that fill the rest of the width:
	 * on both sides of a centered title, else on the open side).
	 *
	 * @param string               $block Heading block name.
	 * @param array<string, mixed> $attrs Its attributes.
	 * @param array<string, mixed> $line  Kind (single, double, underline), style, color, align.
	 * @param MapContext           $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function lined_title( string $block, array $attrs, array $line, MapContext $ctx ): array {
		$border = array(
			'width' => '1px',
			'style' => (string) ( $line['style'] ?? 'solid' ),
			'color' => (string) ( $line['color'] ?? '' ),
		);
		$border = array_filter( $border );
		if ( 'underline' === ( $line['kind'] ?? '' ) ) {
			$attrs['style']['border']['bottom']             = $border;
			$attrs['style']['spacing']['padding']['bottom'] = '0.5em';
			return array( $ctx->make( $block, $attrs ) );
		}
		$is_double = 'double' === ( $line['kind'] ?? '' );
		$rule      = array(
			'style' => array(
				'border' => $is_double ? array(
					'top'    => $border,
					'bottom' => $border,
				) : array( 'top' => $border ),
				'layout' => array( 'selfStretch' => 'fill' ),
			),
		);
		if ( $is_double ) {
			$rule['style']['dimensions']['minHeight'] = '6px';
		}
		// The row keeps the title's outer space; the title itself sits tight in it.
		$row    = array(
			'layout' => array(
				'type'              => 'flex',
				'flexWrap'          => 'nowrap',
				'verticalAlignment' => 'center',
			),
			'style'  => array( 'spacing' => array( 'blockGap' => '1em' ) ),
		);
		$margin = $attrs['style']['spacing']['margin'] ?? null;
		if ( null !== $margin ) {
			$row['style']['spacing']['margin'] = $margin;
			unset( $attrs['style']['spacing']['margin'] );
		}
		// Hidden together: the lines belong to the title.
		$visibility = $attrs['metadata']['blockVisibility'] ?? null;
		if ( null !== $visibility ) {
			$row['metadata']['blockVisibility'] = $visibility;
			unset( $attrs['metadata']['blockVisibility'] );
		}
		if ( array() === ( $attrs['metadata'] ?? null ) ) {
			unset( $attrs['metadata'] );
		}
		$align = (string) ( $line['align'] ?? 'left' );
		$title = $ctx->make( $block, $attrs );
		$items = match ( $align ) {
			'center' => array( $ctx->make( 'core/group', $rule ), $title, $ctx->make( 'core/group', $rule ) ),
			'right'  => array( $ctx->make( 'core/group', $rule ), $title ),
			default  => array( $title, $ctx->make( 'core/group', $rule ) ),
		};
		return array( $ctx->make( 'core/group', $row, $items ) );
	}

	/**
	 * The color of links in a title, where it is not the site's color for links.
	 *
	 * @param Node                 $node  Title.
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	public static function with_link_color( Node $node, array $attrs ): array {
		$color = (string) ( $node->props['link_color'] ?? '' );
		if ( '' !== $color ) {
			$attrs['style']['elements']['link']['color']['text'] = $color;
		}
		return $attrs;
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
		$text_gap = (string) ( $node->props['text_gap'] ?? '' );
		$is_long  = count( $blocks ) > 1 && '' !== $text_gap;
		$blocks   = self::trailing_margin( $blocks, (string) ( $node->props['trailing_margin'] ?? '' ), $ctx );
		$blocks   = self::leading_margin( $blocks, (string) ( $node->props['leading_margin'] ?? '' ), $ctx );
		$blocks   = self::edge_padding( $blocks, (string) ( $node->props['edge_padding'] ?? '' ), $ctx );
		if ( self::is_plain( $node ) && ! $is_long ) {
			return $blocks;
		}
		$is_single      = 1 === count( $blocks );
		$has_box_styles = self::has_box_styles( $node );
		$restyles       = in_array( $blocks[0]->name, array( 'core/paragraph', 'core/heading', 'core/list', 'core/quote', 'core/table', 'core/code' ), true );
		if ( $is_single && $restyles && ! $has_box_styles ) {
			return array( self::restyle( $blocks[0], $node, $ctx ) );
		}
		$aligned = self::text_aligned( $blocks, $node, $ctx );
		$options = $aligned === $blocks ? array() : array( 'skip' => array( 'typography.textAlign' ) );
		$around  = array( 'layout' => array( 'type' => 'default' ) );
		if ( $is_long ) {
			$around['style']['spacing']['blockGap'] = $text_gap;
		}
		$attrs = $ctx->styled( $node, 'core/group', $around, $options );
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
	 * Space the builder keeps above a text element's first paragraph (e.g. the
	 * browser's 1em outside Avada's post content), as its top margin.
	 *
	 * @param array<int, Block> $blocks Blocks of the text.
	 * @param string            $margin Margin ('' for none).
	 * @param MapContext        $ctx    Context.
	 * @return array<int, Block>
	 */
	private static function leading_margin( array $blocks, string $margin, MapContext $ctx ): array {
		$first        = reset( $blocks );
		$is_paragraph = $first instanceof Block && 'core/paragraph' === $first->name;
		if ( '' === $margin || ! $is_paragraph ) {
			return $blocks;
		}
		$input   = $first->input;
		$has_own = isset( $input['style']['spacing']['margin']['top'] );
		if ( $has_own ) {
			return $blocks;
		}
		$input['style']['spacing']['margin']['top'] = $margin;
		$blocks[0]                                  = $ctx->make( $first->name, $input, $first->inner_blocks );
		return $blocks;
	}

	/**
	 * Space above the first and below the last paragraph of a text that the
	 * builder keeps from collapsing (margins in a flex column), as padding.
	 *
	 * @param array<int, Block> $blocks Blocks of the text.
	 * @param string            $space  Space ('' for none).
	 * @param MapContext        $ctx    Context.
	 * @return array<int, Block>
	 */
	private static function edge_padding( array $blocks, string $space, MapContext $ctx ): array {
		if ( '' === $space || array() === $blocks ) {
			return $blocks;
		}
		$ends = array(
			'top'    => array_key_first( $blocks ),
			'bottom' => array_key_last( $blocks ),
		);
		foreach ( $ends as $side => $index ) {
			$block        = $blocks[ $index ];
			$is_paragraph = 'core/paragraph' === $block->name;
			$input        = $block->input;
			$has_own      = isset( $input['style']['spacing']['padding'][ $side ] );
			if ( ! $is_paragraph || $has_own ) {
				continue;
			}
			$input['style']['spacing']['padding'][ $side ] = $space;
			$blocks[ $index ]                              = $ctx->make( $block->name, $input, $block->inner_blocks );
		}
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
		if ( ! empty( $node->props['note'] ) ) {
			$ctx->note( (string) $node->props['note'] );
		}
		$attrs     = $ctx->styled( $node, 'core/image', $attrs );
		$no_float  = ! empty( $node->props['no_float'] );
		$is_left   = $no_float && 'left' === ( $attrs['align'] ?? '' );
		$is_placed = $no_float && 'right' === ( $attrs['align'] ?? '' );
		if ( $is_left ) {
			// On the left by itself; core's left-aligned images have the text around them.
			unset( $attrs['align'] );
		}
		if ( ! $is_placed ) {
			return array( $ctx->make( 'core/image', $attrs ) );
		}
		// Core's right-aligned images have the text around them; this one has a line of its own.
		unset( $attrs['align'] );
		$row = array(
			'layout' => array(
				'type'           => 'flex',
				'justifyContent' => 'right',
			),
		);
		return array( $ctx->make( 'core/group', $row, array( $ctx->make( 'core/image', $attrs ) ) ) );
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
		$links_post = ! empty( $node->props['post_link'] );
		if ( $links_post ) {
			$attrs = self::linked_to_post( $attrs, $ctx );
		}
		$new_tab = '_blank' === ( $node->props['target'] ?? '' );
		if ( $new_tab ) {
			$attrs['linkTarget'] = '_blank';
			$attrs['rel']        = 'noreferrer noopener';
		}
		$is_wide = 'justify' === ( $node->props['align'] ?? '' ) && $ctx->caps->has_feature( 'button_width' );
		if ( $is_wide ) {
			$attrs['style']['dimensions']['width'] = '100%';
		}
		$attrs   = $ctx->styled( $node, 'core/button', $attrs, array( 'skip' => array( 'typography.textAlign', 'spacing.margin' ) ) );
		$attrs   = self::button_icon( $node->props, $attrs, $ctx );
		$wrapper = array();
		$justify = self::JUSTIFY[ (string) ( $node->props['align'] ?? '' ) ] ?? null;
		if ( null !== $justify ) {
			$wrapper['layout'] = array(
				'type'           => 'flex',
				'justifyContent' => $justify,
			);
		}
		$wrapper = self::placed_at( $node->props, $wrapper, $ctx );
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
	 * The icon of a button, drawn by block custom CSS before or after
	 * its text in the text color.
	 *
	 * @param array<string, mixed> $props Props: icon_svg, icon_after, icon_gap.
	 * @param array<string, mixed> $attrs Button attributes.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function button_icon( array $props, array $attrs, MapContext $ctx ): array {
		$svg = (string) ( $props['icon_svg'] ?? '' );
		if ( '' === $svg ) {
			return $attrs;
		}
		if ( ! $ctx->caps->has_feature( 'block_custom_css' ) ) {
			$ctx->drop( 'button icon', 'feature:block_custom_css' );
			return $attrs;
		}
		$gap   = (string) ( $props['icon_gap'] ?? '' );
		$gap   = preg_match( '/^\d+(\.\d+)?(px|em|rem)$/', $gap ) ? $gap : '5px';
		$after = ! empty( $props['icon_after'] );
		$image = 'url("data:image/svg+xml,' . rawurlencode( $svg ) . '")';
		$parts = array( 'content:""', 'flex-shrink:0', 'width:1em', 'height:1em', 'margin-inline-' . ( $after ? 'start' : 'end' ) . ':' . $gap, 'background-color:currentColor', 'mask:' . $image . ' center/contain no-repeat' );
		// As in Elementor, the icon stands centred beside the whole label, also when it wraps or
		// holds a line break. The label goes into one span, so its inline parts stay one flex item.
		$attrs['text']         = '<span>' . (string) ( $attrs['text'] ?? '' ) . '</span>';
		$link                  = '& .wp-block-button__link{display:inline-flex;align-items:center;justify-content:center}';
		$css                   = $link . '& .wp-block-button__link::' . ( $after ? 'after' : 'before' ) . '{' . implode( ';', $parts ) . '}';
		$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $css );
		return $attrs;
	}

	/**
	 * Where a row of items stands on tablets and phones.
	 *
	 * @param array<string, mixed> $props Props: align_tablet, align_mobile.
	 * @param array<string, mixed> $attrs Attributes of the row.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function placed_at( array $props, array $attrs, MapContext $ctx ): array {
		$can_move = $ctx->caps->has_feature( 'responsive_styles' );
		$place    = '';
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$place    = self::own_or( $props, 'align_' . $state, $place );
			$is_moved = isset( self::JUSTIFY[ $place ] ) && $can_move;
			if ( $is_moved ) {
				$attrs['layout'] = (array) ( $attrs['layout'] ?? array( 'type' => 'flex' ) );
				$attrs['style'][ '@' . $state ]['layout']['justifyContent'] = self::JUSTIFY[ $place ];
			}
		}
		return $attrs;
	}

	/**
	 * Binds a button's address to the post it is shown for (WordPress 6.9+).
	 *
	 * @param array<string, mixed> $attrs Button attributes.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function linked_to_post( array $attrs, MapContext $ctx ): array {
		$can_bind = $ctx->caps->has_feature( 'post_date_binding' );
		if ( ! $can_bind ) {
			$ctx->drop( 'link to the post', 'feature:post_date_binding' );
			return $attrs;
		}
		$attrs['metadata']['bindings']['url'] = array(
			'source' => 'core/post-data',
			'args'   => array( 'field' => 'link' ),
		);
		return $attrs;
	}

	/**
	 * List → core/list (icons dropped).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function list( Node $node, MapContext $ctx ): array {
		$items    = array();
		$links    = (array) ( $node->props['links'] ?? array() );
		$all_svgs = (array) ( $node->props['icons'] ?? array() );
		$contents = array();
		$icons    = array();
		foreach ( array_values( (array) ( $node->props['items'] ?? array() ) ) as $index => $html ) {
			$content = $ctx->rich( (string) $html );
			if ( '' !== $content ) {
				$content    = self::linked( $content, (string) ( $links[ $index ]['url'] ?? '' ), (string) ( $links[ $index ]['target'] ?? '' ) );
				$contents[] = $content;
				$icons[]    = (string) ( $all_svgs[ $index ] ?? '' );
				$items[]    = $ctx->make( 'core/list-item', array( 'content' => $content ) );
			}
		}
		if ( array() === $items ) {
			return array();
		}
		$look      = (array) ( $node->props['icon_look'] ?? array() );
		$has_icons = '' !== implode( '', $icons );
		$can_draw  = $has_icons && $ctx->caps->has_feature( 'block_custom_css' );
		if ( $has_icons && ! $can_draw ) {
			$ctx->drop( 'list icons', 'feature:block_custom_css' );
		}
		$is_inline = ! empty( $node->props['inline'] );
		$is_plain  = 'none' === ( $node->props['marker'] ?? '' );
		if ( $is_inline || ( $is_plain && ! $can_draw ) ) {
			$lines = self::lines( $node, $contents, $is_inline, $ctx );
			return $can_draw ? self::with_icons( $lines, '& > :nth-child(%d)', $icons, $look, $ctx ) : $lines;
		}
		$is_ordered = ! empty( $node->props['ordered'] ) && ! $can_draw;
		$attrs      = $is_ordered ? array( 'ordered' => true ) : array();
		// Items that are links as a whole show in the list's text color.
		$color       = (string) ( $node->styles->get( 'base' )['color.text'] ?? '' );
		$whole_links = '' !== implode( '', array_column( $links, 'url' ) );
		if ( $whole_links && '' !== $color ) {
			$attrs['style']['elements']['link']['color']['text'] = $color;
		}
		$attrs = $ctx->styled( $node, 'core/list', $attrs );
		$list  = array( $ctx->make( 'core/list', $attrs, $items ) );
		return $can_draw ? self::with_icons( $list, '& > li:nth-child(%d)', $icons, $look, $ctx, true ) : $list;
	}

	/**
	 * Icons in front of list items: block custom CSS draws them before
	 * each line, from the icon's SVG; items that wrap stay in line with their
	 * text. One rule for all items when they share their icon.
	 *
	 * @param array<int, Block>    $blocks  The list block (one).
	 * @param string               $item    Selector of the n-th item, with %d.
	 * @param array<int, string>   $icons   SVG per item ('' = none).
	 * @param array<string, mixed> $look    size (icon), box (space it takes), gap (to the text), color, circle (color), valign.
	 * @param MapContext           $ctx     Context.
	 * @param bool                 $is_list A list: no markers of its own, hanging lines.
	 * @return array<int, Block>
	 */
	private static function with_icons( array $blocks, string $item, array $icons, array $look, MapContext $ctx, bool $is_list = false ): array {
		$is_length = static fn( string $value ): bool => (bool) preg_match( '/^(\d+(\.\d+)?(px|em|rem)|calc\([\d.\sa-z%+*\/()-]+\))$/', $value );
		$is_color  = static fn( string $value ): bool => (bool) preg_match( '/^(#[0-9a-f]{3,8}|(rgba?|hsla?)\([0-9.,%\s]+\)|[a-z]+)$/i', $value );
		$size      = (string) ( $look['size'] ?? '' );
		$size      = $is_length( $size ) ? $size : '1em';
		$box       = (string) ( $look['box'] ?? '' );
		$box       = $is_length( $box ) ? $box : $size;
		$gap       = (string) ( $look['gap'] ?? '' );
		$gap       = $is_length( $gap ) ? $gap : '0.5em';
		$color     = (string) ( $look['color'] ?? '' );
		$color     = $is_color( $color ) ? $color : '';
		$circle    = (string) ( $look['circle'] ?? '' );
		$circle    = $is_color( $circle ) ? $circle : '';
		$valign    = 'top' === ( $look['valign'] ?? '' ) ? 'top' : 'middle';
		// A known color is painted into the icon; else it takes the text color.
		$painted = '' !== $color;
		$image   = static function ( string $svg ) use ( $painted, $color ): string {
			$svg = $painted ? (string) preg_replace( '/^<svg /', '<svg fill="' . $color . '" ', $svg ) : $svg;
			return 'url("data:image/svg+xml,' . rawurlencode( $svg ) . '")';
		};
		$before  = array( 'content:""', 'display:inline-block', 'vertical-align:' . $valign, 'width:' . $box, 'height:' . $box, 'margin-inline-end:' . $gap, 'text-indent:0' );
		if ( '' !== $circle ) {
			$before[] = 'border-radius:50%';
			$before[] = 'background-color:' . $circle;
		}
		// An icon as big as its box fits into it (like an SVG icon); in a larger
		// box it is as high as a font icon of that size.
		$fit      = $box === $size ? 'contain' : 'auto ' . $size;
		$before   = array_merge(
			$before,
			$painted ? array( 'background-position:center', 'background-repeat:no-repeat', 'background-size:' . $fit ) : array( 'background-color:currentColor', 'mask-position:center', 'mask-repeat:no-repeat', 'mask-size:' . $fit )
		);
		$property = $painted ? 'background-image' : 'mask-image';
		$distinct = array_values( array_unique( $icons ) );
		$is_same  = 1 === count( $distinct );
		$all      = str_replace( ':nth-child(%d)', '', $item );
		$rules    = array();
		if ( $is_list ) {
			$rules[] = 'list-style:none;padding-inline-start:0;';
			$rules[] = $all . '{padding-inline-start:calc(' . $box . ' + ' . $gap . ');text-indent:calc(-1 * (' . $box . ' + ' . $gap . '))}';
		}
		$rules[] = $all . '::before{' . implode( ';', $before ) . ( $is_same ? ';' . $property . ':' . $image( $distinct[0] ) : '' ) . '}';
		if ( ! $is_same ) {
			foreach ( $icons as $index => $svg ) {
				$selector = sprintf( $item, $index + 1 ) . '::before';
				$rules[]  = $selector . ( '' === $svg ? '{content:none}' : '{' . $property . ':' . $image( $svg ) . '}' );
			}
		}
		$block                 = $blocks[0];
		$attrs                 = $block->attrs;
		$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), implode( "\n", $rules ) );
		return array( $ctx->make( $block->name, $attrs, $block->inner_blocks ) );
	}

	/**
	 * A list without markers → its lines as paragraphs, below or next to each other.
	 *
	 * @param Node               $node      List.
	 * @param array<int, string> $contents  Lines.
	 * @param bool               $is_inline Lines stand side by side.
	 * @param MapContext         $ctx       Context.
	 * @return array<int, Block>
	 */
	private static function lines( Node $node, array $contents, bool $is_inline, MapContext $ctx ): array {
		$paragraphs = array_map( static fn( string $content ): Block => $ctx->make( 'core/paragraph', array( 'content' => $content ) ), $contents );
		$justify    = self::JUSTIFY[ (string) ( $node->props['align'] ?? '' ) ] ?? 'left';
		$layout     = $is_inline ? array(
			'type'           => 'flex',
			'flexWrap'       => 'wrap',
			'justifyContent' => $justify,
		) : array( 'type' => 'default' );
		$gap        = (string) ( $node->props['gap'] ?? '' );
		$attrs      = array(
			'layout' => $layout,
			'style'  => array( 'spacing' => array( 'blockGap' => '' !== $gap ? $gap : '0px' ) ),
		);
		$color      = (string) ( $node->styles->get( 'base' )['color.text'] ?? '' );
		if ( '' !== $color ) {
			$attrs['style']['elements']['link']['color']['text'] = $color;
		}
		$line = (string) ( $node->props['line'] ?? '' );
		if ( $is_inline && '' !== $line ) {
			$space                                 = '' !== $gap ? $gap : '5px';
			$attrs['style']['spacing']['blockGap'] = 'calc(' . $space . ' / 2)';
			$paragraphs                            = self::with_lines( $paragraphs, $line, $space, $ctx );
		}
		$paragraphs = $is_inline ? $paragraphs : self::text_aligned( $paragraphs, $node, $ctx );
		$attrs      = $ctx->styled( $node, 'core/group', $attrs, array( 'skip' => array( 'typography.textAlign' ) ) );
		return array( $ctx->make( 'core/group', $attrs, $paragraphs ) );
	}

	/**
	 * A line between paragraphs that stand side by side.
	 *
	 * @param array<int, Block> $paragraphs Paragraphs.
	 * @param string            $color      Color of the line.
	 * @param string            $space      Space between two paragraphs.
	 * @param MapContext        $ctx        Context.
	 * @return array<int, Block>
	 */
	private static function with_lines( array $paragraphs, string $color, string $space, MapContext $ctx ): array {
		foreach ( array_slice( $paragraphs, 1, null, true ) as $index => $paragraph ) {
			$input                                        = $paragraph->input;
			$input['style']['border']['left']             = array(
				'color' => $color,
				'style' => 'solid',
				'width' => '1px',
			);
			$input['style']['spacing']['padding']['left'] = 'calc(' . $space . ' / 2)';

			$paragraphs[ $index ] = $ctx->make( $paragraph->name, $input );
		}
		return $paragraphs;
	}

	/**
	 * Divider → core/separator (wide style; line color kept). A line of its own
	 * width sits in a group with that content width.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function divider( Node $node, MapContext $ctx ): array {
		$props    = $node->props;
		$attrs    = array_merge( array( 'className' => 'is-style-wide' ), $ctx->color_attrs( (string) ( $props['color'] ?? '' ), 'background' ) );
		$margin   = array_filter(
			array(
				'top'    => (string) ( $props['margin_top'] ?? '' ),
				'bottom' => (string) ( $props['margin_bottom'] ?? '' ),
			),
			static fn( string $value ): bool => '' !== $value
		);
		$width    = (string) ( $props['width'] ?? '' );
		$is_short = '' !== $width && '100%' !== $width && (bool) preg_match( '/^\d+(\.\d+)?(px|%|r?em|vw)$/', $width );
		if ( ! $is_short && array() !== $margin ) {
			$attrs['style']['spacing']['margin'] = $margin;
		}
		$thickness = (string) ( $props['thickness'] ?? '' );
		$is_px     = (bool) preg_match( '/^\d+(\.\d+)?px$/', $thickness ) && (float) $thickness > 1;
		$has_color = '' !== (string) ( $props['color'] ?? '' );
		$is_thick  = $is_px && $has_color && $ctx->caps->has_feature( 'block_custom_css' );
		if ( $is_thick ) {
			// Core draws a line with a color as its height (1px); a thicker line has the builder's height.
			$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), '& { height:' . $thickness . ';border-width:0; }' );
		}
		$attrs = $ctx->styled( $node, 'core/separator', $attrs );
		$line  = $ctx->make( 'core/separator', $attrs );
		if ( ! $is_short ) {
			return array( $line );
		}
		$align  = (string) ( $props['align'] ?? 'center' );
		$layout = array(
			'type'        => 'constrained',
			'contentSize' => $width,
		);
		if ( in_array( $align, array( 'left', 'right' ), true ) ) {
			$layout['justifyContent'] = $align;
		}
		$group = array( 'layout' => $layout );
		if ( array() !== $margin ) {
			$group['style']['spacing']['margin'] = $margin;
		}
		return array( $ctx->make( 'core/group', $group, array( $line ) ) );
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
		// A share of the width, which a spacer cannot have: padding can.
		$is_share = (bool) preg_match( '/^\d+(\.\d+)?%$/', $height );
		if ( $is_share ) {
			$attrs = array(
				'style'  => array( 'spacing' => array( 'padding' => array( 'top' => $height ) ) ),
				'layout' => array( 'type' => 'default' ),
			);
			return array( $ctx->make( 'core/group', $ctx->styled( $node, 'core/group', $attrs ) ) );
		}
		// A spacer with a background (an image area): a group keeps the background, the height becomes its minimum.
		$base           = $node->styles->get( 'base' );
		$has_image      = '' !== (string) ( $base['background.image'] ?? '' );
		$has_color      = '' !== (string) ( $base['color.background'] ?? '' );
		$has_background = $has_image || $has_color;
		if ( $has_background ) {
			$attrs = array(
				'style'  => array( 'dimensions' => array( 'minHeight' => '' !== $height ? $height : '50px' ) ),
				'layout' => array( 'type' => 'default' ),
			);
			return array( $ctx->make( 'core/group', $ctx->styled( $node, 'core/group', $attrs ) ) );
		}
		$attrs = $ctx->styled( $node, 'core/spacer', array( 'height' => '' !== $height ? $height : '50px' ) );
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
		$embed = $ctx->make( 'core/embed', $attrs );
		$width = (string) ( $node->props['max_width'] ?? '' );
		if ( 1 !== preg_match( '/^\d+(\.\d+)?px$/', $width ) ) {
			return array( $embed );
		}
		// The embed block has no width: a group with that content width holds it.
		$layout = array(
			'type'        => 'constrained',
			'contentSize' => $width,
		);
		$side   = (string) ( $node->props['align'] ?? '' );
		if ( in_array( $side, array( 'left', 'right' ), true ) ) {
			$layout['justifyContent'] = $side;
		}
		return array( $ctx->make( 'core/group', array( 'layout' => $layout ), array( $embed ) ) );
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
		$gap = (string) ( $node->props['gap'] ?? '' );
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = $gap;
		}
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$count = (int) ( $node->props[ 'columns_' . $state ] ?? 0 );
			// Core shows at most two columns on phones by itself.
			$core       = 'mobile' === $state ? min( 2, max( 1, $columns ) ) : $columns;
			$is_changed = $count > 0 && $count !== $core && $ctx->caps->has_feature( 'responsive_css' );
			if ( $is_changed ) {
				$own   = (string) ( $node->props[ 'gap_' . $state ] ?? '' );
				$space = '' !== $gap ? $gap : 'var(--wp--style--block-gap, 0.5em)';
				$space = '' !== $own ? $own : $space;
				$width = sprintf( 'calc((100%% - %s * %d) / %d)', $space, $count - 1, $count );
				// The gallery block has one number of columns for all screens.
				$attrs['style'][ '@' . $state ]['css'] = '&.wp-block-gallery{gap:' . $space . ' !important} & figure.wp-block-image{width:' . $width . ' !important;flex-grow:0 !important}';
			}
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
			$look            = (array) ( $node->props['look'] ?? array() );
			$parts           = self::accordion_look( $node, $look, $ctx );
			$accordion_items = array();
			foreach ( $items as $item ) {
				$open              = $item['open'] ? array( 'openByDefault' => true ) : array();
				$heading           = $ctx->make( 'core/accordion-heading', array( 'title' => esc_html( $item['title'] ) ) + $open + $parts['heading'] );
				$panel             = $ctx->make( 'core/accordion-panel', $parts['panel'], $item['blocks'] );
				$accordion_items[] = $ctx->make( 'core/accordion-item', $open + $parts['item'], array( $heading, $panel ) );
			}
			$attrs = $ctx->styled( $node, 'core/accordion', $parts['accordion'] );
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
	 * Attributes of the accordion's parts for the builder's look.
	 *
	 * @param Node                 $node Accordion.
	 * @param array<string, mixed> $look Look: title and item (style properties), title_level, icon_left, inset, gap.
	 * @param MapContext           $ctx  Context.
	 * @return array{accordion: array<string, mixed>, item: array<string, mixed>, heading: array<string, mixed>, panel: array<string, mixed>}
	 */
	private static function accordion_look( Node $node, array $look, MapContext $ctx ): array {
		$parts = array(
			'accordion' => array(),
			'item'      => array(),
			'heading'   => array(),
			'panel'     => array(),
		);
		if ( array() === $look ) {
			return $parts;
		}
		$level = (int) ( $look['title_level'] ?? 3 );
		if ( 3 !== $level ) {
			$parts['accordion']['headingLevel'] = $level;
			$parts['heading']['level']          = $level;
		}
		if ( ! empty( $look['icon_left'] ) ) {
			$parts['accordion']['iconPosition'] = 'left';
			$parts['heading']['iconPosition']   = 'left';
		}
		if ( ! empty( $look['no_icon'] ) ) {
			$parts['accordion']['showIcon'] = false;
			$parts['heading']['showIcon']   = false;
		}
		$inset            = (string) ( $look['inset'] ?? '' );
		$sides            = '' !== $inset ? array(
			'spacing.padding.left'  => $inset,
			'spacing.padding.right' => $inset,
		) : array();
		$parts['heading'] = self::part_styles( $node, 'core/accordion-heading', (array) ( $look['title'] ?? array() ) + $sides, $parts['heading'], $ctx );
		$parts['item']    = self::part_styles( $node, 'core/accordion-item', (array) ( $look['item'] ?? array() ), array(), $ctx );
		$space            = (string) ( $look['panel_space'] ?? '' );
		$panel            = $sides + (array) ( $look['text'] ?? array() ) + array(
			'spacing.padding.top'    => $space,
			'spacing.padding.bottom' => $space,
		);
		$parts['panel']   = self::part_styles( $node, 'core/accordion-panel', $panel, array(), $ctx );

		$parts['accordion']['style']['spacing']['blockGap'] = (string) ( $look['gap'] ?? '0px' );
		$box       = (array) ( $look['icon_box'] ?? array() );
		$has_box   = array() !== $box && empty( $look['no_icon'] );
		$can_style = $ctx->caps->has_feature( 'block_custom_css' );
		if ( $has_box && $can_style ) {
			$parts['accordion']['style']['css'] = self::icon_box_css( $box );
		}
		return $parts;
	}

	/**
	 * Block custom CSS for a box around the accordion icons (core has no
	 * setting for it): the box color, the icon color and size, and the box
	 * color of an open item.
	 *
	 * @param array<string, string> $box background, color, size, active.
	 */
	private static function icon_box_css( array $box ): string {
		$icon   = '.wp-block-accordion-heading__toggle-icon';
		$size   = (string) ( $box['size'] ?? '13px' );
		$color  = (string) ( $box['color'] ?? '' );
		$active = (string) ( $box['active'] ?? '' );
		$css    = '& ' . $icon . '{box-sizing:content-box;width:' . $size . ';height:' . $size . ';padding:4.5px;font-size:' . $size . ';line-height:1;'
			. 'background-color:' . (string) $box['background'] . ( '' !== $color ? ';color:' . $color : '' ) . '}';
		// Core turns the icon of an open item; the box stays upright.
		$css .= '& .is-open>.wp-block-accordion-heading ' . $icon . '{transform:none' . ( '' !== $active ? ';background-color:' . $active : '' ) . '}';
		return $css;
	}

	/**
	 * Adds styles to one part of an element that becomes several blocks.
	 *
	 * @param Node                 $node       Element.
	 * @param string               $block      Block of the part.
	 * @param array<string, mixed> $properties Style properties (StyleSet names); '@tablet' and '@mobile' hold those of that screen.
	 * @param array<string, mixed> $attrs      Attributes so far.
	 * @param MapContext           $ctx        Context.
	 * @return array<string, mixed>
	 */
	public static function part_styles( Node $node, string $block, array $properties, array $attrs, MapContext $ctx ): array {
		$styles = new StyleSet();
		foreach ( $properties as $property => $value ) {
			if ( ! is_array( $value ) ) {
				$styles->set( 'base', (string) $property, (string) $value );
				continue;
			}
			foreach ( $value as $name => $own ) {
				$styles->set( ltrim( (string) $property, '@' ), (string) $name, (string) $own );
			}
		}
		return $styles->is_empty() ? $attrs : $ctx->styled( new Node( $node->type, $node->source, styles: $styles, path: $node->path ), $block, $attrs );
	}

	/**
	 * Adds styles to the paragraphs and lists of a part's text.
	 *
	 * @param array<int, Block>    $blocks     Blocks.
	 * @param array<string, mixed> $properties Style properties.
	 * @param Node                 $node       Element.
	 * @param MapContext           $ctx        Context.
	 * @return array<int, Block>
	 */
	private static function text_styled( array $blocks, array $properties, Node $node, MapContext $ctx ): array {
		if ( array() === $properties ) {
			return $blocks;
		}
		$styled = array();
		foreach ( $blocks as $block ) {
			$is_text  = in_array( $block->name, array( 'core/paragraph', 'core/list' ), true );
			$styled[] = $is_text ? $ctx->make( $block->name, self::keep_own_type( self::part_styles( $node, $block->name, $properties, $block->input, $ctx ), $block ), $block->inner_blocks ) : $block;
		}
		return $styled;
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
		$look   = (array) ( $node->props['look'] ?? array() );
		foreach ( (array) ( $node->props['items'] ?? array() ) as $item ) {
			$inner = self::text_styled( $ctx->html( (string) ( $item['html'] ?? '' ) ), (array) ( $node->props['text_look'] ?? array() ), $node, $ctx );
			$cite  = $ctx->rich( (string) ( $item['cite'] ?? '' ) );
			if ( array() === $inner && '' === $cite ) {
				continue;
			}
			$is_centered = 'center' === ( $look['typography.textAlign'] ?? '' );
			$place       = (string) ( $item['image_place'] ?? '' );
			$is_beside   = in_array( $place, array( 'left', 'right' ), true );
			$image       = self::quote_image( (array) $item, $is_centered || $is_beside, $ctx );
			$is_placed   = null !== $image && '' !== $place;
			if ( $is_placed ) {
				$inner = self::quote_parts( $node, $inner, $image, $cite, array( $place, (string) ( $item['image_width'] ?? '' ) ), $ctx );
				$cite  = '';
				$image = null;
			}
			$attrs = '' !== $cite ? array( 'citation' => $cite ) : array();
			if ( null !== $image ) {
				array_unshift( $inner, $image );
				$attrs['style']['spacing']['blockGap'] = '24px';
			}
			$attrs    = self::part_styles( $node, 'core/quote', $look + (array) ( $node->props['plain'] ?? array() ), $attrs, $ctx );
			$attrs    = $ctx->styled( $node, 'core/quote', $attrs );
			$quotes[] = $ctx->make( 'core/quote', $attrs, $inner );
		}
		return $quotes;
	}

	/**
	 * Text, picture and name of a quote where the builder places them.
	 *
	 * @param Node                        $node  Node.
	 * @param array<int, Block>           $texts Text.
	 * @param Block                       $image Picture.
	 * @param string                      $cite  Name.
	 * @param array{0: string, 1: string} $picture Width of the picture ('' = its own) after its place: left or right of the text with the name below it, inline (next to the name, below the text), above (the same above the text) or stacked.
	 * @param MapContext                  $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function quote_parts( Node $node, array $texts, Block $image, string $cite, array $picture, MapContext $ctx ): array {
		[ $place, $size ] = $picture;
		$look             = (array) ( $node->props['look'] ?? array() );
		$align            = (string) ( $look['typography.textAlign'] ?? 'center' );
		$is_beside        = in_array( $place, array( 'left', 'right' ), true );
		$person           = array( $image );
		if ( '' !== $cite && ! $is_beside && 'above' !== $place ) {
			$person[] = $ctx->make( 'core/paragraph', self::part_styles( $node, 'core/paragraph', $look, array( 'content' => $cite ), $ctx ) );
		}
		if ( $is_beside ) {
			$box   = array(
				'style'  => array( 'spacing' => array( 'blockGap' => '15px' ) ),
				'layout' => array( 'type' => 'default' ),
			);
			$sides = array(
				'layout'   => 'side-' . $place,
				'side_gap' => '20px',
			);
			if ( '' !== $size ) {
				$box['style']['layout'] = array(
					'selfStretch' => self::fixed( $ctx ),
					'flexSize'    => $size,
				);
			}
			if ( '' !== $cite ) {
				$look['typography.textAlign'] = $align;
				$texts[]                      = $ctx->make( 'core/paragraph', self::part_styles( $node, 'core/paragraph', $look, array( 'content' => $cite ), $ctx ) );
			}
			return array( self::media_row( $ctx->make( 'core/group', $box, array( $image ) ), $texts, $sides, $ctx ) );
		}
		if ( 'above' === $place ) {
			$names = '' !== $cite ? array( $ctx->make( 'core/paragraph', self::part_styles( $node, 'core/paragraph', $look, array( 'content' => $cite ), $ctx ) ) ) : array();
			return array_merge( array( $image ), $texts, $names );
		}
		$is_stacked = 'stacked' === $place;
		$row        = array(
			'style'  => array( 'spacing' => array( 'blockGap' => $is_stacked ? '15px' : '20px' ) ),
			'layout' => $is_stacked ? array( 'type' => 'default' ) : array(
				'type'           => 'flex',
				'flexWrap'       => 'nowrap',
				'justifyContent' => in_array( $align, array( 'left', 'right' ), true ) ? $align : 'center',
			),
		);
		$people     = $ctx->make( 'core/group', $row, $person );
		return array_merge( $texts, array( $people ) );
	}

	/**
	 * Picture of the quoted person, if there is one.
	 *
	 * @param array<string, mixed> $item        Item: image_url, image_id, image_width, image_radius.
	 * @param bool                 $is_centered Whether it stands in the middle.
	 * @param MapContext           $ctx         Context.
	 */
	private static function quote_image( array $item, bool $is_centered, MapContext $ctx ): ?Block {
		$url = (string) ( $item['image_url'] ?? '' );
		if ( '' === $url ) {
			return null;
		}
		$image  = Media::image_attrs(
			array(
				'id'        => (int) ( $item['image_id'] ?? 0 ),
				'url'       => $url,
				'alt'       => wp_strip_all_tags( (string) ( $item['cite'] ?? '' ) ),
				'max_width' => (string) ( $item['image_width'] ?? '' ),
				'align'     => $is_centered ? 'center' : '',
			)
		);
		$radius = (string) ( $item['image_radius'] ?? '' );
		if ( '' !== $radius ) {
			$image['style']['border']['radius'] = $radius;
		}
		return '' !== (string) ( $image['url'] ?? '' ) ? $ctx->make( 'core/image', $image ) : null;
	}

	/**
	 * Icon with inline SVG → core/html (size, color, alignment); others are rendered by the builder.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function icon( Node $node, MapContext $ctx ): array {
		$has_svg = '' !== (string) ( $node->props['svg'] ?? '' );
		return $has_svg ? array( self::icon_block( $node->props, $ctx ) ) : $ctx->fallback( $node );
	}

	/**
	 * An inline SVG as a block.
	 *
	 * @param array<string, mixed> $props Keys svg, size, color, align, url.
	 * @param MapContext           $ctx   Context.
	 */
	private static function icon_block( array $props, MapContext $ctx ): Block {
		$svg   = (string) ( $props['svg'] ?? '' );
		$size  = (string) ( $props['size'] ?? '' );
		$color = (string) ( $props['color'] ?? '' );
		$align = (string) ( $props['align'] ?? '' );
		$space = (string) ( $props['space'] ?? '' );
		$box   = array( 'line-height:0' );
		if ( 1 === preg_match( '/^\d+px$/', $space ) ) {
			$box[] = 'margin-bottom:' . $space;
		}
		foreach ( (array) ( $props['margin'] ?? array() ) as $side => $margin ) {
			$is_length = (bool) preg_match( '/^-?\d+(\.\d+)?(px|em|rem|%|vw)$/', (string) $margin );
			if ( $is_length ) {
				$box[] = 'margin-' . $side . ':' . $margin;
			}
		}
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
		$url     = (string) ( $props['url'] ?? '' );
		if ( '' !== $url ) {
			$svg = '<a href="' . esc_url( $url ) . '" style="color:inherit">' . $svg . '</a>';
		}
		$circle = self::circle_style( (array) ( $props['circle'] ?? array() ), $is_size ? $size : '1em' );
		$svg    = '' !== $circle ? '<span style="' . esc_attr( $circle ) . '">' . $svg . '</span>' : $svg;
		$markup = '<div class="bbb-icon" style="' . esc_attr( implode( ';', $box ) ) . '">' . $svg . '</div>';
		return $ctx->make( 'core/html', array( 'content' => $markup ) );
	}

	/**
	 * CSS of the circle behind an icon.
	 *
	 * @param array<string, mixed> $circle Circle: space (share of the icon size), background, border, radius.
	 * @param string               $size   Icon size.
	 */
	private static function circle_style( array $circle, string $size ): string {
		if ( array() === $circle ) {
			return '';
		}
		$space = round( (float) $size * (float) ( $circle['space'] ?? 0 ), 1 ) . preg_replace( '/^[\d.]+/', '', $size );
		$style = array( 'display:inline-block', 'padding:' . $space );
		foreach ( array(
			'background' => 'background-color',
			'border'     => 'border',
			'radius'     => 'border-radius',
		) as $key => $property ) {
			$value   = (string) ( $circle[ $key ] ?? '' );
			$is_safe = '' !== $value && 1 === preg_match( '/^[a-z0-9#.,%()\s-]+$/i', $value );
			if ( $is_safe ) {
				$style[] = $property . ':' . $value;
			}
		}
		return implode( ';', $style );
	}

	/**
	 * Popup → core/details: closed, opened by the links to its anchor.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function popup( Node $node, MapContext $ctx ): array {
		$inner = $ctx->children( $node );
		if ( array() === $inner ) {
			return array();
		}
		$title  = $ctx->rich( (string) ( $node->props['title'] ?? '' ) );
		$group  = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ), array( 'visibility' => false ) );
		$attrs  = array( 'summary' => '' !== $title ? $title : __( 'Details', 'byebyebuilder-builder-to-blocks-migrator' ) );
		$anchor = $group['anchor'] ?? '';
		$ctx->note( 'popup' . ( '' !== $anchor ? ' #' . $anchor : '' ) . ' opens in the page' );
		// Browsers open a closed details block when a link leads to something in it.
		return array( $ctx->make( 'core/details', $attrs, array( $ctx->make( 'core/group', $group, $inner ) ) ) );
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
		foreach ( array_values( (array) ( $node->props['items'] ?? array() ) ) as $index => $item ) {
			$child = empty( $node->props['nested'] ) ? null : ( $node->children[ $index ] ?? null );
			$inner = self::feature_inner( $node, (array) $item + array( 'content' => $child ), $level, $ctx );
			if ( array() !== $inner ) {
				$boxes[] = $inner;
			}
		}
		if ( array() === $boxes ) {
			return array();
		}
		$look      = (array) ( $node->props['look'] ?? array() );
		$is_single = 1 === count( $boxes );
		$below     = array_filter( array( 'spacing.margin.bottom' => (string) ( $look['box_margin'] ?? '' ) ) );
		$frame     = (array) ( $look['box'] ?? array() );
		$around    = array_filter( array( 'color.text' => (string) ( $look['text_color'] ?? '' ) ) ) + ( $is_single ? $frame + $below : array() );
		$base      = self::part_styles( $node, 'core/group', $around, array(), $ctx );
		$gap       = (string) ( $look['gap'] ?? '' );
		if ( '' !== $gap ) {
			$base['style']['spacing']['blockGap'] = $gap;
		}
		if ( $is_single ) {
			$attrs = $ctx->styled( $node, 'core/group', array( 'layout' => array( 'type' => 'default' ) ) + $base );
			return array( $ctx->make( 'core/group', $attrs, $boxes[0] ) );
		}
		$box     = self::part_styles( $node, 'core/group', $frame + $below, array( 'layout' => array( 'type' => 'default' ) ), $ctx );
		$groups  = array_map( static fn( array $inner ): Block => $ctx->make( 'core/group', $box, $inner ), $boxes );
		$columns = max( 1, min( count( $groups ), (int) ( $node->props['columns'] ?? 1 ) ) );
		$attrs   = array(
			'layout' => array(
				'type'        => 'grid',
				'columnCount' => $columns,
			),
		);
		$between = (string) ( $look['column_gap'] ?? '' );
		if ( '' !== $between ) {
			$base['style']['spacing']['blockGap'] = array(
				'top'  => '' !== $gap ? $gap : '0px',
				'left' => $between,
			);
		}
		if ( $columns > 1 && $ctx->caps->has_feature( 'responsive_styles' ) ) {
			$on_tablet = min( $columns, (int) ( $look['tablet_columns'] ?? $columns ) );
			if ( $on_tablet < $columns ) {
				$base['style']['@tablet']['layout']['columnCount'] = $on_tablet;
			}
			$base['style']['@mobile']['layout']['columnCount'] = 1;
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs + $base );
		return array( $ctx->make( 'core/group', $attrs, $groups ) );
	}

	/**
	 * Inner blocks of one feature box.
	 *
	 * @param Node                 $node  Node.
	 * @param array<string, mixed> $item  Box data.
	 * @param int                  $level Heading level.
	 * @param MapContext           $ctx   Context.
	 * @return array<int, Block>
	 */
	private static function feature_inner( Node $node, array $item, int $level, MapContext $ctx ): array {
		$look  = (array) ( $node->props['look'] ?? array() );
		$align = (string) ( $look['align'] ?? '' );
		$top   = 'icon-on-top' === ( $look['layout'] ?? '' );
		$side  = in_array( $look['layout'] ?? '', array( 'side-left', 'side-right' ), true );
		$place = (string) ( $look['text_align'] ?? ( $top ? 'center' : '' ) );
		$aside = null;
		$inner = array();
		$image = Media::image_attrs(
			array(
				'id'    => (int) ( $item['image_id'] ?? 0 ),
				'url'   => (string) ( $item['image_url'] ?? '' ),
				'align' => $top && isset( $look['image_width'] ) ? $place : '',
			)
		);
		if ( '' !== (string) ( $image['url'] ?? '' ) ) {
			$image_width = (string) ( $look['image_width'] ?? '' );
			$is_part     = '' !== $image_width && '100%' !== $image_width && ! $side;
			if ( $is_part ) {
				$image['width'] = $image_width;
			}
			$picture = $ctx->make( 'core/image', $side ? self::sized( $image, $image_width, $ctx ) : $image );
			$aside   = $side ? $picture : null;
			$inner   = $side ? array() : array( $picture );
		}
		$icon     = null;
		$has_icon = '' !== (string) ( $item['icon'] ?? '' );
		$has_svg  = '' !== (string) ( $item['icon_svg'] ?? '' );
		if ( $has_icon && $has_svg ) {
			$icon  = self::icon_block(
				array(
					'svg'    => $item['icon_svg'],
					'size'   => (string) ( $look['icon_size'] ?? '' ),
					'color'  => (string) ( $look['icon_color'] ?? '' ),
					'circle' => (array) ( $look['circle'] ?? array() ),
					'space'  => $top ? (string) ( $look['icon_space'] ?? '' ) : '',
					'align'  => $top ? $place : '',
				),
				$ctx
			);
			$aside = $side ? $icon : $aside;
			$icon  = $side ? null : $icon;
		} elseif ( $has_icon ) {
			$ctx->drop( 'feature box icon' );
		}
		$link   = (string) ( $item['link'] ?? '' );
		$target = (string) ( $item['target'] ?? '' );
		$title  = $ctx->rich( (string) ( $item['title'] ?? '' ) );
		if ( '' !== $title ) {
			$has_button = '' !== (string) ( $item['link_text'] ?? '' );
			$content    = $has_button ? $title : self::linked( $title, $link, $target );
			$styles     = self::placed( (array) ( $look['title'] ?? array() ), $look, $place );
			$beside     = null !== $icon && ! $top;
			$margin     = (string) ( $styles['spacing.margin.bottom'] ?? '' );
			if ( $beside ) {
				unset( $styles['spacing.margin.bottom'] );
			}
			$heading = $ctx->make(
				'core/heading',
				self::part_styles(
					$node,
					'core/heading',
					$styles,
					array(
						'content' => $content,
						'level'   => $level,
					),
					$ctx
				)
			);
			$inner[] = $beside ? self::beside( $icon, $heading, 'right' === $align, $margin, $ctx ) : $heading;
			$icon    = $beside ? null : $icon;
		}
		if ( null !== $icon ) {
			array_unshift( $inner, $icon );
		}
		$content   = $item['content'] ?? null;
		$text      = $content instanceof Node ? $ctx->convert( $content ) : $ctx->html( (string) ( $item['html'] ?? '' ) );
		$text_look = self::placed( (array) ( $look['text'] ?? array() ), $look, $place );
		$inner     = array_merge( $inner, self::text_styled( $text, $text_look, $node, $ctx ) );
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
		return null === $aside ? $inner : array( self::media_row( $aside, $inner, $look, $ctx ) );
	}

	/**
	 * Adds the text alignment of a feature box to the styles of one of its parts.
	 *
	 * @param array<string, mixed> $styles Styles of the part.
	 * @param array<string, mixed> $look   Look: text_align_tablet, text_align_mobile.
	 * @param string               $place  Alignment on the desktop ('' = none).
	 * @return array<string, mixed>
	 */
	private static function placed( array $styles, array $look, string $place ): array {
		if ( '' !== $place ) {
			$styles['typography.textAlign'] = $place;
		}
		foreach ( array( 'tablet', 'mobile' ) as $state ) {
			$own = (string) ( $look[ 'text_align_' . $state ] ?? '' );
			if ( '' !== $own ) {
				$styles[ '@' . $state ]['typography.textAlign'] = $own;
			}
		}
		return $styles;
	}

	/**
	 * Attributes of a picture that takes a fixed share of a row.
	 *
	 * @param array<string, mixed> $image Image attributes.
	 * @param string               $width Share, e.g. 30%.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function sized( array $image, string $width, MapContext $ctx ): array {
		if ( '' !== $width ) {
			$image['style']['layout'] = array(
				'selfStretch' => self::fixed( $ctx ),
				'flexSize'    => $width,
			);
		}
		return $image;
	}

	/**
	 * Width setting of a picture that keeps its width in a row: since
	 * WordPress 7.1 `fixed` may shrink (“at most”), `fixedNoShrink` does not.
	 *
	 * @param MapContext $ctx Context.
	 */
	private static function fixed( MapContext $ctx ): string {
		return $ctx->caps->has_feature( 'flex_fixed_no_shrink' ) ? 'fixedNoShrink' : 'fixed';
	}

	/**
	 * Icon or picture next to the texts of a feature box.
	 *
	 * @param Block                $media Icon or picture.
	 * @param array<int, Block>    $inner Texts.
	 * @param array<string, mixed> $look  Look: layout, side_gap, side_align.
	 * @param MapContext           $ctx   Context.
	 */
	private static function media_row( Block $media, array $inner, array $look, MapContext $ctx ): Block {
		$texts    = $ctx->make(
			'core/group',
			array(
				'style'  => array(
					'spacing' => array( 'blockGap' => (string) ( $look['gap'] ?? '0px' ) ),
					'layout'  => array( 'selfStretch' => 'fill' ),
				),
				'layout' => array( 'type' => 'default' ),
			),
			$inner
		);
		$is_after = 'side-right' === ( $look['layout'] ?? '' );
		$attrs    = array(
			'style'  => array( 'spacing' => array( 'blockGap' => (string) ( $look['side_gap'] ?? '' ) ) ),
			'layout' => array(
				'type'              => 'flex',
				'flexWrap'          => 'nowrap',
				'verticalAlignment' => 'middle' === ( $look['side_align'] ?? '' ) ? 'center' : (string) ( $look['side_align'] ?? 'top' ),
			),
		);
		return $ctx->make( 'core/group', $attrs, $is_after ? array( $texts, $media ) : array( $media, $texts ) );
	}

	/**
	 * An icon next to a title.
	 *
	 * @param Block      $icon     Icon.
	 * @param Block      $title    Title.
	 * @param bool       $is_after The icon comes after the title.
	 * @param string     $margin   Space below ('' = none).
	 * @param MapContext $ctx      Context.
	 */
	private static function beside( Block $icon, Block $title, bool $is_after, string $margin, MapContext $ctx ): Block {
		$attrs = array(
			'style'  => array( 'spacing' => array( 'blockGap' => '20px' ) ),
			'layout' => array(
				'type'           => 'flex',
				'flexWrap'       => 'nowrap',
				'justifyContent' => $is_after ? 'right' : 'left',
			),
		);
		if ( '' !== $margin ) {
			$attrs['style']['spacing']['margin']['bottom'] = $margin;
		}
		return $ctx->make( 'core/group', $attrs, $is_after ? array( $title, $icon ) : array( $icon, $title ) );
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
		$attrs = $ctx->styled( $node, 'core/social-links', self::social_look( $node->props, $ctx ) );
		$attrs = self::social_corners( (string) ( $node->props['radius'] ?? '' ), $attrs, $ctx );
		return array( $ctx->make( 'core/social-links', $attrs, $links ) );
	}

	/**
	 * Corners of the icon boxes: core's are always round, the builders'
	 * often square or slightly rounded. One rule of block custom CSS.
	 *
	 * @param string               $radius CSS radius ('' = round, as core's).
	 * @param array<string, mixed> $attrs  Social links attributes.
	 * @param MapContext           $ctx    Context.
	 * @return array<string, mixed>
	 */
	private static function social_corners( string $radius, array $attrs, MapContext $ctx ): array {
		$is_round  = in_array( $radius, array( '', '50%' ), true ) || 'is-style-logos-only' === ( $attrs['className'] ?? '' );
		$is_length = (bool) preg_match( '/^(\d+(\.\d+)?(px|%|em|rem)?\s*){1,4}$/', $radius );
		if ( $is_round || ! $is_length ) {
			return $attrs;
		}
		if ( ! $ctx->caps->has_feature( 'block_custom_css' ) ) {
			$ctx->drop( 'social icon corners', 'feature:block_custom_css' );
			return $attrs;
		}
		$css                   = '& .wp-block-social-link{border-radius:' . trim( $radius ) . '}';
		$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $css );
		return $attrs;
	}

	/**
	 * Icon size, colors, style and alignment of a social links block.
	 *
	 * @param array<string, mixed> $props Props: look (plain, boxed), icon, box, size (px, box included), align.
	 * @param MapContext           $ctx   Context.
	 * @return array<string, mixed>
	 */
	private static function social_look( array $props, MapContext $ctx ): array {
		$is_plain = 'plain' === ( $props['look'] ?? '' );
		$attrs    = array();
		$size     = (int) ( $props['size'] ?? 0 );
		if ( $size > 0 ) {
			// Core's sizes: 16, 24, 36 and 48px icons; a filled icon is half as wide again.
			// A small icon in a big box lies between both.
			$glyph = (int) ( $props['glyph'] ?? 0 );
			$icon  = $is_plain ? $size : ( $glyph > 0 ? ( $size / 1.5 + $glyph ) / 2 : $size / 1.5 );
			$names = array(
				'has-small-icon-size' => 16,
				''                    => 24,
				'has-large-icon-size' => 36,
				'has-huge-icon-size'  => 48,
			);
			asort( $names );
			$best = '';
			$away = INF;
			foreach ( $names as $name => $pixels ) {
				if ( abs( $pixels - $icon ) <= $away ) {
					$away = abs( $pixels - $icon );
					$best = $name;
				}
			}
			if ( '' !== $best ) {
				$attrs['size'] = $best;
			}
			// The space a smaller box leaves goes between the icons.
			$missing = $size - $names[ $best ] * ( $is_plain ? 1 : 1.5 );
			$gap     = (string) ( $props['gap'] ?? '' );
			if ( $missing > 0 && str_ends_with( $gap, 'px' ) ) {
				$props['gap'] = round( (float) $gap + $missing ) . 'px';
			}
		}
		foreach ( array(
			'icon' => array( 'customIconColor', 'iconColorValue' ),
			'box'  => array( 'customIconBackgroundColor', 'iconBackgroundColorValue' ),
		) as $prop => [ $custom, $value ] ) {
			$color = (string) ( $props[ $prop ] ?? '' );
			if ( '' !== $color ) {
				$attrs[ $custom ] = $color;
				$attrs[ $value ]  = $color;
			}
		}
		$gap = (string) ( $props['gap'] ?? '' );
		if ( '' !== $gap ) {
			$attrs['style']['spacing']['blockGap'] = $gap;
		}
		if ( $is_plain ) {
			$attrs['className'] = 'is-style-logos-only';
		}
		$justify = self::JUSTIFY[ (string) ( $props['align'] ?? '' ) ] ?? null;
		if ( null !== $justify ) {
			$attrs['layout'] = array(
				'type'           => 'flex',
				'justifyContent' => $justify,
			);
		}
		return self::placed_at( $props, $attrs, $ctx );
	}

	/**
	 * Breadcrumbs → core/breadcrumbs.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function breadcrumbs( Node $node, MapContext $ctx ): array {
		$justify    = self::JUSTIFY[ (string) ( $node->props['align'] ?? '' ) ] ?? null;
		$is_aligned = null !== $justify && 'left' !== $justify;
		$color      = (string) ( $node->styles->get( 'base' )['color.text'] ?? '' );
		$links      = '' !== $color ? array( 'style' => array( 'elements' => array( 'link' => array( 'color' => array( 'text' => $color ) ) ) ) ) : array();
		if ( ! $is_aligned ) {
			return array( $ctx->make( 'core/breadcrumbs', $ctx->styled( $node, 'core/breadcrumbs', $links ) ) );
		}
		// The block has no alignment of its own, a row around it has.
		$row = array(
			'layout' => array(
				'type'           => 'flex',
				'justifyContent' => $justify,
			),
		);
		$row = $ctx->styled( $node, 'core/group', $row + $links );
		return array( $ctx->make( 'core/group', $row, array( $ctx->make( 'core/breadcrumbs', array() ) ) ) );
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
		// A list of one plugin's posts shows nothing without that plugin, not other posts.
		$post_type  = (string) ( $props['query']['post_type'] ?? '' );
		$is_missing = ! empty( $props['own_type'] ) && ! post_type_exists( $post_type );
		if ( $is_missing ) {
			$ctx->note( 'list of ' . $post_type . ' left out: the post type is not registered' );
			return array();
		}
		if ( ! empty( $props['note'] ) ) {
			$ctx->note( (string) $props['note'] );
		}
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
		$is_elementor = 'elementor' === $node->source->builder;
		$has_own_css  = '' !== $node->styles->custom_css();
		if ( $is_elementor && $has_own_css ) {
			// Elementor puts the HTML in a box of its own, which `selector *` rules style too (e.g. text-align).
			$html = '<div>' . $html . '</div>';
		}
		$block  = $ctx->make( 'core/html', array( 'content' => $html ) );
		$frames = array_filter( (array) ( $node->props['frame_heights'] ?? array() ) );
		if ( array() === $frames ) {
			return self::wrapped( $node, $block, $ctx );
		}
		$attrs = array( 'layout' => array( 'type' => 'default' ) );
		foreach ( $frames as $state => $height ) {
			$attrs['style'][ '@' . $state ]['css'] = '& iframe{height:' . $height . '}';
		}
		$attrs = $ctx->styled( $node, 'core/group', $attrs );
		return array( $ctx->make( 'core/group', $attrs, array( $block ) ) );
	}

	/**
	 * Shortcode → core/shortcode, kept as written.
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
		$reference    = $ctx->make( 'core/block', array( 'ref' => $pattern ) );
		$is_top_level = ! str_contains( $node->path, '/' );
		if ( $is_top_level ) {
			return array( $reference );
		}
		// Inside a box: the pattern's full-width sections fill the box. In a
		// constrained box core pulls them out by the page padding (past the
		// screen edge when the box has padding of its own); a plain group does not.
		return array( $ctx->make( 'core/group', array( 'layout' => array( 'type' => 'default' ) ), array( $reference ) ) );
	}

	/**
	 * Theme element → core theme block or structure (see ThemeBuilders).
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>
	 */
	public static function theme_element( Node $node, MapContext $ctx ): array {
		$is_left_out = 'omit' === ( $node->props['kind'] ?? '' );
		if ( $is_left_out ) {
			return array();
		}
		$block = CoreMappers::node_block( $node );
		if ( null === $block || ! $ctx->can_make( $block ) ) {
			return $ctx->fallback( $node, 'no core equivalent' );
		}
		return ThemeBuilders::build( $node, $ctx, $block );
	}

	/**
	 * Form → visible-to-editors placeholder.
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
			__( 'Form ‘%1$s’ (%2$s) was removed during migration. Replace this block with your form plugin.', 'byebyebuilder-builder-to-blocks-migrator' ),
			'' !== $label ? $label : __( 'untitled', 'byebyebuilder-builder-to-blocks-migrator' ),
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
		$attrs = self::keep_own_type( $ctx->styled( $node, $block->name, $block->input ), $block );
		return $ctx->make( $block->name, $attrs, $block->inner_blocks );
	}

	/**
	 * Text styles written into the text itself win over those of the element around it.
	 *
	 * @param array<string, mixed> $attrs Attributes with the styles of the element.
	 * @param Block                $block Text block with its own styles.
	 * @return array<string, mixed>
	 */
	private static function keep_own_type( array $attrs, Block $block ): array {
		$own = (array) ( $block->input['style']['typography'] ?? array() );
		if ( array() === $own ) {
			return $attrs;
		}
		if ( isset( $own['fontSize'] ) ) {
			unset( $attrs['fontSize'] );
		}
		$attrs['style']['typography'] = $own + (array) ( $attrs['style']['typography'] ?? array() );
		return $attrs;
	}

	/**
	 * Wraps a block in a group when the node has styles, visibility or custom CSS.
	 *
	 * @param Node       $node  Node.
	 * @param Block      $block Block.
	 * @param MapContext $ctx   Context.
	 * @return array<int, Block>
	 */
	public static function wrapped( Node $node, Block $block, MapContext $ctx ): array {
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

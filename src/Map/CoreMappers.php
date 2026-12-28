<?php
/**
 * Planning rules for every IR type.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Node;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the built-in mappers. Each declares its targets in order of
 * preference with the capability it needs, so the scan can compute the
 * WordPress upgrade gain.
 */
final class CoreMappers {

	/**
	 * Inline tags that stay inside rich text.
	 */
	private const TEXT_TAGS = array(
		'p',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'ul',
		'ol',
		'li',
		'blockquote',
		'img',
		'figure',
		'figcaption',
		'table',
		'thead',
		'tbody',
		'tfoot',
		'tr',
		'th',
		'td',
		'hr',
		'pre',
		'code',
		'strong',
		'b',
		'em',
		'i',
		'a',
		'br',
		'span',
		'mark',
		'sub',
		'sup',
		'u',
		's',
		'del',
		'small',
		'cite',
		'abbr',
		'caption',
	);

	/**
	 * Theme elements with a core block. Everything else falls back.
	 */
	private const THEME_BLOCKS = array(
		'theme-site-logo'              => 'core/site-logo',
		'theme-site-title'             => 'core/site-title',
		'theme-site-tagline'           => 'core/site-tagline',
		'theme-post-title'             => 'core/post-title',
		'theme-post-content'           => 'core/post-content',
		'theme-post-excerpt'           => 'core/post-excerpt',
		'theme-post-featured-image'    => 'core/post-featured-image',
		'theme-archive-title'          => 'core/query-title',
		'theme-archive-description'    => 'core/term-description',
		'theme-page-title'             => 'core/post-title',
		'nav-menu'                     => 'core/navigation',
		'mega-menu'                    => 'core/navigation',
		'search-form'                  => 'core/search',
		'post-info'                    => 'core/group',
		'post-navigation'              => 'core/post-navigation-link',
		'post-comments'                => 'core/comments',
		'author-box'                   => 'core/group',
		'loop-grid'                    => 'core/query',
		'archive-posts'                => 'core/query',
		'fusion_menu'                  => 'core/navigation',
		'fusion_search'                => 'core/search',
		'fusion_tb_title'              => 'core/post-title',
		'fusion_tb_content'            => 'core/post-content',
		'fusion_tb_featured_slider'    => 'core/post-featured-image',
		'fusion_tb_meta'               => 'core/group',
		'fusion_tb_pagination'         => 'core/post-navigation-link',
		'fusion_tb_comments'           => 'core/comments',
		'fusion_tb_author'             => 'core/group',
		'fusion_tb_archives'           => 'core/query',
		'fusion_tb_related'            => 'core/query',
		'fusion_tb_project_details'    => 'core/group',
		'fusion_post_cards'            => 'core/query',
		'fusion_tb_post_card_archives' => 'core/query',
		'fusion_breadcrumbs'           => 'core/breadcrumbs',
	);

	/**
	 * Query arguments core/query can express.
	 */
	private const QUERY_ARGS_SUPPORTED = array(
		'number_posts',
		'cat_slug',
		'exclude_cats',
		'cat_taxonomy',
		'tag_slug',
		'exclude_tags',
		'tag_taxonomy',
		'offset',
		'orderby',
		'order',
		'post_type',
		'posts_post_type',
		'posts_posts_per_page',
		'posts_orderby',
		'posts_order',
		'posts_offset',
	);

	/**
	 * Registers all core mappers.
	 *
	 * @param MapperRegistry $registry Registry.
	 */
	public static function register( MapperRegistry $registry ): void {
		$rules    = array(
			'container'     => static fn( Node $node ): MapPlan => new MapPlan( MapPlan::MAPPED, CoreBuilders::is_cover( $node ) ? 'core/cover' : 'core/group' ),
			'columns'       => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/columns' ),
			'column'        => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/column' ),
			'heading'       => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/heading' ),
			'text'          => array( self::class, 'text' ),
			'image'         => array( self::class, 'image' ),
			'button'        => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/buttons' ),
			'icon'          => array( self::class, 'icon' ),
			'list'          => array( self::class, 'list' ),
			'divider'       => array( self::class, 'divider' ),
			'spacer'        => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/spacer' ),
			'video'         => array( self::class, 'video' ),
			'gallery'       => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/gallery' ),
			'tabs'          => array( self::class, 'tabs' ),
			'accordion'     => array( self::class, 'accordion' ),
			'quote'         => array( self::class, 'quote' ),
			'table'         => array( self::class, 'table' ),
			'alert'         => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/group' ),
			'feature_box'   => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/group' ),
			'social_links'  => array( self::class, 'social_links' ),
			'breadcrumbs'   => array( self::class, 'breadcrumbs' ),
			'post_grid'     => array( self::class, 'post_grid' ),
			'raw_html'      => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/html' ),
			'shortcode'     => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/shortcode' ),
			'global'        => static fn(): MapPlan => new MapPlan( MapPlan::MAPPED, 'core/block' ),
			'theme_element' => array( self::class, 'theme_element' ),
			'form'          => array( self::class, 'form' ),
			'popup'         => static fn(): MapPlan => ( new MapPlan( MapPlan::DEGRADED, 'core/details' ) )->note( 'popup shown as a closed details block that its buttons open' ),
			'dynamic'       => static fn(): MapPlan => ( new MapPlan( MapPlan::HTML ) )->note( 'dynamic – frozen' ),
			'unknown'       => static fn(): MapPlan => new MapPlan( MapPlan::HTML ),
		);
		$builders = array(
			'global' => 'global_ref',
		);
		foreach ( $rules as $type => $rule ) {
			$method = $builders[ $type ] ?? $type;
			$build  = method_exists( CoreBuilders::class, $method ) ? \Closure::fromCallable( array( CoreBuilders::class, $method ) ) : null;
			$registry->add( $type, new CallbackMapper( $type, \Closure::fromCallable( $rule ), $build ) );
		}
	}

	/**
	 * Text: paragraphs etc.; unknown inner elements become core/html chunks.
	 *
	 * @param Node $node Node.
	 */
	public static function text( Node $node ): MapPlan {
		$html    = (string) ( $node->props['html'] ?? '' );
		$foreign = array();
		if ( preg_match_all( '/<([a-zA-Z][a-zA-Z0-9-]*)\b/', $html, $matches ) ) {
			$foreign = array_unique( array_diff( array_map( 'strtolower', $matches[1] ), self::TEXT_TAGS ) );
		}
		if ( array() === $foreign ) {
			return new MapPlan( MapPlan::MAPPED, 'core/paragraph' );
		}
		$plan = new MapPlan( MapPlan::DEGRADED, 'core/paragraph' );
		return $plan->note( 'HTML chunks for <' . implode( '>, <', $foreign ) . '>' );
	}

	/**
	 * Image: needs a URL or an attachment ID.
	 *
	 * @param Node $node Node.
	 */
	public static function image( Node $node ): MapPlan {
		$has_id  = (int) ( $node->props['id'] ?? 0 ) > 0;
		$has_url = '' !== (string) ( $node->props['url'] ?? '' );
		if ( ! $has_id && ! $has_url ) {
			return ( new MapPlan( MapPlan::HTML ) )->note( 'image has no URL and no ID' );
		}
		return new MapPlan( MapPlan::MAPPED, 'core/image' );
	}

	/**
	 * Icon: inline SVG until the curated core icon map (M3).
	 *
	 * @param Node $node Node.
	 */
	public static function icon( Node $node ): MapPlan {
		$has_svg = '' !== (string) ( $node->props['svg'] ?? '' );
		if ( $has_svg ) {
			return ( new MapPlan( MapPlan::MAPPED, 'core/html' ) )->note( 'inline SVG' );
		}
		return new MapPlan( MapPlan::HTML );
	}

	/**
	 * List: icons are dropped.
	 *
	 * @param Node $node Node.
	 */
	public static function list( Node $node ): MapPlan { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Mapper callback signature.
		$plan            = new MapPlan( MapPlan::DEGRADED, 'core/list' );
		$plan->dropped[] = array(
			'label'  => 'list icons',
			'unlock' => null,
		);
		return $plan;
	}

	/**
	 * Divider: decorative section separators lose their shape.
	 *
	 * @param Node $node Node.
	 */
	public static function divider( Node $node ): MapPlan {
		$is_decorative = 'fusion_section_separator' === $node->source->element;
		if ( ! $is_decorative ) {
			return new MapPlan( MapPlan::MAPPED, 'core/separator' );
		}
		$plan            = new MapPlan( MapPlan::DEGRADED, 'core/separator' );
		$plan->dropped[] = array(
			'label'  => 'decorative separator shape',
			'unlock' => null,
		);
		return $plan;
	}

	/**
	 * Video: YouTube/Vimeo embeds, self-hosted video, others fall back.
	 *
	 * @param Node $node Node.
	 */
	public static function video( Node $node ): MapPlan {
		$host = (string) ( $node->props['host'] ?? '' );
		return match ( $host ) {
			'youtube', 'vimeo' => new MapPlan( MapPlan::MAPPED, 'core/embed' ),
			'self'             => new MapPlan( MapPlan::MAPPED, 'core/video' ),
			default            => ( new MapPlan( MapPlan::HTML ) )->note( 'unsupported video host' ),
		};
	}

	/**
	 * Tabs: core/tabs (7.1) → core/accordion (6.9) → core/details.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public static function tabs( Node $node, Capabilities $caps ): MapPlan {
		if ( $caps->has_block( 'core/tabs' ) ) {
			return new MapPlan( MapPlan::MAPPED, 'core/tabs', 'block:core/tabs' );
		}
		if ( $caps->has_block( 'core/accordion' ) ) {
			return ( new MapPlan( MapPlan::DEGRADED, 'core/accordion', 'block:core/accordion' ) )->note( 'tabs shown as accordion' );
		}
		return ( new MapPlan( MapPlan::DEGRADED, 'core/details' ) )->note( 'tabs shown as details' );
	}

	/**
	 * Accordion: core/accordion (6.9) → core/details.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public static function accordion( Node $node, Capabilities $caps ): MapPlan {
		if ( $caps->has_block( 'core/accordion' ) ) {
			return new MapPlan( MapPlan::MAPPED, 'core/accordion', 'block:core/accordion' );
		}
		return new MapPlan( MapPlan::MAPPED, 'core/details' );
	}

	/**
	 * Quote: several testimonials lose the slider behaviour.
	 *
	 * @param Node $node Node.
	 */
	public static function quote( Node $node ): MapPlan {
		$items = count( (array) ( $node->props['items'] ?? array() ) );
		if ( $items <= 1 ) {
			return new MapPlan( MapPlan::MAPPED, 'core/quote' );
		}
		$plan            = new MapPlan( MapPlan::DEGRADED, 'core/quote' );
		$plan->dropped[] = array(
			'label'  => 'slider behaviour',
			'unlock' => null,
		);
		return $plan;
	}

	/**
	 * Table: needs table markup.
	 *
	 * @param Node $node Node.
	 */
	public static function table( Node $node ): MapPlan {
		$has_table = str_contains( strtolower( (string) ( $node->props['html'] ?? '' ) ), '<table' );
		return $has_table ? new MapPlan( MapPlan::MAPPED, 'core/table' ) : ( new MapPlan( MapPlan::HTML ) )->note( 'malformed table HTML' );
	}

	/**
	 * Social links: unknown networks are dropped.
	 *
	 * @param Node $node Node.
	 */
	public static function social_links( Node $node ): MapPlan {
		$unknown = array_filter( (array) ( $node->props['unknown'] ?? array() ) );
		if ( array() === $unknown ) {
			return new MapPlan( MapPlan::MAPPED, 'core/social-links' );
		}
		$plan = new MapPlan( MapPlan::DEGRADED, 'core/social-links' );
		foreach ( $unknown as $network ) {
			$plan->dropped[] = array(
				'label'  => 'social link: ' . $network,
				'unlock' => null,
			);
		}
		return $plan;
	}

	/**
	 * Breadcrumbs: core/breadcrumbs from 7.0.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public static function breadcrumbs( Node $node, Capabilities $caps ): MapPlan {
		if ( $caps->has_block( 'core/breadcrumbs' ) ) {
			return new MapPlan( MapPlan::MAPPED, 'core/breadcrumbs', 'block:core/breadcrumbs' );
		}
		return new MapPlan( MapPlan::HTML, null, 'block:core/breadcrumbs' );
	}

	/**
	 * Post grid: core/query unless the query cannot be expressed. Left-out
	 * categories and tags need the query block's exclude terms.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public static function post_grid( Node $node, Capabilities $caps ): MapPlan {
		$query       = array_filter( (array) ( $node->props['query'] ?? array() ), static fn( $value ): bool => '' !== $value && null !== $value );
		$supported   = self::QUERY_ARGS_SUPPORTED;
		$can_exclude = $caps->has_feature( 'query_tax_include' );
		$supported   = $can_exclude ? $supported : array_diff( $supported, array( 'exclude_cats', 'exclude_tags' ) );
		$unsupported = array_diff( array_keys( $query ), $supported );
		if ( array() === $unsupported ) {
			return new MapPlan( MapPlan::MAPPED, 'core/query' );
		}
		return ( new MapPlan( MapPlan::HTML ) )->note( 'unsupported query args: ' . implode( ', ', $unsupported ) );
	}

	/**
	 * Theme elements: core theme blocks where one exists.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public static function theme_element( Node $node, Capabilities $caps ): MapPlan {
		$is_left_out = 'omit' === ( $node->props['kind'] ?? '' );
		if ( $is_left_out ) {
			return ( new MapPlan( MapPlan::DEGRADED ) )->note( (string) ( $node->props['note'] ?? '' ) );
		}
		$block = self::node_block( $node );
		if ( null === $block ) {
			return ( new MapPlan( MapPlan::HTML ) )->note( 'no core equivalent' );
		}
		$is_buildable = in_array( $block, Factory::known_blocks(), true );
		if ( ! $is_buildable ) {
			return ( new MapPlan( MapPlan::HTML ) )->note( 'no block markup for ' . $block );
		}
		if ( ! $caps->has_block( $block ) ) {
			return new MapPlan( MapPlan::HTML, null, 'block:' . $block );
		}
		return new MapPlan( MapPlan::MAPPED, $block );
	}

	/**
	 * The core block for a theme element: named by the adapter, or by the element.
	 *
	 * @param Node $node Node.
	 */
	public static function node_block( Node $node ): ?string {
		$named = (string) ( $node->props['block'] ?? '' );
		return '' !== $named ? $named : self::theme_block( $node->source->element );
	}

	/**
	 * Core block for a builder theme element, or null.
	 *
	 * @param string $element Builder element name.
	 */
	public static function theme_block( string $element ): ?string {
		return self::THEME_BLOCKS[ $element ] ?? null;
	}

	/**
	 * Forms become a placeholder.
	 *
	 * @param Node         $node Node.
	 * @param Capabilities $caps Capabilities.
	 */
	public static function form( Node $node, Capabilities $caps ): MapPlan {
		$plan = new MapPlan( MapPlan::PLACEHOLDER, 'core/group' );
		if ( ! $caps->has_feature( 'block_hidden' ) ) {
			$plan->note( 'placeholder visible to visitors on this WordPress version' );
		}
		return $plan;
	}
}

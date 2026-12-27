<?php
/**
 * Everything a mapper needs while building blocks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Map;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Convert\HtmlToBlocks;
use ByeByeBuilder\Convert\RichText;
use ByeByeBuilder\Convert\StyleMapper;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Theme\Menus;

defined( 'ABSPATH' ) || exit;

/**
 * Block factory, style mapping, child conversion, HTML splitting and fallback,
 * all recording into the report row of the node being mapped.
 */
final class MapContext {

	/**
	 * Report rows of the nodes being mapped (innermost last).
	 *
	 * @var array<int, NodeReport>
	 */
	private array $stack = array();

	/**
	 * Last core/query queryId used in this post.
	 *
	 * @var int
	 */
	private int $query_id = 0;

	/**
	 * Creates the context.
	 *
	 * @param Capabilities                                  $caps     Target capabilities.
	 * @param Factory                                       $factory  Block factory.
	 * @param StyleMapper                                   $styles   Style mapper.
	 * @param HtmlToBlocks                                  $html     HTML splitter.
	 * @param \Closure                                      $convert  fn( Node ): Block[] – converts a child node (own report row).
	 * @param \Closure                                      $render   fn( Node ): Block[] – builder-rendered fallback.
	 * @param array<int, int>                               $patterns Source template ID → wp_block ID.
	 * @param \WP_Post|null                                 $post     Post being converted.
	 * @param \Closure|null                                 $document fn( int, ?WP_Term ): Node[] – nodes of another builder document (loop items, post cards).
	 * @param Menus|null                                    $menus    Classic menu → wp_navigation service (null: nothing is created).
	 * @param array<int, array{slug: string, area: string}> $parts Source template ID → template part.
	 * @param array<string, string>                         $heading_colors Colors of the site's headings (heading or h1–h6), where they differ from its texts.
	 */
	public function __construct(
		public readonly Capabilities $caps,
		public readonly Factory $factory,
		private readonly StyleMapper $styles,
		private readonly HtmlToBlocks $html,
		private readonly \Closure $convert,
		private readonly \Closure $render,
		private readonly array $patterns = array(),
		public readonly ?\WP_Post $post = null,
		private readonly ?\Closure $document = null,
		private readonly ?Menus $menus = null,
		private readonly array $parts = array(),
		private readonly array $heading_colors = array(),
	) {}

	/**
	 * Keeps the site's heading colors in a cover: core gives headings in a cover
	 * the color of its texts.
	 *
	 * @param array<string, mixed> $attrs Cover attributes.
	 * @return array<string, mixed>
	 */
	public function with_heading_colors( array $attrs ): array {
		foreach ( $this->heading_colors as $element => $color ) {
			$attrs['style']['elements'][ $element ]['color']['text'] = $color;
		}
		return $attrs;
	}

	/**
	 * Documents being converted inline (cycle guard).
	 *
	 * @var array<int, true>
	 */
	private array $open_documents = array();

	/**
	 * Menu service.
	 */
	public function menus(): Menus {
		return $this->menus ?? new Menus();
	}

	/**
	 * Converts another builder document inline (an Elementor loop item or an
	 * Avada post card), or returns null when it cannot be read or is already
	 * being converted.
	 *
	 * @param int           $post_id Document post ID.
	 * @param \WP_Term|null $term    Term the card shows instead of a post.
	 * @return array<int, Block>|null
	 */
	public function document( int $post_id, ?\WP_Term $term = null ): ?array {
		$is_open     = isset( $this->open_documents[ $post_id ] );
		$can_convert = null !== $this->document && $post_id > 0 && ! $is_open;
		if ( ! $can_convert ) {
			return null;
		}
		$this->open_documents[ $post_id ] = true;
		try {
			$nodes = ( $this->document )( $post_id, $term );
			if ( null === $nodes ) {
				return null;
			}
			$blocks = array();
			foreach ( $nodes as $node ) {
				// A card is a box in a list, not a section as wide as the page.
				$node = $node->inside( 'card' . $post_id );
				// A card can be a single column, without the row around it.
				$node   = 'column' === $node->type ? CoreBuilders::column_as_container( $node ) : $node;
				$blocks = array_merge( $blocks, $this->convert( $node ) );
			}
			return $blocks;
		} finally {
			unset( $this->open_documents[ $post_id ] );
		}
	}

	/**
	 * Starts recording for a node.
	 *
	 * @param NodeReport $report Row.
	 */
	public function enter( NodeReport $report ): void {
		$this->stack[] = $report;
	}

	/**
	 * Stops recording for the current node.
	 */
	public function leave(): void {
		array_pop( $this->stack );
	}

	/**
	 * Row of the node being mapped.
	 */
	public function report(): ?NodeReport {
		$last = end( $this->stack );
		return false === $last ? null : $last;
	}

	/**
	 * Whether the factory can build a block on the target.
	 *
	 * @param string $name Block name.
	 */
	public function can_make( string $name ): bool {
		return $this->factory->can_make( $name );
	}

	/**
	 * Builds a block.
	 *
	 * @param string               $name  Block name.
	 * @param array<string, mixed> $attrs Attributes.
	 * @param array<int, Block>    $inner Inner blocks.
	 */
	public function make( string $name, array $attrs = array(), array $inner = array() ): Block {
		return $this->factory->make( $name, $attrs, $inner );
	}

	/**
	 * Adds the node's styles, visibility, custom CSS, class and anchor to $attrs and
	 * records what was dropped.
	 *
	 * @param Node                 $node    Node.
	 * @param string               $block   Target block.
	 * @param array<string, mixed> $attrs   Attributes so far.
	 * @param array<string, mixed> $options StyleMapper::apply() options.
	 * @return array<string, mixed>
	 */
	public function styled( Node $node, string $block, array $attrs, array $options = array() ): array {
		$result = $this->styles->apply( $node, $block, $attrs, $options );
		$report = $this->report();
		if ( null !== $report ) {
			foreach ( $result->dropped() as $label ) {
				$report->drop( $label, $this->unlock_for( $label ) );
			}
			foreach ( $result->notes as $note ) {
				$report->note( $note );
			}
			$report->css_reported = array_merge( $report->css_reported, $result->css_reported );
		}
		$attrs = $this->overlapping( $block, self::full_bleed( $result->attrs ) );
		return $this->pictured( $node, $block, $this->clipped( $node, $block, $attrs ) );
	}

	/**
	 * A box with nothing but a background picture keeps the proportions of the
	 * picture (Avada gives an empty column a placeholder of the picture's size).
	 * Columns in a row get it per screen where they stand alone (CoreBuilders).
	 *
	 * @param Node                 $node  Node.
	 * @param string               $block Block name.
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private function pictured( Node $node, string $block, array $attrs ): array {
		$ratio     = (string) ( $node->props['picture_ratio'] ?? '' );
		$is_box    = in_array( $block, array( 'core/group', 'core/cover' ), true );
		$is_empty  = array() === $node->children;
		$css       = (string) ( $attrs['style']['css'] ?? '' );
		$is_set    = 1 === preg_match( '/aspect-ratio\s*:/', $css );
		$can_style = $this->caps->has_feature( 'block_custom_css' );
		$is_shaped = '' !== $ratio && $is_box && $is_empty && ! $is_set;
		if ( $is_shaped && $can_style ) {
			$attrs['style']['css'] = trim( $css . ' & { aspect-ratio: ' . $ratio . '; }' );
		}
		return $attrs;
	}

	/**
	 * A box that cuts off what reaches out of it (Elementor's overflow hidden),
	 * e.g. a band with negative side margins that would widen the page.
	 *
	 * @param Node                 $node  Node.
	 * @param string               $block Block name.
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private function clipped( Node $node, string $block, array $attrs ): array {
		$is_box    = in_array( $block, array( 'core/group', 'core/column', 'core/cover' ), true );
		$clips     = 'hidden' === ( $node->props['overflow'] ?? '' );
		$css       = (string) ( $attrs['style']['css'] ?? '' );
		$is_set    = 1 === preg_match( '/overflow\s*:/', $css );
		$can_style = $this->caps->has_feature( 'block_custom_css' );
		if ( $is_box && $clips && ! $is_set && $can_style ) {
			$attrs['style']['css'] = trim( $css . ' & { overflow: hidden; }' );
		}
		return $attrs;
	}

	/**
	 * A box pulled up with a negative top margin stays above what it reaches
	 * into: core positions some blocks (e.g. the featured image), which
	 * would paint over a later box that is not positioned.
	 *
	 * @param string               $block Block name.
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private function overlapping( string $block, array $attrs ): array {
		$is_box     = in_array( $block, array( 'core/group', 'core/column', 'core/cover' ), true );
		$top        = trim( (string) ( $attrs['style']['spacing']['margin']['top'] ?? '' ) );
		$is_pulled  = str_starts_with( $top, '-' ) && 0.0 !== (float) $top;
		$css        = (string) ( $attrs['style']['css'] ?? '' );
		$is_set     = 1 === preg_match( '/position\s*:/', $css );
		$can_style  = $this->caps->has_feature( 'block_custom_css' );
		$is_overlap = $is_box && $is_pulled && ! $is_set;
		if ( $is_overlap && $can_style ) {
			$attrs['style']['css'] = trim( $css . ' & { position: relative; }' );
		}
		return $attrs;
	}

	/**
	 * Full-width blocks drop zero side margins: core pulls them over the
	 * root padding with negative side margins, which a set 0 would cancel.
	 *
	 * @param array<string, mixed> $attrs Attributes.
	 * @return array<string, mixed>
	 */
	private static function full_bleed( array $attrs ): array {
		$is_full = 'full' === ( $attrs['align'] ?? '' );
		if ( ! $is_full ) {
			return $attrs;
		}
		foreach ( array( 'left', 'right' ) as $side ) {
			$margin  = (string) ( $attrs['style']['spacing']['margin'][ $side ] ?? '' );
			$is_zero = '' !== $margin && 0.0 === (float) $margin && 1 === preg_match( '/^0*\.?0*[a-z%]*$/', $margin );
			if ( $is_zero ) {
				unset( $attrs['style']['spacing']['margin'][ $side ] );
			}
		}
		$has_margin = isset( $attrs['style']['spacing']['margin'] );
		if ( $has_margin && array() === $attrs['style']['spacing']['margin'] ) {
			unset( $attrs['style']['spacing']['margin'] );
		}
		return $attrs;
	}

	/**
	 * Converts the node's children (each gets its own report row).
	 *
	 * @param Node $node Parent.
	 * @return array<int, Block>
	 */
	public function children( Node $node ): array {
		$blocks = array();
		foreach ( $node->children as $child ) {
			$blocks = array_merge( $blocks, $this->convert( $child ) );
		}
		return $blocks;
	}

	/**
	 * Converts one node (own report row).
	 *
	 * @param Node $node Node.
	 * @return array<int, Block>
	 */
	public function convert( Node $node ): array {
		return ( $this->convert )( $node );
	}

	/**
	 * Splits free HTML into blocks.
	 *
	 * @param string $html  HTML.
	 * @param bool   $autop Run wpautop() first.
	 * @return array<int, Block>
	 */
	public function html( string $html, bool $autop = true ): array {
		$fragment = $this->html->convert( $html, $autop );
		$report   = $this->report();
		if ( null !== $report ) {
			foreach ( $fragment->notes as $note ) {
				$report->note( $note );
			}
			foreach ( array_unique( $fragment->html_chunks ) as $tag ) {
				$report->note( 'HTML block for <' . $tag . '>' );
			}
		}
		return $fragment->blocks;
	}

	/**
	 * Inline rich text: sanitised, block-level tags removed, line breaks normalised.
	 *
	 * @param string $html HTML.
	 */
	public function rich( string $html ): string {
		return trim( RichText::normalize( $html, true ) );
	}

	/**
	 * Builder-rendered HTML for the node, and marks its row as a fallback.
	 *
	 * @param Node   $node   Node.
	 * @param string $reason Note for the report.
	 * @return array<int, Block>
	 */
	public function fallback( Node $node, string $reason = '' ): array {
		$report = $this->report();
		if ( null !== $report ) {
			$report->fell_back();
			if ( '' !== $reason ) {
				$report->note( $reason );
			}
		}
		return ( $this->render )( $node );
	}

	/**
	 * Adds a note to the current row.
	 *
	 * @param string $note Note.
	 */
	public function note( string $note ): void {
		$this->report()?->note( $note );
	}

	/**
	 * Adds a dropped setting to the current row.
	 *
	 * @param string      $label  Label.
	 * @param string|null $unlock Capability that would keep it.
	 */
	public function drop( string $label, ?string $unlock = null ): void {
		$this->report()?->drop( $label, $unlock );
	}

	/**
	 * Template part converted from a builder template (slug, area), null if none.
	 *
	 * @param int $source_id Builder template ID.
	 * @return array{slug: string, area: string}|null
	 */
	public function part( int $source_id ): ?array {
		return $this->parts[ $source_id ] ?? null;
	}

	/**
	 * Pattern (wp_block) converted from a builder template, 0 if none.
	 *
	 * @param int $source_id Builder template ID.
	 */
	public function pattern( int $source_id ): int {
		return (int) ( $this->patterns[ $source_id ] ?? 0 );
	}

	/**
	 * Color attributes for a prop color (preset on exact match).
	 *
	 * @param string $value Color.
	 * @param string $kind  text or background.
	 * @return array<string, mixed>
	 */
	public function color_attrs( string $value, string $kind ): array {
		return $this->styles->color_attrs( $value, $kind );
	}

	/**
	 * Next core/query queryId (unique per post).
	 */
	public function next_query_id(): int {
		return ++$this->query_id;
	}

	/**
	 * Capability that would keep a dropped style setting.
	 *
	 * @param string $label Dropped label.
	 */
	private function unlock_for( string $label ): ?string {
		$is_responsive  = (bool) preg_match( '/^(tablet|mobile) /', $label );
		$is_viewport    = str_starts_with( $label, 'hide on ' );
		$is_css         = 'custom CSS (reported)' === $label;
		$is_hidden      = 'hidden element (left out)' === $label;
		$has_responsive = $this->caps->has_feature( 'responsive_styles' );
		$has_css        = $this->caps->has_feature( 'block_custom_css' );
		if ( $is_responsive && ! $has_responsive ) {
			return 'feature:responsive_styles';
		}
		if ( $is_viewport ) {
			return 'feature:viewport_visibility';
		}
		if ( $is_css && ! $has_css ) {
			return 'feature:block_custom_css';
		}
		if ( $is_hidden ) {
			return 'feature:block_hidden';
		}
		return null;
	}
}

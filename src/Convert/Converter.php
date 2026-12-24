<?php
/**
 * Map → Fallback → Serialize → Validate for one document (§3 pipeline, steps 3–6).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Map\MapContext;
use ByeByeBuilder\Map\MapperRegistry;
use ByeByeBuilder\Map\MapPlan;
use ByeByeBuilder\Map\NodeReport;
use ByeByeBuilder\Source\SourceAdapter;
use ByeByeBuilder\Source\TermCards;
use ByeByeBuilder\Theme\Menus;
use ByeByeBuilder\Types\BuilderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Turns an IR document into block markup plus a per-node report. Nothing is
 * written here; the Writer stores the result.
 */
final class Converter {

	/**
	 * Report rows of the current document.
	 *
	 * @var array<int, NodeReport>
	 */
	private array $rows = array();

	/**
	 * Context of the current document.
	 *
	 * @var MapContext|null
	 */
	private ?MapContext $ctx = null;

	/**
	 * Post of the current document.
	 *
	 * @var \WP_Post|null
	 */
	private ?\WP_Post $post = null;

	/**
	 * Block factory.
	 *
	 * @var Factory
	 */
	private readonly Factory $factory;

	/**
	 * Source template ID → template part (slug, area) for templates that became theme parts.
	 *
	 * @var array<int, array{slug: string, area: string}>
	 */
	private array $parts = array();

	/**
	 * Colors of the site's headings (null = not read yet).
	 *
	 * @var array<string, string>|null
	 */
	private ?array $heading_colors = null;

	/**
	 * Creates the converter.
	 *
	 * @param MapperRegistry     $registry    Mappers.
	 * @param Capabilities       $caps        Target capabilities.
	 * @param StyleMapper        $styles      Style mapper (target theme presets, CSS mode).
	 * @param SourceAdapter|null $adapter     Adapter that renders fallbacks.
	 * @param array<int, int>    $patterns    Source template ID → wp_block ID.
	 * @param bool               $migrate_css Migrate page custom CSS (D48).
	 * @param Menus|null         $menus       Classic menu → wp_navigation service (null: nothing is created).
	 */
	public function __construct(
		private readonly MapperRegistry $registry,
		private readonly Capabilities $caps,
		private readonly StyleMapper $styles,
		private readonly ?SourceAdapter $adapter = null,
		private readonly array $patterns = array(),
		private readonly bool $migrate_css = true,
		private readonly ?Menus $menus = null,
	) {
		$this->factory = new Factory( $caps );
	}

	/**
	 * Converter for a target theme and CSS mode on this site.
	 *
	 * @param SourceAdapter|null $adapter      Adapter.
	 * @param string             $target_theme Target theme stylesheet ('' = active theme).
	 * @param bool               $migrate_css  Migrate custom CSS.
	 * @param array<int, int>    $patterns     Source template ID → wp_block ID.
	 * @param string|null        $target_wp    Target WordPress version (tests, dry runs).
	 * @param Menus|null         $menus        Classic menu → wp_navigation service (null: nothing is created).
	 */
	public static function create( ?SourceAdapter $adapter, string $target_theme = '', bool $migrate_css = true, array $patterns = array(), ?string $target_wp = null, ?Menus $menus = null ): self {
		$caps    = Capabilities::for_site( $target_wp );
		$theme   = '' !== $target_theme ? $target_theme : get_stylesheet();
		$styles  = new StyleMapper( $caps, ThemePresets::for_theme( $theme ), $migrate_css, null !== $adapter ? $adapter->breakpoints() : array() );
		$mappers = MapperRegistry::create();
		return new self( $mappers, $caps, $styles, $adapter, $patterns, $migrate_css, $menus );
	}

	/**
	 * Template parts the theme conversion creates, so references to their
	 * source templates become template-part blocks.
	 *
	 * @param array<int, array{slug: string, area: string}> $parts Source template ID → slug and area.
	 */
	public function with_parts( array $parts ): self {
		$this->parts = $parts;
		return $this;
	}

	/**
	 * Converts a document.
	 *
	 * @param Document $document Document.
	 * @param \WP_Post $post     Post it came from.
	 */
	public function convert( Document $document, \WP_Post $post ): ConversionResult {
		$this->rows = array();
		$this->post = $post;
		$this->ctx  = new MapContext(
			$this->caps,
			$this->factory,
			$this->styles,
			new HtmlToBlocks( $this->factory ),
			\Closure::fromCallable( array( $this, 'node' ) ),
			\Closure::fromCallable( array( $this, 'render_fallback' ) ),
			$this->patterns,
			$post,
			\Closure::fromCallable( array( $this, 'document_nodes' ) ),
			$this->menus,
			$this->parts,
			$this->heading_colors()
		);
		$blocks     = array();
		foreach ( $document->nodes as $node ) {
			$blocks = array_merge( $blocks, $this->node( $node ) );
		}
		/**
		 * Filters all blocks of a converted document, before the page CSS is
		 * applied, e.g. to add a block at the end of the page (D74).
		 *
		 * @param Block[]    $blocks   Blocks.
		 * @param Document   $document Document.
		 * @param \WP_Post   $post     Post.
		 * @param MapContext $ctx      Context.
		 */
		$blocks = array_values( array_filter( (array) apply_filters( 'byebyebuilder_document_blocks', $blocks, $document, $post, $this->ctx ), static fn( $block ): bool => $block instanceof Block ) );
		$blocks = EventsCalendar::wrap( $blocks, $post );
		$result = new ConversionResult();
		$blocks = $this->page_css( $blocks, (string) ( $document->page_settings['custom_css'] ?? '' ), $result );
		$markup = Serializer::serialize( $blocks );

		$result->blocks   = $blocks;
		$result->markup   = $markup;
		$result->errors   = Serializer::round_trip_errors( $markup, $blocks );
		$result->warnings = $document->warnings();
		$result->rows     = $this->report_rows();
		$this->ctx        = null;
		$this->post       = null;
		return $result;
	}

	/**
	 * Colors of the site's headings, where they differ from the color of its texts.
	 *
	 * @return array<string, string> Element (heading, or h1–h6 when they differ) → color.
	 */
	private function heading_colors(): array {
		if ( null !== $this->heading_colors ) {
			return $this->heading_colors;
		}
		$styles = null !== $this->adapter ? $this->adapter->site_styles() : array();
		$text   = (string) ( $styles['body']['color.text'] ?? '' );
		$colors = array();
		foreach ( array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) as $level ) {
			$color = (string) ( $styles[ $level ]['color.text'] ?? '' );
			if ( '' !== $color && $text !== $color ) {
				$colors[ $level ] = $color;
			}
		}
		$is_one               = 6 === count( $colors ) && 1 === count( array_unique( $colors ) );
		$this->heading_colors = $is_one ? array( 'heading' => $colors['h1'] ) : $colors;
		return $this->heading_colors;
	}

	/**
	 * Nodes of another document of the same builder (loop items, post cards).
	 *
	 * @param int           $post_id Document post ID.
	 * @param \WP_Term|null $term    Term the card shows instead of a post.
	 * @return array<int, Node>|null
	 */
	public function document_nodes( int $post_id, ?\WP_Term $term = null ): ?array {
		$post = get_post( $post_id );
		if ( null === $this->adapter || ! $post instanceof \WP_Post ) {
			return null;
		}
		try {
			if ( null !== $term ) {
				return $this->adapter instanceof TermCards ? $this->adapter->parse_for_term( $post, $term )->nodes : null;
			}
			return $this->adapter->parse( $post )->nodes;
		} catch ( \Throwable $error ) {
			return null;
		}
	}

	/**
	 * Converts one node into blocks and records its report row.
	 *
	 * @param Node $node Node.
	 * @return array<int, Block>
	 */
	public function node( Node $node ): array {
		$ctx    = $this->context();
		$mapper = $this->registry->find( $node, $this->caps );
		$plan   = null !== $mapper ? $mapper->plan( $node, $this->caps ) : new MapPlan( MapPlan::HTML );
		$report = new NodeReport( $node, $plan );

		$this->rows[] = $report;
		$ctx->enter( $report );
		try {
			$blocks = $this->blocks_for( $node, $plan, $mapper, $ctx );
		} catch ( \Throwable $error ) {
			$report->note( 'mapper failed, builder output used: ' . $error->getMessage() );
			Logger::debug(
				'convert.mapper_failed',
				array(
					'object_type' => 'post',
					'object_id'   => $this->post?->ID,
					'path'        => $node->path,
					'type'        => $node->type,
					'message'     => $error->getMessage(),
				)
			);
			$blocks = $ctx->fallback( $node );
		}
		/**
		 * Filters the blocks produced for one IR node.
		 *
		 * @param Block[]    $blocks Blocks.
		 * @param Node       $node   Node.
		 * @param MapContext $ctx    Context.
		 */
		$blocks = (array) apply_filters( 'byebyebuilder_blocks_for_node', $blocks, $node, $ctx );
		$ctx->leave();
		return array_values( array_filter( $blocks, static fn( $block ): bool => $block instanceof Block ) );
	}

	/**
	 * Blocks for a node: left out, mapped, resolved by an extension, or rendered.
	 *
	 * @param Node                                $node   Node.
	 * @param MapPlan                             $plan   Plan.
	 * @param \ByeByeBuilder\Map\BlockMapper|null $mapper Mapper.
	 * @param MapContext                          $ctx    Context.
	 * @return array<int, Block>
	 */
	private function blocks_for( Node $node, MapPlan $plan, ?\ByeByeBuilder\Map\BlockMapper $mapper, MapContext $ctx ): array {
		$is_hidden   = $node->visibility->is_hidden_everywhere();
		$can_hide    = $this->caps->has_feature( 'block_hidden' );
		$is_left_out = $is_hidden && ! $can_hide;
		if ( $is_left_out ) {
			$report = $ctx->report();
			$report?->drop( 'hidden element (left out)', 'feature:block_hidden' );
			if ( null !== $report ) {
				$report->result = 'omitted';
			}
			return array();
		}
		$is_mappable = null !== $mapper && MapPlan::HTML !== $plan->result;
		if ( $is_mappable ) {
			return $mapper->map( $node, $ctx );
		}
		$resolved = $this->resolve( $node, $ctx );
		if ( null !== $resolved ) {
			return $resolved;
		}
		return $ctx->fallback( $node );
	}

	/**
	 * Lets extensions supply blocks before a node falls back to HTML.
	 *
	 * @param Node       $node Node.
	 * @param MapContext $ctx  Context.
	 * @return array<int, Block>|null
	 */
	private function resolve( Node $node, MapContext $ctx ): ?array {
		/**
		 * Resolvers tried before a node falls back to builder HTML. Each is a
		 * callable fn( Node, MapContext ): ?Block[]; the first non-null result wins.
		 *
		 * @param callable[] $resolvers Resolvers.
		 * @param Node       $node      Node.
		 */
		$resolvers = (array) apply_filters( 'byebyebuilder_fallback_resolvers', array(), $node );
		foreach ( $resolvers as $resolver ) {
			if ( ! is_callable( $resolver ) ) {
				continue;
			}
			$blocks = $resolver( $node, $ctx );
			if ( is_array( $blocks ) ) {
				$ctx->report()?->note( 'converted by an extension' );
				return $blocks;
			}
		}
		return null;
	}

	/**
	 * Builder-rendered HTML in core/html (D9), sanitised (§14). Visibility and
	 * custom CSS go onto a wrapper group.
	 *
	 * @param Node $node Node.
	 * @return array<int, Block>
	 */
	public function render_fallback( Node $node ): array {
		$ctx        = $this->context();
		$post       = $this->post;
		$adapter    = $this->adapter;
		$html       = '';
		$can_render = null !== $adapter && null !== $post && $adapter->is_available();
		if ( $can_render ) {
			$html = $adapter->render_fallback( $node, $post );
		} else {
			$ctx->note( 'builder not active, element could not be rendered' );
		}
		$html = BuilderTypes::update_links( HtmlSanitizer::clean( $html ) );
		/**
		 * Filters fallback HTML before it is wrapped in core/html.
		 *
		 * @param string        $html HTML.
		 * @param Node          $node Node.
		 * @param \WP_Post|null $post Post.
		 */
		$html = trim( (string) apply_filters( 'byebyebuilder_fallback_html', $html, $node, $post ) );
		if ( '' === $html ) {
			$ctx->note( 'builder output was empty' );
			return array();
		}
		$block = $this->factory->make( 'core/html', array( 'content' => $html ) );
		$wraps = '' !== $node->styles->custom_css() || ! $node->visibility->is_default();
		if ( ! $wraps ) {
			return array( $block );
		}
		$attrs = $ctx->styled(
			$node,
			'core/group',
			array( 'layout' => array( 'type' => 'default' ) ),
			array(
				'only'    => array(),
				'user'    => false,
				'effects' => false,
			)
		);
		return array( $this->factory->make( 'core/group', $attrs, array( $block ) ) );
	}

	/**
	 * Page custom CSS onto the outermost group (D48); wraps the content in one
	 * group if it does not have a single one.
	 *
	 * @param array<int, Block> $blocks Blocks.
	 * @param string            $css    Page CSS.
	 * @param ConversionResult  $result Result (reported CSS).
	 * @return array<int, Block>
	 */
	private function page_css( array $blocks, string $css, ConversionResult $result ): array {
		$css = trim( $css );
		if ( '' === $css ) {
			return $blocks;
		}
		$has_feature = $this->caps->has_feature( 'block_custom_css' );
		$is_safe     = BlockCss::is_safe( $css );
		$can_migrate = $this->migrate_css && $has_feature && $is_safe;
		if ( ! $can_migrate ) {
			$result->page_css_reported = $css;
			return $blocks;
		}
		$block_css = BlockCss::convert( $css, true );
		$rewritten = $block_css['css'];
		if ( '' !== $block_css['rest'] ) {
			$result->page_css_reported = $block_css['rest'];
		}
		if ( '' === $rewritten ) {
			return $blocks;
		}
		$is_single = 1 === count( $blocks ) && 'core/group' === $blocks[0]->name;
		if ( $is_single ) {
			$attrs                 = $blocks[0]->input;
			$attrs['style']['css'] = BlockCss::merge( (string) ( $attrs['style']['css'] ?? '' ), $rewritten );
			return array( $this->factory->make( 'core/group', $attrs, $blocks[0]->inner_blocks ) );
		}
		$attrs = array(
			'align'  => 'full',
			'style'  => array( 'css' => $rewritten ),
			'layout' => array( 'type' => 'default' ),
		);
		return array( $this->factory->make( 'core/group', $attrs, $blocks ) );
	}

	/**
	 * Report rows collected while converting the current document.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function report_rows(): array {
		return array_map( static fn( NodeReport $row ): array => $row->to_array(), $this->rows );
	}

	/**
	 * Current context.
	 *
	 * @throws \LogicException Outside convert().
	 */
	private function context(): MapContext {
		if ( null === $this->ctx ) {
			throw new \LogicException( 'Converter used outside convert().' );
		}
		return $this->ctx;
	}
}

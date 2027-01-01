<?php
/**
 * Free HTML → core blocks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Factory;

defined( 'ABSPATH' ) || exit;

/**
 * Splits editor HTML into paragraphs, headings, lists, quotes, images, tables,
 * separators and preformatted text. Inline formatting stays in the rich text.
 * Plain <div> wrappers are unwrapped; any other unknown element becomes one
 * core/html chunk.
 */
final class HtmlToBlocks {

	/**
	 * Class of a span that a builder's drop cap becomes before the text is read.
	 */
	public const DROP_CAP = 'bbb-drop-cap';

	/**
	 * Inline elements that stay inside rich text.
	 */
	private const INLINE = array( 'A', 'ABBR', 'B', 'BDI', 'BDO', 'BIG', 'BR', 'CITE', 'CODE', 'DATA', 'DEL', 'DFN', 'EM', 'FONT', 'I', 'IMG', 'INS', 'KBD', 'MARK', 'Q', 'S', 'SAMP', 'SMALL', 'SPAN', 'STRIKE', 'STRONG', 'SUB', 'SUP', 'TIME', 'U', 'VAR' );

	/**
	 * Elements dropped entirely.
	 */
	private const REMOVED = array( 'SCRIPT', 'STYLE', 'META', 'LINK', 'NOSCRIPT', 'TEMPLATE' );

	/**
	 * Wrapper elements that are unwrapped.
	 */
	private const UNWRAP = array( 'DIV', 'SECTION', 'ARTICLE', 'MAIN', 'HEADER', 'FOOTER', 'ASIDE', 'CENTER' );

	/**
	 * Source HTML of the current conversion.
	 *
	 * @var string
	 */
	private string $html = '';

	/**
	 * Creates the splitter.
	 *
	 * @param Factory $factory Block factory for the target.
	 */
	public function __construct( private readonly Factory $factory ) {}

	/**
	 * Converts HTML to blocks.
	 *
	 * @param string $html  HTML.
	 * @param bool   $autop Run wpautop() first (builders do this when rendering).
	 */
	public function convert( string $html, bool $autop = true ): Fragment {
		// Markers of blocks someone pasted into a builder text have no meaning there.
		$html             = (string) preg_replace( '/<!--\s*\/?wp:.*?-->/s', '', $html );
		$html             = $autop ? shortcode_unautop( wpautop( $html ) ) : $html;
		$this->html       = $html;
		$fragment         = new Fragment();
		$fragment->blocks = $this->nodes( HtmlTree::parse( $html ), $fragment );
		return $fragment;
	}

	/**
	 * Converts sibling nodes; consecutive inline nodes form one paragraph.
	 *
	 * @param array<int, array<string, mixed>> $nodes    Nodes.
	 * @param Fragment                         $fragment Report collector.
	 * @return array<int, Block>
	 */
	private function nodes( array $nodes, Fragment $fragment ): array {
		$blocks = array();
		$run    = array();
		foreach ( $nodes as $node ) {
			if ( $this->is_inline( $node ) ) {
				$run[] = $node;
				continue;
			}
			$blocks = array_merge( $blocks, $this->run( $run ), $this->element( $node, $fragment ) );
			$run    = array();
		}
		return array_merge( $blocks, $this->run( $run ) );
	}

	/**
	 * Whether a node belongs to an inline run.
	 *
	 * @param array<string, mixed> $node Node.
	 */
	private function is_inline( array $node ): bool {
		$is_element = 'element' === $node['type'];
		return ! $is_element || in_array( $node['tag'], self::INLINE, true );
	}

	/**
	 * Paragraph (or image / shortcode) from an inline run.
	 *
	 * @param array<int, array<string, mixed>> $run Inline nodes.
	 * @return array<int, Block>
	 */
	private function run( array $run ): array {
		$elements = array_filter( $run, static fn( array $node ): bool => 'comment' !== $node['type'] );
		if ( array() === $elements ) {
			return array();
		}
		$first = reset( $elements );
		$last  = end( $elements );
		return $this->inline_block( substr( $this->html, $first['start'], $last['end'] - $first['start'] ), array() );
	}

	/**
	 * One block-level element.
	 *
	 * @param array<string, mixed> $node     Node.
	 * @param Fragment             $fragment Report collector.
	 * @return array<int, Block>
	 */
	private function element( array $node, Fragment $fragment ): array {
		$tag = (string) $node['tag'];
		if ( in_array( $tag, self::REMOVED, true ) ) {
			$fragment->notes[] = strtolower( $tag ) . ' removed';
			return array();
		}
		if ( in_array( $tag, self::UNWRAP, true ) ) {
			return $this->nodes( $node['children'], $fragment );
		}
		return match ( $tag ) {
			'P'                                => $this->paragraph( $node, $fragment ),
			'H1', 'H2', 'H3', 'H4', 'H5', 'H6' => $this->heading( $node ),
			'UL', 'OL'                         => array( $this->list_block( $node ) ),
			'BLOCKQUOTE'                       => array( $this->quote( $node, $fragment ) ),
			'FIGURE'                           => $this->figure( $node, $fragment ),
			'TABLE'                            => $this->table_or_html( $node, '', $fragment ),
			'HR'                               => array( $this->factory->make( 'core/separator' ) ),
			'PRE'                              => array( $this->pre( $node ) ),
			default                            => array( $this->html_chunk( $node, $fragment ) ),
		};
	}

	/**
	 * A <p>: rich text, or one HTML chunk when it holds embedded content (iframe, video, …).
	 *
	 * @param array<string, mixed> $node     P node.
	 * @param Fragment             $fragment Report collector.
	 * @return array<int, Block>
	 */
	private function paragraph( array $node, Fragment $fragment ): array {
		foreach ( $node['children'] as $child ) {
			if ( ! $this->is_inline( $child ) ) {
				$inner = $this->nodes( $node['children'], $fragment );
				return $inner;
			}
		}
		return $this->inline_block( $this->inner( $node ), $node['attrs'] );
	}

	/**
	 * Paragraph from inline HTML. A lone image becomes core/image, a lone shortcode core/shortcode.
	 *
	 * @param string                $html  Inline HTML.
	 * @param array<string, string> $attrs Attributes of the <p>.
	 * @return array<int, Block>
	 */
	private function inline_block( string $html, array $attrs ): array {
		$content = trim( $html );
		// A builder's drop cap is core's drop cap when it starts the paragraph (text_attrs drops the marker).
		$starts_with_drop_cap = str_starts_with( $content, '<span class="' . self::DROP_CAP . '">' );
		$paragraph_attrs      = $starts_with_drop_cap ? array( 'dropCap' => true ) : array();
		$is_empty             = '' === trim( str_replace( array( '&nbsp;', "\xc2\xa0" ), '', wp_strip_all_tags( $content ) ) ) && ! str_contains( $content, '<img' );
		if ( $is_empty ) {
			return array();
		}
		$is_shortcode = (bool) preg_match( '/^\[([a-zA-Z0-9_\-]+)[^\]]*\](?:.*\[\/\1\])?$/s', $content );
		if ( $is_shortcode ) {
			return array( $this->factory->make( 'core/shortcode', array( 'text' => $content ) ) );
		}
		$image = $this->lone_image( $content );
		if ( null !== $image ) {
			return array( $this->factory->make( 'core/image', $image ) );
		}
		$floating = $this->floating_image( $content );
		if ( null !== $floating ) {
			return array_merge( array( $this->factory->make( 'core/image', $floating[0] ) ), $this->inline_block( $floating[1], $attrs ) );
		}
		return array( $this->factory->make( 'core/paragraph', self::text_attrs( $content, $paragraph_attrs, $attrs ) ) );
	}

	/**
	 * A picture at the start of a paragraph that the text flows around, and the text after it.
	 *
	 * @param string $content Inline HTML.
	 * @return array{0: array<string, mixed>, 1: string}|null
	 */
	private function floating_image( string $content ): ?array {
		$found = preg_match( '#^((?:<a\b[^>]*>\s*)?<img\b[^>]*\balign(?:left|right)\b[^>]*>(?:\s*</a>)?)(.+)$#is', $content, $parts );
		if ( 1 !== $found ) {
			return null;
		}
		$image = $this->lone_image( trim( $parts[1] ) );
		return null !== $image ? array( $image, trim( $parts[2] ) ) : null;
	}

	/**
	 * Attributes for core/image when the content is only an image (optionally linked).
	 *
	 * @param string $content Inline HTML.
	 * @return array<string, mixed>|null
	 */
	private function lone_image( string $content ): ?array {
		$matched = preg_match( '#^(?:<a\b[^>]*href="([^"]*)"[^>]*>)?\s*(<img\b[^>]*>)\s*(?:</a>)?$#is', $content, $parts );
		if ( ! $matched ) {
			return null;
		}
		$img = new \WP_HTML_Tag_Processor( $parts[2] );
		$img->next_tag();
		$class     = (string) $img->get_attribute( 'class' );
		$id        = preg_match( '/wp-image-(\d+)/', $class, $id_match ) ? (int) $id_match[1] : 0;
		$alignment = preg_match( '/align(left|right|center)/', $class, $align_match ) ? $align_match[1] : '';
		// The width attribute is the size the page showed (the file may be larger, e.g. without its own medium size).
		$width_attr = trim( (string) $img->get_attribute( 'width' ) );
		$has_width  = (bool) preg_match( '/^[1-9]\d*$/', $width_attr );
		$attrs      = Media::image_attrs(
			array(
				'id'    => $id,
				'url'   => (string) $img->get_attribute( 'src' ),
				'alt'   => (string) $img->get_attribute( 'alt' ),
				'link'  => html_entity_decode( $parts[1] ?? '' ),
				'align' => $alignment,
				'size'  => preg_match( '/size-([a-z0-9_-]+)/', $class, $size_match ) ? $size_match[1] : '',
				'width' => $has_width ? $width_attr . 'px' : '',
			)
		);
		return $attrs;
	}

	/**
	 * Heading.
	 *
	 * @param array<string, mixed> $node Node.
	 * @return array<int, Block>
	 */
	private function heading( array $node ): array {
		$content = trim( $this->inner( $node ) );
		if ( '' === trim( wp_strip_all_tags( $content ) ) ) {
			return array();
		}
		$attrs = self::text_attrs( $content, array( 'level' => (int) substr( (string) $node['tag'], 1 ) ), $node['attrs'] );
		return array( $this->factory->make( 'core/heading', $attrs ) );
	}

	/**
	 * List with nested lists.
	 *
	 * @param array<string, mixed> $node UL/OL node.
	 */
	private function list_block( array $node ): Block {
		$items = array();
		foreach ( $node['children'] as $child ) {
			$is_item = 'element' === $child['type'] && 'LI' === $child['tag'];
			if ( $is_item ) {
				$items[] = $this->list_item( $child );
			}
		}
		$attrs = array();
		if ( 'OL' === $node['tag'] ) {
			$attrs['ordered'] = true;
			$start            = (int) ( $node['attrs']['start'] ?? 0 );
			if ( $start > 1 ) {
				$attrs['start'] = $start;
			}
			if ( isset( $node['attrs']['reversed'] ) ) {
				$attrs['reversed'] = true;
			}
		}
		return $this->factory->make( 'core/list', $attrs, $items );
	}

	/**
	 * List item: inline content plus nested lists.
	 *
	 * @param array<string, mixed> $node LI node.
	 */
	private function list_item( array $node ): Block {
		$content = '';
		$nested  = array();
		foreach ( $node['children'] as $child ) {
			$is_list = 'element' === $child['type'] && in_array( $child['tag'], array( 'UL', 'OL' ), true );
			if ( $is_list ) {
				$nested[] = $this->list_block( $child );
				continue;
			}
			$is_wrapper = 'element' === $child['type'] && 'P' === $child['tag'];
			$content   .= $is_wrapper ? $this->inner( $child ) : substr( $this->html, $child['start'], $child['end'] - $child['start'] );
		}
		$attrs = array( 'content' => self::rich_text( trim( $content ) ) );
		return $this->factory->make( 'core/list-item', $attrs, $nested );
	}

	/**
	 * Quote with citation from <cite> or <footer>.
	 *
	 * @param array<string, mixed> $node     BLOCKQUOTE node.
	 * @param Fragment             $fragment Report collector.
	 */
	private function quote( array $node, Fragment $fragment ): Block {
		$citation = '';
		$children = array();
		foreach ( $node['children'] as $child ) {
			$cite = $this->citation_node( $child );
			if ( null !== $cite ) {
				$citation = trim( $this->inner( $cite ) );
				continue;
			}
			$children[] = $child;
		}
		$inner = $this->nodes( $children, $fragment );
		if ( array() === $inner ) {
			$inner = array( $this->factory->make( 'core/paragraph', array( 'content' => '' ) ) );
		}
		$attrs = '' !== $citation ? array( 'citation' => self::rich_text( $citation ) ) : array();
		return $this->factory->make( 'core/quote', $attrs, $inner );
	}

	/**
	 * The <cite>/<footer> a quote child stands for: the element itself, or a <p> holding only it.
	 *
	 * @param array<string, mixed> $node Child of the blockquote.
	 * @return array<string, mixed>|null
	 */
	private function citation_node( array $node ): ?array {
		$is_element = 'element' === $node['type'];
		if ( ! $is_element ) {
			return null;
		}
		$is_cite = in_array( $node['tag'], array( 'CITE', 'FOOTER' ), true );
		if ( $is_cite ) {
			return $node;
		}
		$content         = array_values(
			array_filter(
				$node['children'],
				fn( array $child ): bool => 'element' === $child['type'] || '' !== trim( $this->source( $child ) )
			)
		);
		$is_wrapped_cite = 'P' === $node['tag'] && 1 === count( $content ) && 'CITE' === ( $content[0]['tag'] ?? '' );
		return $is_wrapped_cite ? $content[0] : null;
	}

	/**
	 * Figure with an image or a table, else HTML.
	 *
	 * @param array<string, mixed> $node     FIGURE node.
	 * @param Fragment             $fragment Report collector.
	 * @return array<int, Block>
	 */
	private function figure( array $node, Fragment $fragment ): array {
		$caption = '';
		$content = null;
		foreach ( $node['children'] as $child ) {
			if ( 'element' !== $child['type'] ) {
				continue;
			}
			if ( 'FIGCAPTION' === $child['tag'] ) {
				$caption = trim( $this->inner( $child ) );
				continue;
			}
			$content = $child;
		}
		$is_table = null !== $content && 'TABLE' === $content['tag'];
		if ( $is_table ) {
			return $this->table_or_html( $content, $caption, $fragment );
		}
		$source = null !== $content ? substr( $this->html, $content['start'], $content['end'] - $content['start'] ) : '';
		$image  = $this->lone_image( trim( $source ) );
		if ( null === $image ) {
			return array( $this->html_chunk( $node, $fragment ) );
		}
		if ( '' !== $caption ) {
			$image['caption'] = self::rich_text( $caption );
		}
		return array( $this->factory->make( 'core/image', $image ) );
	}

	/**
	 * A core/table block when every cell holds inline content only, else HTML.
	 *
	 * @param array<string, mixed> $node     TABLE node.
	 * @param string               $caption  Figure caption.
	 * @param Fragment             $fragment Report collector.
	 * @return array<int, Block>
	 */
	private function table_or_html( array $node, string $caption, Fragment $fragment ): array {
		$sections = $this->table_sections( $node );
		if ( null === $sections ) {
			$fragment->notes[] = 'complex table kept as HTML';
			return array( $this->html_chunk( $node, $fragment ) );
		}
		$attrs = array_filter( $sections );
		if ( '' !== $caption ) {
			$attrs['caption'] = self::rich_text( $caption );
		}
		return array( $this->factory->make( 'core/table', $attrs ) );
	}

	/**
	 * Table rows per section, or null when a cell holds block content.
	 *
	 * @param array<string, mixed> $node TABLE node.
	 * @return array<string, array<int, array<string, mixed>>>|null
	 */
	private function table_sections( array $node ): ?array {
		$sections = array(
			'head' => array(),
			'body' => array(),
			'foot' => array(),
		);
		foreach ( $node['children'] as $child ) {
			if ( 'element' !== $child['type'] ) {
				continue;
			}
			$section = match ( $child['tag'] ) {
				'THEAD' => 'head',
				'TFOOT' => 'foot',
				default => 'body',
			};
			$rows = 'TR' === $child['tag'] ? array( $child ) : $child['children'];
			foreach ( $rows as $row ) {
				$is_row = 'element' === $row['type'] && 'TR' === $row['tag'];
				if ( ! $is_row ) {
					continue;
				}
				$cells = $this->table_cells( $row );
				if ( null === $cells ) {
					return null;
				}
				$sections[ $section ][] = array( 'cells' => $cells );
			}
		}
		return $sections;
	}

	/**
	 * Cells of a row, or null when a cell holds block content.
	 *
	 * @param array<string, mixed> $row TR node.
	 * @return array<int, array<string, mixed>>|null
	 */
	private function table_cells( array $row ): ?array {
		$cells = array();
		foreach ( $row['children'] as $cell ) {
			$is_cell = 'element' === $cell['type'] && in_array( $cell['tag'], array( 'TD', 'TH' ), true );
			if ( ! $is_cell ) {
				continue;
			}
			foreach ( $cell['children'] as $content ) {
				if ( ! $this->is_inline( $content ) ) {
					return null;
				}
			}
			$entry = array(
				'content' => self::rich_text( trim( $this->inner( $cell ) ) ),
				'tag'     => strtolower( (string) $cell['tag'] ),
			);
			foreach ( array( 'colspan', 'rowspan', 'scope' ) as $name ) {
				$value = (string) ( $cell['attrs'][ $name ] ?? '' );
				if ( '' !== $value ) {
					$entry[ $name ] = $value;
				}
			}
			$cells[] = $entry;
		}
		return $cells;
	}

	/**
	 * Preformatted text, or code when the <pre> wraps one <code>.
	 *
	 * @param array<string, mixed> $node PRE node.
	 */
	private function pre( array $node ): Block {
		$elements = array_values( array_filter( $node['children'], static fn( array $child ): bool => 'element' === $child['type'] ) );
		$is_code  = 1 === count( $elements ) && 'CODE' === $elements[0]['tag'];
		if ( $is_code ) {
			return $this->factory->make( 'core/code', array( 'content' => $this->inner( $elements[0] ) ) );
		}
		return $this->factory->make( 'core/preformatted', array( 'content' => self::rich_text( $this->inner( $node ) ) ) );
	}

	/**
	 * Unknown element as one sanitised core/html chunk.
	 *
	 * @param array<string, mixed> $node     Node.
	 * @param Fragment             $fragment Report collector.
	 */
	private function html_chunk( array $node, Fragment $fragment ): Block {
		$fragment->html_chunks[] = strtolower( (string) $node['tag'] );
		$source                  = substr( $this->html, $node['start'], $node['end'] - $node['start'] );
		return $this->factory->make( 'core/html', array( 'content' => HtmlSanitizer::clean( $source ) ) );
	}

	/**
	 * Outer source of a node.
	 *
	 * @param array<string, mixed> $node Node.
	 */
	private function source( array $node ): string {
		return substr( $this->html, $node['start'], $node['end'] - $node['start'] );
	}

	/**
	 * Clean rich text: sanitised, <br> normalised, no empty attribute gaps.
	 *
	 * @param string $html Inline HTML.
	 */
	private static function rich_text( string $html ): string {
		return RichText::normalize( $html );
	}

	/**
	 * Inner source of an element.
	 *
	 * @param array<string, mixed> $node Node.
	 */
	private function inner( array $node ): string {
		return substr( $this->html, $node['inner_start'], $node['inner_end'] - $node['inner_start'] );
	}

	/**
	 * Inline styles of a text that its block has a setting for.
	 */
	private const TEXT_STYLES = array(
		'font-family'    => array( 'fontFamily', '/^[\w\s,\'-]+$/' ),
		'font-size'      => array( 'fontSize', '/^\d*\.?\d+(px|r?em)$/' ),
		'line-height'    => array( 'lineHeight', '/^\d*\.?\d+(px|r?em|%)?$/' ),
		'letter-spacing' => array( 'letterSpacing', '/^-?\d*\.?\d+(px|r?em)$/' ),
		'font-weight'    => array( 'fontWeight', '/^([1-9]00|normal|bold)$/' ),
		'font-style'     => array( 'fontStyle', '/^(normal|italic)$/' ),
		'text-transform' => array( 'textTransform', '/^(uppercase|lowercase|capitalize|none)$/' ),
	);

	/**
	 * Attributes of a paragraph or heading: content, alignment and the inline
	 * text styles of the element or of one <span> around all of its text.
	 *
	 * @param string                $content Inline HTML.
	 * @param array<string, mixed>  $attrs   Other attributes.
	 * @param array<string, string> $html    HTML attributes of the element.
	 * @return array<string, mixed>
	 */
	private static function text_attrs( string $content, array $attrs, array $html ): array {
		$content = (string) preg_replace( '#<span class="' . self::DROP_CAP . '">(.*?)</span>#s', '$1', $content );
		$styles  = (string) ( $html['style'] ?? '' );
		$is_span = 1 === preg_match( '#^<span\b([^>]*)>((?:(?!</?span\b).)*)</span>$#is', $content, $parts );
		$own     = $is_span && 1 === preg_match( '/style=(["\'])(.*?)\1/is', $parts[1], $found ) ? $found[2] : '';
		$attrs   = self::with_align( array( 'content' => self::rich_text( $content ) ) + $attrs, $html );
		$look    = array_merge( self::text_styles( $styles ), self::text_styles( $own ) );
		if ( array() !== self::text_styles( $own ) && ! str_contains( $own, 'color' ) ) {
			$attrs['content'] = self::rich_text( trim( $parts[2] ) );
		}
		if ( array() !== $look ) {
			$attrs['style']['typography'] = $look + (array) ( $attrs['style']['typography'] ?? array() );
		}
		return $attrs;
	}

	/**
	 * Text styles of a style attribute as block settings.
	 *
	 * @param string $style Style attribute.
	 * @return array<string, string>
	 */
	private static function text_styles( string $style ): array {
		$styles = array();
		foreach ( explode( ';', $style ) as $rule ) {
			[ $property, $value ] = array_map( 'trim', array_pad( explode( ':', $rule, 2 ), 2, '' ) );
			$known                = self::TEXT_STYLES[ strtolower( $property ) ] ?? null;
			$value                = strtolower( $value );
			if ( null !== $known && 1 === preg_match( $known[1], $value ) ) {
				$styles[ $known[0] ] = $value;
			}
		}
		return $styles;
	}

	/**
	 * Adds text alignment from style="text-align:…" or align="…".
	 *
	 * @param array<string, mixed>  $attrs Block attributes.
	 * @param array<string, string> $html  HTML attributes.
	 * @return array<string, mixed>
	 */
	private static function with_align( array $attrs, array $html ): array {
		$style   = (string) ( $html['style'] ?? '' );
		$align   = preg_match( '/text-align\s*:\s*(left|center|right)/i', $style, $parts ) ? strtolower( $parts[1] ) : strtolower( (string) ( $html['align'] ?? '' ) );
		$is_core = in_array( $align, array( 'left', 'center', 'right' ), true );
		if ( $is_core ) {
			$attrs['style']['typography']['textAlign'] = $align;
		}
		return $attrs;
	}
}

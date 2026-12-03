<?php
/**
 * Stack-based shortcode tree parser for Avada content (§4).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a tree of builder shortcodes without do_shortcode(), so it works when
 * Avada is inactive. Handles nesting, self-closing tags, unclosed tags, stray
 * closing tags and text between tags. Shortcodes that do not belong to the
 * builder are kept verbatim inside text nodes (D38).
 *
 * Tree node shape:
 *   [ 'tag' => 'fusion_text', 'atts' => [], 'children' => [], 'raw' => '[fusion_text]…[/fusion_text]', 'inner' => '…', 'offset' => 12 ]
 *   [ 'tag' => '#text', 'raw' => 'text', 'offset' => 0 ]
 */
final class ShortcodeParser {

	/**
	 * Warnings collected during the last parse.
	 *
	 * @var array<int, string>
	 */
	private array $warnings = array();

	/**
	 * Creates the parser.
	 *
	 * @param \Closure(string): bool $is_builder_tag Decides which tags are structure.
	 */
	/**
	 * Layout tags Avada always writes with a closing tag.
	 */
	private const LAYOUT_TAGS = array(
		'fusion_builder_container',
		'fusion_builder_row',
		'fusion_builder_column',
		'fusion_builder_row_inner',
		'fusion_builder_column_inner',
	);

	/**
	 * Creates the parser.
	 *
	 * @param \Closure $is_builder_tag fn( string $tag ): bool – which tags are builder elements.
	 */
	public function __construct( private readonly \Closure $is_builder_tag ) {}

	/**
	 * Parses content into a tree.
	 *
	 * @param string $content Post content.
	 * @return array<int, array<string, mixed>>
	 */
	public function parse( string $content ): array {
		$this->warnings = array();
		$root           = array(
			'tag'      => '#root',
			'children' => array(),
			'start'    => 0,
			'offset'   => 0,
		);
		$stack          = array( $root );
		$length         = strlen( $content );
		$cursor         = 0;
		$text_start     = 0;

		while ( $cursor < $length ) {
			$open = strpos( $content, '[', $cursor );
			if ( false === $open ) {
				break;
			}
			$token = $this->read_tag( $content, $open );
			if ( null === $token ) {
				$cursor = $open + 1;
				continue;
			}
			$is_builder = ( $this->is_builder_tag )( $token['name'] );
			if ( ! $is_builder ) {
				$cursor = $token['end'];
				continue;
			}
			$this->add_text( $stack, $content, $text_start, $open );

			if ( $token['closing'] ) {
				$this->close( $stack, $content, $token['name'], $open, $token['end'] );
			} else {
				$enclosing       = ! $token['self_closing'] && $this->has_closing_tag( $content, $token['name'], $token['end'] );
				$node            = array(
					'tag'      => $token['name'],
					'atts'     => $this->parse_atts( $token['atts'] ),
					'children' => array(),
					'start'    => $open,
					'inner_at' => $token['end'],
					'offset'   => $open,
				);
				$is_layout       = in_array( $token['name'], self::LAYOUT_TAGS, true );
				$missing_closing = $is_layout && ! $enclosing && ! $token['self_closing'];
				if ( $missing_closing ) {
					$this->warnings[] = sprintf( 'Layout tag [%s] has no closing tag; read as empty.', $token['name'] );
				}
				if ( $enclosing ) {
					$stack[] = $node;
				} else {
					$node['raw']   = substr( $content, $open, $token['end'] - $open );
					$node['inner'] = '';
					unset( $node['start'], $node['inner_at'] );
					$stack[ count( $stack ) - 1 ]['children'][] = $node;
				}
			}
			$cursor     = $token['end'];
			$text_start = $token['end'];
		}
		$this->add_text( $stack, $content, $text_start, $length );

		$open_count = count( $stack );
		while ( $open_count > 1 ) {
			$unclosed         = $stack[ $open_count - 1 ]['tag'];
			$this->warnings[] = sprintf( 'Unclosed [%s] closed at the end of the content.', $unclosed );
			$this->pop( $stack, $content, $length, $length );
			$open_count = count( $stack );
		}
		return $stack[0]['children'];
	}

	/**
	 * Warnings from the last parse.
	 *
	 * @return array<int, string>
	 */
	public function warnings(): array {
		return $this->warnings;
	}

	/**
	 * Reads one tag starting at '['. Returns null for escaped [[tags]] and non-tags.
	 *
	 * @param string $content Content.
	 * @param int    $at      Offset of '['.
	 * @return array{name: string, atts: string, closing: bool, self_closing: bool, end: int}|null
	 */
	private function read_tag( string $content, int $at ): ?array {
		$is_escaped = '[' === ( $content[ $at + 1 ] ?? '' );
		if ( $is_escaped ) {
			return null;
		}
		$close = strpos( $content, ']', $at );
		if ( false === $close ) {
			return null;
		}
		$body    = substr( $content, $at + 1, $close - $at - 1 );
		$matched = preg_match( '/^(\/?)([a-zA-Z0-9_\-]+)(.*)$/s', $body, $parts );
		if ( ! $matched ) {
			return null;
		}
		$atts         = $parts[3];
		$self_closing = str_ends_with( rtrim( $atts ), '/' );
		if ( $self_closing ) {
			$atts = substr( rtrim( $atts ), 0, -1 );
		}
		return array(
			'name'         => $parts[2],
			'atts'         => $atts,
			'closing'      => '/' === $parts[1],
			'self_closing' => $self_closing,
			'end'          => $close + 1,
		);
	}

	/**
	 * Whether a matching closing tag follows (WordPress semantics: a tag encloses
	 * content only if its closing tag exists later in the text).
	 *
	 * @param string $content Content.
	 * @param string $name    Tag name.
	 * @param int    $from    Offset after the opening tag.
	 */
	private function has_closing_tag( string $content, string $name, int $from ): bool {
		return false !== strpos( $content, '[/' . $name . ']', $from );
	}

	/**
	 * Handles a closing tag: pops to the matching open tag.
	 *
	 * @param array<int, array<string, mixed>> $stack   Open nodes.
	 * @param string                           $content Content.
	 * @param string                           $name    Tag name.
	 * @param int                              $at      Offset of the closing tag.
	 * @param int                              $end     Offset after the closing tag.
	 */
	private function close( array &$stack, string $content, string $name, int $at, int $end ): void {
		$depth = null;
		for ( $i = count( $stack ) - 1; $i > 0; $i-- ) {
			if ( $stack[ $i ]['tag'] === $name ) {
				$depth = $i;
				break;
			}
		}
		if ( null === $depth ) {
			$this->warnings[] = sprintf( 'Stray closing tag [/%s] ignored.', $name );
			return;
		}
		$top = count( $stack ) - 1;
		while ( $top > $depth ) {
			$this->warnings[] = sprintf( 'Unclosed [%s] closed before [/%s].', $stack[ $top ]['tag'], $name );
			$this->pop( $stack, $content, $at, $at );
			$top = count( $stack ) - 1;
		}
		$this->pop( $stack, $content, $at, $end );
	}

	/**
	 * Pops the innermost open node and attaches it to its parent.
	 *
	 * @param array<int, array<string, mixed>> $stack     Open nodes.
	 * @param string                           $content   Content.
	 * @param int                              $inner_end Offset where its inner content ends.
	 * @param int                              $end       Offset where its raw source ends.
	 */
	private function pop( array &$stack, string $content, int $inner_end, int $end ): void {
		$node          = array_pop( $stack );
		$node['raw']   = substr( $content, (int) $node['start'], $end - (int) $node['start'] );
		$node['inner'] = substr( $content, (int) $node['inner_at'], max( 0, $inner_end - (int) $node['inner_at'] ) );
		unset( $node['start'], $node['inner_at'] );
		$stack[ count( $stack ) - 1 ]['children'][] = $node;
	}

	/**
	 * Adds non-empty text between builder tags to the current node.
	 *
	 * @param array<int, array<string, mixed>> $stack   Open nodes.
	 * @param string                           $content Content.
	 * @param int                              $from    Start offset.
	 * @param int                              $to      End offset.
	 */
	private function add_text( array &$stack, string $content, int $from, int $to ): void {
		if ( $to <= $from ) {
			return;
		}
		$text = substr( $content, $from, $to - $from );
		if ( '' === trim( $text ) ) {
			return;
		}
		$stack[ count( $stack ) - 1 ]['children'][] = array(
			'tag'    => '#text',
			'raw'    => $text,
			'offset' => $from,
		);
	}

	/**
	 * Parses attributes with core's shortcode_parse_atts() and decodes entities.
	 *
	 * @param string $text Attribute text.
	 * @return array<string, string>
	 */
	private function parse_atts( string $text ): array {
		$atts = shortcode_parse_atts( $text );
		if ( ! is_array( $atts ) ) {
			return array();
		}
		$decoded = array();
		foreach ( $atts as $key => $value ) {
			$decoded[ (string) $key ] = html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		}
		return $decoded;
	}
}

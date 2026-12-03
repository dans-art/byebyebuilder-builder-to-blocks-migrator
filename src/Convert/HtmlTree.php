<?php
/**
 * Small HTML tree with source offsets (§6 HTML-to-blocks splitter).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * Builds a forgiving element tree from editor HTML: void elements, raw-text
 * elements as single nodes, implied end tags for p / li / table cells, and
 * stray closers ignored.
 */
final class HtmlTree {

	private const VOID = array( 'AREA', 'BASE', 'BR', 'COL', 'EMBED', 'HR', 'IMG', 'INPUT', 'LINK', 'META', 'SOURCE', 'TRACK', 'WBR' );

	/**
	 * Tags that close an open <p>.
	 */
	private const CLOSES_P = array( 'ADDRESS', 'ARTICLE', 'ASIDE', 'BLOCKQUOTE', 'DETAILS', 'DIV', 'DL', 'FIELDSET', 'FIGCAPTION', 'FIGURE', 'FOOTER', 'FORM', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEADER', 'HR', 'MAIN', 'NAV', 'OL', 'P', 'PRE', 'SECTION', 'TABLE', 'UL' );

	/**
	 * Tag → siblings that close it implicitly.
	 */
	private const IMPLIED = array(
		'LI'     => array( 'LI' ),
		'DT'     => array( 'DT', 'DD' ),
		'DD'     => array( 'DT', 'DD' ),
		'TD'     => array( 'TD', 'TH', 'TR' ),
		'TH'     => array( 'TD', 'TH', 'TR' ),
		'TR'     => array( 'TR' ),
		'OPTION' => array( 'OPTION' ),
	);

	/**
	 * Parses HTML into nodes.
	 * Node: type (element|text|comment), tag, start, end, inner_start, inner_end, children, attrs.
	 *
	 * @param string $html HTML.
	 * @return array<int, array<string, mixed>>
	 */
	public static function parse( string $html ): array {
		$root   = self::node( 'element', '#root', 0, 0 );
		$stack  = array( $root );
		$tokens = new HtmlTokens( $html );
		while ( $tokens->next_token() ) {
			$span = $tokens->span();
			if ( null === $span ) {
				continue;
			}
			[ $start, $length ] = $span;
			$end                = $start + $length;
			$type               = (string) $tokens->get_token_type();
			if ( '#tag' !== $type ) {
				$kind = '#text' === $type ? 'text' : 'comment';
				self::append( $stack, self::node( $kind, '#' . $kind, $start, $end ) );
				continue;
			}
			$tag = (string) $tokens->get_tag();
			if ( $tokens->is_tag_closer() ) {
				self::close( $stack, $tag, $start, $end );
				continue;
			}
			self::close_implied( $stack, $tag, $start );
			$node          = self::node( 'element', $tag, $start, $end );
			$node['attrs'] = self::attributes( $tokens );
			$source        = substr( $html, $start, $length );
			$is_void       = in_array( $tag, self::VOID, true ) || $tokens->has_self_closing_flag();
			$is_raw        = (bool) preg_match( '#</' . preg_quote( strtolower( $tag ), '#' ) . '\s*>$#i', $source );
			if ( $is_void || $is_raw ) {
				self::append( $stack, $node );
				continue;
			}
			$stack[] = $node;
		}
		$length = strlen( $html );
		$depth  = count( $stack );
		while ( $depth > 1 ) {
			self::pop( $stack, $length, $length );
			$depth = count( $stack );
		}
		return $stack[0]['children'];
	}

	/**
	 * New node.
	 *
	 * @param string $type  Type.
	 * @param string $tag   Tag (uppercase) or #text / #comment.
	 * @param int    $start Start offset.
	 * @param int    $end   End offset of the opening token.
	 * @return array<string, mixed>
	 */
	private static function node( string $type, string $tag, int $start, int $end ): array {
		return array(
			'type'        => $type,
			'tag'         => $tag,
			'start'       => $start,
			'end'         => $end,
			'inner_start' => $end,
			'inner_end'   => $end,
			'children'    => array(),
			'attrs'       => array(),
		);
	}

	/**
	 * Attributes of the current tag.
	 *
	 * @param HtmlTokens $tokens Tokens.
	 * @return array<string, string>
	 */
	private static function attributes( HtmlTokens $tokens ): array {
		$attrs = array();
		foreach ( (array) $tokens->get_attribute_names_with_prefix( '' ) as $name ) {
			$value          = $tokens->get_attribute( $name );
			$attrs[ $name ] = true === $value ? '' : (string) $value;
		}
		return $attrs;
	}

	/**
	 * Appends a finished node to the innermost open element.
	 *
	 * @param array<int, array<string, mixed>> $stack Open elements.
	 * @param array<string, mixed>             $node  Node.
	 */
	private static function append( array &$stack, array $node ): void {
		$stack[ count( $stack ) - 1 ]['children'][] = $node;
	}

	/**
	 * Closes elements an opening tag ends implicitly.
	 *
	 * @param array<int, array<string, mixed>> $stack Open elements.
	 * @param string                           $tag   Opening tag.
	 * @param int                              $at    Offset of the opening tag.
	 */
	private static function close_implied( array &$stack, string $tag, int $at ): void {
		$top_tag    = (string) $stack[ count( $stack ) - 1 ]['tag'];
		$closes_p   = 'P' === $top_tag && in_array( $tag, self::CLOSES_P, true );
		$closes_own = in_array( $tag, self::IMPLIED[ $top_tag ] ?? array(), true );
		if ( $closes_p || $closes_own ) {
			self::pop( $stack, $at, $at );
			$top_tag     = (string) $stack[ count( $stack ) - 1 ]['tag'];
			$closes_cell = in_array( $top_tag, array( 'TD', 'TH' ), true ) && 'TR' === $tag;
			if ( $closes_cell ) {
				self::pop( $stack, $at, $at );
			}
		}
	}

	/**
	 * Handles a closing tag: pops to the matching element, ignores strays.
	 *
	 * @param array<int, array<string, mixed>> $stack Open elements.
	 * @param string                           $tag   Tag.
	 * @param int                              $start Offset of the closing tag.
	 * @param int                              $end   Offset after the closing tag.
	 */
	private static function close( array &$stack, string $tag, int $start, int $end ): void {
		$depth = null;
		for ( $i = count( $stack ) - 1; $i > 0; $i-- ) {
			if ( $stack[ $i ]['tag'] === $tag ) {
				$depth = $i;
				break;
			}
		}
		if ( null === $depth ) {
			return;
		}
		$top = count( $stack ) - 1;
		while ( $top > $depth ) {
			self::pop( $stack, $start, $start );
			$top = count( $stack ) - 1;
		}
		self::pop( $stack, $start, $end );
	}

	/**
	 * Pops the innermost element and attaches it to its parent.
	 *
	 * @param array<int, array<string, mixed>> $stack     Open elements.
	 * @param int                              $inner_end Where its content ends.
	 * @param int                              $end       Where its source ends.
	 */
	private static function pop( array &$stack, int $inner_end, int $end ): void {
		$node              = array_pop( $stack );
		$node['inner_end'] = $inner_end;
		$node['end']       = $end;
		self::append( $stack, $node );
	}
}

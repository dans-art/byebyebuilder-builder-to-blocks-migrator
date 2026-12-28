<?php
/**
 * Avada's inline elements inside a text: highlight, drop cap, tooltip, popover.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Convert\HtmlToBlocks;

defined( 'ABSPATH' ) || exit;

/**
 * Avada writes these as shortcodes inside the text of a text or title element.
 * They become the HTML the block editor writes for the same thing, before the
 * content is read as a tree, so every text keeps its words instead of showing
 * the shortcode.
 */
final class AvadaInlineTags {

	/**
	 * Inline elements whose words are kept without their effect.
	 */
	private const TEXT_ONLY = array( 'fusion_tooltip', 'fusion_popover', 'fusion_one_page_text_link', 'fusion_modal_text_link' );

	/**
	 * Replaces the inline elements in a content.
	 *
	 * @param string   $content Post content.
	 * @param \Closure $color   fn( string ): string – resolves an Avada color to CSS ('' when unknown).
	 * @param string   $primary Avada's primary color, the default of a highlight.
	 */
	public static function convert( string $content, \Closure $color, string $primary ): string {
		$has_inline = 1 === preg_match( '/\[(fusion_highlight|fusion_dropcap|' . implode( '|', self::TEXT_ONLY ) . ')\b/', $content );
		if ( ! $has_inline ) {
			return $content;
		}
		$content = self::replace(
			$content,
			'fusion_highlight',
			static fn( array $atts, string $inner ): string => self::highlight( $atts, $inner, $color, $primary )
		);
		$content = self::replace(
			$content,
			'fusion_dropcap',
			static fn( array $atts, string $inner ): string => '<span class="' . HtmlToBlocks::DROP_CAP . '">' . $inner . '</span>'
		);
		foreach ( self::TEXT_ONLY as $tag ) {
			$content = self::replace( $content, $tag, static fn( array $atts, string $inner ): string => $inner );
		}
		return $content;
	}

	/**
	 * Replaces one enclosing shortcode, innermost first.
	 *
	 * @param string   $content Content.
	 * @param string   $tag     Shortcode tag.
	 * @param \Closure $html    fn( array $atts, string $inner ): string.
	 */
	private static function replace( string $content, string $tag, \Closure $html ): string {
		$pattern = '/\[' . $tag . '\b([^\]]*)\]((?:(?!\[' . $tag . '\b).)*?)\[\/' . $tag . '\]/s';
		do {
			$before   = $content;
			$replaced = preg_replace_callback(
				$pattern,
				static fn( array $found ): string => $html( (array) shortcode_parse_atts( $found[1] ), $found[2] ),
				$content
			);
			// A text too long for the pattern keeps its shortcodes rather than its words being lost.
			if ( null === $replaced ) {
				return $before;
			}
			$content = $replaced;
		} while ( $content !== $before );
		return $content;
	}

	/**
	 * A highlight as the editor's highlight format: a colored <mark>.
	 *
	 * @param array<string, string> $atts    Attributes.
	 * @param string                $inner   Highlighted text.
	 * @param \Closure              $color   fn( string ): string – color resolver.
	 * @param string                $primary Primary color.
	 */
	private static function highlight( array $atts, string $inner, \Closure $color, string $primary ): string {
		$has_background = 'no' !== ( $atts['background'] ?? 'yes' );
		$own            = (string) ( $atts['color'] ?? '' );
		$is_black       = 'black' === $own;
		$background     = $is_black ? '#000000' : $color( '' === $own ? $primary : $own );
		$text           = $color( (string) ( $atts['text_color'] ?? '' ) );
		$text           = '' === $text && $is_black ? '#ffffff' : $text;
		$styles         = array();
		if ( $has_background && '' !== $background ) {
			$styles[] = 'background-color:' . $background;
		}
		if ( '' !== $text ) {
			$styles[] = 'color:' . $text;
		}
		if ( array() === $styles ) {
			return $inner;
		}
		$is_text_only = 1 === count( $styles ) && '' !== $text;
		if ( $is_text_only ) {
			// As the editor's text color: without it, browsers give a mark a yellow background.
			array_unshift( $styles, 'background-color:rgba(0, 0, 0, 0)' );
		}
		// Rounded corners and the marker stroke have no setting in the editor's highlight.
		return '<mark style="' . esc_attr( implode( ';', $styles ) ) . '" class="has-inline-color">' . $inner . '</mark>';
	}
}

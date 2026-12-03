<?php
/**
 * Rich text as the editor stores it.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * Normalises inline HTML so the editor re-saves it unchanged: sanitised, `<br>`
 * line breaks, no empty attribute gaps, `&nbsp;` and escaped ampersands.
 */
final class RichText {

	/**
	 * Inline tags kept when block-level tags are removed.
	 */
	public const INLINE_TAGS = '<strong><b><em><i><a><code><mark><sub><sup><br><span><s><del><u><small><abbr><cite><kbd><img>';

	/**
	 * Normalised rich text.
	 *
	 * @param string $html        HTML.
	 * @param bool   $inline_only Remove block-level tags (keep their text).
	 */
	public static function normalize( string $html, bool $inline_only = false ): string {
		$html = HtmlSanitizer::clean( $html, false, true );
		if ( $inline_only ) {
			$html = strip_tags( $html, self::INLINE_TAGS );
		}
		$html = (string) preg_replace( '#<br\s*/?>\s*#i', '<br>', $html );
		$html = (string) preg_replace_callback( '#<[a-zA-Z][^>]*>#', array( self::class, 'tidy_tag' ), $html );
		$html = str_replace( "\u{00A0}", '&nbsp;', $html );
		return (string) preg_replace( '/&(?![a-zA-Z][a-zA-Z0-9]*;|#[0-9]+;|#x[0-9a-fA-F]+;)/', '&amp;', $html );
	}

	/**
	 * Collapses whitespace between attributes of one start tag (left behind when
	 * attributes are removed), as the editor writes it.
	 *
	 * @param array<int, string> $found Regex match.
	 */
	private static function tidy_tag( array $found ): string {
		$parts = preg_split( '/("[^"]*"|\'[^\']*\')/', $found[0], -1, PREG_SPLIT_DELIM_CAPTURE );
		$parts = false === $parts ? array( $found[0] ) : $parts;
		foreach ( $parts as $index => $part ) {
			$is_quoted = 1 === $index % 2;
			if ( ! $is_quoted ) {
				$parts[ $index ] = (string) preg_replace( '/\s+/', ' ', $part );
			}
		}
		return (string) preg_replace( '#\s+(/?>)$#', '$1', implode( '', $parts ) );
	}
}

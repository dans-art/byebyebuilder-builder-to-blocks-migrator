<?php
/**
 * HTML sanitising for fallback, freeze and HTML chunks (§14).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Convert;

defined( 'ABSPATH' ) || exit;

/**
 * Removes <script>, <style>, on* attributes, javascript: URLs and data-*
 * attributes. Without unfiltered_html the result also passes wp_kses_post().
 */
final class HtmlSanitizer {

	private const URL_ATTRIBUTES = array( 'href', 'src', 'action', 'formaction', 'xlink:href', 'poster' );

	/**
	 * Sanitises markup.
	 *
	 * @param string $html        HTML.
	 * @param bool   $keep_data   Keep data-* attributes.
	 * @param bool   $inline_mode Inline rich text: also remove style attributes (except on <mark>).
	 */
	public static function clean( string $html, bool $keep_data = false, bool $inline_mode = false ): string {
		$html   = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html );
		$html   = (string) preg_replace( '#<(script|style)\b[^>]*/?>#i', '', $html );
		$tokens = new \WP_HTML_Tag_Processor( $html );
		while ( $tokens->next_tag() ) {
			foreach ( (array) $tokens->get_attribute_names_with_prefix( '' ) as $name ) {
				$is_event = str_starts_with( $name, 'on' );
				$is_data  = str_starts_with( $name, 'data-' ) && ! $keep_data;
				$is_style = 'style' === $name && $inline_mode && 'MARK' !== $tokens->get_tag();
				if ( $is_event || $is_data || $is_style ) {
					$tokens->remove_attribute( $name );
					continue;
				}
				$is_url_attribute = in_array( $name, self::URL_ATTRIBUTES, true );
				$value            = $is_url_attribute ? (string) $tokens->get_attribute( $name ) : '';
				$is_script_url    = (bool) preg_match( '/^\s*(javascript|vbscript|data:text\/html)/i', $value );
				if ( $is_script_url ) {
					$tokens->remove_attribute( $name );
				}
			}
		}
		$html           = $tokens->get_updated_html();
		$can_unfiltered = current_user_can( 'unfiltered_html' );
		return $can_unfiltered ? $html : wp_kses_post( $html );
	}
}

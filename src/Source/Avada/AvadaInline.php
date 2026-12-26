<?php
/**
 * Dynamic data inside a text or a list ("[awb_dd …]").
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress shows such data with blocks, not inside a sentence: the text
 * becomes a row of texts and blocks for each of its lines.
 */
final class AvadaInline {

	/**
	 * Attributes that describe the look of the letters.
	 */
	private const LETTERS = '/^(font_size|line_height|letter_spacing|text_transform|text_color|link_color|fusion_font_)/';

	/**
	 * Whether an element has data inside its text.
	 *
	 * @param array<string, mixed> $item Tree item.
	 */
	public static function has_data( array $item ): bool {
		$is_text = in_array( $item['tag'], array( 'fusion_title', 'fusion_text' ), true );
		return $is_text && str_contains( (string) ( $item['inner'] ?? '' ), '[awb_dd ' );
	}

	/**
	 * The element as a box with its lines.
	 *
	 * @param array<string, mixed> $item Tree item.
	 * @return array<string, mixed>
	 */
	public static function expand( array $item ): array {
		$atts    = (array) $item['atts'];
		$letters = array_filter( $atts, static fn( string $key ): bool => 1 === preg_match( self::LETTERS, $key ), ARRAY_FILTER_USE_KEY );
		$lines   = array();
		foreach ( self::lines( (string) $item['inner'] ) as $pieces ) {
			$children = array();
			foreach ( $pieces as $piece ) {
				$children[] = self::piece( $piece, $letters );
			}
			$lines[] = array(
				'tag'      => 'fusion_text',
				'atts'     => array(),
				'children' => $children,
				'inner'    => '',
				'raw'      => '',
				'box'      => array(
					'layout'    => 'flex',
					'direction' => 'row',
					'justify'   => self::justify( (string) ( $atts['content_align'] ?? $atts['content_alignment'] ?? '' ) ),
					'align'     => 'center',
					'wrap'      => 'wrap',
					'gap'       => '0.3em',
				),
			);
		}
		$item['box']      = 1 === count( $lines ) ? $lines[0]['box'] : array( 'layout' => 'legacy' );
		$item['children'] = 1 === count( $lines ) ? $lines[0]['children'] : $lines;
		$item['inner']    = '';
		$item['atts']     = array_diff_key( $atts, $letters, array( 'dynamic_params' => '' ) );
		return $item;
	}

	/**
	 * A list without the entries that are only data: those become blocks in
	 * a box if the list has nothing else, as their texts are examples.
	 *
	 * @param array<string, mixed> $item Tree item of a checklist.
	 * @return array<string, mixed>
	 */
	public static function without_data( array $item ): array {
		$entries = array_filter( (array) $item['children'], static fn( array $child ): bool => '#text' !== $child['tag'] );
		$dynamic = array_filter( $entries, static fn( array $child ): bool => isset( AvadaDynamic::params( (array) $child['atts'] )['element_content'] ) );
		if ( array() === $dynamic ) {
			return $item;
		}
		if ( count( $dynamic ) < count( $entries ) ) {
			$item['children'] = array_values( array_diff_key( $entries, $dynamic ) );
			return $item;
		}
		$atts     = (array) $item['atts'];
		$children = array();
		foreach ( $dynamic as $entry ) {
			$children[] = array(
				'tag'      => 'fusion_title',
				'atts'     => array_filter(
					array(
						'size'           => 'p',
						'font_size'      => (string) ( $atts['size'] ?? '' ),
						'text_color'     => (string) ( $atts['textcolor'] ?? '' ),
						'margin_top'     => '0px',
						'margin_bottom'  => '0px',
						'dynamic_params' => (string) $entry['atts']['dynamic_params'],
					)
				),
				'children' => array(),
				'inner'    => '',
				'raw'      => '',
			);
		}
		$item['box']      = array( 'layout' => 'legacy' );
		$item['children'] = $children;
		return $item;
	}

	/**
	 * Splits a text into lines, and those into texts and data.
	 *
	 * @param string $html Content.
	 * @return array<int, array<int, array{text: string, data: array<string, string>, style: array<string, string>}>>
	 */
	private static function lines( string $html ): array {
		$html   = str_replace( array( "\u{200B}", '&#8203;' ), '', $html );
		$tokens = (array) preg_split( '/(\[awb_dd [^\]]*\]|<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		$lines  = array( array() );
		$styles = array( array() );
		foreach ( $tokens as $token ) {
			$token  = (string) $token;
			$is_tag = str_starts_with( $token, '<' );
			$row    = count( $lines ) - 1;
			$style  = end( $styles );
			if ( $is_tag ) {
				$is_break = 1 === preg_match( '/^<(br|\/p|\/div)\b/i', $token );
				$is_open  = 1 === preg_match( '/^<span\b/i', $token );
				$is_close = 1 === preg_match( '/^<\/span/i', $token );
				if ( $is_break && array() !== $lines[ $row ] ) {
					$lines[] = array();
				} elseif ( $is_open ) {
					$styles[] = array_merge( $style, self::style( $token ) );
				} elseif ( $is_close && count( $styles ) > 1 ) {
					array_pop( $styles );
				}
				continue;
			}
			$is_data = str_starts_with( $token, '[awb_dd ' );
			$text    = $is_data ? '' : trim( $token );
			if ( ! $is_data && '' === $text ) {
				continue;
			}
			$lines[ $row ][] = array(
				'text'  => $text,
				'data'  => $is_data ? array_map( 'strval', (array) shortcode_parse_atts( trim( substr( $token, 8 ), ' /]' ) ) ) : array(),
				'style' => $style,
			);
		}
		return array_values( array_filter( $lines ) );
	}

	/**
	 * Color and size from the style of a span.
	 *
	 * @param string $tag Opening tag.
	 * @return array<string, string>
	 */
	private static function style( string $tag ): array {
		$style = array();
		foreach ( array(
			'color'     => 'text_color',
			'font-size' => 'font_size',
		) as $property => $attribute ) {
			if ( 1 === preg_match( '/[";\s]' . $property . '\s*:\s*([^;"]+)/', $tag, $found ) ) {
				$style[ $attribute ] = trim( $found[1] );
			}
		}
		return $style;
	}

	/**
	 * One text or piece of data as a title element without level.
	 *
	 * @param array{text: string, data: array<string, string>, style: array<string, string>} $piece   Piece.
	 * @param array<string, string>                                                          $letters Look of the whole text.
	 * @return array<string, mixed>
	 */
	private static function piece( array $piece, array $letters ): array {
		$atts = $piece['style'] + $letters + array(
			'size'          => 'p',
			'margin_top'    => '0px',
			'margin_bottom' => '0px',
		);
		if ( array() !== $piece['data'] ) {
			$source  = (string) ( $piece['data']['dynamic_data'] ?? '' );
			$setting = array( 'data' => $source );
			foreach ( $piece['data'] as $key => $value ) {
				$is_own = str_starts_with( $key, $source . '__' );
				if ( $is_own ) {
					$setting[ substr( $key, strlen( $source ) + 2 ) ] = $value;
				}
			}
			$atts['dynamic_params'] = base64_encode( (string) wp_json_encode( array( 'element_content' => $setting ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		}
		return array(
			'tag'      => 'fusion_title',
			'atts'     => $atts,
			'children' => array(),
			'inner'    => $piece['text'],
			'raw'      => '',
		);
	}

	/**
	 * Place of a line.
	 *
	 * @param string $align Alignment of the text.
	 */
	private static function justify( string $align ): string {
		return match ( $align ) {
			'center' => 'center',
			'right'  => 'flex-end',
			default  => 'flex-start',
		};
	}
}

<?php
/**
 * Links of an Avada mega menu.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * An Avada menu item can open a mega menu: a library element laid out with
 * columns. Core's navigation only has submenus of links, so the panel's
 * links become the item's submenu (as for Elementor mega menus, D90): linked
 * titles, buttons and linked columns, labelled by their title or text, and
 * linked images and icons, labelled by the first text beside them.
 */
final class AvadaMegaMenu {

	/**
	 * Post meta with Avada's settings of a menu item.
	 */
	private const META = '_menu_item_fusion_megamenu';

	/**
	 * Links per menu item ID (this request).
	 *
	 * @var array<int, array<int, array{label: string, url: string}>>
	 */
	private static array $cache = array();

	/**
	 * Links of the mega menu a menu item opens; empty when it opens none.
	 *
	 * @param int $item_id Menu item ID.
	 * @return array<int, array{label: string, url: string}>
	 */
	public static function links( int $item_id ): array {
		if ( ! isset( self::$cache[ $item_id ] ) ) {
			self::$cache[ $item_id ] = self::read( $item_id );
		}
		return self::$cache[ $item_id ];
	}

	/**
	 * Reads the links of the mega menu element.
	 *
	 * @param int $item_id Menu item ID.
	 * @return array<int, array{label: string, url: string}>
	 */
	private static function read( int $item_id ): array {
		$settings   = get_post_meta( $item_id, self::META, true );
		$element_id = is_array( $settings ) ? (int) ( $settings['select'] ?? 0 ) : 0;
		$element    = $element_id > 0 ? get_post( $element_id ) : null;
		$is_element = $element instanceof \WP_Post && 'fusion_element' === $element->post_type;
		$is_live    = $is_element && 'publish' === $element->post_status;
		if ( ! $is_live ) {
			return array();
		}
		$parser = new ShortcodeParser( \Closure::fromCallable( array( AvadaElements::class, 'is_builder_tag' ) ) );
		$links  = array();
		self::collect( $parser->parse( (string) $element->post_content ), $links );
		return array_values( $links );
	}

	/**
	 * Collects labelled links in document order, one per URL.
	 *
	 * @param array<int, array<string, mixed>>                 $nodes Parsed nodes.
	 * @param array<string, array{label: string, url: string}> $links Links by URL.
	 */
	private static function collect( array $nodes, array &$links ): void {
		foreach ( $nodes as $node ) {
			$tag      = (string) ( $node['tag'] ?? '' );
			$atts     = (array) ( $node['atts'] ?? array() );
			$children = (array) ( $node['children'] ?? array() );
			$url      = self::url( $tag, $atts );
			$label    = '' !== $url ? self::label( $tag, $node, $nodes ) : '';
			$is_new   = '' !== $label && ! isset( $links[ $url ] );
			if ( $is_new ) {
				$links[ $url ] = array(
					'label' => $label,
					'url'   => $url,
				);
			}
			self::collect( $children, $links );
		}
	}

	/**
	 * URL an element links to, or ''.
	 *
	 * @param string                $tag  Shortcode tag.
	 * @param array<string, string> $atts Attributes.
	 */
	private static function url( string $tag, array $atts ): string {
		$is_linked_title = 'fusion_title' === $tag && 'on' === ( $atts['title_link'] ?? '' );
		$url             = match ( true ) {
			$is_linked_title                 => $atts['link_url'] ?? '',
			self::is_column( $tag )          => $atts['link'] ?? '',
			self::is_media( $tag )           => $atts['link'] ?? '',
			'fusion_button' === $tag         => $atts['link'] ?? '',
			default                          => '',
		};
		$url = trim( (string) $url );
		return '#' === $url ? '' : $url;
	}

	/**
	 * Label of a linked element: its own text; for a column the text of its
	 * first title or text element; for an image or icon the first text beside it.
	 *
	 * @param string                           $tag      Shortcode tag.
	 * @param array<string, mixed>             $node     Parsed node.
	 * @param array<int, array<string, mixed>> $siblings Nodes beside it, itself included.
	 */
	private static function label( string $tag, array $node, array $siblings ): string {
		return match ( true ) {
			self::is_column( $tag ) => self::first_text( (array) ( $node['children'] ?? array() ) ),
			self::is_media( $tag )  => self::first_text( $siblings ),
			default                 => self::text( (string) ( $node['inner'] ?? '' ) ),
		};
	}

	/**
	 * Text of the first title or text element among the nodes.
	 *
	 * @param array<int, array<string, mixed>> $nodes Parsed nodes.
	 */
	private static function first_text( array $nodes ): string {
		foreach ( $nodes as $node ) {
			$tag     = (string) ( $node['tag'] ?? '' );
			$is_text = in_array( $tag, array( 'fusion_title', 'fusion_text' ), true );
			$text    = $is_text ? self::text( (string) ( $node['inner'] ?? '' ) ) : '';
			$text    = '' === $text ? self::first_text( (array) ( $node['children'] ?? array() ) ) : $text;
			if ( '' !== $text ) {
				return $text;
			}
		}
		return '';
	}

	/**
	 * Plain text of an element's content.
	 *
	 * @param string $html Inner content.
	 */
	private static function text( string $html ): string {
		$html = (string) preg_replace( '/\[[^\]]*\]/', ' ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Whether a tag is an image or icon (linked, but without text of its own).
	 *
	 * @param string $tag Shortcode tag.
	 */
	private static function is_media( string $tag ): bool {
		return in_array( $tag, array( 'fusion_imageframe', 'fusion_fontawesome' ), true );
	}

	/**
	 * Whether a tag is a column.
	 *
	 * @param string $tag Shortcode tag.
	 */
	private static function is_column( string $tag ): bool {
		return in_array( $tag, array( 'fusion_builder_column', 'fusion_builder_column_inner' ), true );
	}
}

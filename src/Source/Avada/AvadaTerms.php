<?php
/**
 * Post cards that show a term (category, tag, brand): its data put in.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Core's term blocks have no picture, which is what these cards are about.
 * So each chosen term becomes a card with its name, link, picture and number.
 */
final class AvadaTerms {

	/**
	 * Terms of a Post Cards element, in Avada's order.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<int, int> Term IDs.
	 */
	public static function chosen( array $atts ): array {
		$taxonomy = (string) ( $atts['terms_by'] ?? '' );
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$args = array(
			'taxonomy'   => $taxonomy,
			'number'     => max( 0, (int) ( $atts['number_posts'] ?? 0 ) ),
			'offset'     => max( 0, (int) ( $atts['offset'] ?? 0 ) ),
			'hide_empty' => false,
			'orderby'    => (string) ( $atts['orderby_term'] ?? 'name' ),
			'order'      => 'ASC' === strtoupper( (string) ( $atts['order'] ?? 'DESC' ) ) ? 'ASC' : 'DESC',
			'fields'     => 'ids',
		);
		foreach ( array( 'include', 'exclude' ) as $filter ) {
			$ids = array_map( 'intval', (array) preg_split( '/[,|]/', (string) ( $atts[ $filter . '_term_' . $taxonomy ] ?? '' ) ) );
			$ids = array_filter( $ids, static fn( int $id ): bool => $id > 0 && term_exists( $id, $taxonomy ) );
			if ( array() !== $ids ) {
				$args[ $filter ] = array_values( $ids );
			}
		}
		$terms = get_terms( $args );
		return is_array( $terms ) ? array_values( array_map( 'intval', $terms ) ) : array();
	}

	/**
	 * Puts the data of a term into an element of the card.
	 *
	 * @param array<string, mixed> $item Tree item.
	 * @param \WP_Term             $term Term.
	 * @return array<string, mixed>
	 */
	public static function resolve( array $item, \WP_Term $term ): array {
		$atts = (array) $item['atts'];
		$link = get_term_link( $term );
		$link = is_string( $link ) ? $link : '';
		if ( 'fusion_post_card_image' === $item['tag'] ) {
			$has_link      = 'no' !== ( $atts['image_link'] ?? 'yes' );
			$item['tag']   = 'fusion_imageframe';
			$item['inner'] = self::picture( $term, false );
			$atts['link']  = $has_link ? $link : '';
			$atts['alt']   = $term->name;
			$atts['align'] = 'center';
			unset( $atts['dynamic_params'] );
			$item['atts'] = $atts;
			return $item;
		}
		$params = AvadaDynamic::params( $atts );
		$left   = array();
		foreach ( $params as $param => $setting ) {
			$value = self::value( $setting, $term, $link );
			if ( null === $value ) {
				$left[ $param ] = $setting;
				continue;
			}
			if ( '' !== $value ) {
				$value = (string) ( $setting['before'] ?? '' ) . $value . (string) ( $setting['after'] ?? '' );
			}
			if ( 'element_content' === $param ) {
				$item['inner'] = $value;
				$is_name       = 'fusion_title' === $item['tag'] && 'post_title' === ( $setting['data'] ?? '' );
				if ( $is_name ) {
					$atts['title_link'] = 'on';
					$atts['link_url']   = $link;
				}
				continue;
			}
			$atts[ (string) $param ] = $value;
		}
		$is_picture = 'fusion_imageframe' === $item['tag'];
		if ( $is_picture && '' === trim( (string) ( $atts['alt'] ?? '' ) ) ) {
			$atts['alt'] = $term->name;
		}
		$atts['dynamic_params'] = array() === $left ? '' : base64_encode( (string) wp_json_encode( $left ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		$item['atts']           = $atts;
		return $item;
	}

	/**
	 * A value of the term, null when the data is not about it.
	 *
	 * @param array<string, mixed> $setting Dynamic setting.
	 * @param \WP_Term             $term    Term.
	 * @param string               $link    Address of the term.
	 */
	private static function value( array $setting, \WP_Term $term, string $link ): ?string {
		return match ( (string) ( $setting['data'] ?? '' ) ) {
			'post_title'             => esc_html( $term->name ),
			'post_permalink'         => $link,
			'post_excerpt'           => wp_kses_post( $term->description ),
			'post_featured_image'    => self::picture( $term, false ),
			'woo_category_thumbnail' => self::picture( $term, true ),
			'term_count'             => self::count( $setting, $term ),
			default                  => null,
		};
	}

	/**
	 * Number of posts with the term, with the text set for one or several.
	 *
	 * @param array<string, mixed> $setting Dynamic setting.
	 * @param \WP_Term             $term    Term.
	 */
	private static function count( array $setting, \WP_Term $term ): string {
		$count    = $term->count;
		$children = 'yes' === ( $setting['include_child_terms'] ?? 'no' ) ? get_term_children( $term->term_id, $term->taxonomy ) : array();
		foreach ( is_array( $children ) ? $children : array() as $child_id ) {
			$child  = get_term( $child_id, $term->taxonomy );
			$count += $child instanceof \WP_Term ? $child->count : 0;
		}
		$is_hidden = 0 === $count && 'no' === ( $setting['display_zero_terms'] ?? '' );
		if ( $is_hidden ) {
			return '';
		}
		return esc_html( $count . (string) ( $setting[ 1 === $count ? 'singular_text' : 'plural_text' ] ?? '' ) );
	}

	/**
	 * Address of the picture of a term: Avada's featured image of it, or the
	 * thumbnail of a WooCommerce category.
	 *
	 * @param \WP_Term $term          Term.
	 * @param bool     $thumb_is_first The WooCommerce thumbnail goes first.
	 */
	private static function picture( \WP_Term $term, bool $thumb_is_first ): string {
		$thumb    = (string) wp_get_attachment_url( (int) get_term_meta( $term->term_id, 'thumbnail_id', true ) );
		$featured = '';
		// Older Avada versions keep the settings of a term in fusion_taxonomy_options.
		foreach ( array( '_fusion', 'fusion_taxonomy_options' ) as $key ) {
			$settings = get_term_meta( $term->term_id, $key, true );
			$image    = is_array( $settings ) ? ( $settings['featured_image'] ?? null ) : null;
			if ( '' !== $featured || ! is_array( $image ) ) {
				continue;
			}
			$local    = (string) wp_get_attachment_url( (int) ( $image['id'] ?? 0 ) );
			$featured = '' !== $local ? $local : (string) ( $image['url'] ?? '' );
		}
		$pictures = array_values( array_filter( $thumb_is_first ? array( $thumb, $featured ) : array( $featured, $thumb ) ) );
		return $pictures[0] ?? '';
	}
}

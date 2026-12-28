<?php
/**
 * Avada's FAQ element: the FAQ posts it lists.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * The FAQ element shows FAQ posts as an accordion: the title is the question,
 * the content the answer. The posts are read with Avada's own query.
 */
final class AvadaFaq {

	/**
	 * FAQ posts per query.
	 *
	 * @var array<string, array<int, \WP_Post>>
	 */
	private static array $cache = array();

	/**
	 * FAQ posts the element shows, in its order.
	 *
	 * @param array<string, string> $atts Element attributes.
	 * @return array<int, \WP_Post>
	 */
	public static function posts( array $atts ): array {
		if ( ! post_type_exists( 'avada_faq' ) ) {
			return array();
		}
		$args = self::query( $atts );
		$key  = md5( (string) wp_json_encode( $args ) );
		if ( ! isset( self::$cache[ $key ] ) ) {
			$posts               = get_posts( $args );
			self::$cache[ $key ] = array_values( array_filter( $posts, static fn( $post ): bool => $post instanceof \WP_Post ) );
		}
		return self::$cache[ $key ];
	}

	/**
	 * Query of the element, as Avada builds it.
	 *
	 * @param array<string, string> $atts Element attributes.
	 * @return array<string, mixed>
	 */
	private static function query( array $atts ): array {
		$number  = trim( (string) ( $atts['number_posts'] ?? '-1' ) );
		$include = self::slugs( (string) ( $atts['cats_slug'] ?? '' ) );
		$exclude = self::slugs( (string) ( $atts['exclude_cats'] ?? '' ) );
		$args    = array(
			'post_type'        => 'avada_faq',
			'post_status'      => 'publish',
			'posts_per_page'   => '0' === $number ? (int) get_option( 'posts_per_page' ) : (int) $number,
			'has_password'     => false,
			'orderby'          => (string) ( $atts['orderby'] ?? 'date' ),
			'order'            => (string) ( $atts['order'] ?? 'DESC' ),
			'offset'           => (int) ( $atts['offset'] ?? 0 ),
			'suppress_filters' => false,
		);
		$terms   = array();
		if ( array() !== $exclude ) {
			$terms[] = self::terms( $exclude, 'NOT IN' );
		}
		if ( array() !== $include ) {
			$terms[] = self::terms( $include, 'IN' );
		}
		if ( array() !== $terms ) {
			$args['tax_query'] = array( 'relation' => 'AND' ) + $terms; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Avada's query.
		}
		return $args;
	}

	/**
	 * Category slugs of a comma list.
	 *
	 * @param string $text Comma list.
	 * @return array<int, string>
	 */
	private static function slugs( string $text ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $text ) ) ) );
	}

	/**
	 * FAQ category clause.
	 *
	 * @param array<int, string> $slugs    Category slugs.
	 * @param string             $operator IN or NOT IN.
	 * @return array<string, mixed>
	 */
	private static function terms( array $slugs, string $operator ): array {
		return array(
			'taxonomy' => 'faq_category',
			'field'    => 'slug',
			'terms'    => $slugs,
			'operator' => $operator,
		);
	}
}

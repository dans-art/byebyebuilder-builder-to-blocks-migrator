<?php
/**
 * Core template hierarchy fallbacks for block templates.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

defined( 'ABSPATH' ) || exit;

/**
 * Which broader templates WordPress tries after a slug, most specific first.
 */
final class Hierarchy {

	/**
	 * Fallback slugs after $slug (not including it), ending in `index`.
	 *
	 * @param string $slug        Template slug.
	 * @param bool   $static_front Whether the front page shows a static page.
	 * @return array<int, string>
	 */
	public static function fallbacks( string $slug, bool $static_front = true ): array {
		$chain = match ( true ) {
			'index' === $slug                     => array(),
			'front-page' === $slug                => $static_front ? array( 'page', 'singular' ) : array( 'home' ),
			'home' === $slug                      => array(),
			'singular' === $slug                  => array(),
			'page' === $slug                      => array( 'singular' ),
			str_starts_with( $slug, 'page-' )     => array( 'page', 'singular' ),
			'single' === $slug                    => array( 'singular' ),
			str_starts_with( $slug, 'single-' )   => self::single( $slug ),
			'archive' === $slug                   => array(),
			str_starts_with( $slug, 'archive-' )  => array( 'archive' ),
			'category' === $slug                  => array( 'archive' ),
			str_starts_with( $slug, 'category-' ) => array( 'category', 'archive' ),
			'tag' === $slug                       => array( 'archive' ),
			str_starts_with( $slug, 'tag-' )      => array( 'tag', 'archive' ),
			'taxonomy' === $slug                  => array( 'archive' ),
			str_starts_with( $slug, 'taxonomy-' ) => self::taxonomy( $slug ),
			'author' === $slug                    => array( 'archive' ),
			str_starts_with( $slug, 'author-' )   => array( 'author', 'archive' ),
			'date' === $slug                      => array( 'archive' ),
			default                               => array(),
		};
		$chain[] = 'index';
		return $chain;
	}

	/**
	 * Specificity of $broader for $slug: 0 = same slug, higher = broader, null = not covered.
	 *
	 * @param string $slug         Template being built.
	 * @param string $broader      Slug a condition maps to.
	 * @param bool   $static_front Whether the front page shows a static page.
	 */
	public static function distance( string $slug, string $broader, bool $static_front = true ): ?int {
		if ( $slug === $broader ) {
			return 0;
		}
		$index = array_search( $broader, self::fallbacks( $slug, $static_front ), true );
		return false === $index ? null : $index + 1;
	}

	/**
	 * Single posts: single-{type}-{slug} → single-{type} → single → singular.
	 *
	 * @param string $slug Slug.
	 * @return array<int, string>
	 */
	private static function single( string $slug ): array {
		$rest  = substr( $slug, strlen( 'single-' ) );
		$parts = explode( '-', $rest, 2 );
		$type  = $parts[0];
		$chain = array();
		if ( isset( $parts[1] ) ) {
			$chain[] = 'single-' . $type;
		}
		$chain[] = 'single';
		$chain[] = 'singular';
		return $chain;
	}

	/**
	 * Taxonomy terms: taxonomy-{tax}-{term} → taxonomy-{tax} → taxonomy → archive.
	 *
	 * @param string $slug Slug.
	 * @return array<int, string>
	 */
	private static function taxonomy( string $slug ): array {
		$rest  = substr( $slug, strlen( 'taxonomy-' ) );
		$parts = explode( '-', $rest, 2 );
		$chain = array();
		if ( isset( $parts[1] ) ) {
			$chain[] = 'taxonomy-' . $parts[0];
		}
		$chain[] = 'taxonomy';
		$chain[] = 'archive';
		return $chain;
	}
}

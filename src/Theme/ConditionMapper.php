<?php
/**
 * Display condition → template slug (§9 Theme templates table, D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Theme;

use ByeByeBuilder\Types\BuilderTypes;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves the slug of a normalized condition. Specific posts and terms are
 * looked up for their slugs; anything else core cannot express stays null.
 */
final class ConditionMapper {

	/**
	 * Condition with its template slug resolved.
	 *
	 * @param Condition $condition Condition.
	 */
	public static function resolve( Condition $condition ): Condition {
		$slug = $condition->is_site() ? null : self::slug( $condition->scope );
		/**
		 * Filters the template slug for a display condition (D50).
		 *
		 * @param string|null $slug      Template slug, or null when it cannot be expressed.
		 * @param string      $scope     Normalized scope (e.g. singular:page:12).
		 * @param string      $label     Original builder condition.
		 */
		$filtered = apply_filters( 'byebyebuilder_template_slug_for_condition', $slug, $condition->scope, $condition->label );
		$slug     = is_string( $filtered ) && '' !== $filtered ? sanitize_title( $filtered ) : null;
		return $condition->with_slug( $slug );
	}

	/**
	 * Slug for a scope.
	 *
	 * @param string $scope Scope.
	 */
	private static function slug( string $scope ): ?string {
		$parts = explode( ':', $scope );
		$kind  = $parts[0];
		$type  = $parts[1] ?? '';
		$id    = (int) ( $parts[2] ?? 0 );
		return match ( $kind ) {
			'singular'   => self::singular( $type, $id ),
			'front_page' => 'front-page',
			'home'       => 'home',
			'archive'    => self::archive( $type ),
			'tax'        => self::taxonomy( $type, $id ),
			'author'     => self::author( (int) $type ),
			'date'       => 'date',
			'search'     => 'search',
			'404'        => '404',
			default      => null,
		};
	}

	/**
	 * Singular slugs: singular, page, single-{type}, page-{slug}, single-{type}-{slug}.
	 *
	 * @param string $type    Post type ('' = all).
	 * @param int    $post_id Specific post.
	 */
	private static function singular( string $type, int $post_id ): ?string {
		if ( '' === $type ) {
			return 'singular';
		}
		$template = BuilderTypes::template( $type );
		if ( '' !== $template ) {
			// These items become posts (D94) and get this template assigned.
			$post = $post_id > 0 ? get_post( $post_id ) : null;
			return $post instanceof \WP_Post ? 'single-post-' . $post->post_name : $template;
		}
		$base = 'page' === $type ? 'page' : 'single-' . $type;
		if ( 0 === $post_id ) {
			return $base;
		}
		$post      = get_post( $post_id );
		$has_slug  = $post instanceof \WP_Post && '' !== $post->post_name;
		$type_fits = $has_slug && $post->post_type === $type;
		return $type_fits ? $base . '-' . $post->post_name : null;
	}

	/**
	 * Post type archives: archive or archive-{type}; a builder's type becomes a category (D94).
	 *
	 * @param string $type Post type.
	 */
	private static function archive( string $type ): ?string {
		if ( '' === $type ) {
			return 'archive';
		}
		$parent = BuilderTypes::parent_term( $type );
		return $parent > 0 ? self::taxonomy( 'category', $parent ) : 'archive-' . $type;
	}

	/**
	 * Term archive slugs: category[-slug], tag[-slug], taxonomy-{tax}[-slug].
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param int    $term_id  Specific term.
	 */
	private static function taxonomy( string $taxonomy, int $term_id ): ?string {
		$moved = $term_id > 0 ? BuilderTypes::term( $taxonomy, $term_id ) : 0;
		if ( $moved > 0 ) {
			return self::taxonomy( BuilderTypes::taxonomy( $taxonomy ), $moved );
		}
		$base = match ( $taxonomy ) {
			'category' => 'category',
			'post_tag' => 'tag',
			''         => 'taxonomy',
			default    => 'taxonomy-' . $taxonomy,
		};
		if ( 0 === $term_id ) {
			return $base;
		}
		$term = get_term( $term_id, $taxonomy );
		return $term instanceof \WP_Term ? $base . '-' . $term->slug : null;
	}

	/**
	 * Author archive: author or author-{nicename}.
	 *
	 * @param int $user_id Specific author.
	 */
	private static function author( int $user_id ): ?string {
		if ( 0 === $user_id ) {
			return 'author';
		}
		$user = get_userdata( $user_id );
		return false !== $user ? 'author-' . $user->user_nicename : null;
	}
}

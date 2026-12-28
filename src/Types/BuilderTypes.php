<?php
/**
 * Post types of the builders that hold content → regular posts.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Types;

use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Log\Logger;

defined( 'ABSPATH' ) || exit;

/**
 * Avada's Portfolio and FAQ items become posts, Elementor's landing pages
 * become pages: their post types are gone with the builder. Post types of
 * other plugins or of the user are never touched.
 *
 * Items of a type share a parent category (“Portfolio”), which keeps them
 * apart from the blog posts. Their own categories become its children, their
 * skills and tags become tags. Every term the plugin adds is recorded, so a
 * restore takes it out again.
 */
final class BuilderTypes {

	/**
	 * Item object type of created terms.
	 */
	public const OBJECT_TYPE = 'term';

	/**
	 * Post type → new type, parent category, template, taxonomies, and the
	 * template the builder's theme shows single items with when no layout
	 * of the builder is made for them ('' = their own design).
	 */
	private const TYPES = array(
		'avada_portfolio' => array(
			'to'         => 'post',
			'parent'     => 'Portfolio',
			'template'   => 'single-portfolio-item',
			'taxonomies' => array(
				'portfolio_category' => 'category',
				'portfolio_skills'   => 'post_tag',
				'portfolio_tags'     => 'post_tag',
			),
			'plain'      => '',
		),
		'avada_faq'       => array(
			'to'         => 'post',
			'parent'     => 'FAQ',
			'template'   => 'single-faq-item',
			'taxonomies' => array( 'faq_category' => 'category' ),
			'plain'      => 'single',
		),
		'e-landing-page'  => array(
			'to'         => 'page',
			'parent'     => '',
			'template'   => '',
			'taxonomies' => array(),
			'plain'      => '',
		),
	);

	/**
	 * New term ID per source key (parent:{type} or {taxonomy}:{term ID}); null = not read yet.
	 *
	 * @var array<string, int>|null
	 */
	private static ?array $terms = null;

	/**
	 * Post type a builder's post type becomes, '' when it is not a builder's.
	 *
	 * @param string $type Post type.
	 */
	public static function target( string $type ): string {
		return self::TYPES[ $type ]['to'] ?? '';
	}

	/**
	 * Template for single items of a type, '' when there is none.
	 *
	 * @param string $type Post type.
	 */
	public static function template( string $type ): string {
		return self::TYPES[ $type ]['template'] ?? '';
	}

	/**
	 * Single templates of the types the builder's theme shows in its plain
	 * single design, with that design's template slug.
	 *
	 * @return array<string, string> Template slug → plain template slug.
	 */
	public static function plain_templates(): array {
		$plain = array();
		foreach ( self::TYPES as $type => $settings ) {
			$has_items = post_type_exists( $type ) && (int) ( wp_count_posts( $type )->publish ?? 0 ) > 0;
			if ( '' !== $settings['plain'] && $has_items ) {
				$plain[ $settings['template'] ] = $settings['plain'];
			}
		}
		return $plain;
	}

	/**
	 * Taxonomy a builder's taxonomy becomes, '' when it is not a builder's.
	 *
	 * @param string $taxonomy Taxonomy.
	 */
	public static function taxonomy( string $taxonomy ): string {
		foreach ( self::TYPES as $type ) {
			if ( isset( $type['taxonomies'][ $taxonomy ] ) ) {
				return $type['taxonomies'][ $taxonomy ];
			}
		}
		return '';
	}

	/**
	 * Category that holds all items of a type, 0 while there is none.
	 *
	 * @param string $type Post type.
	 */
	public static function parent_term( string $type ): int {
		return self::terms()[ 'parent:' . $type ] ?? 0;
	}

	/**
	 * Parent categories of all converted types; blog queries leave them out.
	 *
	 * @return array<int, int>
	 */
	public static function parent_terms(): array {
		$found = array_map( array( self::class, 'parent_term' ), array_keys( self::TYPES ) );
		return array_values( array_filter( $found ) );
	}

	/**
	 * New term for a term of a builder's taxonomy, 0 when there is none.
	 *
	 * @param string $taxonomy Builder taxonomy.
	 * @param int    $term_id  Term ID.
	 */
	public static function term( string $taxonomy, int $term_id ): int {
		return self::terms()[ $taxonomy . ':' . $term_id ] ?? 0;
	}

	/**
	 * Creates the categories and tags for the posts of a run, so templates
	 * and queries converted before the posts can already use them.
	 *
	 * @param array<int, int> $post_ids Posts of the run.
	 * @param int             $run_id   Convert run.
	 */
	public static function prepare( array $post_ids, int $run_id ): void {
		foreach ( $post_ids as $post_id ) {
			$is_builders = '' !== self::target( (string) get_post_type( $post_id ) );
			if ( $is_builders ) {
				self::terms_for( $post_id, $run_id );
			}
		}
	}

	/**
	 * Terms a post gets with its new type (created when missing).
	 *
	 * @param int $post_id Post.
	 * @param int $run_id  Run.
	 * @return array<string, array<int, int>> Taxonomy → term IDs.
	 */
	public static function terms_for( int $post_id, int $run_id ): array {
		$type       = (string) get_post_type( $post_id );
		$definition = self::TYPES[ $type ] ?? null;
		if ( null === $definition || '' === $definition['parent'] ) {
			return array();
		}
		$parent = self::ensure( 'parent:' . $type, $definition['parent'], 'category', 0, 0, $run_id );
		$terms  = array( 'category' => array( $parent ) );
		foreach ( $definition['taxonomies'] as $from => $to ) {
			foreach ( self::source_terms( $post_id, $from ) as $term ) {
				$is_category    = 'category' === $to;
				$terms[ $to ][] = self::ensure( $from . ':' . $term['id'], $term['name'], $to, $is_category ? $parent : 0, $term['id'], $run_id );
			}
		}
		return array_filter( array_map( static fn( array $ids ): array => array_values( array_filter( $ids ) ), $terms ) );
	}

	/**
	 * Replaces the addresses of posts that change their type, as their old
	 * ones stop working with the builder.
	 *
	 * @param string $text Content with links.
	 */
	public static function update_links( string $text ): string {
		static $links = null;
		if ( null === $links ) {
			$links = array();
			$types = array_filter( array_keys( self::TYPES ), static fn( string $type ): bool => self::parent_term( $type ) > 0 );
			$posts = array() === $types ? array() : get_posts(
				array(
					'post_type'   => $types,
					'post_status' => 'publish',
					'numberposts' => -1,
				)
			);
			foreach ( $posts as $post ) {
				$links[ (string) get_permalink( $post ) ] = self::new_permalink( $post );
			}
			// Longest first: one address can be the start of another.
			uksort( $links, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
		}
		return array() === $links ? $text : str_replace( array_keys( $links ), array_values( $links ), $text );
	}

	/**
	 * Address of a post after its type changed.
	 *
	 * @param \WP_Post $post Post of a builder type.
	 */
	public static function new_permalink( \WP_Post $post ): string {
		$moved            = clone $post;
		$moved->post_type = self::target( $post->post_type );
		$moved->filter    = 'raw';
		return 'page' === $moved->post_type ? home_url( '/' . $post->post_name . '/' ) : (string) get_permalink( $moved );
	}

	/**
	 * Deletes terms a run created, unless other posts use them by now.
	 *
	 * @param array<int, array<string, mixed>> $items Term items of the run.
	 * @return array{removed: int, kept: array<int, string>}
	 */
	public static function restore( array $items ): array {
		$removed = 0;
		$kept    = array();
		// Children before their parent.
		usort( $items, static fn( array $a, array $b ): int => (int) $b['id'] <=> (int) $a['id'] );
		foreach ( $items as $item ) {
			$term_id  = (int) $item['target_id'];
			$taxonomy = (string) ( $item['report']['taxonomy'] ?? '' );
			$term     = get_term( $term_id, $taxonomy );
			$is_ours  = ! empty( $item['report']['created'] ) && $term instanceof \WP_Term;
			if ( $is_ours ) {
				$has_posts    = self::is_used( $term_id, $taxonomy );
				$has_children = array() !== (array) get_term_children( $term_id, $taxonomy );
				if ( $has_posts || $has_children ) {
					$kept[ $term_id ] = sprintf( '%s “%s” is still used', $taxonomy, $term->name );
				} else {
					wp_delete_term( $term_id, $taxonomy );
					++$removed;
				}
			}
			Items::update( (int) $item['id'], array( 'status' => 'restored' ) );
		}
		self::$terms = null;
		return array(
			'removed' => $removed,
			'kept'    => $kept,
		);
	}

	/**
	 * Whether posts outside the trash have a term.
	 *
	 * @param int    $term_id  Term.
	 * @param string $taxonomy Taxonomy.
	 */
	private static function is_used( int $term_id, string $taxonomy ): bool {
		$post_ids = (array) get_objects_in_term( $term_id, $taxonomy );
		return array() !== array_filter( $post_ids, static fn( mixed $post_id ): bool => 'trash' !== get_post_status( (int) $post_id ) );
	}

	/**
	 * A category or tag for a source term: recorded before, existing, or new.
	 *
	 * @param string $key       Source key.
	 * @param string $name      Term name.
	 * @param string $taxonomy  Target taxonomy.
	 * @param int    $parent_id Parent category.
	 * @param int    $source_id Source term ID.
	 * @param int    $run_id    Run.
	 */
	private static function ensure( string $key, string $name, string $taxonomy, int $parent_id, int $source_id, int $run_id ): int {
		$known = self::terms()[ $key ] ?? 0;
		if ( $known > 0 ) {
			return $known;
		}
		$existing = term_exists( $name, $taxonomy, 'category' === $taxonomy ? $parent_id : null );
		$is_new   = ! is_array( $existing );
		$result   = $is_new ? wp_insert_term( $name, $taxonomy, array( 'parent' => $parent_id ) ) : $existing;
		if ( is_wp_error( $result ) ) {
			Logger::warning( 'term.create', array( 'details' => array( 'error' => $result->get_error_message() ) ) );
			return 0;
		}
		$term_id = (int) $result['term_id'];
		Items::add(
			$run_id,
			self::OBJECT_TYPE,
			$source_id,
			'converted',
			array(
				'key'      => $key,
				'taxonomy' => $taxonomy,
				'created'  => $is_new,
			),
			array( 'target_id' => $term_id )
		);
		self::$terms[ $key ] = $term_id;
		return $term_id;
	}

	/**
	 * Recorded terms.
	 *
	 * @return array<string, int>
	 */
	private static function terms(): array {
		if ( null !== self::$terms ) {
			return self::$terms;
		}
		self::$terms = array();
		$items       = Items::query(
			array(
				'object_type' => self::OBJECT_TYPE,
				'statuses'    => array( 'converted' ),
			)
		);
		foreach ( $items as $item ) {
			$term_id  = (int) $item['target_id'];
			$is_alive = get_term( $term_id, (string) ( $item['report']['taxonomy'] ?? '' ) ) instanceof \WP_Term;
			if ( $is_alive ) {
				self::$terms[ (string) ( $item['report']['key'] ?? '' ) ] = $term_id;
			}
		}
		return self::$terms;
	}

	/**
	 * Terms of a post in a builder taxonomy (also when it is not registered).
	 *
	 * @param int    $post_id  Post.
	 * @param string $taxonomy Taxonomy.
	 * @return array<int, array{id: int, name: string}>
	 */
	private static function source_terms( int $post_id, string $taxonomy ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The taxonomy may be unregistered.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id JOIN {$wpdb->term_relationships} r ON r.term_taxonomy_id = tt.term_taxonomy_id WHERE r.object_id = %d AND tt.taxonomy = %s ORDER BY t.name",
				$post_id,
				$taxonomy
			)
		);
		return array_map(
			static fn( object $row ): array => array(
				'id'   => (int) $row->term_id,
				'name' => html_entity_decode( (string) $row->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
			),
			(array) $rows
		);
	}
}

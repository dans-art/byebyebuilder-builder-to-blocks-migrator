<?php
/**
 * Saved templates and global elements → wp_block patterns (D8, §9 Global templates first).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Patterns;

use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Theme\Menus;
use ByeByeBuilder\Scan\GlobalItems;
use ByeByeBuilder\Source\SourceAdapter;
use ByeByeBuilder\Write\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * Referenced templates become synced patterns (so `core/block` refs keep them
 * shared), unreferenced ones unsynced patterns, popups unsynced in "Popups".
 * The source → pattern map lives in byebyebuilder_items (object_type
 * source_template, target_id = wp_block ID).
 */
final class PatternConverter {

	/**
	 * User-facing template categories per builder taxonomy.
	 */
	private const CATEGORY_TAXONOMIES = array( 'elementor_library_category', 'template_category' );

	/**
	 * Creates the converter.
	 *
	 * @param SourceAdapter $adapter      Adapter.
	 * @param int           $run_id       Run.
	 * @param string        $target_theme Target theme.
	 * @param bool          $migrate_css  Migrate custom CSS.
	 */
	public function __construct(
		private readonly SourceAdapter $adapter,
		private readonly int $run_id,
		private readonly string $target_theme = '',
		private readonly bool $migrate_css = true,
	) {}

	/**
	 * Source template ID → wp_block ID for templates converted earlier (and still present).
	 *
	 * @return array<int, int>
	 */
	public static function existing_map(): array {
		$map = array();
		foreach ( Items::query(
			array(
				'object_type' => 'source_template',
				'statuses'    => array( 'converted' ),
				'limit'       => 10000,
			)
		) as $item ) {
			$pattern    = get_post( (int) $item['target_id'] );
			$is_present = $pattern instanceof \WP_Post && 'wp_block' === $pattern->post_type && 'trash' !== $pattern->post_status;
			$source_id  = (int) $item['object_id'];
			if ( $is_present && ! isset( $map[ $source_id ] ) ) {
				$map[ $source_id ] = (int) $item['target_id'];
			}
		}
		return $map;
	}

	/**
	 * Converts every pattern-type template not converted yet.
	 *
	 * @param array<int, int>|null $references Template ID → reference count (null: computed).
	 * @return array{map: array<int, int>, created: int, failed: int}
	 */
	public function convert_all( ?array $references = null ): array {
		$references = $references ?? $this->references();
		$map        = self::existing_map();
		$created    = 0;
		$failed     = 0;
		foreach ( $this->candidates( $references ) as [ $post, $synced, $popup ] ) {
			if ( isset( $map[ $post->ID ] ) ) {
				continue;
			}
			try {
				$map[ $post->ID ] = $this->convert_one( $post, $synced, $popup, $map );
				++$created;
			} catch ( \Throwable $error ) {
				++$failed;
				Items::add( $this->run_id, 'source_template', $post->ID, 'failed', array(), array( 'error' => $error->getMessage() ) );
				Logger::error(
					'pattern.create',
					$error,
					array(
						'run_id'      => $this->run_id,
						'object_type' => 'source_template',
						'object_id'   => $post->ID,
					)
				);
			}
		}
		return array(
			'map'     => $map,
			'created' => $created,
			'failed'  => $failed,
		);
	}

	/**
	 * Templates that become patterns, referenced (synced) ones first.
	 *
	 * @param array<int, int> $references Template ID → reference count.
	 * @return array<int, array{0: \WP_Post, 1: bool, 2: bool}>
	 */
	private function candidates( array $references ): array {
		$posts = get_posts(
			array(
				'post_type'   => $this->adapter->template_post_types(),
				'post_status' => array( 'publish', 'draft', 'private' ),
				'numberposts' => -1,
				'orderby'     => 'ID',
				'order'       => 'ASC',
			)
		);
		$out   = array();
		foreach ( $posts as $post ) {
			$count       = (int) ( $references[ $post->ID ] ?? 0 );
			$description = GlobalItems::describe( $post, $count );
			$becomes     = (string) $description['becomes'];
			$is_pattern  = str_contains( $becomes, 'pattern' ) && ! str_starts_with( $becomes, 'not ' );
			$has_layout  = null !== $this->adapter->detect( $post );
			if ( ! $is_pattern || ! $has_layout ) {
				continue;
			}
			$out[] = array( $post, 'synced pattern' === $becomes, str_contains( $becomes, 'Popups' ) );
		}
		usort( $out, static fn( array $a, array $b ): int => (int) $b[1] <=> (int) $a[1] );
		return $out;
	}

	/**
	 * Converts one template into a wp_block.
	 *
	 * @param \WP_Post        $post   Template.
	 * @param bool            $synced Synced pattern.
	 * @param bool            $popup  Popup (Popups category).
	 * @param array<int, int> $map    Patterns so far (nested globals).
	 * @throws \RuntimeException When conversion or insert fails.
	 */
	private function convert_one( \WP_Post $post, bool $synced, bool $popup, array $map ): int {
		$converter = Converter::create( $this->adapter, $this->target_theme, $this->migrate_css, $map, null, new Menus( $this->run_id, $this->run_id > 0 ) );
		$result    = $converter->convert( $this->adapter->parse( $post ), $post );
		if ( ! $result->is_valid() ) {
			throw new \RuntimeException( 'Round-trip check failed: ' . esc_html( implode( '; ', array_slice( $result->errors, 0, 3 ) ) ) );
		}
		$meta = $synced ? array() : array( 'wp_pattern_sync_status' => 'unsynced' );
		$id   = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ),
					'post_content' => $result->markup,
					'meta_input'   => $meta,
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( esc_html( $id->get_error_message() ) );
		}
		$categories = $this->categories( $post, $popup );
		if ( array() !== $categories ) {
			wp_set_object_terms( $id, $categories, 'wp_pattern_category' );
		}
		$report             = $result->report();
		$report['synced']   = $synced;
		$report['category'] = $categories;
		$item_id            = Items::add(
			$this->run_id,
			'source_template',
			$post->ID,
			'converted',
			$report,
			array(
				'target_id'    => $id,
				'written_hash' => Writer::hash( (string) get_post_field( 'post_content', $id, 'raw' ) ),
			)
		);
		Logger::change(
			'pattern.create',
			array(
				'run_id'      => $this->run_id,
				'item_id'     => $item_id,
				'object_type' => 'pattern',
				'object_id'   => $id,
				'details'     => array(
					'source' => $post->ID,
					'synced' => $synced,
				),
			)
		);
		return $id;
	}

	/**
	 * Pattern category names from the template's own categories (+ Popups).
	 *
	 * @param \WP_Post $post  Template.
	 * @param bool     $popup Popup.
	 * @return array<int, string>
	 */
	private function categories( \WP_Post $post, bool $popup ): array {
		$names = $popup ? array( __( 'Popups', 'byebyebuilder' ) ) : array();
		foreach ( self::CATEGORY_TAXONOMIES as $taxonomy ) {
			if ( ! taxonomy_exists( $taxonomy ) ) {
				continue;
			}
			$terms = wp_get_post_terms( $post->ID, $taxonomy, array( 'fields' => 'names' ) );
			if ( is_array( $terms ) ) {
				$names = array_merge( $names, array_map( 'strval', $terms ) );
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Template ID → number of global references in builder content.
	 *
	 * @return array<int, int>
	 */
	public function references(): array {
		$post_types = array_merge( get_post_types( array( 'public' => true ) ), $this->adapter->template_post_types() );
		$ids        = get_posts(
			array(
				'post_type'   => $post_types,
				'post_status' => array( 'publish', 'draft', 'private', 'future', 'pending' ),
				'numberposts' => -1,
				'fields'      => 'ids',
			)
		);
		$counts     = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post instanceof \WP_Post || null === $this->adapter->detect( $post ) ) {
				continue;
			}
			try {
				$document = $this->adapter->parse( $post );
			} catch ( \Throwable $error ) {
				continue;
			}
			$document->walk(
				static function ( Node $node ) use ( &$counts ): void {
					$ref = (int) ( $node->props['ref'] ?? 0 );
					if ( 'global' === $node->type && $ref > 0 ) {
						$counts[ $ref ] = ( $counts[ $ref ] ?? 0 ) + 1;
					}
				}
			);
		}
		return $counts;
	}
}

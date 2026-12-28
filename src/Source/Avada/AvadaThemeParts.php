<?php
/**
 * Avada Layouts and Layout Sections as theme parts.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

use ByeByeBuilder\Theme\Condition;
use ByeByeBuilder\Theme\ConditionMapper;
use ByeByeBuilder\Theme\ThemePart;

defined( 'ABSPATH' ) || exit;

/**
 * The global layout (option `fusion_tb_layout_default`) applies everywhere;
 * each `fusion_tb_layout` post assigns sections (`template_terms`) to its
 * conditions. A section used by several layouts gets all their conditions.
 */
final class AvadaThemeParts {

	/**
	 * Layout section slot → role.
	 */
	private const ROLES = array(
		'header'         => ThemePart::HEADER,
		'footer'         => ThemePart::FOOTER,
		'page_title_bar' => ThemePart::TITLE_BAR,
		'content'        => ThemePart::BODY,
	);

	/**
	 * Collects the parts.
	 *
	 * @return array<int, ThemePart>
	 */
	public static function collect(): array {
		$posts   = self::layouts();
		$count   = count( $posts );
		$layouts = array( self::decode( (string) get_option( 'fusion_tb_layout_default', '' ) ) + array( 'priority' => 0 ) );
		foreach ( $posts as $index => $layout ) {
			$layout['conditions'] = self::reachable( (array) ( $layout['conditions'] ?? array() ), array_slice( $posts, 0, $index ) );

			$layouts[] = $layout + array( 'priority' => $count - $index );
		}
		$sections = array();
		foreach ( $layouts as $position => $layout ) {
			$conditions = 0 === $position ? array( new Condition( true, 'site', 'global layout' ) ) : self::conditions( (array) ( $layout['conditions'] ?? array() ) );
			if ( array() === $conditions ) {
				continue;
			}
			foreach ( (array) ( $layout['template_terms'] ?? array() ) as $slot => $section_id ) {
				$section_id = (int) $section_id;
				$role       = self::ROLES[ $slot ] ?? null;
				$section    = $section_id > 0 ? get_post( $section_id ) : null;
				$is_usable  = null !== $role && $section instanceof \WP_Post && 'publish' === $section->post_status;
				if ( ! $is_usable ) {
					continue;
				}
				$known                   = $sections[ $section_id ] ?? array(
					'post'       => $section,
					'role'       => $role,
					'conditions' => array(),
					'priority'   => 0,
				);
				$known['conditions']     = array_merge( $known['conditions'], $conditions );
				$known['priority']       = max( $known['priority'], (int) $layout['priority'] );
				$sections[ $section_id ] = $known;
			}
		}
		$parts = array();
		foreach ( $sections as $section_id => $section ) {
			$parts[] = new ThemePart( $section_id, 'avada', $section['role'], html_entity_decode( get_the_title( $section['post'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $section['conditions'], $section['priority'] );
		}
		return $parts;
	}

	/**
	 * All layouts, the one that wins first. Avada goes through them from the
	 * newest to the oldest, or in the order set by the user, and uses the
	 * last one that fits.
	 *
	 * @return array<int, array<string, mixed>> Decoded layouts.
	 */
	private static function layouts(): array {
		$posts    = array();
		$settings = (array) get_option( 'fusion_builder_settings', array() );
		$order    = array_filter( array_map( 'intval', explode( ',', (string) ( $settings['awb_layout_order'] ?? '' ) ) ) );
		foreach ( get_posts(
			array(
				'post_type'      => 'fusion_tb_layout',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		) as $post ) {
			$posts[ $post->ID ] = $post;
		}
		$ordered = array_intersect_key( array_flip( $order ), $posts );
		$posts   = array_replace( $ordered, $posts );
		return array_map( static fn( \WP_Post $post ): array => self::with_children_listed( self::decode( $post->post_content ) ), array_reverse( array_values( $posts ) ) );
	}

	/**
	 * A layout whose "children of" conditions name the pages below today.
	 *
	 * @param array<string, mixed> $layout Decoded layout.
	 * @return array<string, mixed>
	 */
	private static function with_children_listed( array $layout ): array {
		$listed = array();
		foreach ( (array) ( $layout['conditions'] ?? array() ) as $key => $condition ) {
			foreach ( self::without_children_of( (string) $key, is_array( $condition ) ? $condition : array() ) as $listed_key => $listed_condition ) {
				// The same page twice: leaving it out wins, whatever the order.
				$is_new      = ! isset( $listed[ $listed_key ] );
				$is_excluded = 'exclude' === ( $listed_condition['mode'] ?? 'include' );
				if ( $is_new || $is_excluded ) {
					$listed[ $listed_key ] = $listed_condition;
				}
			}
		}
		$layout['conditions'] = $listed;
		return $layout;
	}

	/**
	 * Conditions of a layout without the single posts another layout, which
	 * wins, already covers with "all posts of this type".
	 *
	 * @param array<string, mixed>             $conditions Conditions.
	 * @param array<int, array<string, mixed>> $winners    Layouts that win against this one.
	 * @return array<string, mixed>
	 */
	private static function reachable( array $conditions, array $winners ): array {
		$covered = array();
		foreach ( $winners as $winner ) {
			$others      = (array) ( $winner['conditions'] ?? array() );
			$has_exclude = array() !== array_filter( $others, static fn( $other ): bool => 'exclude' === ( $other['mode'] ?? 'include' ) );
			if ( ! $has_exclude ) {
				$covered = array_merge( $covered, array_map( 'strval', array_keys( $others ) ) );
			}
		}
		return array_filter(
			$conditions,
			static function ( $key ) use ( $covered ): bool {
				$is_single = (bool) preg_match( '/^specific_([^|]+)\|/', (string) $key, $found );
				return ! $is_single || ! in_array( 'singular_' . $found[1], $covered, true );
			},
			ARRAY_FILTER_USE_KEY
		);
	}

	/**
	 * Section a single post gets for a slot, 0 for none.
	 *
	 * @param \WP_Post $post Post.
	 * @param string   $slot Slot, e.g. page_title_bar.
	 */
	public static function section_for( \WP_Post $post, string $slot ): int {
		$is_front = 'page' === get_option( 'show_on_front' ) && (int) get_option( 'page_on_front' ) === $post->ID;
		$fitting  = array( 'singular_' . $post->post_type, 'specific_' . $post->post_type . '|' . $post->ID, $is_front ? 'front_page' : '' );
		$default  = self::decode( (string) get_option( 'fusion_tb_layout_default', '' ) );
		$global   = (int) ( $default['template_terms'][ $slot ] ?? 0 );
		foreach ( self::layouts() as $layout ) {
			$modes = array();
			foreach ( (array) ( $layout['conditions'] ?? array() ) as $key => $condition ) {
				if ( in_array( (string) $key, $fitting, true ) ) {
					$modes[] = (string) ( $condition['mode'] ?? 'include' );
				}
			}
			$fits = array() !== $modes && ! in_array( 'exclude', $modes, true );
			if ( $fits ) {
				$own = (int) ( $layout['template_terms'][ $slot ] ?? 0 );
				return $own > 0 ? $own : $global;
			}
		}
		return $global;
	}

	/**
	 * Whether a section is only used as a header, footer or page title bar:
	 * Avada shows those outside the post content, where its paragraph margin
	 * (.post-content p) does not apply.
	 *
	 * @param int $section_id Section ID.
	 */
	public static function is_outside_content( int $section_id ): bool {
		static $cache = array();
		if ( isset( $cache[ $section_id ] ) ) {
			return $cache[ $section_id ];
		}
		$default = self::decode( (string) get_option( 'fusion_tb_layout_default', '' ) );
		$slots   = array();
		foreach ( array_merge( array( $default ), self::layouts() ) as $layout ) {
			foreach ( (array) ( $layout['template_terms'] ?? array() ) as $slot => $section ) {
				if ( (int) $section === $section_id ) {
					$slots[] = (string) $slot;
				}
			}
		}
		$outside              = array( 'header', 'footer', 'page_title_bar' );
		$is_outside           = array() !== $slots && array() === array_diff( $slots, $outside );
		$cache[ $section_id ] = $is_outside;
		return $is_outside;
	}

	/**
	 * The one post type a section is used for, '' when it serves several or none.
	 *
	 * @param int $section_id Section ID.
	 */
	public static function post_type_of( int $section_id ): string {
		static $cache = array();
		if ( isset( $cache[ $section_id ] ) ) {
			return $cache[ $section_id ];
		}
		$types = array();
		foreach ( self::layouts() as $data ) {
			$sections = array_map( 'intval', (array) ( $data['template_terms'] ?? array() ) );
			if ( ! in_array( $section_id, $sections, true ) ) {
				continue;
			}
			foreach ( (array) ( $data['conditions'] ?? array() ) as $key => $condition ) {
				$value   = (string) ( $condition['singular'] ?? $key );
				$name    = (string) preg_replace( '/^(singular|specific)_|\|.*$/', '', $value );
				$types[] = post_type_exists( $name ) ? $name : '';
			}
		}
		$types                = array_unique( $types );
		$cache[ $section_id ] = 1 === count( $types ) ? (string) reset( $types ) : '';
		return $cache[ $section_id ];
	}

	/**
	 * Whether a layout shows all items of a post type in an own content section.
	 *
	 * @param string $post_type Post type.
	 */
	public static function has_content_section( string $post_type ): bool {
		static $cache = null;
		if ( null === $cache ) {
			$cache = array();
			foreach ( self::layouts() as $data ) {
				$has_content = (int) ( $data['template_terms']['content'] ?? 0 ) > 0;
				foreach ( $has_content ? (array) ( $data['conditions'] ?? array() ) : array() as $key => $condition ) {
					$value    = (string) ( $condition['singular'] ?? $key );
					$is_whole = str_starts_with( $value, 'singular_' ) && 'exclude' !== ( $condition['mode'] ?? 'include' );
					if ( $is_whole ) {
						$cache[ substr( $value, strlen( 'singular_' ) ) ] = true;
					}
				}
			}
		}
		return isset( $cache[ $post_type ] );
	}

	/**
	 * Decodes a layout's JSON (stored slashed).
	 *
	 * @param string $json Raw JSON.
	 * @return array<string, mixed>
	 */
	private static function decode( string $json ): array {
		$data = json_decode( wp_unslash( $json ), true );
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Conditions of a layout.
	 *
	 * @param array<string, mixed> $raw Layout conditions.
	 * @return array<int, Condition>
	 */
	private static function conditions( array $raw ): array {
		$out = array();
		foreach ( $raw as $key => $condition ) {
			$out[] = self::condition( (string) $key, is_array( $condition ) ? $condition : array() );
		}
		return $out;
	}

	/**
	 * "Children of a page" has no template in WordPress: it becomes the pages
	 * below it today (Avada counts all descendants), each as a specific page.
	 * Other conditions stay as they are.
	 *
	 * @param string               $key       Condition key (e.g. children_of_page|1004).
	 * @param array<string, mixed> $condition Condition data.
	 * @return array<string, array<string, mixed>>
	 */
	private static function without_children_of( string $key, array $condition ): array {
		$value       = (string) ( $condition['singular'] ?? $key );
		$is_children = 'singular' === ( $condition['type'] ?? '' ) && 1 === preg_match( '/^children_of_([a-z0-9_-]+)\|(\d+)$/', $value, $found );
		if ( ! $is_children || ! is_post_type_hierarchical( $found[1] ) ) {
			return array( $key => $condition );
		}
		$expanded = array();
		$pages    = get_pages(
			array(
				'post_type'   => $found[1],
				'child_of'    => (int) $found[2],
				'post_status' => 'publish',
			)
		);
		foreach ( is_array( $pages ) ? $pages : array() as $page ) {
			$specific              = 'specific_' . $found[1] . '|' . $page->ID;
			$expanded[ $specific ] = array(
				'singular' => $specific,
				'label'    => (string) ( $condition['label'] ?? $key ) . ': ' . $page->post_title,
			) + $condition;
		}
		return array() !== $expanded ? $expanded : array( $key => $condition );
	}

	/**
	 * Parses one condition.
	 *
	 * @param string               $key       Condition key (e.g. specific_page|819).
	 * @param array<string, mixed> $condition Condition data.
	 */
	public static function condition( string $key, array $condition ): Condition {
		$include = 'exclude' !== ( $condition['mode'] ?? 'include' );
		$type    = (string) ( $condition['type'] ?? '' );
		$value   = (string) ( $condition[ 'singular' === $type ? 'singular' : 'archives' ] ?? $key );
		$scope   = 'singular' === $type ? self::singular( $value ) : self::archive( $value );
		$label   = (string) ( $condition['label'] ?? $key );
		return ConditionMapper::resolve( new Condition( $include, $scope, $label . ' (' . $key . ')' ) );
	}

	/**
	 * Singular scopes.
	 *
	 * @param string $value Value, e.g. front_page, singular_post, specific_page|12.
	 */
	private static function singular( string $value ): string {
		[ $name, $id ] = array_pad( explode( '|', $value, 2 ), 2, '' );
		$id            = (int) $id;
		$specific_type = str_starts_with( $name, 'specific_' ) ? substr( $name, strlen( 'specific_' ) ) : '';
		$all_type      = str_starts_with( $name, 'singular_' ) ? substr( $name, strlen( 'singular_' ) ) : '';
		$is_specific   = '' !== $specific_type && $id > 0 && post_type_exists( $specific_type );
		$is_all        = '' !== $all_type && post_type_exists( $all_type );
		return match ( true ) {
			'front_page' === $name => 'front_page',
			'not_found' === $name  => '404',
			$is_specific           => 'singular:' . $specific_type . ':' . $id,
			$is_all                => 'singular:' . $all_type,
			default                => Condition::UNSUPPORTED,
		};
	}

	/**
	 * Archive scopes.
	 *
	 * @param string $value Value, e.g. all_archives, search_results, category|12.
	 */
	private static function archive( string $value ): string {
		[ $name, $id ] = array_pad( explode( '|', $value, 2 ), 2, '' );
		$id            = (int) $id;
		$archive_type  = str_starts_with( $name, 'archive_of_' ) ? substr( $name, strlen( 'archive_of_' ) ) : '';
		$is_type       = '' !== $archive_type && post_type_exists( $archive_type );
		$is_author     = str_starts_with( $name, 'author_archive' ) && $id > 0;
		$is_taxonomy   = taxonomy_exists( $name );
		return match ( true ) {
			'all_archives' === $name   => 'archive',
			$is_author                 => 'author:' . $id,
			'author_archive' === $name => 'author',
			'date_archive' === $name   => 'date',
			'search_results' === $name => 'search',
			$is_type                   => 'archive:' . $archive_type,
			$is_taxonomy               => 'tax:' . $name . ( $id > 0 ? ':' . $id : '' ),
			default                    => Condition::UNSUPPORTED,
		};
	}
}

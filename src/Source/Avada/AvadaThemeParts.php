<?php
/**
 * Avada Layouts and Layout Sections as theme parts (D50).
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
		$layouts = array( self::decode( (string) get_option( 'fusion_tb_layout_default', '' ) ) + array( 'priority' => 0 ) );
		$posts   = get_posts(
			array(
				'post_type'      => 'fusion_tb_layout',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => array(
					'menu_order' => 'ASC',
					'ID'         => 'ASC',
				),
			)
		);
		$count   = count( $posts );
		foreach ( $posts as $index => $post ) {
			$layouts[] = self::decode( $post->post_content ) + array( 'priority' => $count - $index );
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

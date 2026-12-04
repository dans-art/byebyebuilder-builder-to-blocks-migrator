<?php
/**
 * Elementor Pro Theme Builder templates as theme parts (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

use ByeByeBuilder\Theme\Condition;
use ByeByeBuilder\Theme\ConditionMapper;
use ByeByeBuilder\Theme\ThemePart;

defined( 'ABSPATH' ) || exit;

/**
 * Reads published `elementor_library` posts of the theme types and their
 * `_elementor_conditions` (e.g. include/singular/page/12).
 */
final class ElementorThemeParts {

	/**
	 * Template type → role.
	 */
	private const ROLES = array(
		'header'         => ThemePart::HEADER,
		'footer'         => ThemePart::FOOTER,
		'single'         => ThemePart::BODY,
		'single-post'    => ThemePart::BODY,
		'single-page'    => ThemePart::BODY,
		'archive'        => ThemePart::BODY,
		'search-results' => ThemePart::BODY,
		'error-404'      => ThemePart::BODY,
	);

	/**
	 * Conditions under singular/ that core cannot express.
	 */
	private const UNSUPPORTED_SINGULAR = array( 'in_category', 'in_category_children', 'in_post_tag', 'by_author', 'child_of', 'any_child_of' );

	/**
	 * Collects the parts.
	 *
	 * @return array<int, ThemePart>
	 */
	public static function collect(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'orderby'        => 'ID',
				'order'          => 'ASC',
				'meta_key'       => '_elementor_template_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Few library posts.
				'meta_value'     => array_keys( self::ROLES ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Few library posts.
			)
		);
		$parts = array();
		foreach ( $posts as $post ) {
			$type       = (string) get_post_meta( $post->ID, '_elementor_template_type', true );
			$raw        = get_post_meta( $post->ID, '_elementor_conditions', true );
			$conditions = array_map( array( self::class, 'condition' ), is_array( $raw ) ? array_map( 'strval', $raw ) : array() );
			if ( array() === $conditions ) {
				continue;
			}
			$parts[] = new ThemePart( $post->ID, 'elementor', self::ROLES[ $type ], html_entity_decode( get_the_title( $post ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ), $conditions, $post->ID );
		}
		return $parts;
	}

	/**
	 * Parses one condition string.
	 *
	 * @param string $raw e.g. include/singular/page/12.
	 */
	public static function condition( string $raw ): Condition {
		$segments = explode( '/', $raw );
		$include  = 'exclude' !== ( $segments[0] ?? 'include' );
		$group    = $segments[1] ?? '';
		$name     = $segments[2] ?? '';
		$id       = (int) ( $segments[3] ?? 0 );
		$scope    = match ( $group ) {
			'general'  => 'site',
			'singular' => self::singular( $name, $id ),
			'archive'  => self::archive( $name, $id ),
			default    => Condition::UNSUPPORTED,
		};
		return ConditionMapper::resolve( new Condition( $include, $scope, $raw ) );
	}

	/**
	 * Singular scopes.
	 *
	 * @param string $name Sub-condition.
	 * @param int    $id   Object ID.
	 */
	private static function singular( string $name, int $id ): string {
		if ( in_array( $name, self::UNSUPPORTED_SINGULAR, true ) ) {
			return Condition::UNSUPPORTED;
		}
		$scope = match ( $name ) {
			''             => 'singular',
			'front_page'   => 'front_page',
			'not_found404' => '404',
			default        => post_type_exists( $name ) ? 'singular:' . $name : Condition::UNSUPPORTED,
		};
		$is_specific = $id > 0 && str_starts_with( $scope, 'singular:' );
		return $is_specific ? $scope . ':' . $id : $scope;
	}

	/**
	 * Archive scopes.
	 *
	 * @param string $name Sub-condition.
	 * @param int    $id   Object ID.
	 */
	private static function archive( string $name, int $id ): string {
		$type = str_ends_with( $name, '_archive' ) ? substr( $name, 0, -strlen( '_archive' ) ) : '';
		if ( '' === $name ) {
			return 'archive';
		}
		if ( 'post' === $type ) {
			return 'home';
		}
		if ( '' !== $type && post_type_exists( $type ) ) {
			return 'archive:' . $type;
		}
		$scope = match ( true ) {
			'author' === $name          => $id > 0 ? 'author:' . $id : 'author',
			'date' === $name            => 'date',
			'search' === $name          => 'search',
			taxonomy_exists( $name )    => 'tax:' . $name . ( $id > 0 ? ':' . $id : '' ),
			default                     => Condition::UNSUPPORTED,
		};
		return $scope;
	}
}

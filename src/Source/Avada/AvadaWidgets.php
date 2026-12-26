<?php
/**
 * WordPress and Avada widgets inside Avada content → core blocks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Normalizes a [fusion_widget] to the core block that shows the same list.
 * Attributes are named {widget class in lower case}__{setting}.
 */
final class AvadaWidgets {

	/**
	 * Widget titles when none is set (as WordPress shows them).
	 *
	 * @return array<string, string>
	 */
	private static function titles(): array {
		return array(
			'WP_Widget_Recent_Posts'    => __( 'Recent Posts' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own title.
			'WP_Widget_Recent_Comments' => __( 'Recent Comments' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own title.
			'WP_Widget_Categories'      => __( 'Categories' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own title.
			'WP_Widget_Archives'        => __( 'Archives' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own title.
			'WP_Widget_Tag_Cloud'       => __( 'Tags' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own title.
			'WP_Widget_Pages'           => __( 'Pages' ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Core's own title.
		);
	}

	/**
	 * Props of a widget for the theme element builder.
	 *
	 * @param array<string, string> $atts Attributes.
	 * @return array<string, mixed> Kind "widget" with title, block, attrs, or an empty kind when there is no core block.
	 */
	public static function props( array $atts ): array {
		$type     = (string) ( $atts['type'] ?? '' );
		$prefix   = strtolower( $type ) . '__';
		$settings = array();
		foreach ( $atts as $key => $value ) {
			if ( str_starts_with( (string) $key, $prefix ) ) {
				$settings[ substr( (string) $key, strlen( $prefix ) ) ] = (string) $value;
			}
		}
		$number = max( 0, (int) ( $settings['number'] ?? 0 ) );
		$is_on  = static fn( string $key ): bool => 'on' === ( $settings[ $key ] ?? '' );
		$props  = match ( $type ) {
			'WP_Widget_Recent_Posts'     => array(
				'block' => 'core/latest-posts',
				'attrs' => array(
					'postsToShow'     => $number > 0 ? $number : 5,
					'displayPostDate' => $is_on( 'show_date' ),
				),
			),
			'WP_Widget_Recent_Comments'  => array(
				'block' => 'core/latest-comments',
				'attrs' => array(
					'commentsToShow' => $number > 0 ? $number : 5,
					'displayAvatar'  => false,
					'displayExcerpt' => false,
				),
			),
			'WP_Widget_Categories'       => array(
				'block' => 'core/categories',
				'attrs' => array(
					'displayAsDropdown' => $is_on( 'dropdown' ),
					'showPostCounts'    => $is_on( 'count' ),
					'showHierarchy'     => $is_on( 'hierarchical' ),
				),
			),
			'WP_Widget_Archives'         => array(
				'block' => 'core/archives',
				'attrs' => array(
					'displayAsDropdown' => $is_on( 'dropdown' ),
					'showPostCounts'    => $is_on( 'count' ),
				),
			),
			'WP_Widget_Tag_Cloud'        => array(
				'block' => 'core/tag-cloud',
				'attrs' => array( 'showTagCounts' => $is_on( 'count' ) ),
			),
			'WP_Widget_Pages'            => array(
				'block' => 'core/page-list',
				'attrs' => array(),
			),
			'Fusion_Widget_Tabs'         => array(
				'block' => 'core/latest-posts',
				'attrs' => array(
					'postsToShow'             => max( 1, (int) ( $settings['posts'] ?? 3 ) ),
					'displayPostDate'         => true,
					'displayFeaturedImage'    => true,
					'featuredImageAlign'      => 'left',
					'featuredImageSizeSlug'   => 'thumbnail',
					'featuredImageSizeWidth'  => 52,
					'featuredImageSizeHeight' => 52,
				),
				'note'  => 'popular posts and comments tabs left out, the list shows recent posts',
			),
			'Fusion_Widget_Recent_Works' => array(
				'block'  => 'core/query',
				'number' => $number > 0 ? $number : 6,
				'type'   => 'avada_portfolio',
			),
			default                      => array(),
		};
		if ( array() === $props ) {
			return array();
		}
		$title       = trim( (string) ( $settings['title'] ?? '' ) );
		$title       = '' !== $title ? $title : ( self::titles()[ $type ] ?? '' );
		$shows_title = 'no' !== ( $atts['fusion_display_title'] ?? 'yes' );
		return $props + array(
			'kind'  => 'widget',
			'title' => $shows_title ? $title : '',
		);
	}
}

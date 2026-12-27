<?php
/**
 * Avada shortcode tag → IR type map.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Element knowledge for the Avada adapter.
 */
final class AvadaElements {

	/**
	 * Tag → IR type. Tags not listed (but prefixed fusion_/awb_) are 'unknown'.
	 */
	public const TYPES = array(
		'fusion_builder_container'    => 'container',
		'fusion_builder_row'          => 'columns',
		'fusion_builder_row_inner'    => 'columns',
		'fusion_builder_column'       => 'column',
		'fusion_builder_column_inner' => 'column',
		'fusion_title'                => 'heading',
		'fusion_text'                 => 'text',
		'fusion_syntax_highlighter'   => 'text',
		'fusion_star_rating'          => 'text',
		'fusion_imageframe'           => 'image',
		'fusion_button'               => 'button',
		'fusion_fontawesome'          => 'icon',
		'fusion_checklist'            => 'list',
		'fusion_separator'            => 'divider',
		'fusion_section_separator'    => 'divider',
		'fusion_youtube'              => 'video',
		'fusion_vimeo'                => 'video',
		'fusion_video'                => 'video',
		'fusion_gallery'              => 'gallery',
		'fusion_tabs'                 => 'tabs',
		'fusion_accordion'            => 'accordion',
		'fusion_faq'                  => 'accordion',
		'fusion_testimonials'         => 'quote',
		'fusion_table'                => 'table',
		'fusion_alert'                => 'alert',
		'fusion_content_boxes'        => 'feature_box',
		'fusion_social_links'         => 'social_links',
		'fusion_breadcrumbs'          => 'breadcrumbs',
		'fusion_blog'                 => 'post_grid',
		'fusion_events'               => 'post_grid',
		'fusion_image_before_after'   => 'image',
		'fusion_portfolio'            => 'post_grid',
		'fusion_code'                 => 'raw_html',
		'fusion_openstreetmap'        => 'raw_html',
		'fusion_map'                  => 'raw_html',
		'fusion_global'               => 'global',
		'fusion_form'                 => 'form',
		'fusion_menu_anchor'          => 'spacer',
		'fusion_modal'                => 'popup',
		'fusion_person'               => 'container',
		'fusion_pricing_table'        => 'container',
		'fusion_progress'             => 'container',
		'fusion_countdown'            => 'container',
		'fusion_flip_boxes'           => 'container',
		'fusion_menu'                 => 'theme_element',
		'fusion_search'               => 'theme_element',
		'fusion_post_cards'           => 'theme_element',
		'fusion_widget'               => 'theme_element',
		'fusion_tagcloud'             => 'theme_element',
		'fusion_sharing'              => 'theme_element',
		'fusion_scroll_progress'      => 'theme_element',
	);

	/**
	 * Theme Builder (Layout) elements by prefix.
	 */
	public const THEME_PREFIXES = array( 'fusion_tb_', 'fusion_post_', 'fusion_meta' );

	/**
	 * Script-driven elements: stay HTML, flagged "needs JS".
	 */
	public const NEEDS_JS = array(
		'fusion_fusionslider',
		'fusion_slider',
		'fusion_images',
		'fusion_counters_circle',
		'fusion_counters_box',
		'fusion_google_map',
		'fusion_lightbox',
		'fusion_postslider',
		'fusion_recent_posts',
		'fusion_instagram',
		'fusion_facebook_page',
		'fusion_twitter_timeline',
		'fusion_image_hotspots',
		'fusion_content_slider',
		'fusion_stripe_button',
		'awb_off_canvas_menu',
	);

	/**
	 * Elements ByeByeBuilder Pro converts (scan: “Needs ByeByeBuilder Pro”).
	 */
	public const PRO_CONVERTED = array( 'fusion_fusionslider', 'fusion_slider', 'fusion_images' );

	/**
	 * Builder tags that are not fusion_/awb_ prefixed.
	 */
	public const EXTRA_TAGS = array( 'fusion_builder_container' );

	/**
	 * IR type for a tag.
	 *
	 * @param string $tag Shortcode tag.
	 */
	public static function type( string $tag ): string {
		if ( isset( self::TYPES[ $tag ] ) ) {
			return self::TYPES[ $tag ];
		}
		foreach ( self::THEME_PREFIXES as $prefix ) {
			if ( str_starts_with( $tag, $prefix ) ) {
				return 'theme_element';
			}
		}
		return 'unknown';
	}

	/**
	 * Whether a tag belongs to Avada.
	 *
	 * @param string $tag Shortcode tag.
	 */
	public static function is_builder_tag( string $tag ): bool {
		$has_prefix = str_starts_with( $tag, 'fusion_' ) || str_starts_with( $tag, 'awb_' );
		return $has_prefix || in_array( $tag, self::EXTRA_TAGS, true );
	}
}

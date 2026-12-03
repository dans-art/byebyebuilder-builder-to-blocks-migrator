<?php
/**
 * Elementor widgetType / elType → IR type map (§6 mapping table).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Element knowledge for the Elementor adapter.
 */
final class ElementorElements {

	/**
	 * Widget type → IR type. Unlisted widgets are 'unknown'.
	 */
	public const WIDGETS = array(
		'heading'           => 'heading',
		'text-editor'       => 'text',
		'image'             => 'image',
		'button'            => 'button',
		'icon'              => 'icon',
		'icon-list'         => 'list',
		'divider'           => 'divider',
		'spacer'            => 'spacer',
		'video'             => 'video',
		'image-gallery'     => 'gallery',
		'gallery'           => 'gallery',
		'tabs'              => 'tabs',
		'nested-tabs'       => 'tabs',
		'accordion'         => 'accordion',
		'nested-accordion'  => 'accordion',
		'toggle'            => 'accordion',
		'testimonial'       => 'quote',
		'blockquote'        => 'quote',
		'alert'             => 'alert',
		'image-box'         => 'feature_box',
		'icon-box'          => 'feature_box',
		'social-icons'      => 'social_links',
		'breadcrumbs'       => 'breadcrumbs',
		'posts'             => 'post_grid',
		'portfolio'         => 'post_grid',
		'html'              => 'raw_html',
		'shortcode'         => 'shortcode',
		'global'            => 'global',
		'template'          => 'global',
		'form'              => 'form',
		'nav-menu'          => 'theme_element',
		'search-form'       => 'theme_element',
		'sitemap'           => 'theme_element',
		'loop-grid'         => 'theme_element',
		'archive-posts'     => 'theme_element',
		'post-info'         => 'theme_element',
		'post-navigation'   => 'theme_element',
		'post-comments'     => 'theme_element',
		'author-box'        => 'theme_element',
		'table-of-contents' => 'unknown',
	);

	/**
	 * Theme widgets by prefix (theme-site-logo, theme-post-title, …).
	 */
	public const THEME_PREFIXES = array( 'theme-', 'woocommerce-' );

	/**
	 * Widgets that need Elementor Pro to render.
	 */
	public const PRO_WIDGETS = array(
		'form',
		'posts',
		'portfolio',
		'gallery',
		'nav-menu',
		'breadcrumbs',
		'template',
		'global',
		'blockquote',
		'loop-grid',
		'loop-carousel',
		'archive-posts',
		'post-info',
		'post-navigation',
		'post-comments',
		'author-box',
		'flip-box',
		'slides',
		'media-carousel',
		'testimonial-carousel',
		'reviews',
		'countdown',
		'price-table',
		'price-list',
		'animated-headline',
		'call-to-action',
		'hotspot',
		'lottie',
		'table-of-contents',
		'search-form',
		'sitemap',
		'share-buttons',
		'code-highlight',
		'video-playlist',
		'paypal-button',
		'stripe-button',
		'login',
	);

	/**
	 * Script-driven widgets (D46).
	 */
	public const NEEDS_JS = array(
		'counter',
		'progress',
		'flip-box',
		'image-carousel',
		'media-carousel',
		'slides',
		'testimonial-carousel',
		'reviews',
		'countdown',
		'google_maps',
		'lottie',
		'animated-headline',
		'hotspot',
		'video-playlist',
		'loop-carousel',
		'nested-carousel',
		'image-hotspot',
		'off-canvas',
		'lightbox',
		'share-buttons',
	);

	/**
	 * IR type for a widget.
	 *
	 * @param string $widget Widget type.
	 */
	public static function type( string $widget ): string {
		if ( isset( self::WIDGETS[ $widget ] ) ) {
			return self::WIDGETS[ $widget ];
		}
		foreach ( self::THEME_PREFIXES as $prefix ) {
			if ( str_starts_with( $widget, $prefix ) ) {
				return 'theme_element';
			}
		}
		return 'unknown';
	}
}

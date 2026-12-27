<?php
/**
 * Elementor widgetType / elType → IR type map.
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
	 * Free Elementor widget type → IR type. Unlisted widgets are 'unknown'.
	 * Elementor Pro widgets are mapped by ByeByeBuilder Pro through the
	 * byebyebuilder_elementor_widget_type filter. The Pro form widget
	 * stays here: its placeholder protects visitors from a broken form.
	 */
	public const WIDGETS = array(
		'heading'          => 'heading',
		'text-editor'      => 'text',
		'image'            => 'image',
		'button'           => 'button',
		'icon'             => 'icon',
		'icon-list'        => 'list',
		'divider'          => 'divider',
		'spacer'           => 'spacer',
		'video'            => 'video',
		'image-gallery'    => 'gallery',
		'tabs'             => 'tabs',
		'nested-tabs'      => 'tabs',
		'accordion'        => 'accordion',
		'nested-accordion' => 'accordion',
		'toggle'           => 'accordion',
		'testimonial'      => 'quote',
		'alert'            => 'alert',
		'image-box'        => 'feature_box',
		'icon-box'         => 'feature_box',
		'social-icons'     => 'social_links',
		'html'             => 'raw_html',
		'google_maps'      => 'raw_html',
		'shortcode'        => 'shortcode',
		'form'             => 'form',
		'star-rating'      => 'text',
		// Royal Elementor Addons' before/after slider: its first image (the slider needs a script).
		'wpr-before-after' => 'image',
	);

	/**
	 * Elementor Pro widgets that ByeByeBuilder Pro converts. Only used
	 * to flag them “Needs ByeByeBuilder Pro” in the scan.
	 */
	public const PRO_CONVERTED = array(
		'gallery',
		'blockquote',
		'breadcrumbs',
		'posts',
		'portfolio',
		'global',
		'template',
		'nav-menu',
		'search-form',
		'sitemap',
		'loop-grid',
		'archive-posts',
		'post-info',
		'post-navigation',
		'post-comments',
		'author-box',
		'image-carousel',
		'media-carousel',
		'slides',
		'animated-headline',
		'flip-box',
		'call-to-action',
		'price-list',
		'testimonial-carousel',
		'share-buttons',
		'stripe-button',
		'paypal-button',
	);

	/**
	 * Elementor Pro theme widgets by prefix (theme-site-logo, theme-post-title, …).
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
	 * Script-driven widgets.
	 */
	public const NEEDS_JS = array(
		'image-carousel',
		'media-carousel',
		'slides',
		'reviews',
		'countdown',
		'lottie',
		'hotspot',
		'video-playlist',
		'loop-carousel',
		'nested-carousel',
		'image-hotspot',
		'off-canvas',
		'lightbox',
	);

	/**
	 * IR type for a widget.
	 *
	 * @param string $widget Widget type.
	 */
	public static function type( string $widget ): string {
		$type = self::WIDGETS[ $widget ] ?? 'unknown';
		/**
		 * Filters the IR type of an Elementor widget. ByeByeBuilder Pro maps
		 * the Elementor Pro widgets here.
		 *
		 * @param string $type   IR type ('unknown' when the free plugin has no mapping).
		 * @param string $widget Widget type.
		 */
		return (string) apply_filters( 'byebyebuilder_elementor_widget_type', $type, $widget );
	}

	/**
	 * Whether ByeByeBuilder Pro converts this Elementor Pro widget.
	 *
	 * @param string $widget Widget type.
	 */
	public static function is_pro_converted( string $widget ): bool {
		if ( in_array( $widget, self::PRO_CONVERTED, true ) ) {
			return true;
		}
		foreach ( self::THEME_PREFIXES as $prefix ) {
			if ( str_starts_with( $widget, $prefix ) ) {
				return true;
			}
		}
		return false;
	}
}

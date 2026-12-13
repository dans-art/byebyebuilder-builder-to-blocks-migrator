<?php
/**
 * Front-end fixes while Avada's plugins outlive the Avada theme.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Source\Avada;

defined( 'ABSPATH' ) || exit;

/**
 * Between switching to the new theme (or previewing it) and removing Avada's
 * plugins, Fusion Builder still rewrites every content image for its own lazy
 * loading (placeholder srcset, class lazyload). Its loader script only runs
 * with the Avada theme, so the images would stay empty. When another theme is
 * in use, Avada's image and iframe lazy loading is switched off for the request.
 * Nothing is stored.
 */
final class AvadaRuntime {

	/**
	 * Hooks in.
	 */
	public static function register(): void {
		add_action( 'wp', array( self::class, 'disable_lazy_loading' ), 1 );
	}

	/**
	 * Runs a callback with Avada's lazy loading off: HTML rendered for the
	 * converted content (fallbacks, frozen pages) is shown without Avada's
	 * loader script, so its images need their real sources.
	 *
	 * @param \Closure $callback Callback returning HTML.
	 */
	public static function without_lazy_loading( \Closure $callback ): string {
		$class      = 'Fusion_Images';
		$properties = array( 'is_avada_lazy_load_images', 'is_avada_lazy_load_iframes' );
		$before     = array();
		if ( class_exists( $class ) ) {
			foreach ( $properties as $property ) {
				if ( property_exists( $class, $property ) ) {
					$before[ $property ] = $class::${$property};
					$class::${$property} = false;
				}
			}
		}
		try {
			return (string) $callback();
		} finally {
			foreach ( $before as $property => $value ) {
				$class::${$property} = $value;
			}
		}
	}

	/**
	 * Switches Avada's lazy loading off unless the Avada theme renders the page.
	 */
	public static function disable_lazy_loading(): void {
		$class             = 'Fusion_Images'; // Fusion Builder's image helper (not loaded without Avada).
		$has_fusion_images = class_exists( $class );
		$is_avada_theme    = 'avada' === strtolower( (string) get_template() );
		if ( ! $has_fusion_images || $is_avada_theme ) {
			return;
		}
		foreach ( array( 'is_avada_lazy_load_images', 'is_avada_lazy_load_iframes' ) as $property ) {
			if ( property_exists( $class, $property ) ) {
				$class::${$property} = false;
			}
		}
	}
}

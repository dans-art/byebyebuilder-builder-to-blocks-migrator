<?php
/**
 * Elementor Pro items are left to ByeByeBuilder Pro (D64).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Pro;
use ByeByeBuilder\Source\Elementor\ElementorElements;
use PHPUnit\Framework\TestCase;

/**
 * Runs with the Pro filters removed, so it tests the free plugin alone.
 */
final class ElementorProGateTest extends TestCase {

	/**
	 * Filters removed for the test, restored afterwards.
	 *
	 * @var array<string, mixed>
	 */
	private array $saved = array();

	/**
	 * Removes the Pro filters.
	 */
	protected function setUp(): void {
		global $wp_filter;
		foreach ( array( 'byebyebuilder_elementor_widget_type', 'byebyebuilder_pro_active' ) as $hook ) {
			$this->saved[ $hook ] = $wp_filter[ $hook ] ?? null;
			unset( $wp_filter[ $hook ] );
		}
	}

	/**
	 * Restores the Pro filters.
	 */
	protected function tearDown(): void {
		global $wp_filter;
		foreach ( $this->saved as $hook => $hooks ) {
			if ( null !== $hooks ) {
				$wp_filter[ $hook ] = $hooks; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the test's own change.
			}
		}
	}

	/**
	 * Free widgets map, Pro widgets stay unknown and are flagged.
	 */
	public function test_free_widgets_are_mapped_and_pro_widgets_are_not(): void {
		$this->assertFalse( Pro::is_active() );
		$this->assertSame( 'heading', ElementorElements::type( 'heading' ) );
		$this->assertSame( 'gallery', ElementorElements::type( 'image-gallery' ) );
		$this->assertSame( 'form', ElementorElements::type( 'form' ), 'the form placeholder stays free (D23)' );
		foreach ( array( 'loop-grid', 'nav-menu', 'posts', 'global', 'theme-site-logo', 'gallery' ) as $widget ) {
			$this->assertSame( 'unknown', ElementorElements::type( $widget ), $widget );
			$this->assertTrue( ElementorElements::is_pro_converted( $widget ), $widget );
		}
		$this->assertTrue( ElementorElements::is_pro_converted( 'slides' ), 'Pro converts content sliders (D76)' );
		$this->assertFalse( ElementorElements::is_pro_converted( 'testimonial-carousel' ), 'not converted by Pro either' );
	}

	/**
	 * The widget type filter maps a widget.
	 */
	public function test_filter_maps_a_widget(): void {
		$map = static fn( string $type, string $widget ): string => 'loop-grid' === $widget ? 'theme_element' : $type;
		add_filter( 'byebyebuilder_elementor_widget_type', $map, 10, 2 );
		$this->assertSame( 'theme_element', ElementorElements::type( 'loop-grid' ) );
		remove_filter( 'byebyebuilder_elementor_widget_type', $map, 10 );
	}
}

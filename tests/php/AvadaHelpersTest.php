<?php
/**
 * Avada value helpers.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\Avada\AvadaGlobals;
use ByeByeBuilder\Source\Avada\AvadaStyles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AvadaHelpersTest extends TestCase {

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function fractions(): array {
		return array(
			'half'      => array( '1_2', '50%' ),
			'third'     => array( '1_3', '33.33%' ),
			'two-third' => array( '2_3', '66.67%' ),
			'full'      => array( '1_1', '100%' ),
			'fifth'     => array( '1_5', '20%' ),
			'sixth'     => array( '1_6', '16.67%' ),
			'auto'      => array( 'auto', '' ),
			'zero'      => array( '1_0', '' ),
		);
	}

	#[DataProvider( 'fractions' )]
	public function test_fraction_to_percent( string $fraction, string $expected ): void {
		$this->assertSame( $expected, AvadaAdapter::fraction_to_percent( $fraction ) );
	}

	public function test_base64_decodes_valid_code(): void {
		$encoded = base64_encode( '<div class="x">Hallo Ü</div>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertSame( '<div class="x">Hallo Ü</div>', AvadaAdapter::maybe_base64( $encoded ) );
	}

	public function test_base64_keeps_plain_html(): void {
		$this->assertSame( '<p>plain</p>', AvadaAdapter::maybe_base64( '<p>plain</p>' ) );
	}

	public function test_base64_keeps_plain_word(): void {
		$this->assertSame( 'Hallo', AvadaAdapter::maybe_base64( 'Hallo' ) );
	}

	public function test_palette_resolution(): void {
		$colors = new AvadaGlobals( array( 'color_palette' => array( 'color4' => array( 'color' => '#65bc7b' ) ) ) );
		$this->assertSame( '#65bc7b', $colors->resolve( 'var(--awb-color4)' ) );
		$this->assertSame( '#65bc7b', $colors->resolve( 'hsla(var(--awb-color4-h),var(--awb-color4-s),var(--awb-color4-l),var(--awb-color4-a))' ) );
		$this->assertSame( 'var(--awb-color9)', $colors->resolve( 'var(--awb-color9)' ) );
		$offset = 'hsla(var(--awb-color4-h),var(--awb-color4-s),calc(var(--awb-color4-l) + 10%),var(--awb-color4-a))';
		$this->assertSame( $offset, $colors->resolve( $offset ) );
	}

	public function test_typography_set_resolution(): void {
		$globals = new AvadaGlobals(
			array(
				'typography_sets' => array(
					'typography1' => array(
						'font-family' => 'Playfair Display',
						'variant'     => '400',
						'font-size'   => '100px',
					),
				),
			)
		);
		$this->assertSame( 'Playfair Display', $globals->resolve( 'var(--awb-typography1-font-family)' ) );
		$this->assertSame( '100px', $globals->resolve( 'var(--awb-typography1-font-size)' ) );
		$this->assertSame( '400', $globals->resolve( 'var(--awb-typography1)' ) );
		$this->assertSame( 'var(--awb-typography1-line-height)', $globals->resolve( 'var(--awb-typography1-line-height)' ) );
		$this->assertSame( 'var(--awb-typography9-font-size)', $globals->resolve( 'var(--awb-typography9-font-size)' ) );
	}

	public function test_responsive_suffixes_and_units(): void {
		$styles = AvadaStyles::styles(
			array(
				'padding_top'        => '20',
				'padding_top_medium' => '10px',
				'padding_top_small'  => '',
			),
			new AvadaGlobals( array() )
		);
		$this->assertSame( '20px', $styles->get( 'base' )['spacing.padding.top'] ?? null );
		$this->assertSame( '10px', $styles->get( 'tablet' )['spacing.padding.top'] ?? null );
		$this->assertArrayNotHasKey( 'spacing.padding.top', $styles->get( 'mobile' ) );
	}

	public function test_effects_are_reported(): void {
		$styles = AvadaStyles::styles(
			array(
				'animation_type'      => 'fade',
				'background_parallax' => 'up',
			),
			new AvadaGlobals( array() )
		);
		$this->assertArrayHasKey( 'animation', $styles->effects() );
		$this->assertArrayHasKey( 'parallax', $styles->effects() );
	}

	public function test_visibility(): void {
		$visibility = AvadaStyles::visibility( array( 'hide_on_mobile' => 'medium-visibility,large-visibility' ) );
		$this->assertTrue( $visibility->desktop );
		$this->assertTrue( $visibility->tablet );
		$this->assertFalse( $visibility->mobile );
		$this->assertTrue( AvadaStyles::visibility( array( 'hide_on_mobile' => 'no' ) )->is_default() );
	}
}

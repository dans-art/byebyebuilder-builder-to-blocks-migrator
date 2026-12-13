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
use ByeByeBuilder\Source\Avada\AvadaIcons;
use ByeByeBuilder\Source\Avada\AvadaStyles;
use ByeByeBuilder\Theme\GlobalStyles;
use ByeByeBuilder\Write\ItemActions;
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
		$this->assertSame( '#89cb99', $colors->resolve( $offset ), 'lightness offset applied' );
	}

	public function test_custom_icon_set_to_svg(): void {
		$json  = (string) wp_json_encode(
			array(
				'height' => 1024,
				'icons'  => array(
					array(
						'icon'       => array( 'paths' => array( 'M0 0h10v10z' ) ),
						'properties' => array( 'name' => 'peace, calm' ),
					),
					array(
						'icon'       => array( 'paths' => array( 'M0 0"/><script>' ) ),
						'properties' => array( 'name' => 'evil' ),
					),
				),
			)
		);
		$icons = new AvadaIcons(
			array(
				array(
					'prefix' => 'awb-yoga-',
					'json'   => $json,
				),
			)
		);
		$this->assertSame( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1024 1024" aria-hidden="true" focusable="false"><path d="M0 0h10v10z"></path></svg>', $icons->svg( 'fusion-prefix-awb-yoga-peace' ) );
		$this->assertNotSame( '', $icons->svg( 'awb-yoga-calm' ) );
		$this->assertSame( '', $icons->svg( 'awb-yoga-evil' ) );
		$this->assertSame( '', $icons->svg( 'fa-heart fas' ) );
	}

	public function test_breakpoints_and_column_widths(): void {
		$globals = new AvadaGlobals(
			array(
				'visibility_small'  => '640',
				'visibility_medium' => '1024',
				'col_width_medium'  => 'inherit_from_large',
			)
		);
		$this->assertSame(
			array(
				'mobile' => 640,
				'tablet' => 1024,
			),
			$globals->breakpoints()
		);
		$this->assertSame( 'inherit_from_large', $globals->column_width( 'medium' ) );
		$this->assertSame( '1_1', $globals->column_width( 'small' ) );
		$this->assertSame(
			array(
				'mobile' => '640px',
				'tablet' => '1024px',
			),
			GlobalStyles::viewport( $globals->breakpoints() )
		);
		$this->assertSame(
			array(),
			GlobalStyles::viewport(
				array(
					'mobile' => 900,
					'tablet' => 800,
				)
			)
		);
		$created = array(
			array( 'object_type' => 'source_template' ),
			array( 'object_type' => 'template_part' ),
			array( 'object_type' => GlobalStyles::OBJECT_TYPE ),
		);
		$this->assertSame(
			array(
				'patterns'  => 1,
				'templates' => 1,
			),
			ItemActions::created_counts( $created )
		);
	}

	public function test_palette_offsets_and_gradients(): void {
		$colors = new AvadaGlobals(
			array(
				'color_palette' => array(
					'color5' => array( 'color' => '#ad1f5f' ),
					'color8' => array( 'color' => '#333333' ),
				),
			)
		);
		$this->assertSame( 'rgba(0,0,0,0.17)', $colors->resolve( 'hsla(var(--awb-color8-h),var(--awb-color8-s),calc( var(--awb-color8-l) - 20% ),calc( var(--awb-color8-a) - 83% ))' ) );
		$this->assertSame( 'rgba(173,31,95,0.8)', $colors->resolve( 'hsla(var(--awb-color5-h),var(--awb-color5-s),var(--awb-color5-l),calc(var(--awb-color5-a) - 20%))' ) );
		$this->assertSame( 'hsla(var(--awb-color9-h),var(--awb-color9-s),var(--awb-color9-l),calc(var(--awb-color9-a) - 20%))', $colors->resolve( 'hsla(var(--awb-color9-h),var(--awb-color9-s),var(--awb-color9-l),calc(var(--awb-color9-a) - 20%))' ), 'unknown color stays' );

		$styles = \ByeByeBuilder\Source\Avada\AvadaStyles::styles(
			array(
				'gradient_start_color'    => 'hsla(var(--awb-color8-h),var(--awb-color8-s),calc( var(--awb-color8-l) - 20% ),calc( var(--awb-color8-a) - 83% ))',
				'gradient_end_color'      => 'var(--awb-color5)',
				'gradient_start_position' => '18',
				'gradient_end_position'   => '80',
				'gradient_type'           => 'linear',
				'linear_angle'            => '259',
			),
			$colors
		);
		$this->assertSame( 'linear-gradient(259deg,rgba(0,0,0,0.17) 18%,#ad1f5f 80%)', $styles->get( 'base' )['color.gradient'] ?? null );

		$over_image = \ByeByeBuilder\Source\Avada\AvadaStyles::styles(
			array(
				'gradient_start_color' => 'var(--awb-color5)',
				'background_image'     => 'https://example.org/a.jpg',
			),
			$colors
		);
		$this->assertSame( 'linear-gradient(180deg,#ad1f5f 0%,rgba(255,255,255,0) 100%)', $over_image->get( 'base' )['background.gradient'] ?? null, 'one stop: the other is transparent; over an image it is a background layer' );

		$aligned = \ByeByeBuilder\Source\Avada\AvadaStyles::styles( array( 'content_alignment' => 'center' ), $colors );
		$this->assertSame( 'center', $aligned->get( 'base' )['typography.textAlign'] ?? null );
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

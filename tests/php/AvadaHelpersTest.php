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

	public function test_semi_transparent_color_over_an_image_is_an_overlay(): void {
		$colors  = new AvadaGlobals( array() );
		$atts    = array(
			'background_color'    => 'rgba(255,255,255,0.57)',
			'background_image'    => 'https://example.org/a.jpg',
			'background_parallax' => 'fixed',
		);
		$overlay = \ByeByeBuilder\Source\Avada\AvadaStyles::styles( $atts, $colors );
		$base    = $overlay->get( 'base' );
		$this->assertSame( 'linear-gradient(rgba(255,255,255,0.57), rgba(255,255,255,0.57))', $base['background.gradient'] ?? null );
		$this->assertArrayNotHasKey( 'color.background', $base );
		$this->assertSame( 'fixed', $base['background.attachment'] ?? null );
		$this->assertSame( 'hard-light', $base['background.blendMode'] ?? null, 'Avada blends the image onto the color with overlay; the color on the image needs the mirrored mode' );
		$multiplied = \ByeByeBuilder\Source\Avada\AvadaStyles::styles( array( 'background_blend_mode' => 'multiply' ) + $atts, $colors );
		$this->assertSame( 'multiply', $multiplied->get( 'base' )['background.blendMode'] ?? null, 'the same in both directions' );
		$this->assertArrayNotHasKey( 'blend', $overlay->effects() );
		$this->assertArrayNotHasKey( 'parallax', $overlay->effects() );

		$under = \ByeByeBuilder\Source\Avada\AvadaStyles::styles( array( 'background_blend_mode' => 'none' ) + $atts, $colors );
		$this->assertSame( 'rgba(255,255,255,0.57)', $under->get( 'base' )['color.background'] ?? null, 'blend mode none: the color lies under the image' );
		$this->assertArrayNotHasKey( 'background.gradient', $under->get( 'base' ) );
	}

	public function test_openstreetmap_becomes_an_embedded_map(): void {
		$marker = static fn( string $lat, string $lon ): array => array(
			'tag'  => 'fusion_openstreetmap_marker',
			'atts' => array(
				'title'     => 'Bakery',
				'latitude'  => $lat,
				'longitude' => $lon,
			),
		);
		$props  = \ByeByeBuilder\Source\Avada\AvadaMaps::openstreetmap( array( 'zoom' => '14' ), array( $marker( '46.7543074', '7.628060420897285' ) ) );
		$this->assertStringContainsString( '<iframe class="bbb-map" title="Bakery" src="https://www.openstreetmap.org/export/embed.html?bbox=', $props['html'] );
		$this->assertStringContainsString( 'marker=46.754307,7.62806', $props['html'] );
		$this->assertStringContainsString( 'height:300px', $props['html'] );
		$this->assertArrayNotHasKey( 'note', $props );

		$two = \ByeByeBuilder\Source\Avada\AvadaMaps::openstreetmap( array( 'height' => '400' ), array( $marker( '46.75', '7.62' ), $marker( '46.73', '7.66' ) ) );
		$this->assertStringContainsString( 'height:400px', $two['html'] );
		$this->assertSame( 'map: only the first marker is shown', $two['note'] );
		$this->assertSame( '', \ByeByeBuilder\Source\Avada\AvadaMaps::openstreetmap( array(), array() )['html'] );
	}

	public function test_gallery_aspect_ratio(): void {
		$method = new \ReflectionMethod( \ByeByeBuilder\Source\Avada\AvadaAdapter::class, 'aspect_ratio' );
		$this->assertSame( '1', $method->invoke( null, '1-1', '' ) );
		$this->assertSame( '16/9', $method->invoke( null, '16-9', '' ) );
		$this->assertSame( '1', $method->invoke( null, 'custom', '100' ) );
		$this->assertSame( '2', $method->invoke( null, 'custom', '50' ) );
		$this->assertSame( '', $method->invoke( null, '', '100' ) );
	}

	public function test_hidden_page_title(): void {
		$hides = array( \ByeByeBuilder\Source\Avada\AvadaAdapter::class, 'hides_title' );
		$on    = array(
			'page_title_bar'      => 'bar_and_content',
			'page_title_bar_text' => '1',
		);
		$this->assertFalse( $hides( array(), $on ) );
		$this->assertTrue( $hides( array( 'page_title_bar' => 'no' ), $on ) );
		$this->assertTrue( $hides( array( 'page_title_bar' => 'default' ), array( 'page_title_bar' => 'hide' ) + $on ) );
		$this->assertTrue( $hides( array(), array( 'page_title_bar_text' => '0' ) + $on ), 'title text off globally' );
		$this->assertFalse( $hides( array( 'page_title_bar_text' => 'yes' ), array( 'page_title_bar_text' => '0' ) + $on ), 'page turns the text on' );
		$this->assertTrue( $hides( array( 'page_title_bar_text' => 'no' ), $on ) );
	}

	public function test_border_only_where_it_has_a_width(): void {
		$colors = new AvadaGlobals( array() );
		$none   = \ByeByeBuilder\Source\Avada\AvadaStyles::styles(
			array(
				'border_color' => '#ffb74d',
				'border_style' => 'dashed',
			),
			$colors
		)->get( 'base' );
		$this->assertSame( array(), array_filter( $none, static fn( string $key ): bool => str_starts_with( $key, 'border' ), ARRAY_FILTER_USE_KEY ) );
		$sides = \ByeByeBuilder\Source\Avada\AvadaStyles::styles(
			array(
				'border_color'       => '#ffb74d',
				'border_sizes_left'  => '1px',
				'border_sizes_right' => '1px',
			),
			$colors
		)->get( 'base' );
		$this->assertSame( '#ffb74d', $sides['border.left.color'] ?? null );
		$this->assertSame( '#ffb74d', $sides['border.right.color'] ?? null );
		$this->assertArrayNotHasKey( 'border.color', $sides );
		$this->assertArrayNotHasKey( 'border.top.color', $sides );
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

	/**
	 * Container publishing status: what shows today stays as it is.
	 */
	public function test_container_publish_state(): void {
		$now   = (int) date_create_immutable( '2026-12-13 12:00', wp_timezone() )->getTimestamp();
		$state = static fn( array $atts ): array => AvadaStyles::publish_state( $atts, $now );
		$this->assertSame( array( true, '' ), $state( array( 'status' => 'published' ) ) );
		$this->assertSame( array( true, '' ), $state( array() ) );
		$this->assertFalse( $state( array( 'status' => 'draft' ) )[0] );
		$this->assertFalse(
			$state(
				array(
					'status'       => 'published_until',
					'publish_date' => '2026-05-26',
				)
			)[0]
		);
		$this->assertTrue(
			$state(
				array(
					'status'       => 'published_until',
					'publish_date' => '2027-01-01',
				)
			)[0]
		);
		$this->assertStringContainsString(
			'stays visible',
			$state(
				array(
					'status'       => 'published_until',
					'publish_date' => '2027-01-01',
				)
			)[1]
		);
		$this->assertFalse(
			$state(
				array(
					'status'       => 'publish_after',
					'publish_date' => '2026-12-20 10:24:53',
				)
			)[0]
		);
		$this->assertSame(
			array( true, '' ),
			$state(
				array(
					'status'       => 'publish_after',
					'publish_date' => '2026-01-01',
				)
			)
		);
	}
}

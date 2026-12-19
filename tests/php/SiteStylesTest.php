<?php
/**
 * Builder site styles → theme styles (D85).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Avada\AvadaGlobals;
use ByeByeBuilder\Source\Avada\AvadaSiteStyles;
use ByeByeBuilder\Source\Elementor\ElementorSiteStyles;
use ByeByeBuilder\Source\SiteStyles;
use ByeByeBuilder\Theme\GlobalStyles;
use ByeByeBuilder\Write\ItemActions;
use PHPUnit\Framework\TestCase;

/**
 * Site styles of Elementor and Avada, and their theme.json paths.
 */
final class SiteStylesTest extends TestCase {

	/**
	 * Kit Site Settings: colors, link, button with border, radius, shadow and hover gradient.
	 */
	public function test_elementor_kit(): void {
		$kit    = array(
			'body_background_background'            => 'classic',
			'body_background_color'                 => '#2D2D2D',
			'body_color'                            => '#FFFFFF',
			'body_typography_typography'            => 'custom',
			'body_typography_font_family'           => 'Open Sans',
			'body_typography_font_size'             => array(
				'unit' => 'rem',
				'size' => 1,
			),
			'link_normal_color'                     => '#9BC53D',
			'link_hover_color'                      => '#FFFFFF',
			'button_text_color'                     => '#111B2C',
			'button_background_color'               => '#FFFFFF',
			'button_border_border'                  => 'solid',
			'button_border_color'                   => '#E8540E',
			'button_border_width'                   => array(
				'unit'   => 'px',
				'top'    => '2',
				'right'  => '2',
				'bottom' => '2',
				'left'   => '2',
			),
			'button_border_radius'                  => array(
				'unit'   => 'px',
				'top'    => '5',
				'right'  => '5',
				'bottom' => '0',
				'left'   => '0',
			),
			'button_box_shadow_box_shadow_type'     => 'yes',
			'button_box_shadow_box_shadow'          => array(
				'horizontal' => 2,
				'vertical'   => 2,
				'blur'       => 0,
				'spread'     => 2,
				'color'      => 'rgba(0, 0, 0, 0.12)',
			),
			'button_hover_background_background'    => 'gradient',
			'button_hover_background_color'         => '#E8540E',
			'button_hover_background_color_b'       => '#F46E2F',
			'button_hover_background_gradient_type' => 'radial',
			'h2_color'                              => '#E8540E',
		);
		$styles = ElementorSiteStyles::from_kit( $kit );
		$this->assertSame(
			array(
				'color.background'      => '#2D2D2D',
				'color.text'            => '#FFFFFF',
				'typography.fontFamily' => 'Open Sans',
				'typography.fontSize'   => '1rem',
			),
			$styles['body']
		);
		$this->assertSame( '#9BC53D', $styles['link']['color.text'] );
		$this->assertSame( '#FFFFFF', $styles['link:hover']['color.text'] );
		$this->assertSame( '2px', $styles['button']['border.width'] );
		$this->assertSame( '5px', $styles['button']['border.radius.topLeft'] );
		$this->assertSame( '0px', $styles['button']['border.radius.bottomLeft'] );
		$this->assertSame( '2px 2px 0px 2px rgba(0, 0, 0, 0.12)', $styles['button']['shadow'] );
		$this->assertSame( 'radial-gradient(at center center, #E8540E 0%, #F46E2F 100%)', $styles['button:hover']['color.gradient'] );
		$this->assertSame( array( 'color.text' => '#E8540E' ), $styles['h2'] );
		$this->assertArrayNotHasKey( 'h1', $styles, 'unset elements are left out' );
	}

	/**
	 * Global Options: palette references resolved, gradient button, typography.
	 */
	public function test_avada_options(): void {
		$globals = new AvadaGlobals(
			array(
				'color_palette' => array(
					'color1' => array( 'color' => '#ffffff' ),
					'color5' => array( 'color' => '#ad1f5f' ),
				),
			)
		);
		$options = array(
			'content_bg_color'             => 'var(--awb-color1)',
			'link_color'                   => 'var(--awb-color5)',
			'body_typography'              => array(
				'font-family' => 'Work Sans',
				'font-size'   => '15px',
				'color'       => '#333333',
				'font-weight' => 'var(--awb-typography4)',
			),
			'button_accent_color'          => 'var(--awb-color1)',
			'button_gradient_top_color'    => 'var(--awb-color5)',
			'button_gradient_bottom_color' => '#000000',
			'button_gradient_type'         => 'linear',
			'button_gradient_angle'        => '180',
			'button_gradient_start'        => '0',
			'button_gradient_end'          => '100',
			'button_border_width'          => array(
				'top'    => '0px',
				'right'  => '0px',
				'bottom' => '0px',
				'left'   => '0px',
			),
			'button_border_radius'         => array(
				'top_left'     => '25px',
				'top_right'    => '25px',
				'bottom_right' => '25px',
				'bottom_left'  => '25px',
			),
		);
		$styles  = AvadaSiteStyles::from_options( $options, $globals );
		$this->assertSame( '#ffffff', $styles['body']['color.background'] );
		$this->assertSame( '#333333', $styles['body']['color.text'] );
		$this->assertArrayNotHasKey( 'typography.fontWeight', $styles['body'], 'unresolved references are left out' );
		$this->assertSame( '#ad1f5f', $styles['link']['color.text'] );
		$this->assertSame( 'linear-gradient(180deg, #ad1f5f 0%, #000000 100%)', $styles['button']['color.gradient'] );
		$this->assertSame( '25px', $styles['button']['border.radius'] );
		$this->assertArrayNotHasKey( 'border.style', $styles['button'], 'no border style for a 0 width' );
	}

	/**
	 * Paths in theme.json styles; fonts only as theme presets.
	 */
	public function test_theme_paths_and_fonts(): void {
		$theme = wp_get_theme( 'twentytwentyfive' );
		if ( ! $theme->exists() ) {
			$this->markTestSkipped( 'Twenty Twenty-Five is not installed.' );
		}
		$notes = array();
		$paths = GlobalStyles::style_paths(
			array(
				'body'         => array(
					'color.text'            => '#fff',
					'typography.fontFamily' => '"Manrope", sans-serif',
				),
				'link:hover'   => array( 'color.text' => '#000' ),
				'h1'           => array( 'typography.fontFamily' => 'Comic Neue' ),
				'button'       => array( 'border.radius.topLeft' => '5px' ),
				'unknown'      => array( 'color.text' => '#f00' ),
				'button:hover' => array( 'outline' => '1px' ),
			),
			$theme,
			$notes
		);
		$this->assertSame(
			array(
				'styles.color.text'                      => '#fff',
				'styles.typography.fontFamily'           => 'var:preset|font-family|manrope',
				'styles.elements.link.:hover.color.text' => '#000',
				'styles.elements.button.border.radius.topLeft' => '5px',
			),
			$paths
		);
		$this->assertStringContainsString( 'Comic Neue', implode( ' ', $notes ) );
		$this->assertSame( array( 'page', 'links', 'buttons' ), GlobalStyles::labels( $paths ) );
		$this->assertSame(
			array(
				array(
					'type'  => GlobalStyles::OBJECT_TYPE,
					'title' => '640px / 1024px',
				),
				array(
					'type'  => 'site_styles',
					'title' => 'page, links, buttons',
				),
			),
			ItemActions::created_summary(
				array(
					array(
						'object_type' => GlobalStyles::OBJECT_TYPE,
						'report'      => array(
							'viewport' => array(
								'mobile' => '640px',
								'tablet' => '1024px',
							),
							'styles'   => $paths,
						),
					),
				)
			)
		);
	}

	/**
	 * Elementor's custom unit is a CSS value of its own.
	 */
	public function test_elementor_custom_unit(): void {
		$this->assertSame(
			'calc(100% - 2rem)',
			\ByeByeBuilder\Source\Elementor\ElementorStyles::scalar(
				array(
					'unit' => 'custom',
					'size' => 'calc(100% - 2rem)',
				)
			)
		);
		$styles = \ByeByeBuilder\Source\Elementor\ElementorStyles::styles(
			array(
				'padding' => array(
					'unit'   => 'custom',
					'top'    => '0',
					'right'  => '1rem',
					'bottom' => '',
					'left'   => '',
				),
			)
		);
		$this->assertSame(
			array(
				'spacing.padding.top'   => '0',
				'spacing.padding.right' => '1rem',
			),
			$styles->get( 'base' )
		);
	}

	/**
	 * Site logo width: own width, else image size, limited by max width.
	 */
	public function test_elementor_logo_width(): void {
		$width = new \ReflectionMethod( \ByeByeBuilder\Source\Elementor\ElementorAdapter::class, 'logo_width' );
		$px    = static fn( int $size ): array => array(
			'unit' => 'px',
			'size' => $size,
		);
		$this->assertSame( 200, $width->invoke( null, array( 'width' => $px( 200 ) ) ) );
		$this->assertSame( 300, $width->invoke( null, array( 'image_size' => 'medium' ) ) );
		$this->assertSame( 150, $width->invoke( null, array( 'space' => $px( 150 ) ) ), 'full size limited by max width' );
		$this->assertSame( 0, $width->invoke( null, array() ) );
	}

	/**
	 * Equal sides collapse to one value.
	 */
	public function test_sides_and_corners(): void {
		$this->assertSame( array( 'border.width' => '1px' ), SiteStyles::border_width( array_fill_keys( array( 'top', 'right', 'bottom', 'left' ), '1px' ) ) );
		$this->assertSame( array( 'border.top.width' => '1px' ), SiteStyles::border_width( array( 'top' => '1px' ) ) );
		$this->assertSame( '', SiteStyles::gradient( 'linear', '', '', array( array( '#000', '0%' ) ) ) );
	}
}

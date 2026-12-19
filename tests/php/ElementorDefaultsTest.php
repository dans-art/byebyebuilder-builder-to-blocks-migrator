<?php
/**
 * Defaults of Elementor widgets (D91).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use ByeByeBuilder\Source\Elementor\ElementorDefaults;
use PHPUnit\Framework\TestCase;

final class ElementorDefaultsTest extends TestCase {

	private const FONTS = array(
		'primary' => array(
			'typography_font_family'      => 'Prata',
			'typography_font_size'        => array(
				'unit' => 'px',
				'size' => 55,
			),
			'typography_font_size_mobile' => array(
				'unit' => 'px',
				'size' => 28,
			),
		),
	);

	public function test_unset_values_come_from_the_kit(): void {
		$settings = ( new ElementorDefaults( self::FONTS, array( 'primary' => '#111111' ) ) )->apply( 'heading', array( '__globals__' => array( 'typography_typography' => '' ) ) );
		$this->assertSame( 'Prata', $settings['typography_font_family'] );
		$this->assertSame( 55, $settings['typography_font_size']['size'] );
		$this->assertSame( 28, $settings['typography_font_size_mobile']['size'] );
		$this->assertSame( '#111111', $settings['title_color'] );
	}

	public function test_own_values_win_on_every_device(): void {
		$own      = array(
			'typography_font_size' => array(
				'unit' => 'px',
				'size' => 20,
			),
			'title_color'          => '#222222',
		);
		$settings = ( new ElementorDefaults( self::FONTS, array( 'primary' => '#111111' ) ) )->apply( 'heading', $own );
		$this->assertSame( 20, $settings['typography_font_size']['size'] );
		$this->assertArrayNotHasKey( 'typography_font_size_mobile', $settings );
		$this->assertSame( 'Prata', $settings['typography_font_family'] );
		$this->assertSame( '#222222', $settings['title_color'] );
	}

	public function test_switched_off_defaults_are_left_out(): void {
		$settings = ( new ElementorDefaults( self::FONTS, array(), array(), false, false ) )->apply( 'heading', array() );
		// Only the line height of Elementor's heading CSS stays: it is no default font or color.
		$this->assertSame( array( 'typography_line_height' ), array_keys( $settings ) );
	}

	public function test_button_gets_its_size_unless_the_kit_sets_it(): void {
		$kit      = array(
			'button_padding' => array(
				'unit'   => 'px',
				'top'    => '1',
				'right'  => '2',
				'bottom' => '1',
				'left'   => '2',
			),
		);
		$button   = array( 'size' => 'lg' );
		$settings = ( new ElementorDefaults( array(), array() ) )->apply( 'button', $button );
		$this->assertSame( '40', $settings['padding']['right'] );
		$this->assertSame( 18, $settings['typography_font_size']['size'] );
		$this->assertSame( 'classic', $settings['background_background'] );
		$this->assertArrayNotHasKey( 'padding', ( new ElementorDefaults( array(), array(), $kit ) )->apply( 'button', $button ) );
		$own = ( new ElementorDefaults( array(), array(), $kit ) )->apply(
			'button',
			array(
				'text_padding' => array(
					'unit' => 'px',
					'top'  => '8',
				),
			)
		);
		$this->assertSame( '8', $own['padding']['top'] );
	}

	public function test_internal_url_tag_becomes_a_link(): void {
		$method   = new \ReflectionMethod( ElementorAdapter::class, 'resolve_site_tags' );
		$options  = rawurlencode(
			(string) wp_json_encode(
				array(
					'type'      => 'author',
					'author_id' => 1,
				)
			)
		);
		$settings = $method->invoke(
			null,
			array(
				'link'        => array( 'url' => '' ),
				'other'       => array( 'url' => '' ),
				'__dynamic__' => array(
					'link'  => '[elementor-tag id="a1" name="internal-url" settings="' . $options . '"]',
					'other' => '[elementor-tag id="a2" name="internal-url" settings="%7B%7D"]',
				),
			)
		);
		$this->assertSame( get_author_posts_url( 1 ), $settings['link']['url'] );
		$this->assertArrayNotHasKey( 'other', $settings, 'a page that is gone leaves no link' );
		$this->assertSame( array(), $settings['__dynamic__'] );
	}

	public function test_contact_url_tag_becomes_a_link(): void {
		$method = new \ReflectionMethod( ElementorAdapter::class, 'contact_url' );
		$mail   = array(
			'link_type'    => 'email',
			'mail_to'      => 'info@example.com',
			'mail_subject' => 'Hello there',
		);
		$this->assertSame( 'mailto:info@example.com?subject=Hello%20there', $method->invoke( null, $mail ) );
		$this->assertSame(
			'tel:123',
			$method->invoke(
				null,
				array(
					'link_type'  => 'tel',
					'tel_number' => '123',
				)
			)
		);
		$this->assertSame( '', $method->invoke( null, array( 'link_type' => 'tel' ) ) );
	}
}

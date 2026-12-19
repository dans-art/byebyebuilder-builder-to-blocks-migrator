<?php
/**
 * Elementor settings → IR styles.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use ByeByeBuilder\Source\Elementor\ElementorStyles;
use PHPUnit\Framework\TestCase;

final class ElementorStylesTest extends TestCase {

	public function test_scalar(): void {
		$this->assertSame(
			'12px',
			ElementorStyles::scalar(
				array(
					'size' => 12,
					'unit' => 'px',
				)
			)
		);
		$this->assertSame(
			'1.5em',
			ElementorStyles::scalar(
				array(
					'size' => '1.5',
					'unit' => 'em',
				)
			)
		);
		$this->assertSame(
			'',
			ElementorStyles::scalar(
				array(
					'size' => '',
					'unit' => 'px',
				)
			)
		);
		$this->assertSame( '#fff', ElementorStyles::scalar( ' #fff ' ) );
		$this->assertSame( '', ElementorStyles::scalar( null ) );
	}

	public function test_box_and_responsive_values(): void {
		$styles = ElementorStyles::styles(
			array(
				'padding'        => array(
					'unit'     => 'px',
					'top'      => '10',
					'right'    => '20',
					'bottom'   => '10',
					'left'     => '20',
					'isLinked' => false,
				),
				'padding_mobile' => array(
					'unit'     => 'px',
					'top'      => '5',
					'right'    => '',
					'bottom'   => '',
					'left'     => '',
					'isLinked' => false,
				),
			)
		);
		$base   = $styles->get( 'base' );
		$this->assertSame( '10px', $base['spacing.padding.top'] ?? null );
		$this->assertSame( '20px', $base['spacing.padding.right'] ?? null );
		$this->assertSame( '5px', $styles->get( 'mobile' )['spacing.padding.top'] ?? null );
	}

	public function test_visibility(): void {
		$visibility = ElementorStyles::visibility( array( 'hide_mobile' => 'hidden-mobile' ) );
		$this->assertFalse( $visibility->mobile );
		$this->assertTrue( $visibility->desktop );
	}

	public function test_decode_rejects_invalid_json(): void {
		$this->expectException( \ByeByeBuilder\Source\ParseException::class );
		ElementorAdapter::decode( '[{"id":' );
	}

	public function test_decode_accepts_slashed_json(): void {
		$this->assertSame( 'abc', ElementorAdapter::decode( '[{"id":"abc","elType":"container","elements":[]}]' )[0]['id'] );
	}
}

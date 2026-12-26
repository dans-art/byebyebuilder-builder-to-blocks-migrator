<?php
/**
 * Image attributes from builder image props.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Convert\Media;
use PHPUnit\Framework\TestCase;

/**
 * Media::image_attrs().
 */
final class MediaTest extends TestCase {

	public function test_maximum_width_becomes_the_image_width(): void {
		$image = array(
			'url'       => 'https://cdn.example.org/logo.png',
			'max_width' => '160px',
		);
		$this->assertSame( '160px', Media::image_attrs( $image )['width'] ?? null, 'size unknown: the limit applies' );
		$this->assertSame( '160px', Media::image_attrs( array( 'max_width' => '160' ) + $image )['width'] ?? null );
		$this->assertArrayNotHasKey( 'width', Media::image_attrs( array( 'max_width' => '50%' ) + $image ) );
		$this->assertArrayNotHasKey( 'width', Media::image_attrs( array( 'max_width' => '' ) + $image ) );
	}

	public function test_builder_width_is_capped_by_the_maximum(): void {
		$image = array( 'url' => 'https://cdn.example.org/logo.svg' );
		$this->assertSame( '240px', Media::image_attrs( array( 'width' => '240px' ) + $image )['width'] ?? null );
		$this->assertSame(
			'350px',
			Media::image_attrs(
				array(
					'width'     => '500px',
					'max_width' => '350px',
				) + $image
			)['width'] ?? null
		);
		$this->assertSame(
			'350px',
			Media::image_attrs(
				array(
					'width'     => '100%',
					'max_width' => '350px',
				) + $image
			)['width'] ?? null,
			'stretched: the maximum is the width'
		);
		$this->assertArrayNotHasKey( 'width', Media::image_attrs( array( 'width' => '100%' ) + $image ) );
	}
}

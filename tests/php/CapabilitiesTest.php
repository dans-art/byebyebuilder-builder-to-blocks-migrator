<?php
/**
 * Capability layer.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Capabilities\Capabilities;
use PHPUnit\Framework\TestCase;

final class CapabilitiesTest extends TestCase {

	public function test_target_wp_caps_features(): void {
		$caps = Capabilities::for_site( '6.6' );
		$this->assertSame( '6.6', $caps->effective_version() );
		$this->assertFalse( $caps->has_block( 'core/accordion' ) );
		$this->assertFalse( $caps->has_block( 'core/tabs' ) );
		$this->assertTrue( $caps->has_block( 'core/details' ) );
		$this->assertFalse( $caps->has_feature( 'viewport_visibility' ) );
	}

	public function test_since(): void {
		$this->assertSame( '7.1', Capabilities::since( 'block:core/tabs' ) );
		$this->assertSame( '7.0', Capabilities::since( 'feature:block_custom_css' ) );
	}

	public function test_all_known_has_everything(): void {
		$caps = Capabilities::all_known();
		$this->assertTrue( $caps->has_block( 'core/tabs' ) );
		$this->assertTrue( $caps->has_feature( 'responsive_styles' ) );
	}
}

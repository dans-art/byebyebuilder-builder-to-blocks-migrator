<?php
/**
 * Avada headers that lie over the first section.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use PHPUnit\Framework\TestCase;

final class AvadaHeaderTest extends TestCase {

	/**
	 * Global Options while a test runs.
	 *
	 * @var callable|null
	 */
	private $options = null;

	protected function tearDown(): void {
		if ( null !== $this->options ) {
			remove_filter( 'pre_option_fusion_options', $this->options );
		}
	}

	/**
	 * The top-level node of a container.
	 *
	 * @param string $atts Container attributes.
	 */
	private function section( string $atts ): Node {
		$this->options = static fn(): array => array( 'header_bg_color' => '#ad1f5f' );
		add_filter( 'pre_option_fusion_options', $this->options );
		$content       = '[fusion_builder_container ' . $atts . '][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]Menu[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post          = new \WP_Post(
			(object) array(
				'ID'           => 987654,
				'post_type'    => 'fusion_tb_section',
				'post_status'  => 'publish',
				'post_content' => $content,
				'filter'       => 'raw',
			)
		);
		return ( new AvadaAdapter() )->parse( $post )->nodes[0];
	}

	public function test_absolute_on_every_screen_floats_without_background(): void {
		$node = $this->section( 'absolute="on" absolute_devices="small,medium,large" z_index="20051"' );
		$this->assertSame(
			array(
				'base'   => true,
				'tablet' => true,
				'mobile' => true,
			),
			$node->props['floats']
		);
		$this->assertSame( '20051', $node->props['z_index'] );
		$this->assertArrayNotHasKey( 'color.background', $node->styles->get( 'base' ), 'Avada shows the page behind it' );
	}

	public function test_absolute_on_large_screens_has_the_header_background_on_phones(): void {
		$node = $this->section( 'absolute="on" absolute_devices="medium,large"' );
		$this->assertFalse( $node->props['floats']['mobile'] );
		$this->assertArrayNotHasKey( 'z_index', $node->props );
		$this->assertSame( 'transparent', $node->styles->get( 'base' )['color.background'] );
		$this->assertSame( '#ad1f5f', $node->styles->get( 'mobile' )['color.background'] );
	}

	public function test_container_in_the_page_flow_does_not_float(): void {
		$node = $this->section( 'absolute="off"' );
		$this->assertArrayNotHasKey( 'floats', $node->props );
	}
}

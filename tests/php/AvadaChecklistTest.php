<?php
/**
 * Icons of Avada checklists.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use PHPUnit\Framework\TestCase;

final class AvadaChecklistTest extends TestCase {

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
	 * The checklist node.
	 *
	 * @param string $atts  Checklist attributes.
	 * @param string $items Items.
	 */
	private function checklist( string $atts, string $items ): Node {
		$this->options = static fn(): array => array(
			'checklist_circle'       => '1',
			'checklist_circle_color' => '#a0ce4e',
			'checklist_icons_color'  => '#ffffff',
			'checklist_item_size'    => '14px',
		);
		add_filter( 'pre_option_fusion_options', $this->options );
		$content       = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_checklist ' . $atts . ']' . $items . '[/fusion_checklist][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post          = new \WP_Post(
			(object) array(
				'ID'           => 987655,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
				'filter'       => 'raw',
			)
		);
		$nodes         = ( new AvadaAdapter() )->parse( $post )->nodes;
		while ( 'list' !== $nodes[0]->type ) {
			$nodes = $nodes[0]->children;
		}
		return $nodes[0];
	}

	public function test_icons_in_circles_from_the_global_options(): void {
		$node = $this->checklist( '', '[fusion_li_item]One[/fusion_li_item][fusion_li_item icon="fa-star fas"]Two[/fusion_li_item]' );
		// The SVGs need Avada's Font Awesome files, which the test site may not have.
		$this->assertCount( 2, $node->props['icons'], 'one icon per item' );
		$look = $node->props['icon_look'];
		$this->assertSame( '23.8px', $look['box'], '1.7 times the item size' );
		$this->assertSame( '9.8px', $look['gap'] );
		$this->assertSame( '12.32px', $look['size'], 'smaller inside a circle' );
		$this->assertSame( '#a0ce4e', $look['circle'] );
		$this->assertSame( '#ffffff', $look['color'] );
	}

	public function test_own_settings_and_numbered_lists(): void {
		$look = $this->checklist( 'circle="no" size="20px" iconcolor="#123456"', '[fusion_li_item]One[/fusion_li_item]' )->props['icon_look'];
		$this->assertSame( '', $look['circle'] );
		$this->assertSame( '20px', $look['size'] );
		$this->assertSame( '#123456', $look['color'] );

		$numbered = $this->checklist( 'type="numbered"', '[fusion_li_item]One[/fusion_li_item]' );
		$this->assertTrue( $numbered->props['ordered'] );
		$this->assertArrayNotHasKey( 'icons', $numbered->props );
	}
}

<?php
/**
 * Avada shortcode tokenizer.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Avada\AvadaElements;
use ByeByeBuilder\Source\Avada\ShortcodeParser;
use PHPUnit\Framework\TestCase;

final class ShortcodeParserTest extends TestCase {

	private function parser(): ShortcodeParser {
		return new ShortcodeParser( \Closure::fromCallable( array( AvadaElements::class, 'is_builder_tag' ) ) );
	}

	public function test_nested_containers(): void {
		$nodes = $this->parser()->parse( '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_2"][fusion_text]Hi[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]' );
		$this->assertCount( 1, $nodes );
		$column = $nodes[0]['children'][0]['children'][0];
		$this->assertSame( 'fusion_builder_column', $column['tag'] );
		$this->assertSame( '1_2', $column['atts']['type'] );
		$this->assertSame( 'fusion_text', $column['children'][0]['tag'] );
		$this->assertSame( 'Hi', $column['children'][0]['inner'] );
	}

	public function test_self_closing_and_enclosing_same_tag(): void {
		$nodes = $this->parser()->parse( '[fusion_separator style_type="single" /][fusion_text]A[/fusion_text][fusion_separator]' );
		$tags  = array_column( $nodes, 'tag' );
		$this->assertSame( array( 'fusion_separator', 'fusion_text', 'fusion_separator' ), $tags );
		$this->assertSame( 'single', $nodes[0]['atts']['style_type'] );
	}

	public function test_text_between_tags_is_kept(): void {
		$nodes = $this->parser()->parse( 'before[fusion_text]x[/fusion_text]after' );
		$this->assertSame( '#text', $nodes[0]['tag'] );
		$this->assertSame( 'before', $nodes[0]['raw'] );
		$this->assertSame( 'after', $nodes[2]['raw'] );
	}

	public function test_unclosed_tag_warns_and_keeps_content(): void {
		$parser = $this->parser();
		$nodes  = $parser->parse( '[fusion_builder_container][fusion_text]x[/fusion_text]' );
		$this->assertNotEmpty( $parser->warnings() );
		$this->assertSame( 'fusion_text', $nodes[0]['children'][0]['tag'] ?? $nodes[1]['tag'] ?? '' );
	}

	public function test_stray_closing_tag_warns(): void {
		$parser = $this->parser();
		$parser->parse( '[fusion_text]x[/fusion_text][/fusion_builder_row]' );
		$this->assertNotEmpty( $parser->warnings() );
	}

	public function test_non_builder_shortcodes_stay_text(): void {
		$nodes = $this->parser()->parse( '[fusion_text][contact-form-7 id="1"][/fusion_text]' );
		$this->assertStringContainsString( '[contact-form-7 id="1"]', $nodes[0]['inner'] );
	}

	public function test_quoted_attribute_with_bracket(): void {
		$nodes = $this->parser()->parse( '[fusion_button link="https://example.com/?a=1&b=2" title="Say \'hi\'"]Go[/fusion_button]' );
		$this->assertSame( 'https://example.com/?a=1&b=2', $nodes[0]['atts']['link'] );
		$this->assertSame( 'Go', $nodes[0]['inner'] );
	}
}

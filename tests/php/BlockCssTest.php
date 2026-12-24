<?php
/**
 * Builder CSS rewritten for block custom CSS.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Convert\BlockCss;
use PHPUnit\Framework\TestCase;

/**
 * BlockCss::convert().
 */
final class BlockCssTest extends TestCase {

	public function test_element_rules_become_flat_nested_rules(): void {
		$css = "/* note */ selector { color: red; }\nselector .a, selector:hover .b { margin: 0 }";
		$out = BlockCss::convert( $css );
		$this->assertSame( "color: red;\n& .a {margin: 0}\n&:hover .b {margin: 0}", $out['css'] );
		$this->assertSame( '', $out['rest'] );
	}

	public function test_what_block_css_cannot_hold_is_returned(): void {
		$css = "@media (min-width: 1024px) { selector { min-width: 900px; } }\nbutton:hover, selector a { color: blue }\nselector .x { background: url(a.svg?a=1&b=2) }";
		$out = BlockCss::convert( $css );
		$this->assertSame( '& a {color: blue}', $out['css'] );
		$this->assertStringContainsString( '@media (min-width: 1024px) {', $out['rest'] );
		$this->assertStringContainsString( 'button:hover {', $out['rest'] );
		$this->assertStringContainsString( 'a=1&b=2', $out['rest'] );
	}

	public function test_page_rules_are_scoped_to_the_page(): void {
		$out = BlockCss::convert( ".hero h2 { font-size: 3rem }\nbody { margin: 0 }", true );
		$this->assertSame( '& .hero h2 {font-size: 3rem}', $out['css'] );
		$this->assertSame( 'body { margin: 0 }', $out['rest'] );
	}

	public function test_own_declarations_are_terminated_and_nested_blocks_reported(): void {
		$out = BlockCss::convert( "selector { color: red }\nselector .a { margin: 0 }\nselector { padding: 0 }\nselector { .b { color: blue } }" );
		$this->assertSame( "color: red;\npadding: 0;\n& .a {margin: 0}", $out['css'] );
		$this->assertStringContainsString( '.b { color: blue }', $out['rest'] );
	}

	public function test_merge_keeps_own_declarations_first(): void {
		$this->assertSame( "color: red;\npadding: 0;\n& .a {margin: 0}\n& .b {margin: 1px}", BlockCss::merge( "color: red\n& .a {margin: 0}", "padding: 0\n& .b {margin: 1px}" ) );
		$this->assertSame( '& .b {margin: 1px}', BlockCss::merge( '', '& .b {margin: 1px}' ) );
	}

	public function test_media_queries_go_to_the_screens_they_hold_for(): void {
		$breakpoints = array(
			'mobile' => 767,
			'tablet' => 1024,
		);
		$css         = "selector { color: red }\n@media (max-width: 1024px) { selector { padding: 0 } }\n@media screen and (max-width: 767px) { selector .a { margin: 0 } }\n@media screen { selector { color: blue } }";
		$out         = BlockCss::convert_screens( $css, $breakpoints );
		$this->assertSame( "color: red;\ncolor: blue;", $out['css'] );
		$this->assertSame( 'padding: 0;', $out['tablet'] );
		$this->assertSame( "padding: 0;\n& .a {margin: 0}", $out['mobile'] );
		$this->assertSame( '', $out['rest'] );
	}

	public function test_desktop_sizing_is_undone_on_smaller_screens(): void {
		$breakpoints = array(
			'mobile' => 767,
			'tablet' => 1024,
		);
		$out         = BlockCss::convert_screens( "@media screen and (min-width: 1024px){\n selector{\n    min-width: 900px;\n}\n}", $breakpoints );
		$this->assertSame( 'min-width: 900px;', $out['css'] );
		$this->assertSame( 'min-width:initial;', $out['tablet'] );
		$this->assertSame( 'min-width:initial;', $out['mobile'] );
		$this->assertSame( '', $out['rest'] );

		$tablet_up = BlockCss::convert_screens( '@media (min-width: 768px) { selector { max-width: 50% } }', $breakpoints );
		$this->assertSame( '', $tablet_up['tablet'], 'holds on tablets: nothing to undo there' );
		$this->assertSame( 'max-width:initial;', $tablet_up['mobile'] );
	}

	public function test_desktop_rules_that_cannot_be_undone_are_reported(): void {
		$breakpoints = array(
			'mobile' => 767,
			'tablet' => 1024,
		);
		$css         = "@media (min-width: 1025px) { selector { display: none } }\n@media (min-width: 1025px) { selector .a { width: 10px } }\n@media (min-width: 1025px) { selector { width: 10px !important } }\n@media (min-width: 1600px) { selector { width: 10px } }\n@media print { selector { color: red } }\n@media (orientation: landscape) { selector { width: 10px } }";
		$out         = BlockCss::convert_screens( $css, $breakpoints );
		$this->assertSame( '', $out['css'] );
		$this->assertSame( '', $out['tablet'] );
		$this->assertSame( '', $out['mobile'] );
		foreach ( array( 'display: none', 'selector .a { width: 10px }', '!important', '@media (min-width: 1600px)', '@media print', 'orientation' ) as $part ) {
			$this->assertStringContainsString( $part, $out['rest'] );
		}
	}

	public function test_markup_in_css_is_not_safe(): void {
		$this->assertFalse( BlockCss::is_safe( 'selector::before { content: "<b>" }' ) );
		$this->assertFalse( BlockCss::is_safe( 'selector { color: red } </style><script>' ) );
		$this->assertTrue( BlockCss::is_safe( '/* <br> */ selector { content: "a < b" }' ) );
	}
}

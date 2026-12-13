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
}

<?php
/**
 * Old theme CSS for the converted content (D86).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Theme\ThemeCss;
use PHPUnit\Framework\TestCase;

/**
 * Rule selection by used classes and IDs.
 */
final class ThemeCssTest extends TestCase {

	/**
	 * Only rules whose classes and IDs all occur in the content are kept.
	 */
	public function test_keeps_rules_for_used_names(): void {
		$names = ThemeCss::used_names(
			array(
				'<!-- wp:group {"className":"default-con alignwide has-text-color","anchor":"hero"} --><div id="hero" class="wp-block-group default-con"><!-- wp:heading {"className":"title-with-underline"} --><h2 class="wp-block-heading title-with-underline">A</h2><!-- /wp:heading --><p class="plain-html-class">B</p></div><!-- /wp:group -->',
			)
		);
		$css   = <<<'CSS'
/* comment .default-con { color: red } */
@import url("x.css");
@font-face { font-family: "Daw Sans"; src: url(fonts/daw.woff2); }
@font-face { font-family: "Unused"; src: url(fonts/unused.woff2); }
@keyframes grow { from { width: 0 } to { width: 100% } }
@keyframes other { from { opacity: 0 } }
.default-con { padding: 10rem 1rem; }
.title-with-underline::after, .elementor-heading-title { content: ""; animation: grow 1s; font-family: "Daw Sans"; }
#hero .missing, body { color: red; }
#hero { background: url('../img/bg.png'); }
@media (max-width: 767px) { .default-con { padding: 5rem 1rem; } .nope { color: blue; } }
@media print { .nope { display: none; } }
CSS;
		$out   = ThemeCss::extract( $css, $names, 'https://example.test/wp-content/themes/old/css/style.css' );
		$this->assertStringContainsString( '.default-con { padding: 10rem 1rem; }', $out );
		$this->assertStringContainsString( '.title-with-underline::after { content: ""; animation: grow 1s;', $out, 'unused selectors of a list are dropped' );
		$this->assertStringNotContainsString( 'elementor-heading-title', $out );
		$this->assertStringNotContainsString( 'color: red', $out, 'rules without classes or IDs, or with unused ones, are dropped' );
		$this->assertStringContainsString( "@media (max-width: 767px) {\n.default-con { padding: 5rem 1rem; }\n}", $out );
		$this->assertStringNotContainsString( 'print', $out );
		$this->assertStringContainsString( '@keyframes grow', $out );
		$this->assertStringNotContainsString( 'other', $out );
		$this->assertStringContainsString( 'url("https://example.test/wp-content/themes/old/css/fonts/daw.woff2")', $out );
		$this->assertStringNotContainsString( 'Unused', $out );
		$this->assertStringContainsString( 'url("https://example.test/wp-content/themes/old/css/../img/bg.png")', $out );
		$this->assertStringNotContainsString( '@import', $out );
		$this->assertSame( array( 'default-con', 'title-with-underline' ), array_keys( $names['classes'] ), 'only author classes, no generated ones' );
		$this->assertSame(
			":root {\n  --e-global-color-primary: #E8540E;\n}",
			ThemeCss::variables_rule(
				'.a { color: var(--e-global-color-primary); }',
				array(
					'--e-global-color-primary' => '#E8540E',
					'--e-global-color-text'    => '#FFFFFF',
				)
			)
		);
	}

	/**
	 * Builder variables used only by block CSS in the content are defined too.
	 */
	public function test_variables_used_by_block_css(): void {
		$content = '<!-- wp:group {"style":{"css":"\\u0026 a {color: var(\\u002d\\u002de-global-color-accent);}"}} --><div class="wp-block-group"></div><!-- /wp:group -->';
		$css     = ThemeCss::for_names(
			array(
				'classes' => array(),
				'ids'     => array(),
			),
			'no-such-theme',
			array(
				'--e-global-color-accent' => '#FEDC00',
				'--e-global-color-unused' => '#000000',
			),
			array(),
			array( $content )
		);
		$this->assertStringContainsString( '--e-global-color-accent: #FEDC00;', $css );
		$this->assertStringNotContainsString( 'unused', $css );
	}
}

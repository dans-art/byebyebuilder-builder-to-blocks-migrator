<?php
/**
 * Font Awesome icons from a builder's SVG font.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\FontAwesomeFont;
use PHPUnit\Framework\TestCase;

/**
 * FontAwesomeFont.
 */
final class FontAwesomeFontTest extends TestCase {

	public function test_glyph_becomes_inline_svg(): void {
		$file = (string) tempnam( sys_get_temp_dir(), 'fa' );
		file_put_contents( // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			$file,
			'<svg><defs><font id="FA" horiz-adv-x="512"><font-face font-family="FA" units-per-em="512" ascent="448" descent="-64" />'
			. '<glyph glyph-name="phone-alt" unicode="&#xf879;" d="M497 86 l-24 -104z" />'
			. '<glyph glyph-name="wide" horiz-adv-x="640" d="M0 0h640v448z" />'
			. '<glyph glyph-name="bad" d="M0 0 url(x)" /></font></defs></svg>'
		);
		$font = new FontAwesomeFont(
			array(
				'solid'  => $file,
				'brands' => $file,
			)
		);
		$this->assertSame(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 512 512" aria-hidden="true" focusable="false"><path transform="matrix(1 0 0 -1 0 448)" d="M497 86 l-24 -104z"></path></svg>',
			$font->svg( 'fa-phone-alt fas' )
		);
		$this->assertStringContainsString( 'viewBox="0 0 640 512"', $font->svg( 'fab fa-wide' ) );
		$this->assertSame( '', $font->svg( 'fas fa-bad' ), 'path data with other content is left out' );
		$this->assertSame( '', $font->svg( 'far fa-phone-alt' ), 'no regular font' );
		$this->assertSame( '', $font->svg( 'fas fa-unknown' ) );
		unlink( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
	}
}

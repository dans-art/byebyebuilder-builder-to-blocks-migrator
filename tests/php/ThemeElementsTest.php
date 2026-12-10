<?php
/**
 * Theme elements → core theme structures (D50). Elementor Pro theme widgets
 * are tested in ByeByeBuilder Pro (D64).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Convert\ConversionResult;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\Source\Avada\AvadaTheme;
use PHPUnit\Framework\TestCase;

/**
 * Builds theme widgets from normalized props; nothing is written (dry: no menu posts).
 */
final class ThemeElementsTest extends TestCase {

	/**
	 * Avada element node.
	 *
	 * @param string                $tag  Tag.
	 * @param array<string, string> $atts Attributes.
	 */
	private static function avada( string $tag, array $atts = array() ): Node {
		return new Node( 'theme_element', new SourceInfo( 'avada', $tag, 'a-' . $tag ), AvadaTheme::props( $tag, $atts ) );
	}

	/**
	 * Converts nodes.
	 *
	 * @param array<int, Node> $nodes Nodes.
	 * @param string           $wp    Target version.
	 */
	private static function convert( array $nodes, string $wp = '7.1' ): ConversionResult {
		$post = new \WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'page',
				'post_content' => '',
			)
		);
		$doc  = new Document( 0, 'avada', '7', $nodes );
		return Converter::create( null, 'twentytwentyfive', true, array(), $wp )->convert( $doc, $post );
	}

	/**
	 * Notes of the first report row.
	 *
	 * @param ConversionResult $result Result.
	 */
	private static function notes( ConversionResult $result ): string {
		return implode( ' | ', array_merge( ...array_map( static fn( array $row ): array => (array) $row['notes'], $result->rows ) ) );
	}

	/**
	 * A missing menu becomes an empty navigation block.
	 */
	public function test_missing_menu(): void {
		$missing = self::convert( array( self::avada( 'fusion_menu', array( 'menu' => 'no-such-menu' ) ) ) );
		$this->assertStringContainsString( '<!-- wp:navigation /-->', $missing->markup );
		$this->assertStringContainsString( 'menu not found', self::notes( $missing ) );
	}

	/**
	 * Archive posts follow the main query.
	 */
	public function test_archive_posts_inherit(): void {
		$result = self::convert( array( self::avada( 'fusion_tb_archives', array( 'excerpt' => 'no' ) ) ) );
		$this->assertStringContainsString( '"inherit":true', $result->markup );
		$this->assertStringNotContainsString( 'wp:post-excerpt', $result->markup );
		$this->assertStringContainsString( 'wp:query-pagination-numbers', $result->markup );
	}

	/**
	 * Post info / meta: supported items become blocks, the rest is reported.
	 */
	public function test_post_meta(): void {
		$result = self::convert( array( self::avada( 'fusion_tb_meta', array( 'meta' => 'author,published_date,modified_date,categories,read_time' ) ) ), '7.1' );
		$markup = $result->markup;
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( 'wp:post-author-name', $markup );
		$this->assertStringContainsString( '"field":"modified"', $markup );
		$this->assertStringContainsString( '<!-- wp:post-terms {"term":"category"} /-->', $markup );
		$this->assertStringNotContainsString( 'read_time', $markup );

		$legacy = self::convert( array( self::avada( 'fusion_tb_meta', array( 'meta' => 'modified_date' ) ) ), '6.6' );
		$this->assertStringContainsString( '"displayType":"modified"', $legacy->markup );
	}

	/**
	 * Comments.
	 */
	public function test_comments(): void {
		$result = self::convert( array( self::avada( 'fusion_tb_comments' ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( 'wp:comment-template', $result->markup );
		$this->assertStringContainsString( 'wp:post-comments-form', $result->markup );
	}
}

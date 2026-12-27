<?php
/**
 * Theme elements → core theme structures. Elementor Pro theme widgets
 * are tested in ByeByeBuilder Pro.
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
	 * A missing menu on a site without menus becomes an empty navigation block.
	 */
	public function test_missing_menu(): void {
		add_filter( 'wp_get_nav_menus', '__return_empty_array' );
		$missing = self::convert( array( self::avada( 'fusion_menu', array( 'menu' => 'no-such-menu' ) ) ) );
		remove_filter( 'wp_get_nav_menus', '__return_empty_array' );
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
	 * Project details list each term on its own line where block CSS exists.
	 */
	public function test_project_details_list_terms_one_per_line(): void {
		$result = self::convert( array( self::avada( 'fusion_tb_project_details' ) ), '7.1' );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '\u0026 a{display:block}', $result->markup );
		$this->assertStringContainsString( '.wp-block-post-terms__separator{display:none}', $result->markup );

		$css = \WP_Theme_JSON::process_blocks_custom_css( '& a{display:block}& .wp-block-post-terms__prefix{display:block}', '.x' );
		$this->assertStringContainsString( ':root :where(.x a){display:block}', $css );

		$legacy = self::convert( array( self::avada( 'fusion_tb_project_details' ) ), '6.9' );
		$this->assertStringNotContainsString( 'display:block', $legacy->markup );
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
		$this->assertStringContainsString( '<!-- wp:post-terms {"term":"category","prefix":', $markup );
		$this->assertStringNotContainsString( 'read_time', $markup );
		$this->assertStringContainsString( 'wp:post-time-to-read', $markup, 'reading time' );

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

	/**
	 * Inline menu links keep their IDs; an unsized image label gets a size;
	 * the text color goes into the navigation's own color attribute.
	 */
	public function test_inline_menu_links(): void {
		$styles = new \ByeByeBuilder\IR\StyleSet();
		$styles->set( 'base', 'color.text', '#123456' );
		$node   = new Node(
			'theme_element',
			new SourceInfo( 'elementor', 'mega-menu', 'm1' ),
			array(
				'kind'    => 'menu',
				'justify' => 'right',
				'items'   => array(
					array(
						'label' => 'Home',
						'url'   => 'https://example.test/',
					),
					array(
						'label'  => "<img src='https://example.test/logo.svg' alt=\"Logo\">",
						'url'    => 'https://example.test/',
						'anchor' => 'logo-company',
					),
				),
			),
			$styles
		);
		$result = self::convert( array( $node ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"customTextColor":"#123456"', $result->markup );
		$this->assertStringContainsString( '"anchor":"logo-company"', $result->markup );
		$this->assertStringContainsString( 'img style=\\u0022height:2em;width:auto;max-width:none;vertical-align:middle\\u0022', $result->markup );
		$this->assertStringContainsString( '"isTopLevelLink":true', $result->markup );
	}

	/**
	 * A menu with a line between its links (Elementor's mega menu divider)
	 * gets it as block custom CSS, in the middle of the space between links.
	 */
	public function test_menu_divider_between_links(): void {
		$node   = new Node(
			'theme_element',
			new SourceInfo( 'elementor', 'mega-menu', 'm2' ),
			array(
				'kind'    => 'menu',
				'gap'     => '32px',
				'divider' => array(
					'color'  => '#FEDC00',
					'width'  => '',
					'height' => '18px',
					'style'  => '',
				),
				'items'   => array(
					array(
						'label' => 'Home',
						'url'   => 'https://example.test/',
					),
					array(
						'label' => 'About',
						'url'   => 'https://example.test/about/',
					),
				),
			)
		);
		$result = self::convert( array( $node ), '7.2' );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"blockGap":"32px"', $result->markup );
		$this->assertStringContainsString( 'right:calc((32px + 2px) / -2);height:18px', $result->markup );
		$this->assertStringContainsString( 'border-inline-start:2px solid #FEDC00', $result->markup );
		$this->assertStringContainsString( '.is-menu-open .wp-block-navigation__container\\u003e.wp-block-navigation-item::after{content:none}', $result->markup );
	}
}

<?php
/**
 * Template markup from planned parts.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Blocks\Factory;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Theme\TemplateBuilder;
use ByeByeBuilder\Theme\ThemeFiles;
use ByeByeBuilder\Theme\ThemePart;
use PHPUnit\Framework\TestCase;

/**
 * Uses the installed Twenty Twenty-Five theme as the target.
 */
final class TemplateBuilderTest extends TestCase {

	/**
	 * Block factory.
	 *
	 * @var Factory
	 */
	private Factory $factory;

	/**
	 * Builder under test.
	 *
	 * @var TemplateBuilder
	 */
	private TemplateBuilder $builder;

	/**
	 * Sets up the builder for Twenty Twenty-Five.
	 */
	protected function setUp(): void {
		if ( ! wp_get_theme( 'twentytwentyfive' )->exists() ) {
			$this->markTestSkipped( 'Twenty Twenty-Five is not installed.' );
		}
		$this->factory = new Factory( Capabilities::for_site( '7.1' ) );
		$this->builder = new TemplateBuilder( $this->factory, new ThemeFiles( 'twentytwentyfive' ), true );
	}

	/**
	 * Planned template.
	 *
	 * @param string         $slug      Slug.
	 * @param string         $header    Header part slug ('' = none).
	 * @param string         $footer    Footer part slug ('' = none).
	 * @param ThemePart|null $title_bar Title bar part.
	 * @param ThemePart|null $body      Body part.
	 * @return array{slug: string, header: string, footer: string, title_bar: ThemePart|null, body: ThemePart|null}
	 */
	private static function template( string $slug, string $header, string $footer, ?ThemePart $title_bar = null, ?ThemePart $body = null ): array {
		return array(
			'slug'      => $slug,
			'header'    => $header,
			'footer'    => $footer,
			'title_bar' => $title_bar,
			'body'      => $body,
		);
	}

	/**
	 * Part stub.
	 *
	 * @param int    $id   ID.
	 * @param string $role Role.
	 */
	private static function part( int $id, string $role ): ThemePart {
		return new ThemePart( $id, 'elementor', $role, 'Part ' . $id, array() );
	}

	/**
	 * Parsed top-level blocks without whitespace.
	 *
	 * @param string $markup Markup.
	 * @return array<int, array<string, mixed>>
	 */
	private static function top( string $markup ): array {
		return array_values( array_filter( parse_blocks( $markup ), static fn( array $block ): bool => null !== $block['blockName'] ) );
	}

	/**
	 * The theme template (or its fallback) is the base.
	 */
	public function test_base_follows_the_hierarchy(): void {
		$this->assertSame( 'page', $this->builder->base( 'page' ) );
		$this->assertSame( 'page', $this->builder->base( 'page-about' ) );
		$this->assertSame( 'single', $this->builder->base( 'single-post-hello' ) );
		$this->assertSame( 'archive', $this->builder->base( 'category-news' ) );
		$this->assertSame( 'search', $this->builder->base( 'search' ) );
	}

	/**
	 * Header swapped, footer removed, editor spacing, no theme attribute.
	 */
	public function test_swaps_and_removes_parts(): void {
		$built  = $this->builder->build( self::template( 'page-about', 'header-shop', '' ), array() );
		$markup = $built['markup'];
		$this->assertSame( 'page', $built['base'] );
		$this->assertSame( array(), $built['errors'] );
		$this->assertStringContainsString( '<!-- wp:template-part {"slug":"header-shop"} /-->', $markup );
		$this->assertStringNotContainsString( '"slug":"footer"', $markup );
		$this->assertStringNotContainsString( '"theme"', $markup );
		$this->assertDoesNotMatchRegularExpression( '/-->\n\t/', $markup, 'theme indentation is removed' );
		$this->assertSame( $markup, serialize_blocks( parse_blocks( $markup ) ), 'serialization is stable' );
		$this->assertSame( 'core/template-part', self::top( $markup )[0]['blockName'] );
	}

	/**
	 * Without changes the base is kept, apart from spacing.
	 */
	public function test_keeps_the_theme_design(): void {
		$markup = $this->builder->build( self::template( 'page', 'header', 'footer' ), array() )['markup'];
		$names  = array_column( self::top( $markup ), 'blockName' );
		$theme  = array_column( self::top( (string) ( new ThemeFiles( 'twentytwentyfive' ) )->template( 'page' ) ), 'blockName' );
		$this->assertSame( $theme, $names );
	}

	/**
	 * The title bar goes first into the theme's main group.
	 */
	public function test_title_bar_goes_into_main(): void {
		$bar    = self::part( 7, ThemePart::TITLE_BAR );
		$blocks = array( $this->factory->make( 'core/post-title', array( 'level' => 1 ) ) );
		$markup = $this->builder->build( self::template( 'page', 'header', 'footer', $bar ), array( 7 => $blocks ) )['markup'];
		$main   = null;
		foreach ( self::top( $markup ) as $block ) {
			if ( 'main' === ( $block['attrs']['tagName'] ?? '' ) ) {
				$main = $block;
			}
		}
		$this->assertNotNull( $main );
		$this->assertSame( 'core/post-title', $main['innerBlocks'][0]['blockName'] );
		$this->assertSame( count( $main['innerBlocks'] ), count( array_filter( $main['innerContent'], 'is_null' ) ) );
		$this->assertSame( $markup, serialize_blocks( parse_blocks( $markup ) ) );
	}

	/**
	 * A converted body: header part, main group, footer part.
	 */
	public function test_body_template(): void {
		$body   = self::part( 9, ThemePart::BODY );
		$blocks = array( $this->factory->make( 'core/post-content', array() ) );
		$built  = $this->builder->build( self::template( 'front-page', 'header', 'footer-en', null, $body ), array( 9 => $blocks ) );
		$top    = self::top( $built['markup'] );
		$this->assertSame( '', $built['base'] );
		$this->assertSame( array(), $built['errors'] );
		$this->assertSame( array( 'core/template-part', 'core/group', 'core/template-part' ), array_column( $top, 'blockName' ) );
		$this->assertSame( 'header', $top[0]['attrs']['tagName'] );
		$this->assertSame( 'main', $top[1]['attrs']['tagName'] );
		$this->assertSame( 'core/post-content', $top[1]['innerBlocks'][0]['blockName'] );
		$this->assertSame( 'footer-en', $top[2]['attrs']['slug'] );
	}

	/**
	 * A body that places header and footer itself (template widgets) keeps
	 * them around <main>; its empty wrapper goes, the condition parts are not added.
	 */
	public function test_body_parts_move_out_of_main(): void {
		$body    = self::part( 9, ThemePart::BODY );
		$header  = $this->factory->make(
			'core/template-part',
			array(
				'slug'    => 'header-elementor',
				'tagName' => 'header',
			)
		);
		$footer  = $this->factory->make(
			'core/template-part',
			array(
				'slug'    => 'footer-elementor',
				'tagName' => 'footer',
			)
		);
		$wrapper = $this->factory->make( 'core/group', array( 'layout' => array( 'type' => 'default' ) ), array( $header, $this->factory->make( 'core/post-content', array() ), $footer ) );
		$built   = $this->builder->build( self::template( 'front-page', 'header', 'footer', null, $body ), array( 9 => array( $wrapper ) ) );
		$top     = self::top( $built['markup'] );
		$this->assertSame( array( 'core/template-part', 'core/group', 'core/template-part' ), array_column( $top, 'blockName' ) );
		$this->assertSame( 'header-elementor', $top[0]['attrs']['slug'] );
		$this->assertSame( 'footer-elementor', $top[2]['attrs']['slug'] );
		$this->assertSame( 'core/group', $top[1]['innerBlocks'][0]['blockName'] );
		$this->assertSame( array( 'core/post-content' ), array_column( $top[1]['innerBlocks'][0]['innerBlocks'], 'blockName' ) );
	}

	/**
	 * A template for pages that hide their title leaves out the theme's post title.
	 */
	public function test_hidden_title_is_left_out(): void {
		$with    = $this->builder->build( self::template( 'page-about', 'header', 'footer' ), array() )['markup'];
		$without = $this->builder->build( self::template( 'page-about', 'header', 'footer' ), array(), array( 'core/post-title' ) )['markup'];
		$this->assertStringContainsString( '<!-- wp:post-title', $with );
		$this->assertStringNotContainsString( '<!-- wp:post-title', $without );
		$this->assertStringContainsString( '<!-- wp:post-content', $without );
		$this->assertSame( $without, serialize_blocks( parse_blocks( $without ) ), 'serialization is stable' );
	}

	/**
	 * Templates that only reference a theme pattern are expanded, so their parts and title can be changed.
	 */
	public function test_theme_patterns_are_expanded(): void {
		if ( ! wp_get_theme( 'ipsum' )->exists() ) {
			$this->markTestSkipped( 'Ipsum is not installed.' );
		}
		$files  = new ThemeFiles( 'ipsum' );
		$markup = (string) $files->template( 'page' );
		$this->assertStringNotContainsString( '<!-- wp:pattern {"slug":"ipsum/', $markup );
		$this->assertStringContainsString( '<!-- wp:template-part {"slug":"header"} /-->', $markup );
		$this->assertStringContainsString( '<!-- wp:post-title', $markup );
		$this->assertStringNotContainsString( '<?php', $markup );
		$builder = new TemplateBuilder( $this->factory, $files, true );
		$built   = $builder->build( self::template( 'front-page', 'header-home', 'footer' ), array(), array( 'core/post-title' ) )['markup'];
		$this->assertStringContainsString( '<!-- wp:template-part {"slug":"header-home"} /-->', $built );
		$this->assertStringNotContainsString( '<!-- wp:post-title', $built );
	}

	/**
	 * A side header: a fixed-width column beside main and footer, on either
	 * side; a header on top stays as it is.
	 */
	public function test_side_header_goes_beside_the_page(): void {
		$body   = self::part( 9, ThemePart::BODY );
		$blocks = array( $this->factory->make( 'core/post-content', array() ) );
		$markup = $this->builder->build( self::template( 'front-page', 'header', 'footer', null, $body ), array( 9 => $blocks ) )['markup'];
		$this->assertSame( $markup, $this->builder->beside_header( $markup, array() ) );

		$left    = $this->builder->beside_header(
			$markup,
			array(
				'side'  => 'left',
				'width' => '320px',
			)
		);
		$top     = self::top( $left );
		$columns = $top[0]['innerBlocks'];
		$this->assertSame( array( 'core/columns' ), array_column( $top, 'blockName' ) );
		$this->assertSame( '320px', $columns[0]['attrs']['width'] );
		$this->assertStringContainsString( 'flex-basis:320px', $columns[0]['innerHTML'] );
		$this->assertSame( array( 'core/template-part' ), array_column( $columns[0]['innerBlocks'], 'blockName' ) );
		$this->assertSame( array( 'core/group', 'core/template-part' ), array_column( $columns[1]['innerBlocks'], 'blockName' ) );
		$this->assertSame( $left, serialize_blocks( parse_blocks( $left ) ), 'serialization is stable' );

		$right   = $this->builder->beside_header(
			$markup,
			array(
				'side'  => 'right',
				'width' => '280px',
			)
		);
		$columns = self::top( $right )[0]['innerBlocks'];
		$this->assertSame( '280px', $columns[1]['attrs']['width'] );
		$this->assertSame( 'core/group', $columns[0]['innerBlocks'][0]['blockName'] );

		$swapped = $this->builder->build( self::template( 'page', 'header-shop', 'footer' ), array() )['markup'];
		$beside  = self::top(
			$this->builder->beside_header(
				$swapped,
				array(
					'side'  => 'left',
					'width' => '300px',
				)
			)
		);
		$this->assertSame( 'header-shop', $beside[0]['innerBlocks'][0]['innerBlocks'][0]['attrs']['slug'], 'a theme template is wrapped too' );
	}
}

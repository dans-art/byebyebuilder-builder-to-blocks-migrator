<?php
/**
 * Conversion engine: builders, version rules, report rows (§6, §7).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Convert\ConversionResult;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\Convert\RichText;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\IR\StyleSet;
use ByeByeBuilder\IR\Visibility;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use PHPUnit\Framework\TestCase;

/**
 * Converts hand-built IR documents for several target versions.
 */
final class ConverterTest extends TestCase {

	/**
	 * Node helper.
	 *
	 * @param string               $type     IR type.
	 * @param array<string, mixed> $props    Props.
	 * @param array<int, Node>     $children Children.
	 * @param string               $path     Path.
	 * @param StyleSet|null        $styles   Styles.
	 * @param Visibility|null      $vis      Visibility.
	 */
	private static function node( string $type, array $props = array(), array $children = array(), string $path = '0', ?StyleSet $styles = null, ?Visibility $vis = null ): Node {
		return new Node( $type, new SourceInfo( 'avada', 'test_' . $type, 'id-' . $path ), $props, $styles ?? new StyleSet(), $vis ?? new Visibility(), $children, array(), $path );
	}

	/**
	 * Converts nodes for a target version.
	 *
	 * @param array<int, Node>     $nodes         Nodes.
	 * @param string               $wp            Target version.
	 * @param array<string, mixed> $page_settings Page settings.
	 */
	private static function convert( array $nodes, string $wp = '7.1', array $page_settings = array() ): ConversionResult {
		$post = new WP_Post( (object) array( 'ID' => 0, 'post_type' => 'page', 'post_content' => '' ) );
		$doc  = new Document( 0, 'avada', '7.17', $nodes, $page_settings );
		return Converter::create( null, 'twentytwentyfive', true, array(), $wp )->convert( $doc, $post );
	}

	public function test_rich_text_matches_editor_output(): void {
		$this->assertSame( '<a href="x  y" target="_blank">a</a> <span>b</span><br>c &amp; d&nbsp;e &amp;amp; f', RichText::normalize( "<a  href=\"x  y\" target=\"_blank\" >a</a> <span >b</span><br />\nc & d\u{00A0}e &amp;amp; f" ) );
		$this->assertSame( 'Hello <strong>you</strong>', RichText::normalize( '<p>Hello <strong onclick="x()">you</strong></p>', true ) );
	}

	public function test_top_level_container_is_full_width_with_wide_content(): void {
		$result = self::convert( array( self::node( 'container', array( 'layout' => 'legacy' ), array( self::node( 'heading', array( 'text' => 'Hi', 'level' => 2 ), array(), '0/0' ) ) ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:group {"layout":{"type":"constrained","contentSize":"var(\\u002d\\u002dwp\\u002d\\u002dstyle\\u002d\\u002dglobal\\u002d\\u002dwide-size)"},"align":"full"} -->', $result->markup );
		$this->assertSame( array( 'mapped' => 2 ), $result->counts() );
	}

	public function test_plain_nested_container_is_unwrapped(): void {
		$inner  = self::node( 'container', array( 'layout' => 'legacy' ), array( self::node( 'heading', array( 'text' => 'Hi' ), array(), '0/0/0' ) ), '0/0' );
		$result = self::convert( array( self::node( 'container', array(), array( $inner ) ) ) );
		$this->assertSame( 1, substr_count( $result->markup, '<!-- wp:group' ) );
	}

	public function test_columns_wider_than_a_row_are_split_and_full_columns_unwrapped(): void {
		$column  = static fn( string $width, string $path ): Node => self::node( 'column', array( 'width' => $width ), array( self::node( 'heading', array( 'text' => $width ), array(), $path . '/0' ) ), $path );
		$columns = self::node( 'columns', array(), array( $column( '50%', '0/0' ), $column( '50%', '0/1' ), $column( '100%', '0/2' ) ), '0' );
		$result  = self::convert( array( $columns ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertSame( 1, substr_count( $result->markup, '<!-- wp:columns' ) );
		$this->assertSame( 2, substr_count( $result->markup, '<!-- wp:column {"width":"50%"}' ) );
		$this->assertStringContainsString( 'columns wider than 100% split into rows', implode( ' ', $result->rows[0]['notes'] ) );
	}

	public function test_heading_link_and_text_styles(): void {
		$styles = ( new StyleSet() )->set( 'base', 'typography.fontSize', '22px' );
		$boxed  = ( new StyleSet() )->set( 'base', 'spacing.padding.top', '13px' );
		$result = self::convert(
			array(
				self::node( 'heading', array( 'text' => 'Go', 'level' => 3, 'link' => 'https://example.test/', 'target' => '_blank' ) ),
				self::node( 'text', array( 'html' => 'Styled' ), array(), '1', $styles ),
				self::node( 'text', array( 'html' => 'Boxed' ), array(), '2', $boxed ),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<h3 class="wp-block-heading"><a href="https://example.test/" target="_blank" rel="noreferrer noopener">Go</a></h3>', $result->markup );
		$this->assertStringContainsString( '<!-- wp:paragraph {"style":{"typography":{"fontSize":"22px"}}} -->', $result->markup );
		$this->assertStringContainsString( '<!-- wp:group {"layout":{"type":"default"},"style":{"spacing":{"padding":{"top":"13px"}}}} -->', $result->markup );
	}

	public function test_form_placeholder_is_hidden_from_69(): void {
		$form = self::node( 'form', array( 'label' => 'Contact' ) );
		$this->assertStringNotContainsString( 'blockVisibility', self::convert( array( $form ), '6.6' )->markup );
		$this->assertStringContainsString( '"blockVisibility":false', self::convert( array( $form ), '6.9' )->markup );
	}

	public function test_hidden_element_is_left_out_before_69(): void {
		$hidden = self::node( 'heading', array( 'text' => 'Secret' ), array(), '0', null, new Visibility( false, false, false ) );
		$old    = self::convert( array( $hidden ), '6.8' );
		$this->assertSame( '', $old->markup );
		$this->assertSame( 'omitted', $old->rows[0]['result'] );
		$this->assertStringContainsString( '"blockVisibility":false', self::convert( array( $hidden ), '6.9' )->markup );
	}

	public function test_query_tax_format_follows_version(): void {
		$term = get_term_by( 'id', (int) get_option( 'default_category' ), 'category' );
		$this->assertInstanceOf( WP_Term::class, $term );
		$grid = self::node(
			'post_grid',
			array(
				'query'   => array( 'cat_slug' => $term->slug ),
				'columns' => 3,
				'title'   => true,
			)
		);
		$this->assertStringContainsString( '"taxQuery":{"category":[' . $term->term_id . ']}', self::convert( array( $grid ), '6.9' )->markup );
		$this->assertStringContainsString( '"taxQuery":{"include":{"category":[' . $term->term_id . ']}}', self::convert( array( $grid ), '7.0' )->markup );
	}

	public function test_page_css_migrates_from_70_and_is_reported_before(): void {
		$nodes = array( self::node( 'heading', array( 'text' => 'A' ) ), self::node( 'heading', array( 'text' => 'B' ), array(), '1' ) );
		$css   = array( 'custom_css' => 'selector h2 { color: red; }' );
		$new   = self::convert( $nodes, '7.0', $css );
		$old   = self::convert( $nodes, '6.9', $css );
		$this->assertStringContainsString( '"css":"\\u0026 h2 { color: red; }"', $new->markup );
		$this->assertSame( '', $new->page_css_reported );
		$this->assertSame( 'selector h2 { color: red; }', $old->page_css_reported );
	}

	public function test_anchor_only_where_the_block_supports_it(): void {
		$caps = Capabilities::for_site( '6.9' );
		$this->assertFalse( $caps->supports_anchor( 'core/embed' ) );
		$this->assertTrue( Capabilities::for_site( '7.0' )->supports_anchor( 'core/embed' ) );
		$this->assertFalse( Capabilities::for_site( '7.1' )->supports_anchor( 'core/html' ) );
		$video = self::node( 'video', array( 'host' => 'youtube', 'url' => 'https://www.youtube.com/watch?v=x', 'anchor' => 'clip' ) );
		$this->assertStringNotContainsString( 'clip', self::convert( array( $video ), '6.9' )->markup );
		$this->assertStringContainsString( 'id="clip"', self::convert( array( $video ), '7.0' )->markup );
	}

	public function test_elementor_element_html_by_data_id(): void {
		$html = '<div data-id="a1"><div data-id="b2"><p>Inner</p></div><span>x</span></div>';
		$this->assertSame( '<div data-id="b2"><p>Inner</p></div>', ElementorAdapter::element_html( $html, 'b2' ) );
		$this->assertSame( '', ElementorAdapter::element_html( $html, 'zz' ) );
	}

	public function test_unknown_without_adapter_records_a_fallback(): void {
		$result = self::convert( array( self::node( 'unknown' ) ) );
		$this->assertSame( 'html', $result->rows[0]['result'] );
		$this->assertContains( 'builder not active, element could not be rendered', $result->rows[0]['notes'] );
	}
}

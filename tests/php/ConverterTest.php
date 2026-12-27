<?php
/**
 * Conversion engine: builders, version rules, report rows.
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
		$post = new WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'page',
				'post_content' => '',
			)
		);
		$doc  = new Document( 0, 'avada', '7.17', $nodes, $page_settings );
		return Converter::create( null, 'twentytwentyfive', true, array(), $wp )->convert( $doc, $post );
	}

	public function test_rich_text_matches_editor_output(): void {
		$this->assertSame( '<a href="x  y" target="_blank">a</a> <span>b</span><br>c &amp; d&nbsp;e &amp;amp; f', RichText::normalize( "<a  href=\"x  y\" target=\"_blank\" >a</a> <span >b</span><br />\nc & d\u{00A0}e &amp;amp; f" ) );
		$this->assertSame( 'Hello <strong>you</strong>', RichText::normalize( '<p>Hello <strong onclick="x()">you</strong></p>', true ) );
	}

	public function test_top_level_container_is_full_width_with_wide_content(): void {
		$result = self::convert(
			array(
				self::node(
					'container',
					array( 'layout' => 'legacy' ),
					array(
						self::node(
							'heading',
							array(
								'text'  => 'Hi',
								'level' => 2,
							),
							array(),
							'0/0'
						),
					)
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:group {"layout":{"type":"constrained","contentSize":"var(\\u002d\\u002dwp\\u002d\\u002dstyle\\u002d\\u002dglobal\\u002d\\u002dwide-size)"},"align":"full","style":{"spacing":{"margin":{"top":"0"}}}} -->', $result->markup, 'sections sit flush: no block gap above' );
		$this->assertSame( array( 'mapped' => 2 ), $result->counts() );
	}

	public function test_floating_header_lies_over_the_next_section(): void {
		$heading = self::node( 'heading', array( 'text' => 'Hi' ), array(), '0/0' );
		$header  = static fn( array $floats, string $z = '' ): Node => self::node(
			'container',
			array( 'layout' => 'legacy' ) + array( 'floats' => $floats ) + ( '' === $z ? array() : array( 'z_index' => $z ) ),
			array( $heading )
		);

		// On every screen: positioning CSS on the section itself.
		$result = self::convert(
			array(
				$header(
					array(
						'base'   => true,
						'tablet' => true,
						'mobile' => true,
					),
					'2005'
				),
			),
			'7.2'
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"css":"position:absolute;top:auto;width:100%;box-sizing:border-box;z-index:2005;"', $result->markup );
		$this->assertStringNotContainsString( '@tablet', $result->markup );

		// Desktop and tablet only: phones keep it in the page.
		$result = self::convert(
			array(
				$header(
					array(
						'base'   => true,
						'tablet' => true,
						'mobile' => false,
					)
				),
			),
			'7.2'
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( 'z-index:10;', $result->markup, 'a default stacking level' );
		$this->assertStringContainsString( '"@mobile":{"css":"\u0026{position:static;width:auto;}"}', $result->markup );

		// Before 7.2 there is no CSS per screen: it floats everywhere, the phone change is reported.
		$result = self::convert(
			array(
				$header(
					array(
						'base'   => true,
						'tablet' => true,
						'mobile' => false,
					)
				),
			),
			'7.1'
		);
		$this->assertStringContainsString( 'position:absolute', $result->markup );
		$this->assertStringNotContainsString( '@mobile', $result->markup );
	}

	public function test_social_icon_corners(): void {
		$links  = array(
			array(
				'service' => 'facebook',
				'url'     => 'https://facebook.com/x',
			),
		);
		$social = static fn( array $look ): Node => self::node( 'social_links', array( 'links' => $links ) + $look );

		$result = self::convert( array( $social( array( 'radius' => '4px' ) ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"css":"\u0026 .wp-block-social-link{border-radius:4px}"', $result->markup );

		// Round boxes and icons without a box keep core's look.
		foreach ( array(
			array( 'radius' => '50%' ),
			array( 'radius' => '' ),
			array(
				'radius' => '0',
				'look'   => 'plain',
			),
		) as $look ) {
			$this->assertStringNotContainsString( 'border-radius', self::convert( array( $social( $look ) ) )->markup );
		}
		// Square corners; a value that is no length is left out.
		$this->assertStringContainsString( 'border-radius:0}', self::convert( array( $social( array( 'radius' => '0' ) ) ) )->markup );
		$this->assertStringNotContainsString( 'border-radius', self::convert( array( $social( array( 'radius' => '4px;color:red' ) ) ) )->markup );
	}

	public function test_list_icons_are_drawn_with_block_css(): void {
		$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path d="M0 0h10v10z"></path></svg>';
		$mail = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 10"><path d="M0 0h20v10z"></path></svg>';
		$list = static fn( array $icons, array $more = array() ): Node => self::node(
			'list',
			array(
				'items'     => array( 'One', 'Two' ),
				'marker'    => 'bullet',
				'icons'     => $icons,
				'icon_look' => array(
					'size'  => '14px',
					'gap'   => '8.5px',
					'color' => '#ff0000',
				),
			) + $more
		);

		// One icon for all items: one rule, painted in the icon color, lines hang.
		$result = self::convert( array( $list( array( $svg, $svg ) ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:list {"style":{"css":"list-style:none;padding-inline-start:0;', $result->markup );
		$this->assertStringContainsString( 'li{padding-inline-start:calc(14px + 8.5px);text-indent:calc(-1 * (14px + 8.5px))}', $result->markup );
		$this->assertStringContainsString( 'background-size:contain;background-image:url(\u0022data:image/svg+xml,%3Csvg%20fill%3D%22%23ff0000%22', $result->markup );
		$this->assertStringNotContainsString( 'nth-child', $result->markup );

		// Icons of their own; an item without one has none.
		$result = self::convert( array( $list( array( $mail, '' ) ) ) );
		$this->assertStringContainsString( 'li:nth-child(1)::before{background-image:url(', $result->markup );
		$this->assertStringContainsString( 'li:nth-child(2)::before{content:none}', $result->markup );

		// Items side by side: on the paragraphs of the row.
		$result = self::convert( array( $list( array( $svg, $mail ), array( 'inline' => true ) ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '\u0026 \u003e :nth-child(2)::before{background-image:', $result->markup );
		$this->assertStringNotContainsString( 'list-style:none', $result->markup );

		// Before block custom CSS the list keeps its bullets.
		$result = self::convert( array( $list( array( $svg, $svg ) ) ), '6.9' );
		$this->assertStringNotContainsString( '::before', $result->markup );
		$this->assertStringContainsString( '<!-- wp:list', $result->markup );
	}

	public function test_button_icon_before_or_after_the_text(): void {
		$svg    = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><path d="M0 0h10v10z"></path></svg>';
		$button = static fn( bool $after ): Node => self::node(
			'button',
			array(
				'text'       => 'Go',
				'url'        => 'https://example.test/',
				'icon_svg'   => $svg,
				'icon_after' => $after,
				'icon_gap'   => '8px',
			)
		);
		$result = self::convert( array( $button( false ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"css":"\u0026 .wp-block-button__link{display:inline-flex;align-items:center;justify-content:center}\u0026 .wp-block-button__link::before{content:\u0022\u0022;flex-shrink:0;width:1em;height:1em;margin-inline-end:8px;background-color:currentColor;mask:url(', $result->markup );
		$this->assertStringContainsString( 'wp-element-button" href="https://example.test/"><span>Go</span></a>', $result->markup, 'label in one span beside the icon' );
		$this->assertStringContainsString( 'wp-block-button__link::after{', self::convert( array( $button( true ) ) )->markup );
		$this->assertStringContainsString( '>Go</a>', self::convert( array( $button( false ) ), '6.9' )->markup, 'no span without the icon' );
		$this->assertStringNotContainsString( '::before', self::convert( array( $button( false ) ), '6.9' )->markup, 'no icon before block custom CSS' );
	}

	public function test_gallery_columns_on_phones_and_tablets(): void {
		$images  = array(
			array(
				'id'  => 0,
				'url' => 'https://example.test/a.jpg',
			),
			array(
				'id'  => 0,
				'url' => 'https://example.test/b.jpg',
			),
			array(
				'id'  => 0,
				'url' => 'https://example.test/c.jpg',
			),
		);
		$gallery = static fn( int $tablet, int $mobile ): Node => self::node(
			'gallery',
			array(
				'images'         => $images,
				'columns'        => 3,
				'columns_tablet' => $tablet,
				'columns_mobile' => $mobile,
			)
		);

		$result = self::convert( array( $gallery( 2, 1 ) ), '7.2' );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"@tablet":{"css":', $result->markup );
		$this->assertStringContainsString( '"@mobile":{"css":"\u0026.wp-block-gallery{gap:var(\u002d\u002dwp\u002d\u002dstyle\u002d\u002dblock-gap, 0.5em) !important} \u0026 figure.wp-block-image{width:calc((100% - var(\u002d\u002dwp\u002d\u002dstyle\u002d\u002dblock-gap, 0.5em) * 0) / 1) !important', $result->markup );

		// Two on phones is what core shows by itself; three has to be written out.
		$this->assertStringNotContainsString( '@mobile', self::convert( array( $gallery( 3, 2 ) ), '7.2' )->markup );
		$this->assertStringContainsString( '@mobile', self::convert( array( $gallery( 3, 3 ) ), '7.2' )->markup );
	}

	public function test_container_with_image_and_overlay(): void {
		$styles  = static function ( string $overlay, string $height ): StyleSet {
			$set = ( new StyleSet() )
				->set( 'base', 'background.image', 'https://example.test/hero.jpg' )
				->set( 'base', 'background.gradient', 'linear-gradient(' . $overlay . ', ' . $overlay . ')' )
				->set( 'base', 'background.attachment', 'fixed' )
				->set( 'base', 'spacing.padding.top', '14%' );
			return $set->set( 'base', 'dimensions.minHeight', $height );
		};
		$heading = self::node( 'heading', array( 'text' => 'Hi' ), array(), '0/0' );

		// A minimum height: a cover with the overlay as color and dim ratio.
		$result = self::convert( array( self::node( 'container', array( 'layout' => 'legacy' ), array( $heading ), '0', $styles( 'rgba(0,0,0,0.6)', '90vh' ) ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:cover {"url":"https://example.test/hero.jpg","hasParallax":true,"dimRatio":60,"minHeight":90,"minHeightUnit":"vh","contentPosition":"top center","customOverlayColor":"#000000"', $result->markup );
		$this->assertStringContainsString( '"spacing":{"margin":{"top":"0"},"padding":{"top":"14%"}}', $result->markup );
		$this->assertStringNotContainsString( 'wp:group', $result->markup );

		// The overlay's blend mode as block custom CSS from 7.0, reported before.
		$blended = $styles( 'rgba(0,0,0,0.6)', '90vh' )->set( 'base', 'background.blendMode', 'overlay' );
		$result  = self::convert( array( self::node( 'container', array( 'layout' => 'legacy' ), array( $heading ), '0', $blended ) ) );
		$this->assertStringContainsString( '"css":"\u0026 .wp-block-cover__background{mix-blend-mode:overlay}"', $result->markup );
		$result = self::convert( array( self::node( 'container', array( 'layout' => 'legacy' ), array( $heading ), '0', $blended ) ), '6.9' );
		$this->assertStringNotContainsString( 'mix-blend-mode', $result->markup );
		$this->assertContains( 'background blend mode', array_column( (array) $result->rows[0]['dropped'], 'label' ) );

		// An alpha between tens stays in the color.
		$result = self::convert( array( self::node( 'container', array( 'layout' => 'legacy' ), array( $heading ), '0', $styles( 'rgba(255,255,255,0.57)', '500px' ) ) ) );
		$this->assertStringContainsString( '"hasParallax":true,"minHeight":500,"contentPosition":"top center","isDark":false,"customOverlayColor":"rgba(255,255,255,0.57)"', $result->markup );

		// No height before 7.1: the overlay on an inner group with the padding.
		$result = self::convert( array( self::node( 'container', array( 'layout' => 'legacy' ), array( $heading ), '0', $styles( 'rgba(0,0,0,0.6)', '' ) ) ), '7.0' );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertSame( 2, substr_count( $result->markup, '<!-- wp:group' ) );
		$this->assertStringContainsString( '"spacing":{"padding":{"top":"14%"}},"color":{"gradient":"linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6))"}', $result->markup );

		// No height from 7.1: one group with the layered background.
		$result = self::convert( array( self::node( 'container', array( 'layout' => 'legacy' ), array( $heading ), '0', $styles( 'rgba(0,0,0,0.6)', '' ) ) ) );
		$this->assertSame( 1, substr_count( $result->markup, '<!-- wp:group' ) );
		$this->assertStringContainsString( '"gradient":"linear-gradient(rgba(0,0,0,0.6), rgba(0,0,0,0.6))"', $result->markup );
	}

	public function test_gallery_keeps_its_grid(): void {
		$images  = array_map( static fn( int $i ): array => array( 'url' => 'https://cdn.example.org/p' . $i . '.jpg' ), range( 1, 4 ) );
		$gallery = self::node(
			'gallery',
			array(
				'columns'      => 3,
				'images'       => $images,
				'aspect_ratio' => '1',
			)
		);
		$result  = self::convert( array( $gallery ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertSame( 4, substr_count( $result->markup, '"aspectRatio":"1","scale":"cover"' ) );
		$this->assertStringContainsString( 'flex-grow:0', $result->markup, 'short last row keeps the cell size' );
		$this->assertStringNotContainsString( 'flex-grow:0', self::convert( array( $gallery ), '6.9' )->markup );
	}

	public function test_column_padding_percentages_are_of_the_column(): void {
		$padded = ( new StyleSet() )->set( 'base', 'spacing.padding.left', '12%' )->set( 'base', 'spacing.padding.top', '20px' );
		$column = static fn( string $path ): Node => self::node( 'column', array( 'width' => '33.33%' ), array( self::node( 'heading', array( 'text' => 'Hi' ), array(), $path . '/0' ) ), $path, clone $padded );
		$result = self::convert( array( self::node( 'columns', array(), array( $column( '0/0' ), $column( '0/1' ), $column( '0/2' ) ) ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertSame( 3, substr_count( $result->markup, '"padding":{"left":"4%","top":"var:preset|spacing|30"}' ) );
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

	public function test_columns_stack_per_viewport_like_the_source(): void {
		$spacer  = self::node(
			'column',
			array(
				'width'        => '16.67%',
				'tablet_width' => '100%',
				'mobile_width' => '100%',
			),
			array(),
			'0/0'
		);
		$content = self::node(
			'column',
			array(
				'width'        => '66.67%',
				'tablet_width' => '100%',
				'mobile_width' => '100%',
			),
			array( self::node( 'heading', array( 'text' => 'Hi' ), array(), '0/1/0' ) ),
			'0/1'
		);
		$row     = self::node( 'columns', array(), array( $spacer, $content, $spacer ), '0' );
		$new     = self::convert( array( $row ), '7.2' );
		$this->assertTrue( $new->is_valid(), implode( '; ', $new->errors ) );
		$this->assertStringContainsString( '"@tablet":{"css":"\u0026.wp-block-columns { display: grid !important; grid-template-columns: repeat(1, minmax(0, 1fr)); }', $new->markup );
		$this->assertStringContainsString( '\u0026.wp-block-columns \u003e .wp-block-column:empty { display: none; }"}', $new->markup );
		$this->assertSame( 3, substr_count( $new->markup, '<!-- wp:column {' ) );

		$old = self::convert( array( $row ), '7.1' );
		$this->assertStringNotContainsString( '@tablet', $old->markup );
		$this->assertContains( 'tablet column stacking', array_column( (array) $old->rows[0]['dropped'], 'label' ) );

		$kept = self::node(
			'column',
			array(
				'width'        => '50%',
				'tablet_width' => '50%',
				'mobile_width' => '100%',
			),
			array( self::node( 'heading', array( 'text' => 'A' ), array(), '0/0/0' ) ),
			'0/0'
		);
		$same = self::convert( array( self::node( 'columns', array(), array( $kept, $kept ), '0' ) ), '7.2' );
		// Side by side on tablets, where core would stack; stacked on phones.
		$this->assertStringContainsString( '"isStackedOnMobile":false', $same->markup );
		$this->assertStringContainsString( '"@mobile":{"css":', $same->markup );
	}

	public function test_icon_with_svg_becomes_inline_html(): void {
		$icon   = self::node(
			'icon',
			array(
				'icon'  => 'awb-yoga-peace',
				'svg'   => '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1024 1024"><path d="M0 0z"></path></svg>',
				'size'  => '80px',
				'color' => '#ffffff',
				'align' => 'center',
			)
		);
		$result = self::convert( array( $icon ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<div class="bbb-icon" style="line-height:0;text-align:center;color:#ffffff"><svg width="80px" height="80px" fill="currentColor" xmlns=', $result->markup );
		$this->assertSame( 'mapped', $result->rows[0]['result'] );
	}

	public function test_trailing_paragraph_margin_goes_on_the_last_paragraph(): void {
		$text   = self::node(
			'text',
			array(
				'html'            => '<p>One</p><p>Two</p>',
				'trailing_margin' => '20px',
			)
		);
		$result = self::convert( array( $text ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertSame( 1, substr_count( $result->markup, '"margin":{"bottom":"20px"}' ) );
		$this->assertStringContainsString( '<p style="margin-bottom:20px">Two</p>', $result->markup );
		$list = self::convert(
			array(
				self::node(
					'text',
					array(
						'html'            => '<ul><li>a</li></ul>',
						'trailing_margin' => '20px',
					)
				),
			)
		);
		$this->assertStringNotContainsString( '20px', $list->markup );
	}

	public function test_text_alignment_goes_onto_the_blocks_of_a_multi_block_text(): void {
		$styles = ( new StyleSet() )->set( 'base', 'typography.textAlign', 'right' );
		$result = self::convert( array( self::node( 'text', array( 'html' => '<p>One</p><p>Two</p>' ), array(), '0', $styles ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertSame( 2, substr_count( $result->markup, '"textAlign":"right"' ) );
		$this->assertNotContains( 'text alignment', array_column( (array) $result->rows[0]['dropped'], 'label' ) );
	}

	public function test_elementor_boxed_containers_and_child_widths(): void {
		$widget  = static fn( string $id, array $settings ): array => array(
			'id'         => $id,
			'elType'     => 'widget',
			'widgetType' => 'text-editor',
			'settings'   => array( 'editor' => '<p>' . $id . '</p>' ) + $settings,
			'elements'   => array(),
		);
		$custom  = static fn( int $size ): array => array(
			'_element_width'        => 'initial',
			'_element_custom_width' => array(
				'unit' => '%',
				'size' => $size,
			),
		);
		$row     = array(
			'id'       => 'r1',
			'elType'   => 'container',
			'settings' => array(
				'flex_direction' => 'row',
				'content_width'  => 'full',
			),
			'elements' => array( $widget( 'a', $custom( 50 ) ), $widget( 'b', $custom( 50 ) ) ),
		);
		$section = array(
			'id'       => 's1',
			'elType'   => 'container',
			'settings' => array( 'flex_direction' => 'column' ),
			'elements' => array( $row, $widget( 'c', $custom( 80 ) + array( '_flex_align_self' => 'center' ) ) ),
		);
		$nodes   = ( new \ReflectionMethod( ElementorAdapter::class, 'nodes' ) )->invoke( new ElementorAdapter(), array( $section ), '' );
		$result  = self::convert( $nodes, '7.2' );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"layout":{"type":"constrained","contentSize":"1140px"}', $result->markup, 'boxed column container flows like blocks' );
		$this->assertSame( 2, substr_count( $result->markup, '"layout":{"selfStretch":"fixed","flexSize":"50%"}' ) );
		$this->assertStringContainsString( '"layout":{"type":"constrained","contentSize":"80%","justifyContent":"center"}', $result->markup, 'custom width in a column is a box' );
	}

	public function test_template_of_a_converted_site_part_becomes_a_template_part(): void {
		$post   = new WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'page',
				'post_content' => '',
			)
		);
		$doc    = new Document( 0, 'elementor', '4.0', array( self::node( 'global', array( 'ref' => 230 ) ) ), array() );
		$parts  = array(
			230 => array(
				'slug' => 'header-elementor',
				'area' => 'header',
			),
		);
		$result = Converter::create( null, 'twentytwentyfive', true, array(), '7.1' )->with_parts( $parts )->convert( $doc, $post );
		$this->assertStringContainsString( '<!-- wp:template-part {"slug":"header-elementor","tagName":"header"} /-->', $result->markup );
	}

	public function test_post_grid_keeps_menu_order(): void {
		$grid   = self::node(
			'post_grid',
			array(
				'title' => true,
				'query' => array( 'orderby' => 'menu_order' ),
			)
		);
		$result = self::convert( array( $grid ) );
		$this->assertStringContainsString( '"orderBy":"menu_order"', $result->markup );
		$this->assertNotContains( 'order by menu_order', array_column( (array) $result->rows[0]['dropped'], 'label' ) );
	}

	public function test_heading_link_and_text_styles(): void {
		$styles = ( new StyleSet() )->set( 'base', 'typography.fontSize', '22px' );
		$boxed  = ( new StyleSet() )->set( 'base', 'spacing.padding.top', '13px' );
		$result = self::convert(
			array(
				self::node(
					'heading',
					array(
						'text'   => 'Go',
						'level'  => 3,
						'link'   => 'https://example.test/',
						'target' => '_blank',
					)
				),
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

	public function test_form_definition_goes_into_the_report(): void {
		$definition = array(
			'name'   => 'Contact',
			'fields' => array(
				array(
					'id'       => 'name',
					'type'     => 'text',
					'label'    => 'Name',
					'required' => true,
					'options'  => '',
				),
			),
		);
		$result     = self::convert( array( self::node( 'form', compact( 'definition' ) + array( 'label' => 'Contact' ) ) ) );
		$this->assertSame( $definition, $result->rows[0]['definition'] );
		$this->assertSame( array(), self::convert( array( self::node( 'heading', array( 'text' => 'Hi' ) ) ) )->rows[0]['definition'] );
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
		$this->assertStringContainsString( '"css":"\\u0026 h2 {color: red;}"', $new->markup );
		$this->assertSame( '', $new->page_css_reported );
		$this->assertSame( 'selector h2 { color: red; }', $old->page_css_reported );
	}

	public function test_desktop_only_element_css_is_undone_on_smaller_screens(): void {
		$styles = ( new StyleSet() )->set_custom_css( '@media screen and (min-width: 1024px){ selector{ min-width: 900px; } }' );
		$group  = self::node( 'container', array(), array( self::node( 'heading', array( 'text' => 'A' ), array(), '0.0' ) ), '0', $styles );
		$new    = self::convert( array( $group ), '7.2' );
		$this->assertTrue( $new->is_valid(), implode( '; ', $new->errors ) );
		$this->assertStringContainsString( '"css":"min-width: 900px;"', $new->markup );
		$this->assertStringContainsString( '"@tablet":{"css":"min-width:initial;"}', $new->markup );
		$this->assertStringContainsString( '"@mobile":{"css":"min-width:initial;"}', $new->markup );
		$this->assertStringNotContainsString( 'min-width: 900px', self::convert( array( $group ), '7.1' )->markup, 'no per-screen CSS before 7.2: reported' );
	}

	public function test_anchor_only_where_the_block_supports_it(): void {
		$caps = Capabilities::for_site( '6.9' );
		$this->assertFalse( $caps->supports_anchor( 'core/embed' ) );
		$this->assertTrue( Capabilities::for_site( '7.0' )->supports_anchor( 'core/embed' ) );
		$this->assertFalse( Capabilities::for_site( '7.1' )->supports_anchor( 'core/html' ) );
		$video = self::node(
			'video',
			array(
				'host'   => 'youtube',
				'url'    => 'https://www.youtube.com/watch?v=x',
				'anchor' => 'clip',
			)
		);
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

	public function test_pattern_inside_a_box_sits_in_a_plain_group(): void {
		$post   = new WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'page',
				'post_content' => '',
			)
		);
		$top    = self::node( 'global', array( 'ref' => 230 ), array(), '0' );
		$inner  = self::node( 'global', array( 'ref' => 230 ), array(), '1/0' );
		$box    = self::node( 'container', array(), array( $inner ), '1' );
		$doc    = new Document( 0, 'elementor', '4.0', array( $top, $box ), array() );
		$result = Converter::create( null, 'twentytwentyfive', true, array( 230 => 99 ), '7.1' )->convert( $doc, $post );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringStartsWith( '<!-- wp:block {"ref":99} /-->', $result->markup, 'a pattern of the page itself stays as it is' );
		$this->assertMatchesRegularExpression( '/<!-- wp:group \{"layout":\{"type":"default"\}\} -->\s*<div class="wp-block-group"><!-- wp:block \{"ref":99\} \/-->/', $result->markup );
	}
}

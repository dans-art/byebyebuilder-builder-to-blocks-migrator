<?php
/**
 * Elementor widgets and container settings rebuilt with core blocks:
 * counter, progress bar, reversed rows, percentage margins, covers.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

use ByeByeBuilder\Convert\ConversionResult;
use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use PHPUnit\Framework\TestCase;

/**
 * Converts raw Elementor data through the adapter and the converter.
 */
final class ElementorWidgetsTest extends TestCase {

	/**
	 * IR nodes of raw Elementor elements.
	 *
	 * @param array<int, array<string, mixed>> $elements Elements.
	 * @return array<int, Node>
	 */
	private static function nodes( array $elements ): array {
		return ( new \ReflectionMethod( ElementorAdapter::class, 'nodes' ) )->invoke( new ElementorAdapter(), $elements, '' );
	}

	/**
	 * Converts raw Elementor elements.
	 *
	 * @param array<int, array<string, mixed>> $elements Elements.
	 */
	private static function convert( array $elements ): ConversionResult {
		$post = new WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'page',
				'post_content' => '',
			)
		);
		$doc  = new Document( 0, 'elementor', '4.0', self::nodes( $elements ), array() );
		return Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( $doc, $post );
	}

	/**
	 * A widget.
	 *
	 * @param string               $id       ID.
	 * @param string               $type     Widget type.
	 * @param array<string, mixed> $settings Settings.
	 * @return array<string, mixed>
	 */
	private static function widget( string $id, string $type, array $settings ): array {
		return array(
			'id'         => $id,
			'elType'     => 'widget',
			'widgetType' => $type,
			'settings'   => $settings,
			'elements'   => array(),
		);
	}

	/**
	 * A container.
	 *
	 * @param string                           $id       ID.
	 * @param array<string, mixed>             $settings Settings.
	 * @param array<int, array<string, mixed>> $elements Children.
	 * @return array<string, mixed>
	 */
	private static function container( string $id, array $settings, array $elements ): array {
		return array(
			'id'       => $id,
			'elType'   => 'container',
			'settings' => $settings + array( 'content_width' => 'full' ),
			'elements' => $elements,
		);
	}

	public function test_counter_shows_the_final_number_above_its_title(): void {
		$result = self::convert(
			array(
				self::widget(
					'c1',
					'counter',
					array(
						'ending_number' => 13100,
						'suffix'        => '+',
						'title'         => 'Modules',
					)
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$number = strpos( $result->markup, '13,100+' );
		$title  = strpos( $result->markup, 'Modules' );
		$this->assertNotFalse( $number );
		$this->assertNotFalse( $title );
		$this->assertLessThan( $title, $number, 'number above the title' );
		$this->assertStringContainsString( '"fontSize":"69px"', $result->markup );
	}

	public function test_star_rating_is_a_paragraph_of_stars(): void {
		$result = self::convert(
			array(
				self::widget(
					's1',
					'star-rating',
					array(
						'rating'               => 3,
						'icon_size'            => array(
							'unit' => 'px',
							'size' => 23,
						),
						'stars_color'          => '#123456',
						'stars_unmarked_color' => '#dddddd',
					)
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:paragraph', $result->markup );
		// The unmarked stars get the editor's text color (a mark).
		$this->assertMatchesRegularExpression( '#aria-label="Rated 3 out of 5"[^>]*>&\#9733;&\#9733;&\#9733;<mark class="has-inline-color" style="[^"]*color:\#dddddd">&\#9733;&\#9733;</mark>#', $result->markup );
		$this->assertStringContainsString( '"fontSize":"23px"', $result->markup );
		$this->assertStringNotContainsString( 'elementor-', $result->markup );

		$plain = self::convert(
			array(
				self::widget(
					's2',
					'star-rating',
					array(
						'rating'       => 4,
						'_css_classes' => 'my-stars',
						'_element_id'  => 'rating',
					)
				),
			)
		);
		$this->assertStringContainsString( 'color:#ccd6df">&#9733;</mark>', $plain->markup, 'Elementor\'s own color of the unmarked stars' );
		$this->assertStringContainsString( 'my-stars', $plain->markup );
		$this->assertStringContainsString( 'id="rating"', $plain->markup );
	}

	public function test_image_with_a_negative_margin_overlaps_the_next_box(): void {
		$result = self::convert(
			array(
				self::container(
					'row',
					array( 'flex_direction' => 'row' ),
					array(
						self::widget(
							'pic',
							'image',
							array(
								'image'    => array(
									'url' => 'https://example.com/a.jpg',
									'id'  => '',
								),
								'width'    => array(
									'unit' => 'px',
									'size' => 680,
								),
								'_margin'  => array(
									'unit'  => 'px',
									'top'   => '0',
									'right' => '-400',
									'left'  => '0',
								),
								'_z_index' => 1,
								'_margin_tablet' => array(
									'unit'  => 'px',
									'top'   => '0',
									'right' => '0',
									'left'  => '0',
								),
							)
						),
						self::container(
							'box',
							array(
								'width'                 => array(
									'unit' => '%',
									'size' => 70,
								),
								'background_background' => 'classic',
								'background_color'      => '#cccccc',
							),
							array( self::widget( 't', 'text-editor', array( 'editor' => '<p>Text</p>' ) ) )
						),
					)
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:column {"width":"280px"', $result->markup );
		$this->assertStringContainsString( 'z-index: 1;', $result->markup );
		$this->assertStringContainsString( '"right":"-400px"', $result->markup );
		$this->assertStringContainsString( 'grid-template-columns: 680px minmax(0, 70fr)', $result->markup, 'tablets without the negative margin take the whole width again' );
	}

	public function test_progress_bar_is_a_track_with_a_bar_as_wide_as_the_percentage(): void {
		$result = self::convert(
			array(
				self::widget(
					'p1',
					'progress',
					array(
						'title'              => 'Modules',
						'percent'            => array(
							'unit' => '%',
							'size' => 40,
						),
						'display_percentage' => '',
						'inner_text'         => '93',
						'bar_color'          => '#fedc00',
					)
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"flexSize":"40%"', $result->markup );
		$this->assertStringContainsString( '"background":"#fedc00"', $result->markup );
		$this->assertStringContainsString( '"background":"#eeeeee"', $result->markup );
		$this->assertStringContainsString( '>93</p>', $result->markup );
		$this->assertStringNotContainsString( '40%</p>', $result->markup, 'percentage switched off' );
	}

	public function test_reversed_rows_reverse_their_children_per_line(): void {
		$text  = static fn( string $id, string $width ): array => self::container(
			$id,
			array(
				'width' => array(
					'unit' => '%',
					'size' => $width,
				),
			),
			array( self::widget( $id . 't', 'text-editor', array( 'editor' => '<p>' . $id . '</p>' ) ) )
		);
		$nodes = self::nodes(
			array(
				self::container(
					'row',
					array(
						'flex_direction' => 'row-reverse',
						'flex_wrap'      => 'wrap',
					),
					array( $text( 'a', '40' ), $text( 'b', '60' ), $text( 'c', '100' ) )
				),
			)
		);
		$order = array_map( static fn( Node $child ): string => $child->source->id, $nodes[0]->children );
		$this->assertSame( array( 'b', 'a', 'c' ), $order );

		$nodes = self::nodes( array( self::container( 'row', array( 'flex_direction' => 'row-reverse' ), array( $text( 'a', '40' ), $text( 'b', '60' ) ) ) ) );
		$order = array_map( static fn( Node $child ): string => $child->source->id, $nodes[0]->children );
		$this->assertSame( array( 'b', 'a' ), $order );
	}

	public function test_percentage_side_margin_becomes_an_empty_column(): void {
		$card   = static fn( string $id, array $settings ): array => self::container(
			$id,
			$settings + array(
				'width'                 => array(
					'unit' => '%',
					'size' => 80,
				),
				'background_background' => 'classic',
				'background_color'      => '#ffeeaa',
			),
			array( self::widget( $id . 't', 'text-editor', array( 'editor' => '<p>' . $id . '</p>' ) ) )
		);
		$pushed = array(
			'margin' => array(
				'unit'   => '%',
				'top'    => '0',
				'right'  => '0',
				'bottom' => '0',
				'left'   => '20',
			),
		);
		$result = self::convert(
			array(
				self::container(
					'row',
					array(
						'flex_direction' => 'row',
						'flex_wrap'      => 'wrap',
					),
					array( $card( 'a', array() ), $card( 'b', $pushed ) )
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:column {"width":"20%"} -->', $result->markup );
		$this->assertStringNotContainsString( '"margin":{"left":"20%"', $result->markup );
		$spacer = strpos( $result->markup, '"width":"20%"' );
		$this->assertLessThan( strpos( $result->markup, '>b</p>' ), $spacer, 'the empty column stands before its box' );
		$this->assertGreaterThan( strpos( $result->markup, '>a</p>' ), $spacer, 'and moves to the next row with it' );
	}

	public function test_background_section_cover_keeps_the_page_text_color(): void {
		$result = self::convert(
			array(
				self::container(
					'hero',
					array(
						'min_height'                    => array(
							'unit' => 'vh',
							'size' => 60,
						),
						'background_background'         => 'classic',
						'background_image'              => array(
							'url' => 'https://example.test/hero.jpg',
							'id'  => 0,
						),
						'background_position'           => 'bottom center',
						'background_overlay_background' => 'classic',
						'background_overlay_color'      => 'rgba(0, 0, 0, 0.3)',
					),
					array( self::widget( 'h', 'heading', array( 'title' => 'Hi' ) ) )
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:cover', $result->markup );
		$this->assertStringContainsString( '"color":{"text":"inherit"}', $result->markup );
		$this->assertStringContainsString( '"focalPoint":{"x":0.5,"y":1}', $result->markup, 'whole numbers stay integers (round trip)' );
	}
	/**
	 * A site-wide class rule wins over a container's own spacing in
	 * Elementor: the container leaves out the sides the rule sets, but only
	 * when the run carries that class CSS to the target theme.
	 */
	public function test_container_leaves_spacing_to_carried_class_css_only(): void {
		$rule    = static fn(): array => array( '@import url(x.css); .hero { padding-top: 0 }' );
		add_filter( 'byebyebuilder_elementor_site_css', $rule );
		$element = self::container(
			'c1',
			array(
				'css_classes' => 'hero',
				'padding'     => array(
					'unit'   => 'px',
					'top'    => '60',
					'right'  => '60',
					'bottom' => '60',
					'left'   => '60',
				),
			),
			array()
		);
		$spacing = static function ( bool $carries ) use ( $element ): array {
			$adapter = new ElementorAdapter();
			$adapter->set_carries_class_css( $carries );
			$nodes = ( new \ReflectionMethod( ElementorAdapter::class, 'nodes' ) )->invoke( $adapter, array( $element ), '' );
			$base  = $nodes[0]->styles->get( 'base' );
			return array_values( array_filter( array_keys( $base ), static fn( string $key ): bool => str_starts_with( $key, 'spacing.padding' ) ) );
		};
		$kept    = $spacing( false );
		$yielded = $spacing( true );
		remove_filter( 'byebyebuilder_elementor_site_css', $rule );

		$this->assertContains( 'spacing.padding.top', $kept );
		$this->assertNotContains( 'spacing.padding.top', $yielded );
		$this->assertContains( 'spacing.padding.bottom', $yielded );
		$this->assertContains( 'spacing.padding.left', $yielded );
	}

	/**
	 * A slideshow background keeps its first slide as a still background image.
	 */
	public function test_slideshow_background_keeps_the_first_slide(): void {
		$element = self::container(
			'c1',
			array(
				'background_background'                    => 'slideshow',
				'background_slideshow_gallery'             => array(
					array( 'url' => 'https://example.com/one.jpg' ),
					array( 'url' => 'https://example.com/two.jpg' ),
				),
				'background_slideshow_background_size'     => 'cover',
				'background_slideshow_background_position' => 'center center',
			),
			array( self::widget( 'h1', 'heading', array( 'title' => 'Hero' ) ) )
		);
		$html    = ( new Serializer() )->serialize( self::convert( array( $element ) )->blocks );
		$this->assertStringContainsString( 'one.jpg', $html );
		$this->assertStringNotContainsString( 'two.jpg', $html );
		$this->assertStringContainsString( '"backgroundSize":"cover"', $html );
	}

	/**
	 * A spacer with a background image is a box of its height that keeps the image.
	 */
	public function test_spacer_with_a_background_keeps_it(): void {
		$spacer = self::widget(
			's1',
			'spacer',
			array(
				'space'                  => array(
					'unit' => 'px',
					'size' => 300,
				),
				'_background_background' => 'classic',
				'_background_image'      => array( 'url' => 'https://example.com/area.jpg' ),
			)
		);
		$html   = ( new Serializer() )->serialize( self::convert( array( self::container( 'c1', array(), array( $spacer ) ) ) )->blocks );
		$this->assertStringContainsString( 'area.jpg', $html );
		$this->assertStringContainsString( '"minHeight":"300px"', $html );
		$this->assertStringNotContainsString( 'wp:spacer', $html );
	}

	/**
	 * An image width in viewport units stays as it is.
	 */
	public function test_image_keeps_a_viewport_width(): void {
		$image = self::widget(
			'i1',
			'image',
			array(
				'image' => array( 'url' => 'https://example.com/pic.jpg' ),
				'width' => array(
					'unit' => 'vw',
					'size' => 15,
				),
			)
		);
		$html  = ( new Serializer() )->serialize( self::convert( array( self::container( 'c1', array(), array( $image ) ) ) )->blocks );
		$this->assertStringContainsString( 'width:15vw', $html );

		$capped = self::widget(
			'i2',
			'image',
			array(
				'image' => array( 'url' => 'https://example.com/pic.jpg' ),
				'width' => array(
					'unit' => 'vw',
					'size' => 80,
				),
				'space' => array(
					'unit' => 'px',
					'size' => 200,
				),
			)
		);
		$html   = ( new Serializer() )->serialize( self::convert( array( self::container( 'c1', array(), array( $capped ) ) ) )->blocks );
		$this->assertStringContainsString( 'width:min(80vw, 200px)', $html, 'the maximum still holds' );
	}

	/**
	 * A box with overflow hidden cuts off a band that reaches out of it.
	 */
	public function test_container_with_overflow_hidden_clips_its_content(): void {
		$band   = self::widget(
			'h1',
			'heading',
			array(
				'title'   => 'Band',
				'_margin' => array(
					'unit'  => '%',
					'left'  => '-100',
					'right' => '-100',
				),
			)
		);
		$result = self::convert( array( self::container( 'c1', array( 'overflow' => 'hidden' ), array( $band ) ) ) );
		$this->assertStringContainsString( 'overflow: hidden;', $result->markup );

		$open = self::convert( array( self::container( 'c2', array(), array( $band ) ) ) );
		$this->assertStringNotContainsString( 'overflow: hidden;', $open->markup );
	}

	public function test_before_after_slider_shows_its_first_image(): void {
		$result = self::convert(
			array(
				self::widget(
					'ba1',
					'wpr-before-after',
					array(
						'image_upload_1' => array( 'url' => 'https://example.com/after.jpg' ),
						'image_upload_2' => array( 'url' => 'https://example.com/before.jpg' ),
					)
				),
			)
		);
		$this->assertStringContainsString( 'https://example.com/after.jpg', $result->markup );
		$this->assertStringNotContainsString( 'before.jpg', $result->markup );
		$this->assertStringNotContainsString( 'wp:html', $result->markup );
	}

	public function test_row_that_does_not_wrap_fits_its_margin_column_on_one_line(): void {
		$box    = static fn( string $id, int $width, array $settings ): array => self::container(
			$id,
			$settings + array(
				'width'                 => array(
					'unit' => '%',
					'size' => $width,
				),
				'border_border'         => 'solid',
				'background_background' => 'classic',
				'background_color'      => '#ffeeaa',
			),
			array( self::widget( $id . 't', 'text-editor', array( 'editor' => '<p>' . $id . '</p>' ) ) )
		);
		$pushed = array(
			'margin' => array(
				'unit'   => '%',
				'top'    => '0',
				'right'  => '0',
				'bottom' => '0',
				'left'   => '2',
			),
		);
		$result = self::convert( array( self::container( 'row', array( 'flex_direction' => 'row' ), array( $box( 'a', 60, array() ), $box( 'b', 40, $pushed ) ) ) ) );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertSame( 1, substr_count( $result->markup, '<!-- wp:columns' ), 'one line, as the builder shrinks the boxes' );
		$this->assertStringContainsString( '<!-- wp:column {"width":"1.96%"} -->', $result->markup );
	}

	/**
	 * Hands element custom CSS to the node as Pro does (an Elementor Pro setting).
	 */
	private static function with_element_css( callable $run ): mixed {
		$css = static function ( \ByeByeBuilder\IR\Node $node ): \ByeByeBuilder\IR\Node {
			$own = trim( (string) ( $node->raw['settings']['custom_css'] ?? '' ) );
			if ( '' !== $own ) {
				$node->styles->set_custom_css( trim( $node->styles->custom_css() . "\n" . $own ) );
			}
			return $node;
		};
		add_filter( 'byebyebuilder_ir_node', $css );
		try {
			return $run();
		} finally {
			remove_filter( 'byebyebuilder_ir_node', $css );
		}
	}

	public function test_html_widget_with_own_css_keeps_a_box_around_its_html(): void {
		$styled = self::with_element_css(
			static fn() => self::convert(
				array(
					self::widget(
						'h1',
						'html',
						array(
							'html'       => '<a href="#">Time</a> <span>12:00</span>',
							'custom_css' => 'selector *{text-align:center;}',
						)
					),
				)
			)
		);
		$plain  = self::convert( array( self::widget( 'h2', 'html', array( 'html' => '<a href="#">Time</a>' ) ) ) );
		$this->assertStringContainsString( '<div><a href="#">Time</a> <span>12:00</span></div>', $styled->markup, 'the box `selector *` styles in Elementor' );
		$this->assertStringNotContainsString( '<div><a', $plain->markup );
	}

	public function test_overlay_lies_over_a_background_image_from_custom_css(): void {
		$result = self::with_element_css(
			static fn() => self::convert(
				array(
					self::container(
						'c1',
						array(
							'background_overlay_background' => 'classic',
							'background_overlay_color' => 'rgba(255, 255, 255, 0.42)',
							'custom_css'               => 'selector { background-color: #ffaa00; background-image: url("waves.svg"); } selector a { background-image: url("x.png"); }',
						),
						array( self::widget( 'h', 'heading', array( 'title' => 'Hi' ) ) )
					),
				)
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( 'background-image: linear-gradient(rgba(255, 255, 255, 0.21), rgba(255, 255, 255, 0.21)), url(\\u0022waves.svg\\u0022)', $result->markup, 'the inline overlay would replace the image' );
		$this->assertStringNotContainsString( '"gradient":"linear-gradient', $result->markup );
		$this->assertStringContainsString( '\\u0026 a {background-image: url(\\u0022x.png\\u0022);}', $result->markup, 'nested rules keep their own image' );
	}

	public function test_overlay_stays_where_custom_css_resets_or_changes_the_image(): void {
		$convert = static fn( string $css ) => self::with_element_css(
			static fn() => self::convert(
				array(
					self::container(
						'c1',
						array(
							'background_overlay_background' => 'classic',
							'background_overlay_color' => 'rgba(255, 255, 255, 0.42)',
							'custom_css'               => $css,
						),
						array( self::widget( 'h', 'heading', array( 'title' => 'Hi' ) ) )
					),
				)
			)
		);
		$reset   = $convert( 'selector { background-image: url("waves.svg"); background-image: none; }' );
		$this->assertTrue( $reset->is_valid(), implode( '; ', $reset->errors ) );
		$this->assertStringContainsString( 'background-image: linear-gradient(rgba(255, 255, 255, 0.21), rgba(255, 255, 255, 0.21));', $reset->markup, 'the reset removes the image, not the overlay' );

		$phone = $convert( '@media (max-width: 767px) { selector { background-image: url("small.svg"); } }' );
		$this->assertTrue( $phone->is_valid(), implode( '; ', $phone->errors ) );
		$this->assertStringContainsString( 'linear-gradient(rgba(255, 255, 255, 0.21), rgba(255, 255, 255, 0.21)), url(\\u0022small.svg\\u0022)', $phone->markup, 'the phone image lies under the overlay' );
		$this->assertStringContainsString( '"css":"background-image:linear-gradient(rgba(255, 255, 255, 0.21), rgba(255, 255, 255, 0.21));', $phone->markup, 'the desktop keeps the overlay' );
		$this->assertStringNotContainsString( '"gradient":"linear-gradient', $phone->markup );
	}
}

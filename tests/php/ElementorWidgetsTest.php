<?php
/**
 * Elementor widgets and container settings rebuilt with core blocks:
 * counter, progress bar, reversed rows, percentage margins, covers.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

use ByeByeBuilder\Convert\ConversionResult;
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
}

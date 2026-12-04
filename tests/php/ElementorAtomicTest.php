<?php
/**
 * Elementor V4 atomic elements → IR (§5).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Map\StyleAnalyzer;
use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Source\Elementor\AtomicProps;
use ByeByeBuilder\Source\Elementor\AtomicStyles;
use ByeByeBuilder\Source\Elementor\ElementorAtomic;
use PHPUnit\Framework\TestCase;

/**
 * Typed props, style classes and element mapping.
 */
final class ElementorAtomicTest extends TestCase {

	/**
	 * Typed prop.
	 *
	 * @param string $type  $$type.
	 * @param mixed  $value Value.
	 * @return array<string, mixed>
	 */
	private static function prop( string $type, $value ): array {
		return array(
			'$$type' => $type,
			'value'  => $value,
		);
	}

	/**
	 * Size prop.
	 *
	 * @param int|float $size Size.
	 * @param string    $unit Unit.
	 * @return array<string, mixed>
	 */
	private static function length( $size, string $unit = 'px' ): array {
		return self::prop(
			'size',
			array(
				'size' => $size,
				'unit' => $unit,
			)
		);
	}

	/**
	 * Atomic element with optional local style variants.
	 *
	 * @param string                              $type     Element or widget type.
	 * @param array<string, mixed>                $settings Settings.
	 * @param array<int, array<string, mixed>>    $children Children.
	 * @param array<string, array<string, mixed>> $variants "breakpoint" or "breakpoint:state" → props.
	 * @return array<string, mixed>
	 */
	private static function element( string $type, array $settings = array(), array $children = array(), array $variants = array() ): array {
		$is_widget = ! in_array( $type, array( 'e-flexbox', 'e-div-block', 'e-grid', 'e-tabs', 'e-tabs-menu', 'e-tab', 'e-tabs-content-area', 'e-tab-content', 'e-accordion', 'e-accordion-item', 'e-accordion-item-header', 'e-accordion-item-title', 'e-accordion-item-content', 'e-list', 'e-list-item', 'e-list-item-content', 'e-form' ), true );
		$id        = substr( md5( $type . wp_json_encode( $settings ) . count( $children ) ), 0, 7 );
		$element   = array(
			'id'       => $id,
			'elType'   => $is_widget ? 'widget' : $type,
			'settings' => $settings,
			'elements' => $children,
		);
		if ( $is_widget ) {
			$element['widgetType'] = $type;
		}
		if ( array() !== $variants ) {
			$style_id = 'e-' . $id . '-local';
			$list     = array();
			foreach ( $variants as $key => $props ) {
				$parts  = explode( ':', $key );
				$list[] = array(
					'meta'       => array(
						'breakpoint' => $parts[0],
						'state'      => $parts[1] ?? null,
					),
					'props'      => $props,
					'custom_css' => null,
				);
			}
			$element['styles']              = array(
				$style_id => array(
					'id'       => $style_id,
					'label'    => 'local',
					'type'     => 'class',
					'variants' => $list,
				),
			);
			$element['settings']['classes'] = self::prop( 'classes', array( $style_id ) );
		}
		return $element;
	}

	/**
	 * Paragraph widget.
	 *
	 * @param string $text Text.
	 * @return array<string, mixed>
	 */
	private static function paragraph( string $text ): array {
		return self::element( 'e-paragraph', array( 'paragraph' => self::prop( 'escaped-html', $text ) ) );
	}

	/**
	 * Reader whose child walk recurses into itself.
	 */
	private static function reader(): ElementorAtomic {
		$reader = null;
		$nodes  = static function ( array $elements, string $path ) use ( &$reader ): array {
			$out = array();
			foreach ( array_values( $elements ) as $index => $element ) {
				$out[] = $reader->node( $element, $path . '/' . $index );
			}
			return $out;
		};
		$reader = new ElementorAtomic( \Closure::fromCallable( $nodes ) );
		return $reader;
	}

	/**
	 * Converts one element.
	 *
	 * @param array<string, mixed> $element Element.
	 */
	private static function node( array $element ): Node {
		return self::reader()->node( $element, '0', '4.0.0' );
	}

	/**
	 * Typed props unwrap to plain values; dynamic tags are recognised.
	 */
	public function test_props(): void {
		$link = self::prop(
			'link',
			array(
				'destination'   => self::prop( 'url', 'https://example.com' ),
				'isTargetBlank' => self::prop( 'boolean', true ),
			)
		);
		$this->assertSame(
			array(
				'url'    => 'https://example.com',
				'target' => '_blank',
			),
			AtomicProps::value( $link )
		);
		$image = self::prop(
			'image',
			array(
				'src'  => self::prop(
					'image-src',
					array(
						'id'  => self::prop( 'image-attachment-id', 5 ),
						'url' => null,
					)
				),
				'size' => self::prop( 'string', 'large' ),
			)
		);
		$value = AtomicProps::value( $image );
		$this->assertSame( 5, $value['id'] );
		$this->assertSame( 'large', $value['size'] );
		$this->assertSame( array( 'a', 'b' ), AtomicProps::value( self::prop( 'classes', array( 'a', '', 'b' ) ) ) );
		$this->assertSame( array( 'x@y.z' ), AtomicProps::value( self::prop( 'string-array', array( self::prop( 'string', 'x@y.z' ) ) ) ) );
		$this->assertSame( 'Hi', AtomicProps::text( self::prop( 'escaped-html', 'Hi' ) ) );
		$this->assertTrue( AtomicProps::is_dynamic( self::prop( 'dynamic', array( 'name' => 'post-title' ) ) ) );
		$this->assertNull( AtomicProps::value( self::prop( 'dynamic', array() ) ) );
	}

	/**
	 * Local variants → base, responsive and hover values; layout and visibility apart.
	 */
	public function test_styles(): void {
		$element = self::element(
			'e-heading',
			array(),
			array(),
			array(
				'desktop'       => array(
					'color'     => self::prop( 'color', '#123456' ),
					'font-size' => self::length( 48 ),
					'padding'   => self::prop(
						'dimensions',
						array(
							'block-start'  => self::length( 1, 'rem' ),
							'inline-end'   => self::length( 2, 'rem' ),
							'block-end'    => self::length( 3, 'rem' ),
							'inline-start' => self::length( 4, 'rem' ),
						)
					),
				),
				'tablet'        => array( 'font-size' => self::length( 30 ) ),
				'mobile'        => array( 'display' => self::prop( 'string', 'none' ) ),
				'desktop:hover' => array( 'color' => self::prop( 'color', '#ff0000' ) ),
				'laptop'        => array( 'font-size' => self::length( 40 ) ),
				'desktop:focus' => array( 'color' => self::prop( 'color', '#00ff00' ) ),
			)
		);
		$look    = new AtomicStyles( $element, 'e-heading' );
		$base    = $look->styles->get( 'base' );
		$this->assertSame( '#123456', $base['color.text'] );
		$this->assertSame( '48px', $base['typography.fontSize'] );
		$this->assertSame( '1rem', $base['spacing.padding.top'] );
		$this->assertSame( '2rem', $base['spacing.padding.right'] );
		$this->assertSame( '4rem', $base['spacing.padding.left'] );
		$this->assertArrayNotHasKey( 'spacing.margin.top', $base, 'base style resets (margin 0) are left out' );
		$this->assertSame( '30px', $look->styles->get( 'tablet' )['typography.fontSize'] );
		$this->assertSame( '#ff0000', $look->styles->get( 'hover' )['color.text'] );
		$this->assertTrue( $look->visibility()->desktop );
		$this->assertFalse( $look->visibility()->mobile );
		$this->assertContains( 'laptop styles dropped', $look->notes );
		$this->assertContains( 'focus styles dropped', $look->notes );

		$missing = self::element( 'e-heading', array( 'classes' => self::prop( 'classes', array( 'g-missing' ) ) ) );
		$this->assertContains( 'style class g-missing not found', ( new AtomicStyles( $missing, 'e-heading' ) )->notes );
	}

	/**
	 * Grid and flexbox containers read their layout from styles.
	 */
	public function test_containers(): void {
		$grid = self::node(
			self::element(
				'e-grid',
				array(),
				array( self::element( 'e-div-block', array(), array( self::paragraph( 'One' ) ) ) ),
				array(
					'desktop' => array(
						'grid-template-columns' => self::prop(
							'grid-track-size',
							array(
								'size' => 2,
								'unit' => 'fr',
							)
						),
					),
				)
			)
		);
		$this->assertSame( 'container', $grid->type );
		$this->assertSame( 'grid', $grid->props['layout'] );
		$this->assertSame( 2, $grid->props['columns'] );
		$this->assertSame( 'container', $grid->children[0]->type );
		$this->assertSame( '<p>One</p>', $grid->children[0]->children[0]->props['html'] );

		$flex = self::node(
			self::element(
				'e-flexbox',
				array( 'tag' => self::prop( 'string', 'section' ) ),
				array(),
				array( 'desktop' => array( 'flex-direction' => self::prop( 'string', 'column' ) ) )
			)
		);
		$this->assertSame( 'flex', $flex->props['layout'] );
		$this->assertSame( 'column', $flex->props['direction'] );
		$this->assertSame( 'section', $flex->props['tag'] );
	}

	/**
	 * Widgets → the classic props contract.
	 */
	public function test_widgets(): void {
		$heading = self::node(
			self::element(
				'e-heading',
				array(
					'title'  => self::prop( 'escaped-html', 'Hello' ),
					'tag'    => self::prop( 'string', 'h3' ),
					'_cssid' => self::prop( 'string', 'intro' ),
				)
			)
		);
		$this->assertSame( 'heading', $heading->type );
		$this->assertSame( 'Hello', $heading->props['text'] );
		$this->assertSame( 3, $heading->props['level'] );
		$this->assertSame( 'intro', $heading->props['anchor'] );

		$button = self::node(
			self::element(
				'e-button',
				array(
					'text' => self::prop( 'escaped-html', 'Go' ),
					'link' => self::prop( 'link', array( 'destination' => self::prop( 'url', 'https://example.com' ) ) ),
				)
			)
		);
		$this->assertSame( 'Go', $button->props['text'] );
		$this->assertSame( 'https://example.com', $button->props['url'] );
		$this->assertSame( '', $button->props['target'] );

		$video = self::node( self::element( 'e-youtube', array( 'source' => self::prop( 'string', 'https://youtu.be/x' ) ) ) );
		$this->assertSame( 'video', $video->type );
		$this->assertSame( 'youtube', $video->props['host'] );
		$this->assertSame( 'https://youtu.be/x', $video->props['url'] );

		$dynamic = self::node( self::element( 'e-heading', array( 'title' => self::prop( 'dynamic', array( 'name' => 'post-title' ) ) ) ) );
		$this->assertSame( 'dynamic', $dynamic->type );
		$this->assertSame( 'heading', $dynamic->props['element_type'] );

		$maps = self::node( self::element( 'e-google-maps' ) );
		$this->assertSame( 'unknown', $maps->type );
		$this->assertTrue( $maps->props['atomic'] );
	}

	/**
	 * Tabs, accordion and list read titles and texts from their child elements.
	 */
	public function test_structures(): void {
		$tabs = self::node(
			self::element(
				'e-tabs',
				array( 'default-active-tab' => self::prop( 'number', 1 ) ),
				array(
					self::element( 'e-tabs-menu', array(), array( self::element( 'e-tab', array(), array( self::paragraph( 'First' ) ) ), self::element( 'e-tab', array(), array( self::paragraph( 'Second' ) ) ) ) ),
					self::element( 'e-tabs-content-area', array(), array( self::element( 'e-tab-content', array(), array( self::paragraph( 'Panel 1' ) ) ), self::element( 'e-tab-content', array(), array( self::paragraph( 'Panel 2' ) ) ) ) ),
				)
			)
		);
		$this->assertSame( 'tabs', $tabs->type );
		$this->assertSame( array( 'First', 'Second' ), array_column( $tabs->props['items'], 'title' ) );
		$this->assertSame( array( false, true ), array_column( $tabs->props['items'], 'open' ) );
		$this->assertTrue( $tabs->props['nested'] );
		$this->assertCount( 2, $tabs->children );
		$this->assertSame( '<p>Panel 2</p>', $tabs->children[1]->children[0]->props['html'] );

		$item      = static fn( string $title, string $text ): array => self::element(
			'e-accordion-item',
			array(),
			array(
				self::element( 'e-accordion-item-header', array(), array( self::element( 'e-accordion-item-title', array(), array( self::paragraph( $title ) ) ) ) ),
				self::element( 'e-accordion-item-content', array(), array( self::paragraph( $text ) ) ),
			)
		);
		$accordion = self::node( self::element( 'e-accordion', array( 'default_state' => self::prop( 'string', 'first_expanded' ) ), array( $item( 'Q1', 'A1' ), $item( 'Q2', 'A2' ) ) ) );
		$this->assertSame( array( 'Q1', 'Q2' ), array_column( $accordion->props['items'], 'title' ) );
		$this->assertSame( array( true, false ), array_column( $accordion->props['items'], 'open' ) );
		$this->assertSame( '<p>A2</p>', $accordion->children[1]->children[0]->props['html'] );

		$list = self::node(
			self::element(
				'e-list',
				array( 'tag' => self::prop( 'string', 'ol' ) ),
				array(
					self::element( 'e-list-item', array(), array( self::element( 'e-list-item-content', array(), array( self::paragraph( 'One' ) ) ) ) ),
					self::element( 'e-list-item', array(), array( self::element( 'e-list-item-content', array(), array( self::paragraph( 'Two' ) ) ) ) ),
				)
			)
		);
		$this->assertSame( array( 'One', 'Two' ), $list->props['items'] );
		$this->assertTrue( $list->props['ordered'] );
	}

	/**
	 * Form fields come from the field widgets, labels by input ID.
	 */
	public function test_form(): void {
		$form = self::node(
			self::element(
				'e-form',
				array( 'form-name' => self::prop( 'string', 'Contact' ) ),
				array(
					self::element(
						'e-form-label',
						array(
							'text'     => self::prop( 'escaped-html', 'E-Mail' ),
							'input-id' => self::prop( 'string', 'mail' ),
						)
					),
					self::element(
						'e-form-input',
						array(
							'type'     => self::prop( 'string', 'email' ),
							'_cssid'   => self::prop( 'string', 'mail' ),
							'required' => self::prop( 'boolean', true ),
						)
					),
					self::element( 'e-form-submit-button', array( 'text' => self::prop( 'escaped-html', 'Send' ) ) ),
				)
			)
		);
		$this->assertSame( 'form', $form->type );
		$this->assertSame( 'Contact', $form->props['label'] );
		$this->assertSame( 1, $form->props['fields'] );
		$field = $form->props['definition']['fields'][0];
		$this->assertSame( 'email', $field['type'] );
		$this->assertSame( 'E-Mail', $field['label'] );
		$this->assertTrue( $field['required'] );
		$this->assertSame( 'Send', $form->props['definition']['button_text'] );
	}

	/**
	 * Text and background colors are block supports by default when `color` is declared.
	 */
	public function test_default_color_supports(): void {
		$caps = Capabilities::for_site( '7.1' );
		$this->assertTrue( StyleAnalyzer::supports( 'core/heading', 'color.text', $caps )[0] );
		$this->assertTrue( StyleAnalyzer::supports( 'core/group', 'color.background', $caps )[0] );

		$node   = self::node(
			self::element(
				'e-heading',
				array( 'title' => self::prop( 'escaped-html', 'Colored' ) ),
				array(),
				array( 'desktop' => array( 'color' => self::prop( 'color', '#1e73be' ) ) )
			)
		);
		$post   = new \WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'page',
				'post_content' => '',
			)
		);
		$result = Converter::create( null, 'twentytwentyfive', true, array(), '7.1' )->convert( new Document( 0, 'elementor', '4.0.0', array( $node ) ), $post );
		$this->assertStringContainsString( '"color":{"text":"#1e73be"}', $result->markup );
		$this->assertTrue( $result->is_valid() );
	}
}

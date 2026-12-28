<?php
/**
 * Header and footer of the Hello Elementor theme.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use ByeByeBuilder\Source\Elementor\HelloTheme;
use PHPUnit\Framework\TestCase;

final class HelloThemeTest extends TestCase {

	/**
	 * Site with a title, no logo, no tagline and a menu.
	 *
	 * @var array<string, mixed>
	 */
	private const SITE = array(
		'has_logo' => false,
		'name'     => 'Test Site',
		'tagline'  => '',
		'menu'     => 14,
		'dynamic'  => true,
	);

	/**
	 * Widget types of the elements, depth first.
	 *
	 * @param array<int, array<string, mixed>> $elements Elements.
	 * @return array<int, string>
	 */
	private static function widgets( array $elements ): array {
		$types = array();
		foreach ( $elements as $element ) {
			if ( isset( $element['widgetType'] ) ) {
				$types[] = (string) $element['widgetType'];
			}
			$types = array_merge( $types, self::widgets( (array) ( $element['elements'] ?? array() ) ) );
		}
		return $types;
	}

	/**
	 * Block markup of elements, converted by the Elementor adapter.
	 *
	 * @param array<int, array<string, mixed>> $elements Elements.
	 */
	private static function markup( array $elements ): string {
		$adapter = new ElementorAdapter();
		$nodes   = ( new \ReflectionMethod( $adapter, 'nodes' ) )->invoke( $adapter, $elements, '' );
		$post    = new \WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'wp_template_part',
				'post_content' => '',
				'filter'       => 'raw',
			)
		);
		$result  = Converter::create( $adapter, 'ipsum', true, array(), '7.2' )->convert( new Document( 0, 'elementor', '', $nodes ), $post );
		return Serializer::serialize( $result->blocks );
	}

	public function test_settings_lose_their_prefix_globals_included(): void {
		$kit = array(
			'hello_header_gap' => array(
				'unit' => '%',
				'size' => 8,
			),
			'hello_footer_gap' => array(
				'unit' => 'px',
				'size' => 3,
			),
			'container_width'  => array(
				'unit' => 'px',
				'size' => 1200,
			),
			'__globals__'      => array(
				'hello_header_menu_color' => 'globals/colors?id=accent',
				'hello_footer_menu_color' => 'globals/colors?id=text',
			),
		);
		$own = HelloTheme::settings( $kit, 'hello_header_' );
		$this->assertSame(
			array(
				'unit' => '%',
				'size' => 8,
			),
			$own['gap']
		);
		$this->assertSame( array( 'menu_color' => 'globals/colors?id=accent' ), $own['__globals__'] );
		$this->assertArrayNotHasKey( 'container_width', $own );
	}

	public function test_header_shows_the_title_without_a_logo_and_the_menu(): void {
		$elements = HelloTheme::elements( 'header', array(), self::SITE );
		$this->assertCount( 1, $elements );
		$this->assertSame( 'header', $elements[0]['settings']['html_tag'] );
		$this->assertSame( 'boxed', $elements[0]['settings']['content_width'] );
		$this->assertSame( array( 'theme-site-title', 'nav-menu' ), self::widgets( $elements ) );
	}

	public function test_header_takes_width_side_margins_and_background(): void {
		$kit      = array(
			'hello_header_width'                 => 'full-width',
			'hello_header_gap'                   => array(
				'unit' => '%',
				'size' => 8,
			),
			'hello_header_background_background' => 'classic',
			'hello_header_background_color'      => '#112233',
			'hello_header_tagline_display'       => '',
		);
		$settings = HelloTheme::elements( 'header', $kit, self::SITE )[0]['settings'];
		$this->assertSame( 'full', $settings['content_width'] );
		$this->assertSame( '8%', $settings['padding']['left'] );
		$this->assertSame( '1rem', $settings['padding']['top'] );
		$this->assertSame( '#112233', $settings['background_color'] );
	}

	public function test_hidden_parts_and_stale_menus_are_left_out(): void {
		$kit  = array(
			'hello_header_logo_display'    => '',
			'hello_header_tagline_display' => '',
		);
		$site = array( 'menu' => 0 ) + self::SITE;
		$this->assertSame( array(), HelloTheme::elements( 'header', $kit, $site ) );
		$kit['hello_header_menu_display'] = '';
		$this->assertSame( array(), HelloTheme::elements( 'header', $kit, self::SITE ) );
	}

	public function test_footer_logo_without_a_logo_shows_nothing_but_the_copyright(): void {
		$kit      = array(
			'hello_footer_copyright_text' => 'Example © 2024',
			'hello_footer_menu_display'   => '',
		);
		$elements = HelloTheme::elements( 'footer', $kit, self::SITE );
		$this->assertSame( array( 'text-editor' ), self::widgets( $elements ) );
		$this->assertSame( '<p>Example © 2024</p>', $elements[0]['elements'][0]['settings']['editor'] );
	}

	public function test_classic_footer_is_its_menu_only(): void {
		$site = array( 'dynamic' => false ) + self::SITE;
		$this->assertSame( array( 'nav-menu' ), self::widgets( HelloTheme::elements( 'footer', array(), $site ) ) );
		$this->assertSame( array(), HelloTheme::elements( 'footer', array(), array( 'menu' => 0 ) + $site ) );
	}

	public function test_dropdown_layout_opens_the_menu_always(): void {
		$kit      = array( 'hello_header_menu_layout' => 'dropdown' );
		$elements = HelloTheme::elements( 'header', $kit, self::SITE );
		$this->assertSame( 'always', $elements[0]['elements'][1]['theme_props']['overlay'] );
	}

	public function test_header_converts_to_title_and_navigation(): void {
		$markup = self::markup( HelloTheme::elements( 'header', array(), self::SITE ) );
		$this->assertStringContainsString( '"tagName":"header"', $markup );
		$this->assertStringContainsString( '<!-- wp:site-title {"level":0', $markup );
		$this->assertStringContainsString( '"fontSize":"2.5rem"', $markup );
		$this->assertStringContainsString( '<!-- wp:navigation', $markup );
		$this->assertStringContainsString( '"justifyContent":"space-between"', $markup );
	}

	public function test_menu_keeps_its_font_size(): void {
		$kit    = array(
			'hello_header_menu_typography_typography' => 'custom',
			'hello_header_menu_typography_font_size'  => array(
				'unit' => 'px',
				'size' => 19,
			),
		);
		$markup = self::markup( HelloTheme::elements( 'header', $kit, self::SITE ) );
		$this->assertMatchesRegularExpression( '/<!-- wp:navigation [^>]*"fontSize":"19px"/', $markup );
	}

	public function test_copyright_line_has_no_margin(): void {
		$kit    = array( 'hello_footer_copyright_text' => 'Example' );
		$markup = self::markup( HelloTheme::elements( 'footer', $kit, array( 'menu' => 0 ) + self::SITE ) );
		$this->assertStringContainsString( '"margin":{"bottom":"0"}', $markup );
		$this->assertStringContainsString( '>Example</p>', $markup );
	}
}

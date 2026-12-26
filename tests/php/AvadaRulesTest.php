<?php
/**
 * Rules for Avada's conditions, dynamic data and defaults, and for the builders' post types.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\IR\Color;
use ByeByeBuilder\Source\Avada\AvadaDefaults;
use ByeByeBuilder\Source\Avada\AvadaDynamic;
use ByeByeBuilder\Source\Avada\AvadaGlobals;
use ByeByeBuilder\Source\Avada\AvadaInline;
use ByeByeBuilder\Source\Avada\AvadaLogics;
use ByeByeBuilder\Source\Avada\AvadaLook;
use ByeByeBuilder\Source\Avada\AvadaOptions;
use ByeByeBuilder\Source\Avada\AvadaSiteStyles;
use ByeByeBuilder\Source\Avada\AvadaStyles;
use ByeByeBuilder\Types\BuilderTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AvadaRulesTest extends TestCase {

	/**
	 * @param array<string, mixed> $options Global Options.
	 */
	private static function options( array $options = array() ): AvadaOptions {
		return new AvadaOptions( $options, new AvadaGlobals( $options ) );
	}

	/**
	 * @param array<mixed> $value Value.
	 */
	private static function encoded( array $value ): string {
		return base64_encode( (string) wp_json_encode( $value ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
	}

	/**
	 * @return array<string, mixed>
	 */
	private static function rule( string $field, string $value, string $comparison = 'equal', string $operator = 'and' ): array {
		return compact( 'field', 'value', 'comparison', 'operator' );
	}

	/**
	 * @return array<string, array{string, string, string}>
	 */
	public static function post_types(): array {
		return array(
			'Avada portfolio'        => array( 'avada_portfolio', 'post', 'single-portfolio-item' ),
			'Avada FAQ'              => array( 'avada_faq', 'post', 'single-faq-item' ),
			'Elementor landing page' => array( 'e-landing-page', 'page', '' ),
			'WooCommerce'            => array( 'product', '', '' ),
			'of the user'            => array( 'projects', '', '' ),
			'core'                   => array( 'post', '', '' ),
		);
	}

	#[DataProvider( 'post_types' )]
	public function test_only_post_types_of_the_builders_change( string $type, string $target, string $template ): void {
		$this->assertSame( $target, BuilderTypes::target( $type ) );
		$this->assertSame( $template, BuilderTypes::template( $type ) );
	}

	public function test_taxonomies_of_builder_types(): void {
		$this->assertSame( 'category', BuilderTypes::taxonomy( 'portfolio_category' ) );
		$this->assertSame( 'post_tag', BuilderTypes::taxonomy( 'portfolio_skills' ) );
		$this->assertSame( 'category', BuilderTypes::taxonomy( 'faq_category' ) );
		$this->assertSame( '', BuilderTypes::taxonomy( 'product_cat' ) );
	}

	public function test_conditions_are_worked_out_for_a_guest(): void {
		$members = AvadaLogics::of( self::encoded( array( self::rule( 'user_state', 'logged_in' ) ) ) );
		$guests  = AvadaLogics::of( self::encoded( array( self::rule( 'user_state', 'logged_out' ) ) ) );
		$buyers  = AvadaLogics::of( self::encoded( array( self::rule( 'cart_status', 'empty', 'not-equal' ) ) ) );
		$some    = AvadaLogics::of( self::encoded( array( self::rule( 'product_tag', 'new' ) ) ) );
		$this->assertStringContainsString( 'logged-in', $members->left_out() );
		$this->assertSame( '', $guests->left_out() );
		$this->assertStringContainsString( 'cart', $buyers->left_out() );
		$this->assertStringContainsString( 'some posts', $some->left_out() );
		$this->assertTrue( $some->is_dropped() );
		$this->assertFalse( $guests->is_dropped() );
	}

	public function test_conditions_with_a_choice_are_reported_only(): void {
		$logics = AvadaLogics::of( self::encoded( array( self::rule( 'user_state', 'logged_in' ), self::rule( 'cart_status', 'empty', 'equal', 'or' ) ) ) );
		$this->assertSame( '', $logics->left_out() );
		$this->assertNull( $logics->devices() );
		$this->assertTrue( $logics->is_dropped() );
	}

	public function test_device_conditions_become_visibility(): void {
		$logics = AvadaLogics::of( self::encoded( array( self::rule( 'device_type', 'mobile', 'not-equal' ), self::rule( 'user_state', 'logged_out' ) ) ) );
		$this->assertSame( array( true, true, false ), $logics->devices() );
		$this->assertNull( AvadaLogics::of( '' )->devices() );
	}

	public function test_data_inside_a_text_becomes_a_row(): void {
		$item = array(
			'tag'      => 'fusion_title',
			'atts'     => array(
				'font_size'     => '14px',
				'content_align' => 'center',
			),
			'children' => array(),
			'inner'    => 'From [awb_dd dynamic_data="post_date" post_date__format="Y"] <span style="color:#ff0000">on</span>',
		);
		$this->assertTrue( AvadaInline::has_data( $item ) );
		$row = AvadaInline::expand( $item );
		$this->assertSame( 'row', $row['box']['direction'] );
		$this->assertSame( 'center', $row['box']['justify'] );
		$this->assertCount( 3, $row['children'] );
		$this->assertSame( 'From', $row['children'][0]['inner'] );
		$this->assertSame(
			array(
				'element_content' => array(
					'data'   => 'post_date',
					'format' => 'Y',
				),
			),
			AvadaDynamic::params( $row['children'][1]['atts'] )
		);
		$this->assertSame( '#ff0000', $row['children'][2]['atts']['text_color'] );
		$this->assertSame( '14px', $row['children'][2]['atts']['font_size'] );
	}

	public function test_own_background_size(): void {
		$atts = array(
			'background_image'              => 'https://example.test/a.jpg',
			'background_size'               => 'custom',
			'background_custom_size'        => 'auto 100%',
			'background_size_medium'        => 'custom',
			'background_custom_size_medium' => '55% auto',
		);

		$styles = AvadaStyles::styles( $atts, new AvadaGlobals() );
		$this->assertSame( 'auto 100%', $styles->get( 'base' )['background.size'] ?? null );
		$this->assertSame( '55% auto', $styles->get( 'tablet' )['background.size'] ?? null );
	}

	public function test_round_pictures(): void {
		$own     = AvadaDefaults::fill( 'fusion_imageframe', array( 'borderradius' => 'round' ), self::options(), false );
		$default = AvadaDefaults::fill( 'fusion_imageframe', array(), self::options( array( 'imageframe_border_radius' => '8px' ) ), false );
		$this->assertSame( '50%', $own['border_radius'] );
		$this->assertSame( '8px', $default['border_radius'] );
	}

	public function test_accordion_lines_and_boxes(): void {
		$look  = new AvadaLook( self::options() );
		$lines = $look->accordion(
			array(
				'boxed_mode'    => 'no',
				'divider_line'  => 'yes',
				'divider_color' => '#cccccc',
				'padding_left'  => '24px',
			)
		);
		$boxed = $look->accordion(
			array(
				'boxed_mode'   => 'yes',
				'border_size'  => '2',
				'border_color' => '#111111',
			)
		);
		$this->assertSame( '#cccccc', $lines['item']['border.bottom.color'] );
		$this->assertSame( '24px', $lines['item']['spacing.padding.left'] );
		$this->assertArrayNotHasKey( 'border.width', $lines['item'] );
		$this->assertSame( '2px', $boxed['item']['border.width'] );
		$this->assertArrayNotHasKey( 'border.bottom.width', $boxed['item'] );
	}

	public function test_quotes_in_texts(): void {
		$options = array(
			'primary_color'        => '#65bc7b',
			'testimonial_bg_color' => '#f5f5f5',
		);

		$quote = AvadaSiteStyles::from_options( $options, new AvadaGlobals( $options ) )['quote'];
		$this->assertSame( '#65bc7b', $quote['border.left.color'] );
		$this->assertSame( '#f5f5f5', $quote['color.background'] );
		$this->assertSame( '4px', $quote['border.left.width'] );
	}

	public function test_hex_with_transparency(): void {
		$this->assertSame( '#ffffffbf', Color::hex_alpha( array( 255.0, 255.0, 255.0, 0.75 ) ) );
		$this->assertSame( '#102030', Color::hex_alpha( array( 16.0, 32.0, 48.0, 1.0 ) ) );
	}
}

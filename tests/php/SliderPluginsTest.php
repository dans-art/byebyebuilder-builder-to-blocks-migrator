<?php
/**
 * Sliders of separate slider plugins stay with that plugin. Posts are
 * built in memory; Elementor data is served through a meta filter.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use ByeByeBuilder\Source\SliderPlugins;
use PHPUnit\Framework\TestCase;

final class SliderPluginsTest extends TestCase {

	private const POST_ID = 987654321;

	private static function post( string $content ): \WP_Post {
		return new \WP_Post(
			(object) array(
				'ID'           => self::POST_ID,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
				'filter'       => 'raw',
			)
		);
	}

	/**
	 * All nodes of a tree, depth first.
	 *
	 * @param array<int, Node> $nodes Nodes.
	 * @return array<int, Node>
	 */
	private static function flatten( array $nodes ): array {
		$all = array();
		foreach ( $nodes as $node ) {
			$all[] = $node;
			array_push( $all, ...self::flatten( $node->children ) );
		}
		return $all;
	}

	public function test_widget_with_stored_shortcode_keeps_it(): void {
		$text = SliderPlugins::elementor_shortcode( 'slider_revolution', array( 'shortcode' => '[rev_slider alias="home"][/rev_slider]' ) );
		$this->assertSame( '[rev_slider alias="home"]', $text );
	}

	public function test_widget_with_id_builds_the_shortcode(): void {
		$this->assertSame( '[layerslider id="3"]', SliderPlugins::elementor_shortcode( 'layerslider', array( 'identifier' => '3' ) ) );
		$this->assertSame( '[smartslider3 slider="7"]', SliderPlugins::elementor_shortcode( 'smartslider', array( 'smartsliderid' => 7 ) ) );
	}

	public function test_layerslider_widget_keeps_its_overrides(): void {
		$settings = array(
			'identifier' => '4',
			'skin'       => 'v6',
			'autostart'  => 'disabled',
			'type'       => '',
			'firstslide' => 2,
		);
		$this->assertSame( '[layerslider id="4" skin="v6" autostart="disabled" firstslide="2"]', SliderPlugins::elementor_shortcode( 'layerslider', $settings ) );
	}

	public function test_revolution_title_is_not_taken_for_the_alias(): void {
		$this->assertSame( '', SliderPlugins::elementor_shortcode( 'slider_revolution', array( 'revslidertitle' => 'Home Slider' ) ) );
		$text = SliderPlugins::elementor_shortcode(
			'slider_revolution',
			array(
				'revslidertitle' => 'Home Slider',
				'text'           => '[rev_slider alias="home-1"]',
			)
		);
		$this->assertSame( '[rev_slider alias="home-1"]', $text );
	}

	public function test_metaslider_has_no_widget(): void {
		$this->assertSame( '', SliderPlugins::elementor_shortcode( 'metaslider', array( 'id' => '9' ) ) );
	}

	public function test_smart_slider_avada_element_becomes_its_shortcode(): void {
		$this->assertSame( '[smartslider3 slider="home"]', SliderPlugins::avada_shortcode( 'fusion_smartslider3', array( 'slider' => 'home' ) ) );
		$this->assertSame( '', SliderPlugins::avada_shortcode( 'fusion_smartslider3', array() ) );
		$this->assertSame( '', SliderPlugins::avada_shortcode( 'fusion_text', array( 'slider' => '3' ) ) );

		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_smartslider3 slider="3"][/fusion_smartslider3][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$nodes   = self::flatten( ( new AvadaAdapter() )->parse( self::post( $content ) )->nodes );
		$codes   = array();
		foreach ( $nodes as $node ) {
			if ( 'shortcode' === $node->type ) {
				$codes[] = (string) $node->props['text'];
			}
		}
		$this->assertSame( array( '[smartslider3 slider="3"]' ), $codes );
	}

	public function test_other_widgets_and_empty_settings_are_ignored(): void {
		$this->assertSame( '', SliderPlugins::elementor_shortcode( 'heading', array( 'title' => '[rev_slider alias="x"]' ) ) );
		$this->assertSame( '', SliderPlugins::elementor_shortcode( 'slider_revolution', array() ) );
	}

	public function test_avada_slider_plugin_elements_stay_shortcodes(): void {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][rev_slider alias="home"][/rev_slider][/fusion_builder_column][fusion_builder_column type="1_1"][layerslider id="2"][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$nodes   = self::flatten( ( new AvadaAdapter() )->parse( self::post( $content ) )->nodes );
		$codes   = array();
		foreach ( $nodes as $node ) {
			if ( 'shortcode' === $node->type ) {
				$codes[] = (string) $node->props['tag'];
			}
		}
		$this->assertSame( array( 'rev_slider', 'layerslider' ), $codes );
	}

	public function test_avada_page_slider_option_becomes_the_first_section(): void {
		$cases   = array(
			array(
				array(
					'slider_type' => 'rev',
					'revslider'   => 'home',
				),
				'rev_slider',
			),
			array(
				array(
					'slider_type' => 'flex',
					'wooslider'   => 'collection',
				),
				'fusion_fusionslider',
			),
			array(
				array(
					'slider_type' => 'flex',
					'wooslider'   => '0',
				),
				null,
			),
			array(
				array(
					'slider_type' => 'no',
					'revslider'   => 'home',
				),
				null,
			),
		);
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]Hi[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		foreach ( $cases as [ $options, $expected ] ) {
			$filter = static function ( $value, $object_id, $meta_key ) use ( $options ) {
				$is_ours = self::POST_ID === (int) $object_id && '_fusion' === $meta_key;
				return $is_ours ? array( $options ) : $value;
			};
			add_filter( 'get_post_metadata', $filter, 10, 3 );
			try {
				$nodes = ( new AvadaAdapter() )->parse( self::post( $content ) )->nodes;
			} finally {
				remove_filter( 'get_post_metadata', $filter, 10 );
			}
			$first = self::flatten( array( $nodes[0] ) );
			$names = array_map( static fn( Node $node ): string => 'shortcode' === $node->type ? (string) $node->props['tag'] : $node->source->element, $first );
			$found = array_values( array_intersect( $names, array( 'rev_slider', 'fusion_fusionslider' ) ) );
			if ( null === $expected ) {
				$this->assertCount( 1, $nodes, wp_json_encode( $options ) );
				$this->assertSame( array(), $found );
				continue;
			}
			$this->assertCount( 2, $nodes, 'slider section before the content' );
			$this->assertSame( array( $expected ), $found );
		}
	}

	public function test_elementor_slider_widget_becomes_shortcode_node(): void {
		$data   = array(
			array(
				'id'       => 'c1',
				'elType'   => 'container',
				'settings' => array(),
				'elements' => array(
					array(
						'id'         => 'w1',
						'elType'     => 'widget',
						'widgetType' => 'smartslider',
						'settings'   => array( 'smartsliderid' => '5' ),
						'elements'   => array(),
					),
				),
			),
		);
		$filter = static function ( $value, $object_id, $meta_key ) use ( $data ) {
			if ( self::POST_ID !== (int) $object_id ) {
				return $value;
			}
			$values = array(
				'_elementor_data'      => wp_json_encode( $data ),
				'_elementor_edit_mode' => 'builder',
				'_elementor_version'   => '3.30.0',
			);
			return array_key_exists( $meta_key, $values ) ? array( $values[ $meta_key ] ) : $value;
		};
		add_filter( 'get_post_metadata', $filter, 10, 3 );
		try {
			$nodes = self::flatten( ( new ElementorAdapter() )->parse( self::post( '' ) )->nodes );
		} finally {
			remove_filter( 'get_post_metadata', $filter, 10 );
		}
		$sliders = array_values( array_filter( $nodes, static fn( Node $node ): bool => 'shortcode' === $node->type ) );
		$this->assertCount( 1, $sliders );
		$this->assertSame( '[smartslider3 slider="5"]', $sliders[0]->props['text'] );
	}
}

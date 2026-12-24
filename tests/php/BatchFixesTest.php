<?php
/**
 * Rules found by the batch run of 2026-12-24: event details (D102), off-canvas
 * links (D8) and order flipped on tablets or phones.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Blocks\Block;
use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Convert\ConversionResult;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\Convert\EventsCalendar;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use PHPUnit\Framework\TestCase;

final class BatchFixesTest extends TestCase {

	/**
	 * In-memory post.
	 *
	 * @param string $type    Post type.
	 * @param string $content Content.
	 */
	private static function post( string $type, string $content = '' ): \WP_Post {
		return new \WP_Post(
			(object) array(
				'ID'           => 987654322,
				'post_type'    => $type,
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

	public function test_event_content_goes_into_the_event_blocks(): void {
		if ( ! class_exists( 'Tribe__Events__Main' ) ) {
			eval( 'final class Tribe__Events__Main {}' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Stands in for The Events Calendar.
		}
		$text  = new Block( 'core/paragraph', array(), array(), array( '<p>Text</p>' ) );
		$event = Serializer::serialize( EventsCalendar::wrap( array( $text ), self::post( 'tribe_events' ) ) );
		$names = array();
		preg_match_all( '/<!-- wp:([a-z\/-]+)/', $event, $names );
		$this->assertSame( array( 'tribe/event-datetime', 'tribe/featured-image', 'paragraph', 'tribe/event-links', 'tribe/classic-event-details', 'tribe/event-venue' ), $names[1] );

		$page = EventsCalendar::wrap( array( $text ), self::post( 'page' ) );
		$this->assertSame( array( $text ), $page );

		$has_details = array( new Block( 'tribe/event-datetime' ), $text );
		$this->assertSame( $has_details, EventsCalendar::wrap( $has_details, self::post( 'tribe_events' ) ), 'event blocks are not added twice' );
	}

	public function test_avada_off_canvas_link_is_dropped_and_the_button_stays(): void {
		$params  = base64_encode(
			(string) wp_json_encode(
				array(
					'link' => array(
						'data'          => 'open_off_canvas',
						'off_canvas_id' => '786',
					),
				)
			)
		); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Avada's format.
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_button color="custom" dynamic_params="' . $params . '"]Track Order[/fusion_button][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$nodes   = self::flatten( ( new AvadaAdapter() )->parse( self::post( 'page', $content ) )->nodes );
		$buttons = array_values( array_filter( $nodes, static fn( Node $node ): bool => 'fusion_button' === $node->source->element ) );
		$this->assertCount( 1, $buttons );
		$this->assertSame( 'button', $buttons[0]->type );
		$this->assertContains( 'off-canvas link dropped', $buttons[0]->notes() );
	}

	public function test_avada_project_url_and_copyright_go_after_the_content(): void {
		$options = array(
			'project_url'      => 'https://example.com/work',
			'project_url_text' => 'Example',
			'copy_url'         => 'https://example.com/legal',
			'copy_url_text'    => '',
		);
		$filter  = static function ( $value, $object_id, $meta_key ) use ( $options ) {
			$is_ours = 987654322 === (int) $object_id && '_fusion' === $meta_key;
			return $is_ours ? array( $options ) : $value;
		};
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]Hi[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		add_filter( 'get_post_metadata', $filter, 10, 3 );
		try {
			$work = ( new AvadaAdapter() )->parse( self::post( 'avada_portfolio', $content ) )->nodes;
			$page = ( new AvadaAdapter() )->parse( self::post( 'page', $content ) )->nodes;
		} finally {
			remove_filter( 'get_post_metadata', $filter, 10 );
		}
		$this->assertCount( 2, $work, 'project details after the content' );
		$this->assertCount( 1, $page, 'pages get no project details' );
		$texts = array_values( array_filter( self::flatten( array( $work[1] ) ), static fn( Node $node ): bool => 'fusion_text' === $node->source->element ) );
		$this->assertCount( 1, $texts );
		$html = (string) wp_json_encode( $texts[0]->props );
		$this->assertStringContainsString( 'Project URL:', $html );
		$this->assertStringContainsString( 'https:\/\/example.com\/work', $html );
		$this->assertStringNotContainsString( 'Copyright:', $html, 'a link without its text is not shown, as in Avada' );
	}

	/**
	 * Converts Elementor elements for WordPress 7.2.
	 *
	 * @param array<int, array<string, mixed>> $elements Elements.
	 */
	private static function convert( array $elements ): ConversionResult {
		$nodes = ( new \ReflectionMethod( ElementorAdapter::class, 'nodes' ) )->invoke( new ElementorAdapter(), $elements, '' );
		$doc   = new Document( 0, 'elementor', '4.0', $nodes, array() );
		return Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( $doc, self::post( 'page' ) );
	}

	public function test_container_reversed_on_tablets_only(): void {
		$widget = static fn( string $id, string $text ): array => array(
			'id'         => $id,
			'elType'     => 'widget',
			'widgetType' => 'heading',
			'settings'   => array( 'title' => $text ),
			'elements'   => array(),
		);
		$box    = array(
			'id'       => 'c1',
			'elType'   => 'container',
			'settings' => array(
				'content_width'         => 'full',
				'flex_direction'        => 'column',
				'flex_direction_tablet' => 'column-reverse',
				'flex_direction_mobile' => 'column',
				'flex_align_items'      => 'center',
			),
			'elements' => array( $widget( 'w1', 'Picture' ), $widget( 'w2', 'Text' ) ),
		);
		$markup = self::convert( array( $box ) )->markup;
		$tablet = '"@tablet":{"css":"\u0026{flex-direction:column-reverse !important}"}';
		$this->assertStringContainsString( $tablet, $markup );
		$this->assertStringNotContainsString( '"@mobile":{"css"', $markup, 'phones keep the desktop order' );
		$this->assertLessThan( strpos( $markup, 'Text' ), strpos( $markup, 'Picture' ), 'desktop order kept in the markup' );
	}
}

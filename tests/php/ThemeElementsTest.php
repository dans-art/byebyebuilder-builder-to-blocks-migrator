<?php
/**
 * Theme elements → core theme structures (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Convert\ConversionResult;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\IR\Document;
use ByeByeBuilder\IR\Node;
use ByeByeBuilder\IR\SourceInfo;
use ByeByeBuilder\Source\Avada\AvadaTheme;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use ByeByeBuilder\Source\Elementor\ElementorTheme;
use ByeByeBuilder\Theme\Menus;
use PHPUnit\Framework\TestCase;

/**
 * Builds theme widgets from normalized props; nothing is written (dry: no menu posts).
 */
final class ThemeElementsTest extends TestCase {

	/**
	 * Elementor theme widget node.
	 *
	 * @param string               $widget   Widget.
	 * @param array<string, mixed> $settings Settings.
	 */
	private static function elementor( string $widget, array $settings = array() ): Node {
		return new Node( 'theme_element', new SourceInfo( 'elementor', $widget, 'e-' . $widget ), ElementorTheme::props( $widget, $settings ) );
	}

	/**
	 * Avada element node.
	 *
	 * @param string                $tag  Tag.
	 * @param array<string, string> $atts Attributes.
	 */
	private static function avada( string $tag, array $atts = array() ): Node {
		return new Node( 'theme_element', new SourceInfo( 'avada', $tag, 'a-' . $tag ), AvadaTheme::props( $tag, $atts ) );
	}

	/**
	 * Converts nodes.
	 *
	 * @param array<int, Node> $nodes   Nodes.
	 * @param string           $wp      Target version.
	 * @param bool             $adapter Use the Elementor adapter (loop items).
	 */
	private static function convert( array $nodes, string $wp = '7.1', bool $adapter = false ): ConversionResult {
		$post = new \WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'page',
				'post_content' => '',
			)
		);
		$doc  = new Document( 0, 'elementor', '3', $nodes );
		return Converter::create( $adapter ? new ElementorAdapter() : null, 'twentytwentyfive', true, array(), $wp )->convert( $doc, $post );
	}

	/**
	 * Notes of the first report row.
	 *
	 * @param ConversionResult $result Result.
	 */
	private static function notes( ConversionResult $result ): string {
		return implode( ' | ', array_merge( ...array_map( static fn( array $row ): array => (array) $row['notes'], $result->rows ) ) );
	}

	/**
	 * A classic menu becomes a navigation block; without writing there is no ref yet.
	 */
	public function test_menu_without_writing(): void {
		$menus = wp_get_nav_menus();
		if ( array() === $menus ) {
			$this->markTestSkipped( 'No classic menu on the test site.' );
		}
		// A menu converted by an earlier, unrestored run is reused (ref); pick one that is not.
		$fresh  = array_values( array_filter( $menus, static fn( \WP_Term $menu ): bool => null === Items::latest( Menus::OBJECT_TYPE, (int) $menu->term_id, Items::ACTIVE ) ) );
		$menu   = $fresh[0] ?? $menus[0];
		$result = self::convert(
			array(
				self::elementor(
					'nav-menu',
					array(
						'menu'   => $menu->slug,
						'layout' => 'vertical',
					)
				),
			)
		);
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		if ( array() !== $fresh ) {
			$this->assertStringContainsString( '<!-- wp:navigation {"layout":{"type":"flex","orientation":"vertical"}} /-->', $result->markup );
			$this->assertStringContainsString( 'becomes a navigation menu when written', self::notes( $result ) );
		} else {
			$this->assertMatchesRegularExpression( '/<!-- wp:navigation \{"ref":\d+,"layout":\{"type":"flex","orientation":"vertical"\}\} \/-->/', $result->markup );
		}

		$missing = self::convert( array( self::avada( 'fusion_menu', array( 'menu' => 'no-such-menu' ) ) ) );
		$this->assertStringContainsString( '<!-- wp:navigation /-->', $missing->markup );
		$this->assertStringContainsString( 'menu not found', self::notes( $missing ) );
	}

	/**
	 * Loop grid: query from the settings, pagination labels, no-results text.
	 */
	public function test_loop_grid_query_and_pagination(): void {
		$result = self::convert(
			array(
				self::elementor(
					'loop-grid',
					array(
						'posts_per_page'              => 9,
						'columns'                     => '2',
						'post_query_include'          => array( 'terms' ),
						'post_query_include_term_ids' => array( (int) get_term( (int) get_option( 'default_category' ) )->term_taxonomy_id ),
						'pagination_type'             => 'numbers_and_prev_next',
						'pagination_prev_label'       => 'Back',
						'pagination_next_label'       => 'More',
					)
				),
			)
		);
		$markup = $result->markup;
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '"perPage":9', $markup );
		$this->assertStringContainsString( '"taxQuery":{"include":{"category":[' . (int) get_option( 'default_category' ) . ']}}', $markup );
		$this->assertStringContainsString( '<!-- wp:post-template {"layout":{"type":"grid","columnCount":2}} -->', $markup );
		$this->assertStringContainsString( '<!-- wp:query-pagination-previous {"label":"Back"} /-->', $markup );
		$this->assertStringContainsString( '<!-- wp:query-pagination-numbers /-->', $markup );
		$this->assertStringContainsString( '<!-- wp:post-title {"isLink":true} /-->', $markup, 'default item without a loop template' );
	}

	/**
	 * A loop item template is converted into the post template.
	 */
	public function test_loop_item_template(): void {
		$items = get_posts(
			array(
				'post_type'   => 'elementor_library',
				'numberposts' => 1,
				'meta_key'    => '_elementor_template_type', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Test.
				'meta_value'  => 'loop-item', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Test.
			)
		);
		if ( array() === $items ) {
			$this->markTestSkipped( 'No loop item on the test site.' );
		}
		$result = self::convert( array( self::elementor( 'loop-grid', array( 'template_id' => $items[0]->ID ) ) ), '7.1', true );
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertMatchesRegularExpression( '#<!-- wp:post-template[^>]*-->\s*<!-- wp:(group|post-)#', $result->markup );
		$this->assertStringNotContainsString( 'wp:html', $result->markup );
	}

	/**
	 * Archive posts follow the main query.
	 */
	public function test_archive_posts_inherit(): void {
		$result = self::convert( array( self::avada( 'fusion_tb_archives', array( 'excerpt' => 'no' ) ) ) );
		$this->assertStringContainsString( '"inherit":true', $result->markup );
		$this->assertStringNotContainsString( 'wp:post-excerpt', $result->markup );
		$this->assertStringContainsString( 'wp:query-pagination-numbers', $result->markup );
	}

	/**
	 * Post info / meta: supported items become blocks, the rest is reported.
	 */
	public function test_post_meta(): void {
		$result = self::convert( array( self::avada( 'fusion_tb_meta', array( 'meta' => 'author,published_date,modified_date,categories,read_time' ) ) ), '7.1' );
		$markup = $result->markup;
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( 'wp:post-author-name', $markup );
		$this->assertStringContainsString( '"field":"modified"', $markup );
		$this->assertStringContainsString( '<!-- wp:post-terms {"term":"category"} /-->', $markup );
		$this->assertStringNotContainsString( 'read_time', $markup );

		$legacy = self::convert( array( self::avada( 'fusion_tb_meta', array( 'meta' => 'modified_date' ) ) ), '6.6' );
		$this->assertStringContainsString( '"displayType":"modified"', $legacy->markup );

		$elementor = self::convert(
			array(
				self::elementor(
					'post-info',
					array(
						'icon_list' => array(
							array(
								'type'     => 'terms',
								'taxonomy' => 'post_tag',
							),
							array( 'type' => 'custom' ),
						),
					)
				),
			)
		);
		$this->assertStringContainsString( '{"term":"post_tag"}', $elementor->markup );
	}

	/**
	 * Author box, previous/next links and comments.
	 */
	public function test_author_navigation_comments(): void {
		$result = self::convert(
			array(
				self::elementor( 'author-box', array( 'show_biography' => '' ) ),
				self::elementor( 'post-navigation', array( 'prev_label' => 'Older' ) ),
				self::avada( 'fusion_tb_comments' ),
			)
		);
		$markup = $result->markup;
		$this->assertTrue( $result->is_valid(), implode( '; ', $result->errors ) );
		$this->assertStringContainsString( '<!-- wp:avatar {"size":64} /-->', $markup );
		$this->assertStringNotContainsString( 'post-author-biography', $markup );
		$this->assertStringContainsString( '<!-- wp:post-navigation-link {"type":"previous","label":"Older","showTitle":true,"linkLabel":true} /-->', $markup );
		$this->assertStringContainsString( 'wp:comment-template', $markup );
		$this->assertStringContainsString( 'wp:post-comments-form', $markup );

		$custom = self::convert( array( self::elementor( 'author-box', array( 'source' => 'custom' ) ) ) );
		$this->assertStringNotContainsString( 'wp:avatar', $custom->markup );
	}

	/**
	 * Titles keep their level; archive titles get the archive type.
	 */
	public function test_titles(): void {
		$result = self::convert( array( self::elementor( 'theme-post-title', array( 'header_size' => 'h3' ) ), self::elementor( 'theme-archive-title' ) ) );
		$this->assertStringContainsString( '<!-- wp:post-title {"level":3} /-->', $result->markup );
		$this->assertStringContainsString( '<!-- wp:query-title {"type":"archive"} /-->', $result->markup );
	}
}

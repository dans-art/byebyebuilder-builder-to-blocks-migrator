<?php
/**
 * Rules found by the batch run of 2026-12-26 (new templates).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Blocks\Serializer;
use ByeByeBuilder\Convert\Converter;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\Avada\AvadaGlobals;
use ByeByeBuilder\Source\Avada\AvadaInlineTags;
use ByeByeBuilder\Source\Avada\AvadaTheme;
use ByeByeBuilder\Theme\MenuItems;
use PHPUnit\Framework\TestCase;

final class BatchFixes2Test extends TestCase {

	/**
	 * In-memory post.
	 *
	 * @param string $content Content.
	 */
	private static function post( string $content ): \WP_Post {
		return new \WP_Post(
			(object) array(
				'ID'           => 987654323,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_content' => $content,
				'filter'       => 'raw',
			)
		);
	}

	/**
	 * Block markup of an Avada text element.
	 *
	 * @param string $text Inner content of [fusion_text].
	 */
	private static function avada_text( string $text ): string {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]' . $text . '[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$doc     = ( new AvadaAdapter() )->parse( $post );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( $doc, $post );
		return ( new Serializer() )->serialize( $result->blocks );
	}

	public function test_avada_highlight_becomes_the_editors_highlight(): void {
		$html = self::avada_text( 'We are [fusion_highlight background="yes" color="#fbe12e" text_color="#383838" rounded="no"]your agency[/fusion_highlight] here.' );
		$this->assertStringNotContainsString( '[fusion_', $html );
		$this->assertStringContainsString( '<mark class="has-inline-color" style="background-color:#fbe12e;color:#383838">your agency</mark>', $html );
	}

	public function test_avada_highlight_without_background_keeps_its_text_color(): void {
		$html = AvadaInlineTags::convert( '[fusion_highlight background="no" text_color="#ff0000"]red[/fusion_highlight]', static fn( string $c ): string => $c, '#000000' );
		$this->assertSame( '<mark style="background-color:rgba(0, 0, 0, 0);color:#ff0000" class="has-inline-color">red</mark>', $html );
	}

	public function test_avada_drop_cap_at_the_start_becomes_cores_drop_cap(): void {
		$html = self::avada_text( '[fusion_dropcap color="" boxed="yes" boxed_radius="50%"]L[/fusion_dropcap]orem ipsum dolor.' );
		$this->assertStringNotContainsString( '[fusion_', $html );
		$this->assertStringContainsString( '"dropCap":true', $html );
		$this->assertStringContainsString( '<p class="has-drop-cap" style="margin-bottom:20px">Lorem ipsum dolor.</p>', $html );
	}

	public function test_avada_drop_cap_inside_a_sentence_keeps_its_letter(): void {
		$html = self::avada_text( 'A [fusion_dropcap]B[/fusion_dropcap]C.' );
		$this->assertStringNotContainsString( 'dropCap', $html );
		$this->assertStringNotContainsString( 'bbb-drop-cap', $html );
		$this->assertStringContainsString( 'A BC.', $html );
	}

	public function test_avada_tooltip_keeps_its_words(): void {
		$html = AvadaInlineTags::convert( 'See [fusion_tooltip title="More"]this[/fusion_tooltip].', static fn( string $c ): string => $c, '' );
		$this->assertSame( 'See this.', $html );
	}

	public function test_custom_palette_colors_are_resolved(): void {
		$globals = new AvadaGlobals(
			array(
				'color_palette' => array(
					'color1'         => array( 'color' => '#ffffff' ),
					'custom_color_2' => array( 'color' => '#ff0000' ),
				),
			)
		);
		$this->assertSame( '#ff0000', $globals->resolve( 'var(--awb-custom_color_2)' ) );
		$this->assertSame( '#ff0000', $globals->resolve( 'hsla(var(--awb-custom_color_2-h),var(--awb-custom_color_2-s),var(--awb-custom_color_2-l),var(--awb-custom_color_2-a))' ) );
		$this->assertSame( 'rgba(255,0,0,0.6)', $globals->resolve( 'hsla(var(--awb-custom_color_2-h),var(--awb-custom_color_2-s),var(--awb-custom_color_2-l),calc(var(--awb-custom_color_2-a) - 40%))' ) );
	}

	public function test_avada_portfolio_grid_keeps_its_columns_and_post_type(): void {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_portfolio layout="grid" columns="3" number_posts="6" cat_slug="" exclude_cats="" portfolio_title_display="all" content_length="no_text"][/fusion_portfolio][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$is_new  = ! post_type_exists( 'avada_portfolio' );
		if ( $is_new ) {
			register_post_type( 'avada_portfolio', array( 'public' => true ) );
		}
		$result = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		if ( $is_new ) {
			unregister_post_type( 'avada_portfolio' );
		}
		$html = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( '"postType":"avada_portfolio"', $html );
		$this->assertStringContainsString( '"perPage":6', $html );
		$this->assertStringContainsString( '"columnCount":3', $html );
		$this->assertStringContainsString( 'wp:post-title', $html );
		$this->assertStringNotContainsString( 'wp:post-excerpt', $html );
	}

	public function test_avada_google_map_becomes_an_embedded_map(): void {
		$options = new \ByeByeBuilder\Source\Avada\AvadaOptions( array( 'privacy_embeds' => '0' ), new AvadaGlobals() );
		$html    = (string) \ByeByeBuilder\Source\Avada\AvadaMaps::google(
			array(
				'address' => 'Oxford',
				'height'  => '580px',
				'width'   => '1200px',
				'zoom'    => '12',
			),
			$options
		)['html'];
		$this->assertStringContainsString( '<iframe loading="lazy" src="https://maps.google.com/maps?q=Oxford&#038;t=m&#038;z=12&#038;output=embed', $html );
		$this->assertStringContainsString( 'max-width:1200px;height:580px', $html );
	}

	public function test_avada_google_map_with_privacy_consent_loads_nothing_from_google(): void {
		$options = new \ByeByeBuilder\Source\Avada\AvadaOptions(
			array(
				'privacy_embeds'      => '1',
				'privacy_embed_types' => array( 'youtube', 'gmaps' ),
				'privacy_color'       => '#e0dede',
			),
			new AvadaGlobals()
		);
		$html    = (string) \ByeByeBuilder\Source\Avada\AvadaMaps::google(
			array(
				'address' => 'Oxford',
				'height'  => '580px',
			),
			$options
		)['html'];
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringContainsString( 'min-height:580px', $html );
		$this->assertStringContainsString( 'color:#e0dede', $html );
		$this->assertStringContainsString( 'href="https://www.google.com/maps/search/?api=1&#038;query=Oxford"', $html );
	}

	public function test_avada_flip_boxes_become_cards_with_front_and_back(): void {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_flip_boxes columns="2"]'
			. '[fusion_flip_box title_front="Front A" text_front="Front text" title_back="Back A" background_color_front="#112233"]Back text[/fusion_flip_box]'
			. '[fusion_flip_box title_front="Front B" title_back="Back B"][fusion_map address="Paris" height="200px" /][/fusion_flip_box]'
			. '[/fusion_flip_boxes][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html    = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( '"layout":{"type":"grid","columnCount":2}', $html );
		$this->assertStringContainsString( '"background":"#112233"', $html );
		foreach ( array( 'Front A', 'Front text', 'Back A', 'Back text', 'Front B', 'Back B' ) as $words ) {
			$this->assertStringContainsString( $words, $html );
		}
		$this->assertLessThan( strpos( $html, 'Back A' ), strpos( $html, 'Front A' ), 'front above back' );
		// The map inside a back is kept (its iframe needs a user who may post HTML, which the test has not).
		$this->assertStringContainsString( '<!-- wp:html -->', $html );
	}

	public function test_avada_scroll_progress_is_left_out(): void {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_scroll_progress position="top" height="4px" /][fusion_text]Body[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html    = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringNotContainsString( 'progress', $html );
		$this->assertStringContainsString( 'Body', $html );
	}

	public function test_avada_meta_keeps_its_link_color_and_alignment(): void {
		$props = AvadaTheme::props(
			'fusion_tb_meta',
			array(
				'meta'       => 'author,categories',
				'link_color' => '#fbe12e',
				'alignment'  => 'center',
			)
		);
		$this->assertSame( '#fbe12e', $props['link_color'] );
		$this->assertSame( 'center', $props['justify'] );
	}

	public function test_search_beside_a_menu_button_stands_next_to_the_navigation(): void {
		$menu_id = wp_create_nav_menu( 'bbb-test-flyout-' . wp_rand() );
		$this->assertIsInt( $menu_id );
		$meta   = '_menu_item_fusion_megamenu';
		$search = wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'  => 'Search',
				'menu-item-url'    => '#fusion-search',
				'menu-item-status' => 'publish',
			)
		);
		update_post_meta( $search, $meta, array( 'special_link' => 'fusion-search' ) );
		$button = wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'  => 'Open',
				'menu-item-url'    => '#',
				'menu-item-status' => 'publish',
			)
		);
		update_post_meta(
			$button,
			$meta,
			array(
				'icononly' => 'icononly',
				'icon'     => 'fa-bars',
			)
		);
		wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'     => 'Home',
				'menu-item-url'       => 'https://example.com/',
				'menu-item-parent-id' => $button,
				'menu-item-status'    => 'publish',
			)
		);
		$props = AvadaTheme::props(
			'fusion_menu',
			array(
				'menu'        => (string) $menu_id,
				'icons_color' => '#ffffff',
			)
		);
		$links = MenuItems::convert( wp_get_nav_menu_object( $menu_id ) );
		wp_delete_nav_menu( $menu_id );

		$this->assertSame( 'always', $props['overlay'] );
		$this->assertSame( array( 'search' ), $props['beside'] );
		$this->assertSame( '#ffffff', $props['icon_color'] );
		$this->assertStringNotContainsString( 'wp:search', $links );
		$this->assertStringContainsString( 'Home', $links );
	}

	public function test_avada_title_line_beside_a_centered_title(): void {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_title size="3" content_align="center" style_type="single solid" sep_color="#cccccc"]More[/fusion_title][fusion_title size="3" style_type="underline dashed" sep_color="#cccccc"]Under[/fusion_title][fusion_title size="3" style_type="none"]Plain[/fusion_title][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html    = ( new Serializer() )->serialize( $result->blocks );
		$this->assertSame( 2, substr_count( $html, '"selfStretch":"fill"' ), 'a line on both sides' );
		$this->assertStringContainsString( '"bottom":{"width":"1px","style":"dashed","color":"#cccccc"}', $html );
		$this->assertStringContainsString( 'Plain', $html );
	}
}

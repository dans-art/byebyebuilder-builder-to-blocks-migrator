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
use ByeByeBuilder\Convert\RichText;
use ByeByeBuilder\Source\Avada\AvadaAdapter;
use ByeByeBuilder\Source\Avada\AvadaGlobals;
use ByeByeBuilder\Source\Avada\AvadaIcons;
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
				'icons_size'  => '36',
			)
		);
		$links = MenuItems::convert( wp_get_nav_menu_object( $menu_id ) );
		wp_delete_nav_menu( $menu_id );

		$this->assertSame( 'always', $props['overlay'] );
		$this->assertSame( array( 'search' ), $props['beside'] );
		$this->assertSame( '#ffffff', $props['icon_color'] );
		$this->assertSame( '36px', $props['icon_size'] );
		$this->assertStringNotContainsString( 'wp:search', $links );
		$this->assertStringContainsString( 'Home', $links );
	}

	public function test_avada_before_after_slider_shows_its_first_image(): void {
		$post   = self::post( '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_image_before_after before_image="https://example.com/before.jpg" after_image="https://example.com/after.jpg" /][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]' );
		$result = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html   = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( 'wp:image', $html );
		$this->assertStringContainsString( 'https://example.com/before.jpg', $html );
		$this->assertStringNotContainsString( 'after.jpg', $html );
	}

	public function test_avada_events_list_becomes_a_query_loop_of_events(): void {
		$post       = self::post( '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_events number_posts="2" columns="2" content_length="excerpt" /][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]' );
		$registered = post_type_exists( 'tribe_events' );
		$without    = $registered ? '' : ( new Serializer() )->serialize( Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post )->blocks );
		if ( ! $registered ) {
			$this->assertStringNotContainsString( 'wp:query', $without, 'no other posts without the events plugin' );
			register_post_type( 'tribe_events', array( 'public' => true ) );
		}
		try {
			$result = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		} finally {
			if ( ! $registered ) {
				unregister_post_type( 'tribe_events' );
			}
		}
		$html = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( '"perPage":2', $html );
		$this->assertStringContainsString( '"postType":"tribe_events","order":"asc"', $html );
		$this->assertStringContainsString( '"columnCount":2', $html );
		$this->assertStringContainsString( 'wp:post-excerpt', $html );
		$this->assertStringNotContainsString( 'wp:html', $html );
	}

	public function test_avada_mega_menu_links_become_a_submenu(): void {
		$panel   = wp_insert_post(
			array(
				'post_title'   => 'Mega',
				'post_type'    => 'fusion_element',
				'post_status'  => 'publish',
				'post_content' => '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_2"][fusion_imageframe link="https://example.com/one/"]x.jpg[/fusion_imageframe][fusion_text]<p>Page One</p>[/fusion_text][/fusion_builder_column][fusion_builder_column type="1_2"][fusion_fontawesome icon="fa-star" link="https://example.com/two/" /][fusion_title title_link="on" link_url="https://example.com/two/"]Page Two[/fusion_title][fusion_button link="https://example.com/three/"]Three[/fusion_button][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]',
			)
		);
		$menu_id = wp_create_nav_menu( 'bbb-test-mega-' . wp_rand() );
		$this->assertIsInt( $menu_id );
		$item = wp_update_nav_menu_item(
			$menu_id,
			0,
			array(
				'menu-item-title'  => 'Pages',
				'menu-item-url'    => 'https://example.com/pages/',
				'menu-item-status' => 'publish',
			)
		);
		update_post_meta( $item, '_menu_item_fusion_megamenu', array( 'select' => (string) $panel ) );
		$links = MenuItems::convert( wp_get_nav_menu_object( $menu_id ) );
		wp_delete_nav_menu( $menu_id );
		wp_delete_post( $panel, true );

		$this->assertStringContainsString( '<!-- wp:navigation-submenu', $links );
		$this->assertStringContainsString( '"label":"Pages"', $links );
		$this->assertStringContainsString( '{"label":"Page One","url":"https://example.com/one/","kind":"custom"}', $links );
		$this->assertSame( 1, substr_count( $links, 'example.com/two/' ), 'one link per URL, labelled by the title' );
		$this->assertStringContainsString( '"label":"Page Two"', $links );
		$this->assertStringContainsString( '"label":"Three"', $links );
		$this->assertStringNotContainsString( 'bbb-menu-item', $links );
	}

	public function test_avada_button_keeps_its_icon_of_a_custom_set(): void {
		$json    = (string) wp_json_encode(
			array(
				'icons' => array(
					array(
						'icon'       => array( 'paths' => array( 'M0 0h10v10z' ) ),
						'properties' => array( 'name' => 'arrow-btn' ),
					),
				),
			)
		);
		$adapter = new AvadaAdapter();
		$icons   = new \ReflectionProperty( AvadaAdapter::class, 'icons' );
		$icons->setValue(
			$adapter,
			new AvadaIcons(
				array(
					array(
						'prefix' => 'awb-test-',
						'json'   => $json,
					),
				)
			)
		);
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_button link="https://example.com/" icon="fusion-prefix-awb-test-arrow-btn" icon_position="right"]Go[/fusion_button][fusion_button link="https://example.com/" icon="fusion-prefix-awb-test-arrow-btn"]Back[/fusion_button][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( $adapter->parse( $post ), $post );
		$html    = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( 'button__link::after{content:', $html, 'icon after the text' );
		$this->assertStringContainsString( 'margin-inline-start:0.7em', $html );
		$this->assertStringContainsString( 'button__link::before{content:', $html, 'icon before the text by default' );
		$this->assertStringContainsString( '<span>Go</span>', $html );
	}

	public function test_avada_empty_column_keeps_the_proportions_of_its_picture(): void {
		$file = 'bbb-test/portrait-' . wp_rand() . '.jpg';
		$id   = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Portrait',
				'post_status'    => 'inherit',
			),
			$file
		);
		wp_update_attachment_metadata(
			$id,
			array(
				'width'  => 840,
				'height' => 900,
				'file'   => $file,
			)
		);
		$url     = wp_get_upload_dir()['baseurl'] . '/' . $file;
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_4"][fusion_builder_row_inner][fusion_builder_column_inner type="1_1" background_image="' . $url . '"][/fusion_builder_column_inner][/fusion_builder_row_inner][fusion_title size="5"]Name[/fusion_title][/fusion_builder_column][fusion_builder_column type="3_4"][fusion_text]Other[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html    = ( new Serializer() )->serialize( $result->blocks );
		wp_delete_attachment( $id, true );
		$this->assertStringContainsString( '"css":"\\u0026 { aspect-ratio: 840/900; }"', $html );
	}

	public function test_avada_video_keeps_its_width(): void {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_youtube id="L1I0jsPW1PI" alignment="center" /][fusion_vimeo id="12345" width="400" alignment="left" /][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html    = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( '<!-- wp:group {"layout":{"type":"constrained","contentSize":"600px"}} -->', $html, 'Avada default width' );
		$this->assertStringContainsString( '{"type":"constrained","contentSize":"400px","justifyContent":"left"}', $html );
		$this->assertSame( 2, substr_count( $html, '<!-- wp:embed' ) );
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

	public function test_avada_faq_items_keep_the_plain_post_design_beside_a_post_layout(): void {
		$is_new = ! post_type_exists( 'avada_faq' );
		if ( $is_new ) {
			register_post_type( 'avada_faq', array( 'public' => true ) );
		}
		$faq_id = wp_insert_post(
			array(
				'post_type'   => 'avada_faq',
				'post_status' => 'publish',
				'post_title'  => 'A question',
			)
		);
		$posts  = new \ByeByeBuilder\Theme\ThemePart( 2751, 'avada', \ByeByeBuilder\Theme\ThemePart::BODY, 'Single Post', array(), 0 );
		$plan   = new \ByeByeBuilder\Theme\TemplatePlan();

		$plan->templates['single-post'] = array(
			'slug'      => 'single-post',
			'header'    => 'header',
			'footer'    => 'footer',
			'title_bar' => null,
			'body'      => $posts,
		);

		$method  = new \ReflectionMethod( \ByeByeBuilder\Theme\ThemeConverter::class, 'with_plain_items' );
		$planned = $method->invoke( null, $plan );
		wp_delete_post( (int) $faq_id, true );
		if ( $is_new ) {
			unregister_post_type( 'avada_faq' );
		}

		$this->assertArrayHasKey( 'single-faq-item', $planned->templates );
		$this->assertNull( $planned->templates['single-faq-item']['body'] );
		$this->assertSame( 'header', $planned->templates['single-faq-item']['header'] );
	}

	public function test_box_pulled_over_an_image_stays_above_it(): void {
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_imageframe image_id="1|full"]https://example.com/a.jpg[/fusion_imageframe][fusion_builder_row_inner][fusion_builder_column_inner type="1_1" margin_top="-80px" background_color="#ffee00" padding_top="32px"][fusion_text]Card[/fusion_text][/fusion_builder_column_inner][/fusion_builder_row_inner][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html    = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( '"top":"-80px"', $html );
		$this->assertSame( 1, substr_count( $html, 'position: relative;' ), 'only the pulled-up box' );
	}

	public function test_avada_aligned_image_in_a_flex_column_does_not_float(): void {
		$image  = '[fusion_imageframe image_id="1|full" align="right"]https://example.com/a.jpg[/fusion_imageframe]';
		$flex   = '[fusion_builder_container type="flex"][fusion_builder_row][fusion_builder_column type="1_1"]' . $image . '[/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$legacy = '[fusion_builder_container type="legacy"][fusion_builder_row][fusion_builder_column type="1_1"]' . $image . '[/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$html   = array();
		foreach ( array(
			'flex'   => $flex,
			'legacy' => $legacy,
		) as $kind => $content ) {
			$post          = self::post( $content );
			$result        = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
			$html[ $kind ] = ( new Serializer() )->serialize( $result->blocks );
		}
		$this->assertStringNotContainsString( 'alignright', $html['flex'] );
		$this->assertStringContainsString( '"justifyContent":"right"', $html['flex'] );
		$this->assertStringContainsString( 'alignright', $html['legacy'], 'old containers float it, as Avada does' );
	}

	public function test_avada_page_content_background_wraps_the_content(): void {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => 'bbb background test',
				'post_content' => '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]Hi[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]',
			)
		);
		try {
			$local = home_url( '/wp-content/uploads/bg.jpg' );
			update_post_meta(
				$id,
				'_fusion',
				array(
					'content_bg_image'  => array( 'url' => 'https://demo.example/bg.jpg' ),
					'content_bg_repeat' => 'no-repeat',
				)
			);
			$post   = get_post( $id );
			$remote = ( new Serializer() )->serialize( Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post )->blocks );
			$this->assertStringNotContainsString( 'demo.example', $remote, 'no image of another site' );

			update_post_meta( $id, 'pyre_wide_page_bg', $local );
			$html = ( new Serializer() )->serialize( Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post )->blocks );
			$this->assertStringContainsString( '"metadata":{"name":"Page background"}', $html );
			$this->assertStringContainsString( '"backgroundSize":"auto","backgroundPosition":"0% 0%","backgroundRepeat":"no-repeat"', $html );
			$this->assertStringContainsString( '/wp-content/uploads/bg.jpg', $html, 'the local copy' );
		} finally {
			wp_delete_post( $id, true );
		}
	}

	public function test_avada_related_post_cards_show_the_layout_post_type(): void {
		$props = AvadaTheme::props(
			'fusion_post_cards',
			array(
				'source'       => 'related',
				'post_type'    => 'post',
				'number_posts' => '2',
			),
			null,
			'avada_portfolio'
		);
		$this->assertSame( 'avada_portfolio', $props['query']['post_type'] );
		$this->assertTrue( $props['query']['exclude_current'] );

		$own = AvadaTheme::props( 'fusion_post_cards', array( 'post_type' => 'post' ), null, 'avada_portfolio' );
		$this->assertSame( 'post', $own['query']['post_type'], 'chosen posts keep their own type' );
	}

	public function test_avada_faq_becomes_an_accordion_of_the_faq_posts(): void {
		$is_new = ! post_type_exists( 'avada_faq' );
		if ( $is_new ) {
			register_post_type( 'avada_faq', array( 'public' => true ) );
		}
		$faq_id  = wp_insert_post(
			array(
				'post_type'    => 'avada_faq',
				'post_status'  => 'publish',
				'post_title'   => 'Why convert?',
				'post_content' => '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]Because blocks last.[/fusion_text][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]',
			)
		);
		$content = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_faq filters="no" number_posts="-1" title_tag="h4" title_font_size="22px" padding_top="20px" /][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$post    = self::post( $content );
		$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		wp_delete_post( (int) $faq_id, true );
		if ( $is_new ) {
			unregister_post_type( 'avada_faq' );
		}
		$html = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( 'Why convert?', $html );
		$this->assertStringContainsString( 'Because blocks last.', $html );
		$this->assertStringNotContainsString( '[fusion_', $html );
		$this->assertMatchesRegularExpression( '/wp:accordion-heading|wp:details/', $html );
	}

	public function test_avada_background_slideshow_shows_its_first_image(): void {
		$image_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_title'     => 'Slide',
				'post_status'    => 'inherit',
			),
			'bbb-test/' . wp_rand() . '/slide-one.jpg'
		);
		$url      = \ByeByeBuilder\Source\Avada\AvadaStyles::first_slide( array( 'background_slider_images' => $image_id . ',99999' ) );
		$own      = \ByeByeBuilder\Source\Avada\AvadaStyles::first_slide(
			array(
				'background_image'         => 'https://example.com/own.jpg',
				'background_slider_images' => (string) $image_id,
			)
		);
		wp_delete_attachment( (int) $image_id, true );
		$this->assertStringEndsWith( 'slide-one.jpg', $url );
		$this->assertSame( '', $own, 'an own image wins' );
	}

	public function test_avada_text_margins_in_a_header_and_without_margin(): void {
		$content    = '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_text]Top bar[/fusion_text][fusion_text margin_bottom="0px"]Tight[/fusion_text][fusion_text font_size="22px" line_height="0"]Phone[/fusion_text][fusion_fontawesome icon="fa-phone fas" circle="yes" bg_size="56" size="24" /][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]';
		$section_id = wp_insert_post(
			array(
				'post_type'    => 'fusion_tb_section',
				'post_status'  => 'publish',
				'post_title'   => 'Header',
				'post_content' => $content,
			)
		);
		$before     = get_option( 'fusion_tb_layout_default', '' );
		try {
			update_option( 'fusion_tb_layout_default', wp_json_encode( array( 'template_terms' => array( 'header' => (string) $section_id ) ) ) );
			$section = get_post( (int) $section_id );
			$result  = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $section ), $section );
		} finally {
			update_option( 'fusion_tb_layout_default', $before );
			wp_delete_post( (int) $section_id, true );
		}
		$html = ( new Serializer() )->serialize( $result->blocks );

		$this->assertStringContainsString( 'padding-top:1em;padding-bottom:1em', $html, 'header paragraphs keep the browser margins, as padding' );
		$this->assertStringContainsString( 'margin-top:0;margin-bottom:0', $html, 'no margin around a text with its own margin' );
		$this->assertStringContainsString( '"lineHeight":"0"', $html );
	}

	/**
	 * A span around part of a text keeps its font size (and nothing else);
	 * a colored one becomes a mark with the size inside it.
	 */
	public function test_partial_span_keeps_its_font_size(): void {
		$plain = RichText::normalize( '$29 <span style="font-size: 20px; font-weight: 400;">/ Year</span>' );
		$this->assertSame( '$29 <span style="font-size:20px">/ Year</span>', $plain );

		$colored = RichText::normalize( 'A <span style="color:#ff0000;font-size:1.2em">B</span> C <span style="line-height:2">D</span>' );
		$this->assertMatchesRegularExpression( '#<mark [^>]*color:\#ff0000[^>]*><span style="font-size:1.2em">B</span></mark> C <span>D</span>$#', $colored );

		$unknown = RichText::normalize( 'A <span style="font-size:calc(1rem + 2vw)">B</span>' );
		$this->assertSame( 'A <span>B</span>', $unknown, 'only plain px, em, rem or % sizes' );
	}

	public function test_avada_separator_keeps_its_thickness(): void {
		$post   = self::post( '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_separator style_type="single solid" sep_color="#55a098" border_size="5px" /][fusion_separator style_type="single solid" sep_color="#dddddd" border_size="1" /][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]' );
		$result = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html   = ( new Serializer() )->serialize( $result->blocks );
		$this->assertSame( 1, substr_count( $html, 'height:5px;border-width:0;' ), 'only the thick line gets a height' );
	}

	public function test_avada_accordion_keeps_its_boxed_icons(): void {
		$post   = self::post( '[fusion_builder_container][fusion_builder_row][fusion_builder_column type="1_1"][fusion_accordion icon_boxed_mode="yes" icon_box_color="#3b4251" icon_color="#ffffff" icon_size="13" toggle_active_accent_color="#55a098"][fusion_toggle title="One"]<p>Text</p>[/fusion_toggle][/fusion_accordion][/fusion_builder_column][/fusion_builder_row][/fusion_builder_container]' );
		$result = Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( ( new AvadaAdapter() )->parse( $post ), $post );
		$html   = ( new Serializer() )->serialize( $result->blocks );
		$this->assertStringContainsString( 'width:13px;height:13px;padding:4.5px;font-size:13px;line-height:1;background-color:#3b4251;color:#ffffff', $html );
		$this->assertStringContainsString( '{transform:none;background-color:#55a098}', $html );
	}

	public function test_featured_image_column_keeps_the_place_of_its_content(): void {
		$source  = new \ByeByeBuilder\IR\SourceInfo( 'avada', 'fusion_builder_column', 'c' );
		$text    = new \ByeByeBuilder\IR\Node( 'text', $source, array( 'html' => '<p>Bottom</p>' ), path: 'r/c/t' );
		$picture = new \ByeByeBuilder\IR\Node(
			'column',
			$source,
			array(
				'width'               => '50%',
				'featured_background' => true,
				'inner_valign'        => 'bottom',
			),
			children: array( $text ),
			path: 'r/c'
		);
		$other   = new \ByeByeBuilder\IR\Node( 'column', $source, array( 'width' => '50%' ), children: array( new \ByeByeBuilder\IR\Node( 'text', $source, array( 'html' => '<p>Other</p>' ), path: 'r/o/t' ) ), path: 'r/o' );
		$row     = new \ByeByeBuilder\IR\Node( 'columns', $source, array(), children: array( $picture, $other ), path: 'r' );
		$doc     = new \ByeByeBuilder\IR\Document( 0, 'avada', '7.11', array( $row ), array() );
		$html    = ( new Serializer() )->serialize( Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( $doc, self::post( '' ) )->blocks );
		$this->assertStringContainsString( '"contentPosition":"bottom center"', $html );
		$this->assertMatchesRegularExpression( '/wp:cover \{[^>]*"padding":\{"top":"0px","right":"0px","bottom":"0px","left":"0px"\}/', $html, 'the column has the padding, not the cover' );
	}

	public function test_photo_beside_a_quote_keeps_its_width_in_the_row(): void {
		$item   = array(
			'html'         => 'A long quote that would otherwise squeeze the photo beside it.',
			'cite'         => 'Steve Anderson',
			'image_url'    => 'https://example.test/steve.jpg',
			'image_width'  => '188px',
			'image_radius' => '0px',
			'image_place'  => 'left',
		);
		$node   = new \ByeByeBuilder\IR\Node( 'quote', new \ByeByeBuilder\IR\SourceInfo( 'elementor', 'testimonial', 'q1' ), array( 'items' => array( $item ) ) );
		$doc    = new \ByeByeBuilder\IR\Document( 0, 'elementor', '3.30', array( $node ), array() );
		$post   = self::post( '' );
		$now    = ( new Serializer() )->serialize( Converter::create( null, 'twentytwentyfive', true, array(), '7.2' )->convert( $doc, $post )->blocks );
		$before = ( new Serializer() )->serialize( Converter::create( null, 'twentytwentyfive', true, array(), '7.0' )->convert( $doc, $post )->blocks );
		$this->assertStringContainsString( '"selfStretch":"fixedNoShrink","flexSize":"188px"', $now, 'since 7.1 "fixed" may shrink' );
		$this->assertStringContainsString( '"selfStretch":"fixed","flexSize":"188px"', $before );
	}

	/**
	 * A classic image in a text keeps the width its tag showed, also when
	 * the file has no own file for its size.
	 */
	public function test_classic_image_keeps_its_width(): void {
		$html   = '<p><img class="alignright size-medium" src="https://example.com/photo.jpg" alt="" width="282" height="300" /></p><p>Text</p>';
		$blocks = ( new \ByeByeBuilder\Convert\HtmlToBlocks( new \ByeByeBuilder\Blocks\Factory( \ByeByeBuilder\Capabilities\Capabilities::for_site( '7.1' ) ) ) )->convert( $html )->blocks;
		$this->assertSame( 'core/image', $blocks[0]->name );
		$this->assertSame( 'right', $blocks[0]->attrs['align'] );
		$this->assertSame( '282px', $blocks[0]->attrs['width'] );
	}
}

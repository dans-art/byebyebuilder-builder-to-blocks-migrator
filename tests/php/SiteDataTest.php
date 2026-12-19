<?php
/**
 * Dynamic data that is the same site-wide converts like static content.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Source\Avada\AvadaDynamic;
use ByeByeBuilder\Source\Avada\AvadaGlobals;
use ByeByeBuilder\Source\Avada\AvadaOptions;
use ByeByeBuilder\Source\Elementor\ElementorAdapter;
use PHPUnit\Framework\TestCase;

/**
 * Site URL, title and tagline in dynamic data.
 */
final class SiteDataTest extends TestCase {

	public function test_avada_site_url_link_is_written_into_the_element(): void {
		$options = new AvadaOptions( array(), new AvadaGlobals( array() ) );
		$params  = array(
			'link'            => array( 'data' => 'site_url' ),
			'element_content' => array(
				'data'   => 'site_title',
				'before' => '» ',
			),
		);
		$item    = AvadaDynamic::resolve_site_data(
			array(
				'tag'   => 'fusion_imageframe',
				'atts'  => array( 'dynamic_params' => base64_encode( (string) wp_json_encode( $params ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				'inner' => '',
			),
			$options
		);
		$this->assertSame( home_url( '/' ), $item['atts']['link'] );
		$this->assertSame( '» ' . html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES ), html_entity_decode( $item['inner'], ENT_QUOTES ) );
		$this->assertSame( '', $item['atts']['dynamic_params'], 'nothing dynamic is left' );

		$other = AvadaDynamic::resolve_site_data(
			array(
				'tag'  => 'fusion_button',
				'atts' => array( 'dynamic_params' => base64_encode( (string) wp_json_encode( array( 'link' => array( 'data' => 'post_permalink' ) ) ) ) ),
			),
			$options
		); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		$this->assertNotSame( '', $other['atts']['dynamic_params'], 'post data stays dynamic' );
	}

	public function test_elementor_site_tags_are_written_into_the_settings(): void {
		$method   = new \ReflectionMethod( ElementorAdapter::class, 'resolve_site_tags' );
		$settings = $method->invoke(
			null,
			array(
				'link'        => array( 'url' => '' ),
				'title'       => '',
				'__dynamic__' => array(
					'link'  => '[elementor-tag id="a1" name="site-url" settings="%7B%7D"]',
					'title' => '[elementor-tag id="b2" name="site-title" settings="%7B%22after%22%3A%22!%22%7D"]',
					'text'  => '[elementor-tag id="c3" name="post-title" settings="%7B%7D"]',
				),
			)
		);
		$this->assertSame( home_url( '/' ), $settings['link']['url'] );
		$this->assertSame( get_bloginfo( 'name' ) . '!', $settings['title'] );
		$this->assertSame( array( 'text' ), array_keys( $settings['__dynamic__'] ), 'post data stays dynamic' );
	}
}

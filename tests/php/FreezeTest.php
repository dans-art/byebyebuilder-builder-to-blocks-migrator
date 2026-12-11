<?php
/**
 * Freeze rendering (§10, D14, D38) and the freeze/finalise refusals. Nothing
 * is written: the posts are built in memory and the refusals return before a
 * run is created.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Finalise\FinaliseRun;
use ByeByeBuilder\Freeze\FreezeRun;
use ByeByeBuilder\Freeze\Freezer;
use PHPUnit\Framework\TestCase;

final class FreezeTest extends TestCase {

	protected function setUp(): void {
		add_shortcode( 'fusion_bbbtest', static fn(): string => '<div class="frozen" data-id="7">Builder output</div><script>alert(1)</script>' );
		add_shortcode( 'bbb_thirdparty', static fn(): string => 'THIRD PARTY RENDERED' );
	}

	protected function tearDown(): void {
		remove_shortcode( 'fusion_bbbtest' );
		remove_shortcode( 'bbb_thirdparty' );
	}

	private static function post( string $content ): \WP_Post {
		return new \WP_Post(
			(object) array(
				'ID'           => 0,
				'post_type'    => 'post',
				'post_status'  => 'publish',
				'post_content' => $content,
				'filter'       => 'raw',
			)
		);
	}

	public function test_builder_shortcodes_render_and_others_stay_as_written(): void {
		$freezer = new Freezer( new Detector() );
		$html    = $freezer->protected_render( static fn(): string => do_shortcode( '[fusion_bbbtest] and [bbb_thirdparty a="1"]' ) );
		$this->assertStringContainsString( '<div class="frozen">Builder output</div>', $html );
		$this->assertStringContainsString( '[bbb_thirdparty a="1"]', $html );
		$this->assertStringNotContainsString( 'THIRD PARTY RENDERED', $html );
		$this->assertStringNotContainsString( '<script', $html );
		$this->assertStringNotContainsString( 'data-id', $html );
	}

	public function test_classic_content_becomes_one_html_block(): void {
		$markup = ( new Freezer( new Detector() ) )->stray_shortcodes( self::post( "Intro\n\n[fusion_bbbtest]" ) );
		$blocks = array_values( array_filter( parse_blocks( $markup ), static fn( array $block ): bool => null !== $block['blockName'] ) );
		$this->assertCount( 1, $blocks );
		$this->assertSame( 'core/html', $blocks[0]['blockName'] );
		$this->assertStringContainsString( 'Builder output', $markup );
		$this->assertStringContainsString( 'Intro', $markup );
	}

	public function test_block_content_keeps_its_blocks(): void {
		$content = '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->'
			. '<!-- wp:group --><div class="wp-block-group"><!-- wp:shortcode -->[fusion_bbbtest]<!-- /wp:shortcode --></div><!-- /wp:group -->'
			. '<!-- wp:shortcode -->[bbb_thirdparty]<!-- /wp:shortcode -->';
		$markup  = ( new Freezer( new Detector() ) )->stray_shortcodes( self::post( $content ) );
		$this->assertStringContainsString( '<!-- wp:paragraph --><p>Hello</p><!-- /wp:paragraph -->', $markup );
		$this->assertStringContainsString( '<!-- wp:html -->', $markup );
		$this->assertStringContainsString( 'Builder output', $markup );
		$this->assertStringContainsString( '<!-- wp:shortcode -->[bbb_thirdparty]<!-- /wp:shortcode -->', $markup );
		$this->assertFalse( Freezer::has_builder_shortcodes( $markup ) );
	}

	public function test_freeze_refuses_without_backup_confirmation(): void {
		$result = FreezeRun::start( array(), false );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'byebyebuilder_backup', $result->get_error_code() );
	}

	public function test_freeze_plan_has_targets_listed_and_checks(): void {
		$plan = ( new FreezeRun() )->plan( array( PHP_INT_MAX ) );
		$this->assertSame( array(), $plan['targets'] );
		$this->assertSame( array( 'no_running_job', 'builder_active' ), array_column( $plan['checks'], 'id' ) );
		$this->assertIsArray( $plan['listed'] );
	}

	public function test_finalise_rejects_missing_and_builder_themes(): void {
		$this->assertNotNull( FinaliseRun::theme_error( 'no-such-theme-bbb' ) );
		if ( wp_get_theme( 'hello-elementor' )->exists() ) {
			$this->assertNotNull( FinaliseRun::theme_error( 'hello-elementor' ) );
		}
		$this->assertNull( FinaliseRun::theme_error( FinaliseRun::target_theme() ) );
	}

	public function test_finalise_refuses_when_there_is_nothing_to_do(): void {
		$result = FinaliseRun::start( '', array() );
		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'byebyebuilder_nothing', $result->get_error_code() );
	}
}

<?php
/**
 * Theme templates: conditions → template parts and templates (D50).
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

use ByeByeBuilder\Theme\Condition;
use ByeByeBuilder\Theme\Hierarchy;
use ByeByeBuilder\Theme\PlanSummary;
use ByeByeBuilder\Theme\TemplatePlanner;
use ByeByeBuilder\Theme\ThemePart;
use PHPUnit\Framework\TestCase;

/**
 * Planner cases modelled on the Elementor and Avada test sites.
 */
final class TemplatePlannerTest extends TestCase {

	/**
	 * Twenty Twenty-Five's templates.
	 */
	private const THEME = array( '404', 'archive', 'home', 'index', 'page', 'page-no-title', 'search', 'single' );

	/**
	 * Include condition.
	 *
	 * @param string|null $slug Slug (null = whole site).
	 */
	private static function in( ?string $slug ): Condition {
		return new Condition( true, null === $slug ? 'site' : 'x', null === $slug ? 'include/general' : 'include/' . $slug, $slug );
	}

	/**
	 * Exclude condition.
	 *
	 * @param string $slug Slug.
	 */
	private static function out( string $slug ): Condition {
		return new Condition( false, 'x', 'exclude/' . $slug, $slug );
	}

	public function test_hierarchy_fallbacks(): void {
		$this->assertSame( array( 'page', 'singular', 'index' ), Hierarchy::fallbacks( 'page-about' ) );
		$this->assertSame( array( 'single-post', 'single', 'singular', 'index' ), Hierarchy::fallbacks( 'single-post-hello' ) );
		$this->assertSame( array( 'category', 'archive', 'index' ), Hierarchy::fallbacks( 'category-news' ) );
		$this->assertSame( array( 'home', 'index' ), Hierarchy::fallbacks( 'front-page', false ) );
		$this->assertSame( 2, Hierarchy::distance( 'page-about', 'singular' ) );
		$this->assertNull( Hierarchy::distance( 'page', 'single' ) );
	}

	public function test_elementor_site_parts_and_page_specific_template(): void {
		$parts = array(
			new ThemePart( 230, 'elementor', ThemePart::HEADER, 'Elementor Kopfzeile #230', array( self::in( null ), self::out( 'page-home-en' ) ), 230 ),
			new ThemePart( 789, 'elementor', ThemePart::HEADER, 'Header EN', array( self::in( 'page-home-en' ) ), 789 ),
			new ThemePart( 104, 'elementor', ThemePart::FOOTER, 'Default Footer', array( self::in( null ) ), 104 ),
			new ThemePart( 868, 'elementor', ThemePart::FOOTER, 'Footer EN', array( self::in( 'page-home-en' ) ), 868 ),
			new ThemePart( 92, 'elementor', ThemePart::BODY, 'Homepage Template', array( self::in( 'front-page' ) ), 92 ),
		);
		$plan  = ( new TemplatePlanner( self::THEME ) )->plan( $parts );
		$this->assertSame( array( 'footer', 'footer-en', 'header', 'header-en' ), self::sorted_keys( $plan->parts ) );
		$this->assertSame( 230, $plan->parts['header']['part']->id );
		$this->assertSame( array( 'front-page', 'page-home-en' ), array_keys( $plan->templates ) );
		$this->assertSame( 'header-en', $plan->templates['page-home-en']['header'] );
		$this->assertSame( 'footer-en', $plan->templates['page-home-en']['footer'] );
		$this->assertSame( 'header', $plan->templates['front-page']['header'] );
		$this->assertSame( 92, $plan->templates['front-page']['body']?->id );
		$this->assertSame( array(), $plan->notes );
	}

	public function test_avada_layouts_share_a_footer(): void {
		$footer = new ThemePart( 853, 'avada', ThemePart::FOOTER, 'Global Footer', array( self::in( null ), self::in( 'page-yoga-home' ), self::in( 'search' ) ), 0 );
		$parts  = array(
			new ThemePart( 890, 'avada', ThemePart::HEADER, 'Global Header', array( self::in( null ) ), 0 ),
			new ThemePart( 822, 'avada', ThemePart::HEADER, 'Alternate Header', array( self::in( 'page-yoga-home' ), self::in( 'search' ) ), 1 ),
			$footer,
		);
		$plan   = ( new TemplatePlanner( self::THEME ) )->plan( $parts );
		$this->assertSame( array( 'footer', 'header', 'header-alternate' ), self::sorted_keys( $plan->parts ) );
		$this->assertSame( array( 'page-yoga-home', 'search' ), array_keys( $plan->templates ) );
		$this->assertSame( 'header-alternate', $plan->templates['search']['header'] );
		$this->assertSame( 'footer', $plan->templates['search']['footer'] );
	}

	public function test_broad_condition_covers_narrower_theme_templates(): void {
		$parts = array(
			new ThemePart( 1, 'elementor', ThemePart::HEADER, 'Site Header', array( self::in( null ) ), 1 ),
			new ThemePart( 2, 'elementor', ThemePart::HEADER, 'Blog Header', array( self::in( 'singular' ) ), 2 ),
		);
		$plan  = ( new TemplatePlanner( self::THEME ) )->plan( $parts );
		$this->assertSame( array( 'page', 'page-no-title', 'single', 'singular' ), array_keys( $plan->templates ) );
		$this->assertSame( 'header-blog', $plan->templates['page']['header'] );
	}

	public function test_exclusion_without_replacement_removes_the_part(): void {
		$parts = array( new ThemePart( 1, 'elementor', ThemePart::HEADER, 'Site Header', array( self::in( null ), self::out( '404' ) ), 1 ) );
		$plan  = ( new TemplatePlanner( self::THEME ) )->plan( $parts );
		$this->assertSame( '', $plan->templates['404']['header'] );
		$this->assertSame( 'footer', $plan->templates['404']['footer'] );
	}

	public function test_lost_conditions_and_conflicts_are_reported(): void {
		$lost  = new Condition( true, Condition::UNSUPPORTED, 'include/singular/in_category/5', null );
		$parts = array(
			new ThemePart( 1, 'elementor', ThemePart::HEADER, 'A', array( self::in( null ) ), 2 ),
			new ThemePart( 2, 'elementor', ThemePart::HEADER, 'B', array( self::in( null ), $lost ), 1 ),
		);
		$plan  = ( new TemplatePlanner( self::THEME ) )->plan( $parts );
		$this->assertContains( 'A and B both apply to the whole site; A is used', $plan->notes );
		$this->assertContains( 'B: condition "include/singular/in_category/5" cannot be expressed by a template and was dropped', $plan->notes );
	}

	/**
	 * Sorted array keys.
	 *
	 * @param array<string, mixed> $items Items.
	 * @return array<int, string>
	 */
	private static function sorted_keys( array $items ): array {
		$keys = array_keys( $items );
		sort( $keys );
		return $keys;
	}

	public function test_scan_summary_per_part(): void {
		$header = new ThemePart( 230, 'elementor', ThemePart::HEADER, 'Header', array( self::in( null ), new Condition( true, Condition::UNSUPPORTED, 'include/singular/in_category/3' ) ), 230 );
		$shop   = new ThemePart( 789, 'elementor', ThemePart::HEADER, 'Shop Header', array( self::in( 'page-shop' ) ), 789 );
		$body   = new ThemePart( 92, 'elementor', ThemePart::BODY, 'Home', array( self::in( 'front-page' ) ), 92 );
		$loser  = new ThemePart( 50, 'elementor', ThemePart::BODY, 'Old Home', array( self::in( 'front-page' ) ), 50 );
		$plan   = ( new TemplatePlanner( self::THEME ) )->plan( array( $header, $shop, $body, $loser ) );

		$global = PlanSummary::describe( $header, $plan, true );
		$this->assertStringContainsString( 'replaces the theme’s header', $global['becomes'] );
		$this->assertSame( array( 'include/general → whole site' ), $global['conditions'] );
		$this->assertSame( array( 'include/singular/in_category/3' ), $global['lost'] );

		$specific = PlanSummary::describe( $shop, $plan, true );
		$this->assertSame( 'template part “header-shop”', $specific['becomes'] );
		$this->assertSame( array( 'page-shop' ), $specific['templates'] );

		$this->assertSame( 'template', PlanSummary::describe( $body, $plan, true )['becomes'] );
		$this->assertStringStartsWith( 'not used', PlanSummary::describe( $loser, $plan, true )['becomes'] );
		$this->assertStringStartsWith( 'reported only', PlanSummary::describe( $shop, $plan, false )['becomes'] );
	}
}

<?php
/**
 * Cleanup dry run (§10): selection, opt-in rows and pre-flight checks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Cleanup\CleanupPlan;
use PHPUnit\Framework\TestCase;

final class CleanupPlanTest extends TestCase {

	public function test_default_selection_leaves_out_opt_in_rows(): void {
		$defaults = CleanupPlan::default_categories();
		$this->assertContains( 'meta', $defaults );
		$this->assertContains( 'snapshots', $defaults );
		$this->assertNotContains( 'content', $defaults );
		$this->assertNotContains( 'revisions', $defaults );
	}

	public function test_sanitize_drops_unknown_keys(): void {
		$this->assertSame( array( 'meta' ), CleanupPlan::sanitize_categories( array( 'meta', 'users', 'posts' ) ) );
		$this->assertSame( CleanupPlan::default_categories(), CleanupPlan::sanitize_categories( array( 'nope' ) ) );
	}

	public function test_rows_follow_the_selection(): void {
		$plan = ( new CleanupPlan() )->build( array( 'meta', 'tables' ) );
		$this->assertSame( array( 'meta', 'tables' ), $plan['categories'] );
		if ( array() === $plan['rows'] ) {
			$this->markTestSkipped( 'The test site is already cleaned up; restore the snapshot.' );
		}
		foreach ( $plan['rows'] as $row ) {
			$this->assertContains( $row['category'], array( 'meta', 'tables' ) );
		}
		// The summary still counts every category, selected or not.
		$this->assertCount( count( CleanupPlan::CATEGORIES ), $plan['summary'] );
	}

	public function test_checks_cover_the_preflight_list(): void {
		$plan = ( new CleanupPlan() )->build( array() );
		$ids  = array_column( $plan['checks'], 'id' );
		$this->assertSame( array( 'builder_inactive', 'no_running_job', 'landing_pages', 'patterns', 'custom_code' ), $ids );
		// The test site runs Elementor, so cleanup must be blocked there.
		$builder = $plan['checks'][0];
		if ( $builder['ok'] ) {
			$this->markTestSkipped( 'Elementor is inactive on the test site; restore the snapshot.' );
		}
		$this->assertStringContainsString( 'Elementor', $builder['message'] );
	}
}

<?php
/**
 * “Just do it!”: progress and the start checks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Express\ExpressRun;
use PHPUnit\Framework\TestCase;

final class ExpressRunTest extends TestCase {

	public function test_progress_runs_through_the_phases(): void {
		$this->assertSame( 0, ExpressRun::percent( 'scan', 0.0 ) );
		$this->assertSame( 10, ExpressRun::percent( 'scan', 1.0 ) );
		$this->assertSame( 40, ExpressRun::percent( 'convert', 0.5 ) );
		$this->assertSame( 70, ExpressRun::percent( 'freeze', 0.0 ) );
		$this->assertSame( 85, ExpressRun::percent( 'cleanup', 0.0 ) );
		$this->assertSame( 100, ExpressRun::percent( 'cleanup', 2.0 ), 'never past the end' );
		$this->assertSame( 0, ExpressRun::percent( 'unknown', 0.5 ) );
	}

	public function test_the_phases_are_the_complete_removal_in_order(): void {
		$this->assertSame( array( 'scan', 'convert', 'freeze', 'finalise', 'cleanup' ), array_keys( ExpressRun::PHASES ) );
	}

	public function test_the_scan_counts_its_pages(): void {
		$work = ExpressRun::work(
			'scan',
			array(
				'scan_done'  => 4,
				'scan_total' => 10,
			),
			null
		);
		$this->assertSame(
			array(
				'done'    => 4,
				'total'   => 10,
				'current' => '',
			),
			$work
		);
	}

	public function test_cleanup_names_the_category_being_deleted(): void {
		$child = array(
			'status'  => 'running',
			'options' => array( 'rows' => array( array( 'category' => 'meta' ), array( 'category' => 'files' ) ) ),
			'counts'  => array( 'offset' => 1 ),
		);
		$this->assertSame(
			array(
				'done'    => 1,
				'total'   => 2,
				'current' => 'files',
			),
			ExpressRun::work( 'cleanup', array(), $child )
		);
	}

	public function test_finalise_reports_its_stage(): void {
		$child = array(
			'status'  => 'running',
			'options' => array(),
			'counts'  => array( 'stage' => 'check' ),
		);
		$this->assertSame(
			array(
				'done'    => 1,
				'total'   => 2,
				'current' => 'check',
			),
			ExpressRun::work( 'finalise', array(), $child )
		);
	}

	public function test_between_phases_there_is_nothing_to_count(): void {
		$this->assertSame(
			array(
				'done'    => 0,
				'total'   => 0,
				'current' => '',
			),
			ExpressRun::work( 'convert', array(), null )
		);
	}

	public function test_start_needs_the_backup_confirmation(): void {
		$started = ExpressRun::start( false );
		$this->assertInstanceOf( \WP_Error::class, $started );
		$this->assertSame( 'byebyebuilder_backup', $started->get_error_code() );
	}

	public function test_the_end_buttons_need_a_waiting_run(): void {
		$deactivated = ExpressRun::deactivate( PHP_INT_MAX );
		$this->assertInstanceOf( \WP_Error::class, $deactivated );
		$this->assertSame( 'byebyebuilder_express', $deactivated->get_error_code() );
		$stopped = ExpressRun::stop( PHP_INT_MAX );
		$this->assertInstanceOf( \WP_Error::class, $stopped );
	}

	public function test_the_button_names_exact_plugins_and_the_theme_switch(): void {
		$plan = ExpressRun::deactivation( array( 'theme' => get_stylesheet() ) );
		$this->assertSame( '', $plan['theme'], 'the active theme is not switched to itself' );
		foreach ( $plan['plugins'] as $id ) {
			$this->assertStringStartsWith( 'plugin:', $id );
		}
		$labels = ExpressRun::deactivation_labels( array( 'theme' => get_stylesheet() ) );
		$this->assertSame( '', $labels['to'] );
		$this->assertCount( count( $plan['plugins'] ), $labels['plugins'] );
	}
}

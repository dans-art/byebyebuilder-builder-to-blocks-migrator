<?php
/**
 * “Just do it!”: progress and the start checks.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Tests;

use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Data\Schema;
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
		$deactivated = ExpressRun::deactivate( PHP_INT_MAX, 'theme' );
		$this->assertInstanceOf( \WP_Error::class, $deactivated );
		$this->assertSame( 'byebyebuilder_express', $deactivated->get_error_code() );
		$stopped = ExpressRun::stop( PHP_INT_MAX );
		$this->assertInstanceOf( \WP_Error::class, $stopped );
	}

	public function test_the_rows_name_exact_plugins_and_the_theme_switch(): void {
		$rows = ExpressRun::turn_off_rows( array( 'theme' => get_stylesheet() ) );
		$this->assertNotContains( ExpressRun::THEME_ROW, array_column( $rows, 'id' ), 'no theme row without a theme change' );
		foreach ( $rows as $row ) {
			$this->assertSame( 'plugin', $row['type'], 'the active theme is not switched to itself' );
			$this->assertStringStartsWith( 'plugin:', $row['id'] );
			$this->assertFalse( $row['done'] );
		}
	}

	public function test_no_click_is_taken_while_the_pages_are_converted(): void {
		$run_id = $this->express_run( array( 'phase' => 'convert' ) );
		$this->assertSame( 'byebyebuilder_express', ExpressRun::deactivate( $run_id, self::ROW )->get_error_code() );
		$this->assertSame( 'byebyebuilder_express', ExpressRun::stop( $run_id )->get_error_code() );
		$this->assertSame( 'running', Runs::get( $run_id )['status'] );
	}

	public function test_each_row_is_turned_off_by_its_own_click(): void {
		wp_set_current_user( $this->admin() );
		$run_id = $this->express_run(
			array(
				'phase'    => 'finalise',
				'waiting'  => true,
				'turn_off' => array( $this->row( self::ROW ), $this->row( self::OTHER_ROW ) ),
			)
		);

		$unknown = ExpressRun::deactivate( $run_id, 'plugin:elementor/elementor.php' );
		$this->assertSame( 'byebyebuilder_row', $unknown->get_error_code(), 'only rows the screen showed' );

		$this->assertTrue( ExpressRun::deactivate( $run_id, self::ROW ) );
		$counts = Runs::get( $run_id )['counts'];
		$this->assertTrue( $counts['waiting'] );
		$this->assertTrue( $counts['turn_off'][0]['done'] );
		$this->assertFalse( $counts['turn_off'][1]['done'] );

		ExpressRun::advance( $run_id );
		$this->assertTrue( Runs::get( $run_id )['counts']['waiting'], 'a background step does not pass the waiting screen' );

		$this->assertTrue( ExpressRun::deactivate( $run_id, self::OTHER_ROW ) );
		$counts = Runs::get( $run_id )['counts'];
		$this->assertArrayNotHasKey( 'waiting', $counts );
		$this->assertTrue( $counts['approved'] );
		$this->assertSame( 'byebyebuilder_express', ExpressRun::stop( $run_id )->get_error_code(), 'no stop after the last click' );
	}

	public function test_a_click_needs_the_rights_for_its_row(): void {
		wp_set_current_user( 0 );
		$run_id = $this->express_run(
			array(
				'phase'    => 'finalise',
				'waiting'  => true,
				'turn_off' => array( $this->row( self::ROW ) ),
			)
		);
		$this->assertSame( 'byebyebuilder_turn_off', ExpressRun::deactivate( $run_id, self::ROW )->get_error_code() );
		$this->assertFalse( Runs::get( $run_id )['counts']['turn_off'][0]['done'] );
	}

	public function test_no_click_is_taken_while_another_run_works_on_the_site(): void {
		wp_set_current_user( $this->admin() );
		$run_id       = $this->express_run(
			array(
				'phase'    => 'finalise',
				'waiting'  => true,
				'turn_off' => array( $this->row( self::ROW ) ),
			)
		);
		$other        = Runs::start( 'convert', array(), array() );
		$this->runs[] = $other;
		$this->assertSame( 'byebyebuilder_busy', ExpressRun::deactivate( $run_id, self::ROW )->get_error_code() );
		$this->assertFalse( Runs::get( $run_id )['counts']['turn_off'][0]['done'], 'the row can be clicked again' );
	}

	public function test_not_now_removes_the_data_only_when_the_builder_is_off(): void {
		wp_set_current_user( $this->admin() );
		$waiting = array(
			'phase'    => 'finalise',
			'waiting'  => true,
			'turn_off' => array( $this->row( self::ROW ) ),
		);

		// Elementor still active: the data stays, the screen keeps waiting.
		$with_builder = static fn( $plugins ): array => array_merge( (array) $plugins, array( 'elementor/elementor.php' ) );
		add_filter( 'option_active_plugins', $with_builder );
		$run_id  = $this->express_run( $waiting );
		$refused = ExpressRun::stop( $run_id, true );
		remove_filter( 'option_active_plugins', $with_builder );
		$this->assertSame( 'byebyebuilder_builder_on', $refused->get_error_code() );
		$this->assertTrue( Runs::get( $run_id )['counts']['waiting'] );

		// Builder off (as on this site, unless its snapshot is restored): the open rows are skipped.
		$run_id   = $this->express_run( $waiting );
		$still_on = ExpressRun::builder_still_on();
		$result   = ExpressRun::stop( $run_id, true );
		$counts   = Runs::get( $run_id )['counts'];
		if ( array() !== $still_on ) {
			$this->assertSame( 'byebyebuilder_builder_on', $result->get_error_code() );
			return;
		}
		$this->assertTrue( $result );
		$this->assertArrayNotHasKey( 'waiting', $counts );
		$this->assertTrue( $counts['approved'] );
		$this->assertSame( array( self::ROW ), $counts['skipped'] );
	}

	public function test_not_now_without_removing_keeps_the_data(): void {
		wp_set_current_user( $this->admin() );
		$run_id = $this->express_run(
			array(
				'phase'    => 'finalise',
				'waiting'  => true,
				'turn_off' => array( $this->row( self::ROW ) ),
			)
		);
		$this->assertTrue( ExpressRun::stop( $run_id ) );
		$run = Runs::get( $run_id );
		$this->assertSame( 'cancelled', $run['status'] );
		$this->assertArrayNotHasKey( 'approved', $run['counts'] );
	}

	/**
	 * Plugin rows of plugins that are not installed: a click changes nothing on the site.
	 */
	private const ROW       = 'plugin:byebyebuilder-test-missing/one.php';
	private const OTHER_ROW = 'plugin:byebyebuilder-test-missing/two.php';

	/**
	 * Runs made by the test.
	 *
	 * @var array<int, int>
	 */
	private array $runs = array();

	protected function tearDown(): void {
		global $wpdb;
		foreach ( $this->runs as $run_id ) {
			$wpdb->delete( Schema::table( 'runs' ), array( 'id' => $run_id ) );
			$wpdb->delete( Schema::table( 'log' ), array( 'run_id' => $run_id ) );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( ExpressRun::HOOK, array( $run_id ) );
			}
		}
		wp_set_current_user( 0 );
	}

	private function express_run( array $counts ): int {
		$run_id = Runs::start( ExpressRun::TYPE, array( 'theme' => get_stylesheet() ), array() );
		Runs::progress( $run_id, $counts );
		$this->runs[] = $run_id;
		return $run_id;
	}

	private function row( string $id ): array {
		return array(
			'id'    => $id,
			'type'  => 'plugin',
			'label' => 'Missing',
			'done'  => false,
		);
	}

	private function admin(): int {
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		return (int) ( $admins[0] ?? 0 );
	}
}

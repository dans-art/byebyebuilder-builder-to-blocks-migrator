<?php
/**
 * “Just do it!”: the whole Complete removal in one go.
 *
 * @package ByeByeBuilder
 */

declare(strict_types=1);

namespace ByeByeBuilder\Express;

use ByeByeBuilder\Capabilities\Capabilities;
use ByeByeBuilder\Cleanup\CleanupPlan;
use ByeByeBuilder\Cleanup\CleanupRun;
use ByeByeBuilder\Convert\ConvertRun;
use ByeByeBuilder\Data\Items;
use ByeByeBuilder\Data\Runs;
use ByeByeBuilder\Detect\Detector;
use ByeByeBuilder\Finalise\Deactivation;
use ByeByeBuilder\Finalise\FinaliseRun;
use ByeByeBuilder\Freeze\FreezeRun;
use ByeByeBuilder\Jobs\JobRunner;
use ByeByeBuilder\Log\Logger;
use ByeByeBuilder\Scan\Environment;
use ByeByeBuilder\Scan\ReportExporter;
use ByeByeBuilder\Scan\Scanner;

defined( 'ABSPATH' ) || exit;

/**
 * A run of type `express` that goes through the phases of a Complete removal:
 * scan, convert, freeze, switch theme, delete builder data. Each phase is the
 * wizard's own run; this run only starts the next one when the previous one
 * is done, so it goes on when the tab is closed.
 *
 * When the pages are converted, the run waits (`waiting` in its counts) and
 * keeps the list of what is still on (`turn_off`): one row per builder
 * plugin and one for the theme. The user turns off each row with its own
 * button (deactivate()); after the last one the run deletes the builder's
 * data. Or the user ends it there (stop()): with the builder already off,
 * the data can still be removed, and only the rows left open (e.g. the
 * theme switch) are skipped. Nothing else moves a waiting run on.
 */
final class ExpressRun {

	/**
	 * Run type.
	 */
	public const TYPE = 'express';

	/**
	 * Action that moves the run on in the background.
	 */
	public const HOOK = 'byebyebuilder_express_step';

	/**
	 * Phases in order, with the run type each starts.
	 */
	public const PHASES = array(
		'scan'     => 'scan',
		'convert'  => 'convert',
		'freeze'   => FreezeRun::TYPE,
		'finalise' => FinaliseRun::TYPE,
		'cleanup'  => CleanupRun::TYPE,
	);

	/**
	 * Share of the progress bar each phase ends at (percent).
	 */
	private const PROGRESS_END = array(
		'scan'     => 10,
		'convert'  => 70,
		'freeze'   => 80,
		'finalise' => 85,
		'cleanup'  => 100,
	);

	/**
	 * Option that keeps two requests from starting the same phase.
	 */
	private const LOCK = 'byebyebuilder_express_lock';

	/**
	 * Seconds after which the lock counts as abandoned (a scan can take minutes).
	 */
	private const LOCK_TTL = 900;

	/**
	 * Tries to take the lock for a click before the click is refused
	 * (a waiting run only holds it for a moment).
	 */
	private const CLICK_LOCK_TRIES = 10;

	/**
	 * Row ID of the theme switch in the `turn_off` list.
	 */
	public const THEME_ROW = 'theme';

	/**
	 * Hooks the background step and the end of the phase runs.
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'advance' ) );
		add_action( 'byebyebuilder_run_finished', array( self::class, 'phase_finished' ), 10, 3 );
	}

	/**
	 * Whether the button can be offered: a builder is active and runs can be queued.
	 */
	public static function is_available(): bool {
		$has_builder = array() !== array_filter( ( new Detector() )->builders(), static fn( array $builder ): bool => ! empty( $builder['active'] ) );
		return $has_builder && JobRunner::is_available();
	}

	/**
	 * The express run in progress, or null.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function running(): ?array {
		// Runs::latest() only returns finished runs.
		$run = Runs::recent( self::TYPE, 1 )[0] ?? null;
		return null !== $run && 'running' === $run['status'] ? $run : null;
	}

	/**
	 * Starts the run. The scan and everything after it happen in later requests.
	 *
	 * @param bool $backup         "I have a current backup" ticked.
	 * @param bool $theme_css      "Carry the custom CSS" ticked.
	 * @param bool $download_fonts "Download missing Google Fonts" ticked.
	 * @return int|\WP_Error Run ID.
	 */
	public static function start( bool $backup, bool $theme_css = false, bool $download_fonts = false ) {
		if ( ! $backup ) {
			return new \WP_Error( 'byebyebuilder_backup', __( 'Confirm that you have a current backup.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		if ( ! self::is_available() ) {
			return new \WP_Error( 'byebyebuilder_express', __( 'No active page builder was found, or background runs are not available.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
		}
		$busy = Runs::active( ConvertRun::LOCKING_TYPES );
		if ( null !== $busy || null !== self::running() ) {
			return new \WP_Error( 'byebyebuilder_busy', __( 'Another run is still in progress. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 409 ) );
		}
		$run_id = Runs::start(
			self::TYPE,
			array(
				'theme'          => Environment::default_target_theme(),
				'theme_css'      => $theme_css && ConvertRun::can_edit_css(),
				'download_fonts' => $download_fonts,
			),
			array(
				'wp_version' => (string) get_bloginfo( 'version' ),
				'builders'   => ( new Detector() )->builders(),
			)
		);
		Runs::progress( $run_id, array( 'phase' => 'scan' ) );
		self::schedule( $run_id );
		return $run_id;
	}

	/**
	 * A phase run ended: move the express run on in its own request.
	 *
	 * @param int    $run_id Ended run.
	 * @param string $type   Its type.
	 * @param string $status Its status.
	 */
	public static function phase_finished( int $run_id, string $type, string $status ): void {
		unset( $status );
		$express  = self::running();
		$is_phase = null !== $express && self::TYPE !== $type;
		if ( ! $is_phase ) {
			return;
		}
		$current = (int) ( $express['counts']['child'] ?? 0 );
		if ( $current === $run_id ) {
			self::schedule( (int) $express['id'] );
		}
	}

	/**
	 * Moves the run on: starts the next phase when the current one is done.
	 * Called in the background and by the welcome screen while it polls.
	 *
	 * @param int $run_id Express run.
	 */
	public static function advance( int $run_id ): void {
		$run        = Runs::get( $run_id );
		$is_running = null !== $run && self::TYPE === $run['type'] && 'running' === $run['status'];
		if ( ! $is_running || ! self::lock() ) {
			return;
		}
		try {
			wp_set_current_user( (int) $run['user_id'] );
			Runs::heartbeat( $run_id );
			self::next( $run_id, (array) $run['counts'], (array) $run['options'] );
		} catch ( \Throwable $error ) {
			Logger::error( 'express.step', $error, array( 'run_id' => $run_id ) );
			self::fail( $run_id, (array) $run['counts'], $error->getMessage() );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * A click on one row of the waiting screen: turns off that plugin or
	 * switches the theme, right away. When every row is done, the run goes on
	 * and deletes the builder's data.
	 *
	 * @param int    $run_id Express run.
	 * @param string $row_id Row ID from the `turn_off` list.
	 * @return true|\WP_Error
	 */
	public static function deactivate( int $run_id, string $row_id ) {
		if ( ! self::lock_for_click() ) {
			return self::busy();
		}
		try {
			// Read after taking the lock: a stop or another click may have come first.
			$run = self::waiting_run( $run_id );
			if ( $run instanceof \WP_Error ) {
				return $run;
			}
			// A conversion started in the wizard meanwhile still needs the builder and the old theme.
			$other = Runs::active( ConvertRun::LOCKING_TYPES );
			if ( null !== $other ) {
				/* translators: %d: run ID. */
				return new \WP_Error( 'byebyebuilder_busy', sprintf( __( 'Run %d is still in progress. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), (int) $other['id'] ), array( 'status' => 409 ) );
			}
			$counts = (array) $run['counts'];
			$rows   = array_values( (array) ( $counts['turn_off'] ?? array() ) );
			$index  = array_search( $row_id, array_column( $rows, 'id' ), true );
			if ( false === $index ) {
				return new \WP_Error( 'byebyebuilder_row', __( 'This plugin or theme is not on the list.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 400 ) );
			}
			$row      = (array) $rows[ $index ];
			$is_theme = self::THEME_ROW === $row['id'];
			$error    = $is_theme
				? self::switch_theme( (string) ( $run['options']['theme'] ?? '' ) )
				: Deactivation::deactivate_plugin( substr( (string) $row['id'], strlen( 'plugin:' ) ), (string) $row['label'] );
			if ( null !== $error ) {
				return new \WP_Error( 'byebyebuilder_turn_off', $error, array( 'status' => 400 ) );
			}
			$rows[ $index ]['done'] = true;
			$counts['turn_off']     = $rows;
			Logger::change(
				'express.turn_off',
				array(
					'run_id'  => $run_id,
					'details' => array( 'row' => $row['id'] ),
				)
			);
			$open        = array_filter( $rows, static fn( array $item ): bool => empty( $item['done'] ) );
			$is_complete = array() === $open;
			if ( $is_complete ) {
				unset( $counts['waiting'] );
				$counts['approved'] = true;
			}
			Runs::progress( $run_id, $counts );
			if ( $is_complete ) {
				self::schedule( $run_id );
			}
			return true;
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * Ends the waiting screen without the rows still open. The pages stay
	 * converted and what is still on stays on. With $remove_data the run
	 * goes on and deletes the builder's data, which needs the builder and
	 * its theme to be off already; otherwise the data stays and the run ends.
	 *
	 * @param int  $run_id      Express run.
	 * @param bool $remove_data Delete the builder's data anyway.
	 * @return true|\WP_Error
	 */
	public static function stop( int $run_id, bool $remove_data = false ) {
		if ( ! self::lock_for_click() ) {
			return self::busy();
		}
		try {
			$run = self::waiting_run( $run_id );
			if ( $run instanceof \WP_Error ) {
				return $run;
			}
			$counts = (array) $run['counts'];
			if ( $remove_data ) {
				return self::remove_data_anyway( $run_id, $counts );
			}
			unset( $counts['waiting'], $counts['child'] );
			$counts['stopped'] = true;
			Runs::finish( $run_id, 'cancelled', $counts );
			return true;
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * “Not now”, then “Remove the data”: the rows left open are skipped and
	 * the run goes on to the cleanup, when the builder is off already.
	 *
	 * @param int                  $run_id Express run.
	 * @param array<string, mixed> $counts Its counts.
	 * @return true|\WP_Error
	 */
	private static function remove_data_anyway( int $run_id, array $counts ) {
		$still_on = self::builder_still_on();
		if ( array() !== $still_on ) {
			/* translators: %s: plugin and theme names. */
			return new \WP_Error( 'byebyebuilder_builder_on', sprintf( __( 'Turn off %s first. An active builder recreates its data.', 'byebyebuilder-builder-to-blocks-migrator' ), implode( ', ', $still_on ) ), array( 'status' => 409 ) );
		}
		$other = Runs::active( ConvertRun::LOCKING_TYPES );
		if ( null !== $other ) {
			/* translators: %d: run ID. */
			return new \WP_Error( 'byebyebuilder_busy', sprintf( __( 'Run %d is still in progress. Wait for it to finish.', 'byebyebuilder-builder-to-blocks-migrator' ), (int) $other['id'] ), array( 'status' => 409 ) );
		}
		$rows    = array_values( (array) ( $counts['turn_off'] ?? array() ) );
		$open    = array_filter( $rows, static fn( array $row ): bool => empty( $row['done'] ) );
		$skipped = array_values( array_column( $open, 'id' ) );
		unset( $counts['waiting'] );
		$counts['approved'] = true;
		$counts['skipped']  = $skipped;
		Logger::change(
			'express.skip',
			array(
				'run_id'  => $run_id,
				'details' => array( 'rows' => $skipped ),
			)
		);
		Runs::progress( $run_id, $counts );
		self::schedule( $run_id );
		return true;
	}

	/**
	 * Names of the builder plugins and the builder theme that are still
	 * active (what the cleanup's own check needs to be off).
	 *
	 * @return array<int, string>
	 */
	public static function builder_still_on(): array {
		$names = array();
		foreach ( Deactivation::items() as $item ) {
			$is_needed = in_array( $item['reason'], array( 'builder', 'theme' ), true );
			if ( $is_needed ) {
				$names[] = (string) $item['label'];
			}
		}
		return $names;
	}

	/**
	 * The express run, when it waits for the user's clicks.
	 *
	 * @param int $run_id Express run.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function waiting_run( int $run_id ) {
		$run        = Runs::get( $run_id );
		$is_express = null !== $run && self::TYPE === $run['type'];
		$is_waiting = $is_express && 'running' === $run['status'] && ! empty( $run['counts']['waiting'] );
		if ( ! $is_waiting ) {
			return new \WP_Error( 'byebyebuilder_express', __( 'This run is not waiting for the builder to be turned off.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 409 ) );
		}
		return $run;
	}

	/**
	 * Switches to the run's theme. Returns an error message, null when it is active.
	 *
	 * @param string $target Theme stylesheet.
	 */
	private static function switch_theme( string $target ): ?string {
		if ( ! current_user_can( 'switch_themes' ) ) {
			return __( 'You are not allowed to switch themes.', 'byebyebuilder-builder-to-blocks-migrator' );
		}
		$previous = get_stylesheet();
		if ( $previous === $target ) {
			return null;
		}
		$error = FinaliseRun::theme_error( $target );
		if ( null !== $error ) {
			return $error;
		}
		switch_theme( $target );
		Logger::change(
			'theme.switch',
			array(
				'details' => array(
					'from' => $previous,
					'to'   => $target,
				),
			)
		);
		return null;
	}

	/**
	 * What is still on, one row each: the builder plugins (exact plugin
	 * files and the plugins that declare them as required) and the theme
	 * switch, when the run's theme is not active yet.
	 *
	 * @param array<string, mixed> $options Express run options.
	 * @return array<int, array<string, mixed>> Rows: id, type, label, to (theme rows), done.
	 */
	public static function turn_off_rows( array $options ): array {
		$rows = array();
		foreach ( FinaliseRun::plan()['plugins'] as $plugin ) {
			$rows[] = array(
				'id'    => (string) $plugin['id'],
				'type'  => 'plugin',
				'label' => (string) $plugin['label'],
				'done'  => false,
			);
		}
		$target   = (string) ( $options['theme'] ?? '' );
		$switches = '' !== $target && get_stylesheet() !== $target;
		if ( $switches ) {
			$rows[] = array(
				'id'    => self::THEME_ROW,
				'type'  => 'theme',
				'label' => (string) wp_get_theme()->get( 'Name' ),
				'to'    => (string) wp_get_theme( $target )->get( 'Name' ),
				'done'  => false,
			);
		}
		return $rows;
	}

	/**
	 * State for the welcome screen: phase, progress, what is being worked on
	 * (done, total, current) and the message of a failed run.
	 *
	 * @param array<string, mixed>      $run   Express run.
	 * @param array<string, mixed>|null $child Run of the current phase, if any.
	 * @return array<string, mixed>
	 */
	public static function summary( array $run, ?array $child ): array {
		$counts     = (array) $run['counts'];
		$phase      = (string) ( $counts['phase'] ?? 'scan' );
		$is_done    = 'done' === $run['status'];
		$is_waiting = 'running' === $run['status'] && ! empty( $counts['waiting'] );
		$work       = self::work( $phase, $counts, $child );
		$share      = $work['total'] > 0 ? $work['done'] / $work['total'] : 0.0;
		return array(
			'id'       => (int) $run['id'],
			'status'   => (string) $run['status'],
			'phase'    => $phase,
			'progress' => $is_done ? 100 : self::percent( $phase, $share ),
			'done'     => $work['done'],
			'total'    => $work['total'],
			'current'  => $work['current'],
			'message'  => (string) ( $counts['message'] ?? '' ),
			'theme'    => (string) wp_get_theme( (string) ( $run['options']['theme'] ?? '' ) )->get( 'Name' ),
			// The theme the site uses now (the switch may have been skipped).
			'active'   => (string) wp_get_theme()->get( 'Name' ),
			'waiting'  => $is_waiting,
			'stopped'  => ! empty( $counts['stopped'] ),
			'turn_off' => $is_waiting ? array_values( (array) ( $counts['turn_off'] ?? array() ) ) : null,
			// While waiting: what must be off before the data can be removed.
			'still_on' => $is_waiting ? self::builder_still_on() : null,
		);
	}

	/**
	 * What the current phase is working on: units done, units in all, and the
	 * current one (a post title, a cleanup category or a finalise stage).
	 *
	 * @param string                    $phase  Phase.
	 * @param array<string, mixed>      $counts Express run counts.
	 * @param array<string, mixed>|null $child  Run of the phase, if any.
	 * @return array{done: int, total: int, current: string}
	 */
	public static function work( string $phase, array $counts, ?array $child ): array {
		if ( 'scan' === $phase ) {
			return array(
				'done'    => (int) ( $counts['scan_done'] ?? 0 ),
				'total'   => (int) ( $counts['scan_total'] ?? 0 ),
				'current' => '',
			);
		}
		$is_child_running = null !== $child && 'running' === $child['status'];
		if ( ! $is_child_running ) {
			return array(
				'done'    => 0,
				'total'   => 0,
				'current' => '',
			);
		}
		$options = (array) $child['options'];
		$state   = (array) $child['counts'];
		$offset  = (int) ( $state['offset'] ?? 0 );
		if ( 'finalise' === $phase ) {
			$stage = (string) ( $state['stage'] ?? 'switch' );
			return array(
				'done'    => 'check' === $stage ? 1 : 0,
				'total'   => 2,
				'current' => $stage,
			);
		}
		if ( 'cleanup' === $phase ) {
			$rows = array_values( (array) ( $options['rows'] ?? array() ) );
			$row  = (array) ( $rows[ $offset ] ?? array() );
			return array(
				'done'    => min( $offset, count( $rows ) ),
				'total'   => count( $rows ),
				'current' => (string) ( $row['category'] ?? '' ),
			);
		}
		$posts   = array_values( array_map( 'intval', (array) ( $options['posts'] ?? array() ) ) );
		$post_id = (int) ( $posts[ $offset ] ?? 0 );
		// get_the_title() returns HTML (– as &#8211;); the screen shows the title as text.
		$title = $post_id > 0 ? html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
		return array(
			'done'    => min( $offset, count( $posts ) ),
			'total'   => count( $posts ),
			'current' => $title,
		);
	}

	/**
	 * Overall progress in percent: where the phase starts plus its own share.
	 *
	 * @param string $phase Phase.
	 * @param float  $share Done part of the phase (0–1).
	 */
	public static function percent( string $phase, float $share ): int {
		$phases = array_keys( self::PROGRESS_END );
		$index  = array_search( $phase, $phases, true );
		if ( false === $index ) {
			return 0;
		}
		$start = 0 === $index ? 0 : self::PROGRESS_END[ $phases[ $index - 1 ] ];
		$end   = self::PROGRESS_END[ $phase ];
		return (int) round( $start + ( $end - $start ) * max( 0.0, min( 1.0, $share ) ) );
	}

	/**
	 * One state change.
	 *
	 * @param int                  $run_id  Express run.
	 * @param array<string, mixed> $counts  Its counts.
	 * @param array<string, mixed> $options Its options.
	 */
	private static function next( int $run_id, array $counts, array $options ): void {
		if ( ! empty( $counts['waiting'] ) ) {
			// Only the user's clicks move a waiting run on (deactivate(), stop()).
			return;
		}
		$phase = (string) ( $counts['phase'] ?? 'scan' );
		$child = (int) ( $counts['child'] ?? 0 );
		if ( $child > 0 ) {
			$current    = Runs::get( $child );
			$status     = null !== $current ? (string) $current['status'] : 'failed';
			$is_waiting = 'running' === $status;
			if ( $is_waiting ) {
				JobRunner::tick( $child );
				return;
			}
			if ( 'done' !== $status ) {
				$error = (string) ( $current['counts']['error'] ?? '' );
				self::fail( $run_id, $counts, '' !== $error ? $error : __( 'A step of the removal did not finish.', 'byebyebuilder-builder-to-blocks-migrator' ) );
				return;
			}
			$phase = self::following( $phase );
		}
		while ( '' !== $phase ) {
			$rows        = 'finalise' === $phase && ! isset( $counts['approved'] ) ? self::turn_off_rows( $options ) : array();
			$needs_click = array() !== $rows;
			if ( $needs_click ) {
				// The builder is turned off only by the user's clicks (deactivate()),
				// and only what this list names.
				unset( $counts['child'] );
				$counts['phase']    = 'finalise';
				$counts['waiting']  = true;
				$counts['turn_off'] = $rows;
				Runs::progress( $run_id, $counts );
				return;
			}
			$started = self::start_phase( $phase, $run_id, $counts, $options );
			if ( $started instanceof \WP_Error ) {
				self::fail( $run_id, $counts, $started->get_error_message() );
				return;
			}
			if ( $started > 0 ) {
				Runs::progress(
					$run_id,
					array(
						'phase' => $phase,
						'child' => $started,
					)
				);
				return;
			}
			// Nothing to do in this phase: on to the next one.
			$phase = self::following( $phase );
		}
		$counts['phase'] = 'cleanup';
		unset( $counts['child'] );
		Runs::finish( $run_id, 'done', $counts );
	}

	/**
	 * Starts a phase run. 0 when the phase has nothing to do (the scan returns 0
	 * after it is done, because it runs in this request).
	 *
	 * @param string               $phase   Phase.
	 * @param int                  $run_id  Express run.
	 * @param array<string, mixed> $counts  Its counts (the scan's ID is added).
	 * @param array<string, mixed> $options Its options.
	 * @return int|\WP_Error Phase run ID, 0, or an error.
	 */
	private static function start_phase( string $phase, int $run_id, array &$counts, array $options ) {
		$theme = (string) ( $options['theme'] ?? '' );
		switch ( $phase ) {
			case 'scan':
				$counts['scan'] = self::scan( $run_id, $counts, $theme );
				Runs::progress(
					$run_id,
					array(
						'phase' => 'scan',
						'scan'  => $counts['scan'],
					)
				);
				return 0;
			case 'convert':
				return self::convert( (int) ( $counts['scan'] ?? 0 ), $options );
			case 'freeze':
				return self::skip_nothing( FreezeRun::start( array(), true ) );
			case 'finalise':
				// The user's clicks turned everything off (deactivate()).
				return 0;
			case 'cleanup':
				$categories = array_keys( CleanupPlan::CATEGORIES );
				return self::skip_nothing( CleanupRun::start( $categories, true, CleanupRun::confirm_host(), true ) );
		}
		return 0;
	}

	/**
	 * Scans all builder content for the theme (in this request). The pages
	 * scanned so far go into the express run, about once a second, so the
	 * welcome screen can count along.
	 *
	 * @param int                  $run_id Express run.
	 * @param array<string, mixed> $counts Its counts.
	 * @param string               $theme  Target theme.
	 * @return int Scan run ID.
	 */
	private static function scan( int $run_id, array $counts, string $theme ): int {
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 600 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Scans of large sites need more than the default limit.
		}
		$last_write = 0.0;
		$progress   = static function ( int $done, int $total ) use ( $run_id, $counts, &$last_write ): void {
			$now        = microtime( true );
			$is_last    = $done >= $total;
			$is_due     = $now - $last_write >= 1.0;
			$is_writing = $is_last || $is_due;
			if ( ! $is_writing ) {
				return;
			}
			$last_write           = $now;
			$counts['phase']      = 'scan';
			$counts['scan_done']  = $done;
			$counts['scan_total'] = $total;
			Runs::progress( $run_id, $counts );
		};
		return ( new Scanner() )->run( array( 'target_theme' => $theme ), $progress );
	}

	/**
	 * Starts the convert run: every post the scan can convert that is not
	 * converted yet, with the options ticked in the dialog. 0 when there is none.
	 *
	 * @param int                  $scan_id Scan run.
	 * @param array<string, mixed> $express Express run options: theme, theme_css, download_fonts.
	 * @return int|\WP_Error Run ID, 0 or an error.
	 */
	private static function convert( int $scan_id, array $express ) {
		$theme = (string) ( $express['theme'] ?? '' );
		$posts = array();
		foreach ( ReportExporter::post_rows( $scan_id ) as $row ) {
			$post_id      = (int) $row['id'];
			$is_converted = null !== Items::latest( 'post', $post_id, Items::ACTIVE );
			if ( ! $is_converted ) {
				$posts[] = $post_id;
			}
		}
		if ( array() === $posts ) {
			return 0;
		}
		$scan       = Runs::get( $scan_id );
		$downloads  = (array) ( $scan['report']['font_downloads'] ?? array() );
		$wants_css  = ! empty( $express['theme_css'] );
		$has_css    = Capabilities::for_site()->has_feature( 'block_custom_css' );
		$wants_font = ! empty( $express['download_fonts'] );
		$options    = ConvertRun::normalize(
			array(
				'mode'           => 'overwrite',
				'custom_css'     => $wants_css && $has_css ? 'migrate' : 'report',
				'theme_css'      => $wants_css,
				'target_theme'   => $theme,
				'post__in'       => $posts,
				'scan_run'       => $scan_id,
				'wizard_mode'    => 'removal',
				'site_parts'     => true,
				// Google is contacted only when the user ticked it in the dialog.
				'download_fonts' => $wants_font && array() !== $downloads,
			)
		);
		$selection  = ( new ConvertRun( 0, $options ) )->select();
		if ( array() === $selection['posts'] ) {
			return 0;
		}
		/**
		 * Settings of extension steps for “Just do it!”, in the shape
		 * the wizard sends them with a convert run (`extensions`). Pro turns
		 * its form conversion on here. Return a WP_Error to stop the run.
		 *
		 * @param array<string, mixed>|\WP_Error $settings Settings by step ID.
		 */
		$raw = apply_filters( 'byebyebuilder_express_extensions', array() );
		if ( $raw instanceof \WP_Error ) {
			return $raw;
		}
		/** This filter is documented in src/Rest/Controller.php */
		$extensions = apply_filters( 'byebyebuilder_run_extensions', array(), (array) $raw );
		if ( $extensions instanceof \WP_Error ) {
			return $extensions;
		}
		if ( is_array( $extensions ) && array() !== $extensions ) {
			$options['extensions'] = $extensions;
		}
		// One page per step, so the welcome screen can show each page.
		return JobRunner::queue_convert( $options, $selection['posts'], 1 );
	}

	/**
	 * A phase start that found nothing to do counts as done; other errors stay.
	 *
	 * @param int|\WP_Error $started Run ID or error.
	 * @return int|\WP_Error
	 */
	private static function skip_nothing( $started ) {
		$is_nothing = $started instanceof \WP_Error && 'byebyebuilder_nothing' === $started->get_error_code();
		if ( $is_nothing ) {
			return 0;
		}
		if ( ! $started instanceof \WP_Error ) {
			JobRunner::queue( $started );
		}
		return $started;
	}

	/**
	 * The phase after this one ('' after the last).
	 *
	 * @param string $phase Phase.
	 */
	private static function following( string $phase ): string {
		$phases = array_keys( self::PHASES );
		$index  = array_search( $phase, $phases, true );
		return false === $index ? '' : (string) ( $phases[ $index + 1 ] ?? '' );
	}

	/**
	 * Ends the run as failed with a message for the welcome screen.
	 *
	 * @param int                  $run_id  Express run.
	 * @param array<string, mixed> $counts  Its counts.
	 * @param string               $message Message.
	 */
	private static function fail( int $run_id, array $counts, string $message ): void {
		$counts['message'] = $message;
		Runs::finish( $run_id, 'failed', $counts );
	}

	/**
	 * Queues a background step of the run.
	 *
	 * @param int $run_id Express run.
	 */
	private static function schedule( int $run_id ): void {
		if ( JobRunner::is_available() ) {
			as_enqueue_async_action( self::HOOK, array( $run_id ), JobRunner::GROUP );
		}
	}

	/**
	 * Takes the lock for a click, waiting a moment when a background step holds it.
	 */
	private static function lock_for_click(): bool {
		for ( $try = 1; $try <= self::CLICK_LOCK_TRIES; $try++ ) {
			if ( self::lock() ) {
				return true;
			}
			usleep( 200000 );
		}
		return false;
	}

	/**
	 * Error for a click that did not get the lock.
	 */
	private static function busy(): \WP_Error {
		return new \WP_Error( 'byebyebuilder_busy', __( 'The run is busy for a moment. Try again.', 'byebyebuilder-builder-to-blocks-migrator' ), array( 'status' => 409 ) );
	}

	/**
	 * Takes the lock; false when another request holds it.
	 */
	private static function lock(): bool {
		$now = time();
		if ( add_option( self::LOCK, $now, '', false ) ) {
			return true;
		}
		$held_since   = (int) get_option( self::LOCK, 0 );
		$is_abandoned = $now - $held_since > self::LOCK_TTL;
		if ( ! $is_abandoned ) {
			return false;
		}
		update_option( self::LOCK, $now, false );
		return true;
	}
}
